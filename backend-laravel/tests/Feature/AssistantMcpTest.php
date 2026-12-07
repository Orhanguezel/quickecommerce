<?php

namespace Tests\Feature;

use App\Enums\PermissionKey;
use App\Models\User;
use App\Services\AssistantMcp\Access;
use App\Services\AssistantMcp\CatalogTools;
use App\Services\AssistantMcp\OAuth;
use App\Services\AssistantMcp\WriteTool;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class AssistantMcpTest extends TestCase
{
    private string $mcpStorage;
    private const PANEL = 'https://panel.sportoonline.com';
    private const RESOURCE = 'https://sportoonline.com/api/mcp';
    private const CALLBACK = 'https://chatgpt.com/connector_platform_oauth_redirect';

    protected function setUp(): void
    {
        parent::setUp();

        $this->mcpStorage = sys_get_temp_dir().'/sporto-mcp-test-'.Str::uuid();
        config([
            'assistant_mcp.enabled' => true, 'assistant_mcp.issuer' => 'https://sportoonline.com',
            'assistant_mcp.panel' => self::PANEL, 'assistant_mcp.storage' => $this->mcpStorage,
            'app.installed' => true, 'app.key' => 'base64:'.base64_encode(str_repeat('R', 32)),
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('activity_scope');
            $table->string('password');
            $table->boolean('status');
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('stores', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->softDeletes();
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('name');
            $table->string('slug');
            $table->string('status');
            $table->softDeletes();
        });
        (require database_path('migrations/2024_08_19_063216_create_permission_tables.php'))->up();
        Schema::table('roles', fn (Blueprint $table) => $table->boolean('read_only')->default(false));
        (require database_path('migrations/2024_08_20_031637_create_personal_access_tokens_table.php'))->up();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->mcpStorage);

        parent::tearDown();
    }

    public function test_both_client_callbacks_are_supported_and_other_callbacks_are_rejected(): void
    {
        $discovery = $this->getJson('/.well-known/oauth-authorization-server')->assertOk();
        $discovery->assertJsonPath('code_challenge_methods_supported.0', 'S256');
        $this->getJson('/.well-known/oauth-protected-resource/api/mcp')->assertJsonPath('resource', self::RESOURCE);
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => 'initialize', 'id' => 1])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="https://sportoonline.com/.well-known/oauth-protected-resource/api/mcp"');

        foreach (['https://claude.ai/api/mcp/auth_callback', 'https://claude.com/api/mcp/auth_callback', 'https://chatgpt.com/connector/oauth/example_123'] as $redirect) {
            $this->postJson('/api/mcp/oauth/register', ['redirect_uris' => [$redirect], 'token_endpoint_auth_method' => 'none'])->assertCreated();
        }
        foreach (['https://claude.ai.example.org/api/mcp/auth_callback', self::CALLBACK.'?next=/'] as $redirect) {
            $this->postJson('/api/mcp/oauth/register', ['redirect_uris' => [$redirect]])->assertBadRequest()->assertJsonPath('error', 'invalid_redirect_uri');
        }
    }

    public function test_write_tools_require_the_server_flag_panel_permission_and_new_oauth_consent(): void
    {
        $inventory = PermissionKey::ADMIN_PRODUCT_INVENTORY->value;
        $user = User::createQuietly([
            'first_name' => 'Panel', 'last_name' => 'Yöneticisi', 'activity_scope' => 'system_level',
            'password' => 'local-password', 'status' => true,
        ]);
        foreach ([$inventory, PermissionKey::ADMIN_PRODUCTS_MANAGE->value] as $permission) {
            $user->givePermissionTo(Permission::create(['name' => $permission, 'guard_name' => 'api']));
        }
        $operation = new class implements WriteTool
        {
            public function name(): string
            {
                return 'stok_testi';
            }

            public function scope(): string
            {
                return 'stock:write';
            }

            public function description(): string
            {
                return 'Yerel yazma izni doğrulaması';
            }

            public function schema(): array
            {
                return ['type' => 'object', 'additionalProperties' => false];
            }

            public function destructive(): bool
            {
                return false;
            }

            public function availableFor(User $user, ?int $storeId): bool
            {
                return $storeId === null && $user->can(PermissionKey::ADMIN_PRODUCT_INVENTORY->value);
            }

            public function execute(array $arguments, User $user, ?int $storeId): array
            {
                return CatalogTools::result(['actor' => $user->id]);
            }
        };
        $this->app->instance($operation::class, $operation);
        $this->app->tag($operation::class, WriteTool::class);
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test-panel')->plainTextToken, 'Origin' => self::PANEL];
        $path = '/api/v1/admin/assistant-mcp';
        $this->getJson($path.'/connections')->assertUnauthorized();
        $this->getJson($path.'/connections', $headers)
            ->assertJsonCount(16, 'permission_matrix')
            ->assertJsonPath('permission_matrix.1.write', 'stock:write')
            ->assertJsonPath('permission_matrix.1.write_enabled', false);
        $discovery = $this->getJson('/.well-known/oauth-protected-resource')->assertOk();
        $this->assertNotContains('stock:write', $discovery->json('scopes_supported'));

        $client = $this->postJson('/api/mcp/oauth/register', ['redirect_uris' => [self::CALLBACK]])->assertCreated()->json('client_id');
        $verifier = str_repeat('u', 43);
        $query = [
            'response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::CALLBACK,
            'resource' => self::RESOURCE, 'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ];
        $this->getJson('/api/mcp/oauth/authorize?'.http_build_query($query + ['scope' => 'stock:write']))
            ->assertBadRequest()->assertJsonPath('error', 'invalid_scope');

        $connect = function (array $scopes) use ($query, $client, $verifier, $headers, $path): array {
            $response = $this->get('/api/mcp/oauth/authorize?'.http_build_query($query))->assertStatus(303);
            parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $flow);
            $cookie = $response->getCookie(OAuth::cookie($flow['istek']), false);
            $this->withCredentials()->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
            $redirect = $this->postJson($path.'/requests/'.$flow['istek'], [
                'allow' => true, 'scopes' => $scopes, 'days' => 7,
            ], $headers)->assertOk()->json('redirect_uri');
            parse_str(parse_url($redirect, PHP_URL_QUERY), $callback);

            return $this->postJson('/api/mcp/oauth/token', [
                'grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => self::CALLBACK,
                'code' => $callback['code'], 'code_verifier' => $verifier,
            ])->assertOk()->assertJsonPath('scope', implode(' ', $scopes))->json();
        };

        $read = $connect(['catalog:read']);
        $readAuth = ['Authorization' => 'Bearer '.$read['access_token']];
        $list = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];
        $call = ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'yaz_stok_testi']];
        $id = $this->getJson($path.'/connections', $headers)->assertOk()->json('connections.0.id');
        $settings = $path.'/connections/'.$id.'/scopes';
        $revision = $this->getJson($settings, $headers)->assertOk()->json('revision');
        $this->patchJson($settings, ['revision' => $revision, 'scopes' => ['catalog:read', 'stock:write']], $headers)
            ->assertUnprocessable();
        $this->postJson('/api/mcp', $call, $readAuth)->assertJsonPath('error.code', -32602);

        config(['assistant_mcp.writes_enabled' => true]);
        $this->getJson($path.'/connections', $headers)->assertJsonPath('permission_matrix.1.write_enabled', true);
        $this->assertNotContains('stock:write', Access::scopes($user, 11));
        $this->patchJson($settings, ['revision' => $revision, 'scopes' => ['catalog:read', 'stock:write']], $headers)
            ->assertOk()->assertJsonPath('requires_confirmation', true);
        $this->postJson('/api/mcp', $list, $readAuth)->assertJsonCount(1, 'result.tools');
        $this->postJson('/api/mcp', $call, $readAuth)->assertJsonPath('error.code', -32602);

        $approved = $connect(['catalog:read', 'stock:write']);
        $writeAuth = ['Authorization' => 'Bearer '.$approved['access_token']];
        $this->postJson('/api/mcp', $list, $writeAuth)
            ->assertJsonPath('result.tools.1.name', 'yaz_stok_testi')
            ->assertJsonPath('result.tools.1.annotations.readOnlyHint', false);
        $this->postJson('/api/mcp', $call, $writeAuth)->assertJsonPath('result.structuredContent.actor', $user->id);

        config(['assistant_mcp.writes_enabled' => false]);
        $this->postJson('/api/mcp', $list, $writeAuth)->assertJsonCount(1, 'result.tools');
        $this->postJson('/api/mcp', $call, $writeAuth)->assertJsonPath('error.code', -32602);
        config(['assistant_mcp.writes_enabled' => true]);
        $user->revokePermissionTo($inventory);
        $this->postJson('/api/mcp', $list, $writeAuth)->assertJsonCount(1, 'result.tools');
        $this->postJson('/api/mcp', $call, $writeAuth)->assertJsonPath('error.code', -32602);
    }

    public function test_setup_guide_and_example_image_are_available_only_through_admin_authentication(): void
    {
        $guide = '/api/v1/admin/assistant-mcp/guide';
        $panelGuide = self::PANEL.'/tr/admin/system-management/asistan/dokumantasyon';
        foreach (['/dokumantasyon/chatgpt-mcp-baglantisi', '/tr/dokumantasyon/chatgpt-mcp-baglantisi'] as $oldPath) {
            $this->get($oldPath)->assertRedirect($panelGuide)->assertHeader('X-Robots-Tag', 'noindex');
        }
        $this->getJson('/.well-known/oauth-protected-resource/api/mcp')->assertJsonPath('resource_documentation', $panelGuide);
        $this->getJson('/api/mcp/guide/onay-ekrani.png')->assertNotFound();
        $this->getJson($guide)->assertUnauthorized();

        $user = User::createQuietly(['first_name' => 'Panel', 'last_name' => 'Yöneticisi', 'activity_scope' => 'system_level', 'password' => 'local-password', 'status' => true]);
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test-panel')->plainTextToken, 'Origin' => self::PANEL];
        $this->get($guide, $headers)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('ChatGPT ve Claude ile Sportoonline’a bağlanın')->assertSee('data:image/png;base64,');

        $this->app['auth']->forgetGuards();
        $user->updateQuietly(['activity_scope' => 'store_level']);
        $this->getJson($guide, $headers)->assertForbidden();
    }

    public function test_browser_bound_approval_and_single_use_pkce_issue_only_store_scoped_tools(): void
    {
        $user = User::createQuietly(['first_name' => 'Test', 'last_name' => 'Yönetici', 'activity_scope' => 'system_level', 'password' => 'local-password', 'status' => true]);
        $user->givePermissionTo(Permission::create(['name' => PermissionKey::ADMIN_PRODUCTS_MANAGE->value, 'guard_name' => 'api']));
        $user->givePermissionTo(Permission::create(['name' => PermissionKey::ADMIN_STORE_LIST->value, 'guard_name' => 'api']));
        $panelToken = $user->createToken('test-panel')->plainTextToken;
        DB::table('stores')->insert([['id' => 11, 'name' => 'Örnek Mağaza'], ['id' => 12, 'name' => 'Öteki Mağaza']]);
        DB::table('products')->insert([
            ['store_id' => 11, 'name' => 'Örnek minder', 'slug' => 'minder', 'status' => 'approved'],
            ['store_id' => 12, 'name' => 'Öteki minder', 'slug' => 'baska-minder', 'status' => 'approved'],
        ]);

        $client = $this->postJson('/api/mcp/oauth/register', ['redirect_uris' => [self::CALLBACK]])->assertCreated()->json('client_id');
        $verifier = str_repeat('s', 43);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $authorize = $this->get('/api/mcp/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::CALLBACK, 'state' => 'sample-state',
            'resource' => self::RESOURCE, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
        ]))->assertStatus(303);
        parse_str(parse_url($authorize->headers->get('Location'), PHP_URL_QUERY), $flow);
        $flow = $flow['istek'];
        $name = OAuth::cookie($flow);
        $cookie = $authorize->getCookie($name, false);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());

        $path = '/api/v1/admin/assistant-mcp';
        $headers = ['Authorization' => 'Bearer '.$panelToken, 'Origin' => self::PANEL];
        $this->getJson($path.'/requests/'.$flow, $headers)->assertGone();
        $this->withCredentials()->withUnencryptedCookie($name, $cookie->getValue());
        $this->getJson($path.'/requests/'.$flow, $headers)
            ->assertOk()->assertJsonPath('scopes.0.code', 'catalog:read')->assertJsonPath('scopes.1.code', 'stores:read');
        $this->postJson($path.'/requests/'.$flow, ['allow' => true, 'scopes' => ['stock:read'], 'days' => 7], $headers)->assertForbidden();
        $redirect = $this->postJson($path.'/requests/'.$flow, [
            'allow' => true, 'scopes' => ['catalog:read'], 'days' => 7, 'store_id' => 11,
        ], $headers)->assertOk()->json('redirect_uri');
        parse_str(parse_url($redirect, PHP_URL_QUERY), $callback);
        $this->assertSame('sample-state', $callback['state']);
        $this->assertSame('https://sportoonline.com', $callback['iss']);
        $body = [
            'grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => self::CALLBACK,
            'code' => $callback['code'], 'code_verifier' => $verifier, 'resource' => self::RESOURCE,
        ];
        $this->postJson('/api/mcp/oauth/token', array_replace($body, ['code_verifier' => str_repeat('x', 43)]))
            ->assertBadRequest()->assertJsonPath('error', 'invalid_grant');
        $tokens = $this->post('/api/mcp/oauth/token', $body, ['Accept' => 'application/json'])->assertOk()->json();
        $this->postJson('/api/mcp/oauth/token', $body)->assertBadRequest()->assertJsonPath('error', 'invalid_grant');
        $auth = ['Authorization' => 'Bearer '.$tokens['access_token']];
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25']], $auth)
            ->assertJsonPath('result.protocolVersion', '2025-11-25');
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $auth)
            ->assertJsonPath('result.tools.0.name', 'urunleri_listele')->assertJsonCount(1, 'result.tools');
        $call = ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'urunleri_listele', 'arguments' => ['arama' => 'minder']]];
        $this->postJson('/api/mcp', $call, $auth)->assertJsonCount(1, 'result.structuredContent.urunler')
            ->assertJsonPath('result.structuredContent.urunler.0.store_id', 11)->assertJsonPath('result.structuredContent.urunler.0.magaza', 'Örnek Mağaza');
        $this->postJson('/api/mcp', $call, ['Authorization' => 'Bearer '.$panelToken])->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson($path.'/connections', $auth)->assertUnauthorized();
        $this->app['auth']->forgetGuards();

        $renew = $this->postJson('/api/mcp/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $tokens['refresh_token']])
            ->assertOk()->json();
        $id = $this->getJson($path.'/connections', $headers)->assertJsonPath('connections.0.requests', 3)->json('connections.0.id');
        $this->getJson($path.'/connections/'.$id.'/test', $headers)->assertJsonPath('active', true);
        $settings = $path.'/connections/'.$id.'/scopes';
        $options = $this->getJson($settings, $headers)->assertOk()->assertJsonCount(16, 'scopes')
            ->assertJsonPath('scopes.0.active', true)->assertJsonPath('scopes.1.available', false)->json();
        $this->patchJson($settings, ['revision' => $options['revision'], 'scopes' => ['stock:read']], $headers)->assertForbidden();
        $update = $this->patchJson($settings, ['revision' => $options['revision'], 'scopes' => ['catalog:read', 'stores:read']], $headers)
            ->assertOk()->assertJsonPath('requires_confirmation', true)->assertJsonPath('scopes.6.active', false)
            ->assertJsonPath('scopes.6.selected', true)->json();
        $this->patchJson($settings, ['revision' => $options['revision'], 'scopes' => []], $headers)->assertConflict();
        $renewed = $this->postJson('/api/mcp/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $renew['refresh_token']])
            ->assertOk()->assertJsonPath('scope', 'catalog:read')->json();

        $authorize = $this->get('/api/mcp/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::CALLBACK,
            'resource' => self::RESOURCE, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
        ]))->assertStatus(303);
        parse_str(parse_url($authorize->headers->get('Location'), PHP_URL_QUERY), $flow);
        $flow = $flow['istek'];
        $name = OAuth::cookie($flow);
        $this->withUnencryptedCookie($name, $authorize->getCookie($name, false)->getValue());
        $this->getJson($path.'/requests/'.$flow, $headers)->assertOk()
            ->assertJsonPath('preferred_scopes', ['catalog:read', 'stores:read'])->assertJsonPath('preferred_store_id', 11);
        $redirect = $this->postJson($path.'/requests/'.$flow, [
            'allow' => true, 'scopes' => ['catalog:read', 'stores:read'], 'days' => 7, 'store_id' => 11,
        ], $headers)->assertOk()->json('redirect_uri');
        parse_str(parse_url($redirect, PHP_URL_QUERY), $callback);
        $reconnected = $this->postJson('/api/mcp/oauth/token', array_replace($body, ['code' => $callback['code']]))
            ->assertOk()->assertJsonPath('scope', 'catalog:read stores:read')->json();
        $this->postJson('/api/mcp', $call, ['Authorization' => 'Bearer '.$renewed['access_token']])->assertUnauthorized();
        $this->postJson('/api/mcp/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $renewed['refresh_token']])->assertBadRequest();
        $this->getJson($path.'/connections', $headers)->assertJsonCount(1, 'connections')->assertJsonPath('connections.0.id', $id);
        $confirmed = $this->getJson($settings, $headers)->assertOk()->assertJsonPath('requires_confirmation', false)
            ->assertJsonPath('scopes.6.active', true)->json();
        $this->assertNotSame($update['revision'], $confirmed['revision']);
        $newAuth = ['Authorization' => 'Bearer '.$reconnected['access_token']];
        $this->postJson('/api/mcp', $call, $newAuth)->assertJsonCount(1, 'result.structuredContent.urunler');
        $reduced = $this->patchJson($settings, ['revision' => $confirmed['revision'], 'scopes' => ['stores:read']], $headers)
            ->assertOk()->assertJsonPath('scopes.0.active', false)->json();
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/list'], $newAuth)
            ->assertJsonMissing(['name' => 'urunleri_listele']);
        $cleared = $this->patchJson($settings, ['revision' => $reduced['revision'], 'scopes' => []], $headers)
            ->assertOk()->assertJsonPath('scopes.6.active', false)->json();
        $this->postJson('/api/mcp', $call, $newAuth)->assertUnauthorized();
        $this->patchJson($settings, ['revision' => $cleared['revision'], 'scopes' => ['catalog:read']], $headers)
            ->assertOk()->assertJsonPath('requires_confirmation', false)->assertJsonPath('scopes.0.active', true);
        $this->postJson('/api/mcp', $call, $newAuth)->assertJsonCount(1, 'result.structuredContent.urunler');
        $this->deleteJson($path.'/connections/'.$id, [], $headers)->assertOk();
        $this->postJson('/api/mcp', $call, $newAuth)->assertUnauthorized();
        $this->postJson('/api/mcp/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $reconnected['refresh_token']])->assertBadRequest();
    }

    public function test_admin_areas_expand_without_expanding_legacy_grants_or_crossing_store_boundaries(): void
    {
        $user = User::createQuietly([
            'first_name' => 'Panel', 'last_name' => 'Yöneticisi', 'activity_scope' => 'system_level',
            'password' => 'local-password', 'status' => true,
        ]);
        foreach ([
            PermissionKey::ADMIN_PRODUCTS_MANAGE, PermissionKey::ADMIN_STORE_LIST,
            PermissionKey::ADMIN_CUSTOMER_MANAGEMENT_LIST, PermissionKey::ADMIN_PAYMENT_SETTINGS,
            PermissionKey::ADMIN_ORDERS_ALL,
        ] as $permission) {
            $user->givePermissionTo(Permission::create(['name' => $permission->value, 'guard_name' => 'api']));
        }

        Schema::table('stores', function (Blueprint $table): void {
            $table->string('slug')->nullable();
            $table->string('status')->nullable();
            $table->string('subscription_type')->nullable();
            $table->string('fulfillment_model')->nullable();
            $table->boolean('enable_saling')->default(true);
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('payment_gateways', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->boolean('is_test_mode');
            $table->boolean('status');
            $table->text('auth_credentials');
        });
        DB::table('stores')->insert([['id' => 11, 'name' => 'Mağaza 11'], ['id' => 12, 'name' => 'Mağaza 12']]);
        DB::table('payment_gateways')->insert([
            'name' => 'Örnek ödeme sağlayıcısı', 'slug' => 'test', 'is_test_mode' => true, 'status' => true,
            'auth_credentials' => 'test-degerini-ifsa-etme',
        ]);

        $scopes = Access::scopes($user);
        $this->assertSame(['catalog:read', 'orders:read', 'sales:read', 'logistics:read', 'stores:read', 'customers:read', 'system:read'], $scopes);
        $connection = [
            'user_id' => $user->id, 'user_stamp' => Access::userStamp($user), 'store_id' => null,
            'revoked_at' => null, 'expires_at' => now()->addDay()->timestamp,
        ];
        $tools = app(CatalogTools::class);
        $old = Access::effective($connection + ['scopes' => ['catalog:read', 'orders:read']]);
        $this->assertSame([], $old['areas']);
        $this->assertNull($tools->call('yonetim_system', ['alan' => 'odeme_gecidi_durumlari'], $old + $connection));

        $all = Access::effective($connection + ['scopes' => $scopes]);
        $system = collect($tools->list($all['scopes'], $all['areas']))->firstWhere('name', 'yonetim_system');
        $this->assertSame(['odeme_gecidi_durumlari'], $system['inputSchema']['properties']['alan']['enum']);
        $payment = $tools->call('yonetim_system', ['alan' => 'odeme_gecidi_durumlari'], $all + $connection);
        $this->assertStringNotContainsString('test-degerini-ifsa-etme', json_encode($payment, JSON_THROW_ON_ERROR));
        $this->assertSame(['id', 'name', 'slug', 'is_test_mode', 'status'], array_keys((array) $payment['structuredContent']['kayitlar']->first()));

        $stores = $tools->call('yonetim_stores', ['alan' => 'magazalar', 'limit' => 1], $all + $connection)['structuredContent'];
        $this->assertSame(12, $stores['sonraki_imlec']);
        $next = $tools->call('yonetim_stores', ['alan' => 'magazalar', 'onceki_id' => $stores['sonraki_imlec']], $all + $connection);
        $this->assertSame(11, $next['structuredContent']['kayitlar']->sole()->id);

        $restricted = array_replace($connection, ['store_id' => 11, 'scopes' => $scopes]);
        $bounded = Access::effective($restricted) + $restricted;
        $this->assertNotContains('system:read', $bounded['scopes']);
        $this->assertNull($tools->call('yonetim_customers', ['alan' => 'musteri_kayit_durumu'], $bounded));
        $this->assertTrue($tools->call('yonetim_stores', ['alan' => 'magazalar', 'magaza_id' => 12], $bounded)['isError']);
        $this->assertSame(11, $tools->call('yonetim_stores', ['alan' => 'magazalar'], $bounded)['structuredContent']['kayitlar']->sole()->id);

        $client = $this->postJson('/api/mcp/oauth/register', ['redirect_uris' => [self::CALLBACK]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 43);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $authorize = $this->get('/api/mcp/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::CALLBACK, 'state' => 'admin-consent',
            'resource' => self::RESOURCE, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
        ]))->assertStatus(303);
        parse_str(parse_url($authorize->headers->get('Location'), PHP_URL_QUERY), $flow);
        $flow = $flow['istek'];
        $cookie = $authorize->getCookie(OAuth::cookie($flow), false);
        $this->withCredentials()->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $panelToken = $user->createToken('test-panel')->plainTextToken;
        $redirect = $this->postJson('/api/v1/admin/assistant-mcp/requests/'.$flow, [
            'allow' => true, 'scopes' => $scopes, 'days' => 7,
        ], ['Authorization' => 'Bearer '.$panelToken, 'Origin' => self::PANEL])->assertOk()->json('redirect_uri');
        parse_str(parse_url($redirect, PHP_URL_QUERY), $callback);
        $tokens = $this->postJson('/api/mcp/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => self::CALLBACK,
            'code' => $callback['code'], 'code_verifier' => $verifier, 'resource' => self::RESOURCE,
        ])->assertOk()->assertJsonPath('scope', implode(' ', $scopes))->json();
        $rpc = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'yonetim_system', 'arguments' => ['alan' => 'odeme_gecidi_durumlari']]];
        $auth = ['Authorization' => 'Bearer '.$tokens['access_token']];
        $this->postJson('/api/mcp', $rpc, $auth)->assertJsonPath('result.structuredContent.kayitlar.0.name', 'Örnek ödeme sağlayıcısı');

        $user->revokePermissionTo(PermissionKey::ADMIN_PAYMENT_SETTINGS->value);
        $removed = Access::effective($connection + ['scopes' => $scopes]);
        $this->assertNotContains('odeme_gecidi_durumlari', $removed['areas']);
        $this->postJson('/api/mcp', $rpc, $auth)->assertJsonPath('error.code', -32602);
    }
}
