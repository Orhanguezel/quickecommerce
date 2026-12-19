<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AssistantMcp\OAuth;
use App\Services\GrowthJournal\Access;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class GrowthJournalTest extends TestCase
{
    private const API = '/api/v1/admin/buyume';

    private User $admin;

    private string $mcpStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mcpStorage = sys_get_temp_dir().'/sporto-growth-'.Str::uuid();
        config([
            'app.installed' => true, 'app.key' => 'base64:'.base64_encode(str_repeat('B', 32)),
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array',
            'assistant_mcp.enabled' => true, 'assistant_mcp.issuer' => 'https://sportoonline.com',
            'assistant_mcp.panel' => 'https://panel.sportoonline.com', 'assistant_mcp.storage' => $this->mcpStorage,
            'assistant_mcp.writes_enabled' => false, 'assistant_mcp.growth_note_author_id' => 0,
            'assistant_mcp.independent_write_tools' => [],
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
        (require database_path('migrations/2024_08_19_063216_create_permission_tables.php'))->up();
        (require database_path('migrations/2024_08_20_031637_create_personal_access_tokens_table.php'))->up();
        $adminRole = Role::create(['name' => 'Super Admin', 'guard_name' => 'api']);
        (require database_path('migrations/2026_12_07_180000_create_growth_journal.php'))->up();
        $this->admin = $this->createUser();
        $this->admin->assignRole($adminRole);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->mcpStorage);

        parent::tearDown();
    }

    public function test_task_and_story_transitions_preserve_discussed_history_and_enforce_panel_roles(): void
    {
        $this->getJson(self::API.'/gorevler')->assertUnauthorized();
        $headers = ['Authorization' => 'Bearer '.$this->admin->createToken('test-panel')->plainTextToken];
        $this->getJson(self::API.'/yetkiler', $headers)->assertOk()->assertJsonPath('delete', true);
        $task = $this->postJson(self::API.'/gorevler', [
            'title' => 'Ürün filtresini düzenle', 'owner' => 'yazilimci', 'detail' => 'Mobil filtreyi doğrula.',
        ], $headers)->assertCreated()->json('id');
        $this->getJson(self::API.'/gorevler?owner=yazilimci', $headers)->assertJsonPath('items.0.id', $task);
        $this->patchJson(self::API.'/gorevler/'.$task, [
            'title' => 'Mobil ürün filtresini düzenle', 'owner' => 'yazilimci', 'dueDate' => now()->toDateString(),
        ], $headers)->assertOk();
        $status = self::API.'/gorevler/'.$task.'/durum';
        $story = $this->postJson($status, ['status' => 'yapildi', 'note' => 'Mobil tarayıcıda geçti.'], $headers)
            ->assertOk()->json('storyId');
        $this->postJson($status, ['status' => 'yapildi'], $headers)->assertJsonPath('storyId', $story);
        $this->getJson(self::API.'/gorevler?kapali=1', $headers)->assertJsonPath('items.0.status', 'yapildi');
        $this->getJson(self::API.'/hikayeler', $headers)
            ->assertJsonPath('items.0.taskId', $task)->assertJsonPath('items.0.body', 'Mobil tarayıcıda geçti.');

        $comments = self::API.'/hikayeler/'.$story.'/yorumlar';
        $this->postJson($comments, ['body' => 'Görüldü.'], $headers)->assertCreated();
        $this->postJson($status, ['status' => 'acik'], $headers)->assertOk()->assertJsonPath('storyId', null);
        $this->getJson($comments, $headers)->assertJsonPath('items.0.body', 'Görüldü.');
        $this->getJson(self::API.'/hikayeler', $headers)->assertJsonPath('items.0.taskId', null);
        $this->postJson(self::API.'/hikayeler', [
            'title' => 'Gelecek tarih', 'kind' => 'gozlem', 'entryDate' => now()->addDay()->toDateString(),
        ], $headers)->assertUnprocessable();
        $standalone = $this->postJson(self::API.'/hikayeler', [
            'title' => 'Kategori ölçümü', 'kind' => 'olcum', 'entryDate' => now()->toDateString(),
        ], $headers)->assertCreated()->json('id');
        $this->deleteJson(self::API.'/hikayeler/'.$standalone, headers: $headers)->assertOk();

        $viewer = $this->createUser();
        $role = Role::create(['name' => 'Growth Viewer', 'guard_name' => 'api']);
        $viewer->assignRole($role);
        $permission = DB::table('permissions')->where('name', Access::PERMISSION)->value('id');
        DB::table('role_has_permissions')->insert(['role_id' => $role->id, 'permission_id' => $permission, 'view' => true]);
        $viewerHeaders = ['Authorization' => 'Bearer '.$viewer->createToken('test-panel')->plainTextToken];
        $this->app['auth']->forgetGuards();
        $this->getJson(self::API.'/yetkiler', $viewerHeaders)->assertOk()->assertJsonPath('insert', false);
        $this->postJson(self::API.'/gorevler', ['title' => 'Yetkisiz', 'owner' => 'ekip'], $viewerHeaders)->assertForbidden();
        $viewer->updateQuietly(['activity_scope' => 'store_level']);
        $this->app['auth']->forgetGuards();
        $this->getJson(self::API.'/gorevler', $viewerHeaders)->assertForbidden();
    }

    public function test_only_the_configured_admin_can_authorize_the_independent_idempotent_mcp_note(): void
    {
        $discovery = $this->getJson('/.well-known/oauth-protected-resource')->assertOk();
        $this->assertNotContains('growth:write', $discovery->json('scopes_supported'));
        config(['assistant_mcp.growth_note_author_id' => $this->admin->id, 'assistant_mcp.independent_write_tools' => ['buyume_yazilimci_notu']]);
        $this->assertNotContains('growth:write', \App\Services\AssistantMcp\Access::scopes($this->admin, 3));
        $anotherAdmin = $this->createUser();
        $anotherAdmin->assignRole('Super Admin');
        $this->assertNotContains('growth:write', \App\Services\AssistantMcp\Access::scopes($anotherAdmin));
        $this->assertContains('growth:write', \App\Services\AssistantMcp\Access::scopes($this->admin));

        $callbackUrl = 'https://chatgpt.com/connector_platform_oauth_redirect';
        $client = $this->postJson('/api/mcp/oauth/register', ['redirect_uris' => [$callbackUrl]])->assertCreated()->json('client_id');
        $verifier = str_repeat('g', 43);
        $authorize = $this->get('/api/mcp/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => $client, 'redirect_uri' => $callbackUrl,
            'scope' => 'growth:read growth:write', 'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ]))->assertStatus(303);
        parse_str(parse_url($authorize->headers->get('Location'), PHP_URL_QUERY), $flow);
        $cookie = $authorize->getCookie(OAuth::cookie($flow['istek']), false);
        $this->withCredentials()->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $headers = [
            'Authorization' => 'Bearer '.$this->admin->createToken('test-panel')->plainTextToken,
            'Origin' => 'https://panel.sportoonline.com',
        ];
        $redirect = $this->postJson('/api/v1/admin/assistant-mcp/requests/'.$flow['istek'], [
            'allow' => true, 'scopes' => ['growth:read', 'growth:write'], 'days' => 7,
        ], $headers)->assertOk()->json('redirect_uri');
        parse_str(parse_url($redirect, PHP_URL_QUERY), $callback);
        $token = $this->postJson('/api/mcp/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => $callbackUrl,
            'code' => $callback['code'], 'code_verifier' => $verifier,
        ])->assertOk()->assertJsonPath('scope', 'growth:read growth:write')->json('access_token');

        $mcpAuth = ['Authorization' => 'Bearer '.$token];
        $list = $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $mcpAuth)->assertOk();
        $this->assertSame(['yonetim_growth', 'yaz_buyume_yazilimci_notu'], array_column($list->json('result.tools'), 'name'));
        $call = ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => [
            'name' => 'yaz_buyume_yazilimci_notu', 'arguments' => ['baslik' => 'Kategori filtresi', 'not' => 'Mobil görünümü doğrula.'],
        ]];
        $result = $this->postJson('/api/mcp', $call, $mcpAuth)->assertOk()
            ->assertJsonPath('result.structuredContent.olusturuldu', true)->json('result.structuredContent');
        $this->postJson('/api/mcp', $call, $mcpAuth)->assertJsonPath('result.structuredContent.olusturuldu', false)
            ->assertJsonPath('result.structuredContent.gorev_id', $result['gorev_id']);
        $this->assertDatabaseCount('growth_tasks', 1);
        $this->assertDatabaseHas('growth_tasks', ['id' => $result['gorev_id'], 'owner' => 'yazilimci', 'created_by' => $this->admin->id]);
        $this->assertDatabaseHas('growth_stories', ['id' => $result['hikaye_id'], 'task_id' => $result['gorev_id'], 'kind' => 'yazilimci_notu']);
        $this->getJson(self::API.'/hikayeler', $headers)->assertJsonPath('items.0.id', $result['hikaye_id']);
        $this->getJson(self::API.'/gorevler', $headers)->assertJsonPath('items.0.id', $result['gorev_id']);
        config(['assistant_mcp.independent_write_tools' => []]);
        $this->postJson('/api/mcp', $call, $mcpAuth)->assertJsonPath('error.code', -32602);
    }

    private function createUser(): User
    {
        return User::createQuietly([
            'first_name' => 'Test', 'last_name' => 'Yöneticisi', 'activity_scope' => 'system_level',
            'password' => 'isolated-local-test', 'status' => true,
        ]);
    }
}
