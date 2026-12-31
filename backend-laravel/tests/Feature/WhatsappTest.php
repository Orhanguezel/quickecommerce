<?php

namespace Tests\Feature;

use App\Http\Resources\Com\SiteGeneralInfoResource;
use App\Models\WhatsappConnection;
use App\Models\WhatsappMessage;
use App\Models\WhatsappWebhookEvent;
use App\Services\Whatsapp\WhatsappConnectionService;
use App\Services\Whatsapp\WhatsappConsentService;
use App\Services\Whatsapp\WhatsappMessageRecorder;
use App\Services\Whatsapp\WhatsappSender;
use App\Services\Whatsapp\WhatsappWebhookProcessor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsappTest extends TestCase
{
    private const PAYMENT_TEMPLATE = 'sportoonline_payment_confirmed_v2';

    private ?string $aiTestStorage = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)), 'whatsapp.enabled' => true]);
        DB::purge('sqlite');
        (require database_path('migrations/2026_11_08_170000_create_whatsapp_tables.php'))->up();
        Queue::fake();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        if ($this->aiTestStorage !== null) {
            \Illuminate\Support\Facades\File::deleteDirectory($this->aiTestStorage);
        }

        parent::tearDown();
    }

    private function connection(): WhatsappConnection
    {
        return WhatsappConnection::create(['environment' => app()->environment(), 'business_account_id' => '123', 'phone_number_id' => '456', 'graph_version' => 'v23.0', 'credentials' => ['access_token' => 'test-token', 'app_secret' => 'test-secret', 'verify_token' => 'test-verify'], 'enabled' => true, 'subscribed' => true, 'pilot_mode' => true, 'pilot_numbers' => ['+905321234567'], 'enabled_events' => ['payment_confirmed'], 'health' => ['connected' => true, 'messaging_status' => 'AVAILABLE'], 'checked_at' => now()]);
    }

    private function message(WhatsappConnection $c): WhatsappMessage
    {
        return WhatsappMessage::create(['id' => (string) Str::uuid(), 'connection_id' => $c->id, 'connection_version' => $c->version, 'event_key' => (string) Str::uuid(), 'event_type' => 'reply', 'recipient' => '+905321234567', 'payload' => ['body' => 'Test'], 'status' => 'pending', 'expires_at' => now()->addHour(), 'next_attempt_at' => now()]);
    }

    private function incoming(WhatsappConnection $c): WhatsappMessage
    {
        $m = $this->message($c);
        $m->update(['direction' => 'inbound', 'status' => 'received', 'provider_at' => now(), 'event_type' => 'inbound']);

        return $m;
    }

    public function test_inbox_groups_threads_and_marks_only_the_selected_thread_seen(): void
    {
        \Illuminate\Support\Facades\Schema::create('customers', function ($table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
        });
        DB::table('customers')->insert(['id' => 1, 'first_name' => 'Ayşe', 'last_name' => 'Demir']);
        $c = $this->connection();
        $incoming = $this->incoming($c);
        $incoming->update(['customer_id' => 1, 'created_at' => now()->subMinutes(10)]);
        $latest = $this->message($c);
        $this->message($c)->update(['recipient' => '', 'status' => 'suppressed']);
        $other = $this->incoming($c);
        $other->update(['recipient' => '+4915123456789']);
        $controller = app(\App\Http\Controllers\Api\V1\Whatsapp\InboxController::class);
        $request = fn (array $data = [], string $method = 'GET') => \Illuminate\Http\Request::create('/', $method, $data);

        $result = $controller->index($request())->getData(true);
        $this->assertSame(['all' => 2, 'unread' => 2, 'inbound' => 2, 'outbound' => 1], $result['counts']);
        $matching = $controller->index($request(['search' => 'Ayşe Demir', 'view' => 'inbound']))->getData(true)['data'];
        $this->assertCount(1, $matching);
        $this->assertSame($latest->id, $matching[0]['id']);
        $this->assertSame('Ayşe Demir', $matching[0]['name']);
        $this->assertSame($matching, $controller->index($request(['search' => '+90 (532)']))->getData(true)['data']);
        $this->assertCount(0, $controller->index($request(['search' => '%']))->getData(true)['data']);

        $controller->markSeen($request(['ids' => [$incoming->id, $other->id]], 'POST'), $latest->id);
        $this->assertNotNull($incoming->fresh()->read_at);
        $this->assertNull($other->fresh()->read_at);
        $unread = $controller->index($request(['view' => 'unread']))->getData(true);
        $this->assertSame([$other->id], array_column($unread['data'], 'id'));
        Http::assertNothingSent();
    }

    public function test_approved_support_followup_is_queued_once_per_closed_window(): void
    {
        $c = $this->connection();
        $c->update(['enabled' => false]);
        $incoming = $this->incoming($c);
        $incoming->update(['provider_at' => now()->subHours(25)]);
        $name = config('whatsapp.support_followup_template');
        $body = 'Destek talebiniz için size ulaşıyoruz.';
        $components = json_encode([['type' => 'BODY', 'text' => $body]]);
        DB::table('whatsapp_templates')->insert([
            'connection_id' => $c->id, 'name' => $name, 'language' => 'tr', 'category' => 'UTILITY',
            'status' => 'APPROVED', 'components' => $components, 'content_hash' => hash('sha256', $components), 'checked_at' => now(),
        ]);

        $request = \Illuminate\Http\Request::create('/', 'POST', ['confirmed' => true]);
        $request->setUserResolver(fn () => (new \App\Models\User)->forceFill(['id' => 1]));
        $controller = app(\App\Http\Controllers\Api\V1\Whatsapp\InboxController::class);
        $followup = app(\App\Services\Whatsapp\WhatsappFollowup::class);
        $sender = app(WhatsappSender::class);
        $recorder = app(WhatsappMessageRecorder::class);
        $this->assertFalse($controller->sendFollowup($incoming->id, $request, $followup, $sender, $recorder)->getData()->existing);
        $this->assertTrue($controller->sendFollowup($incoming->id, $request, $followup, $sender, $recorder)->getData()->existing);
        Queue::assertPushed(\App\Jobs\SendWhatsappMessageJob::class, 1);
        $queued = WhatsappMessage::where('event_type', $followup::EVENT)->sole();
        $this->assertSame($body, $queued->payload['body']);
        $this->assertNull($sender->gate($queued, $c));
        $c->update(['pilot_numbers' => []]);
        $this->assertSame('outside_pilot', $sender->gate($queued, $c));
        $c->update(['pilot_numbers' => [$incoming->recipient]]);
        $fresh = $this->incoming($c);
        $this->assertSame('followup_window_changed', $sender->gate($queued, $c));
        $fresh->delete();
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.followup']]])]);
        $sender->send($queued->id);
        Http::assertSent(fn ($call) => $call['template'] === ['name' => $name, 'language' => ['code' => 'tr']]);
        $this->assertSame('accepted', $queued->fresh()->status);
    }

    public function test_ai_support_template_sends_once_and_only_to_configured_admin_without_a_customer_window(): void
    {
        $connection = $this->connection();
        $phone = '+905550907070';
        config(['whatsapp.ai_support_admin_phone' => $phone]);
        $alert = app(\App\Services\Whatsapp\WhatsappAiSupportAlert::class);
        $sender = app(WhatsappSender::class);
        $name = config('whatsapp.ai_support_admin_template');

        $this->assertFalse($alert->status()['ready']);
        $this->assertNull($alert->record(38));
        Queue::assertNothingPushed();

        $components = json_encode([['type' => 'BODY', 'text' => 'Yeni canlı destek talebi. Konuşma {{1}} için paneli açın.']]);
        DB::table('whatsapp_templates')->insert([
            'connection_id' => $connection->id, 'name' => $name, 'language' => 'tr', 'category' => 'UTILITY',
            'status' => 'APPROVED', 'components' => $components, 'content_hash' => hash('sha256', $components), 'checked_at' => now(),
        ]);

        $this->assertTrue($alert->status()['ready']);
        $message = $alert->record(38);
        $this->assertSame($message->id, $alert->record(38)->id);
        Queue::assertPushed(\App\Jobs\SendWhatsappMessageJob::class, 1);
        $this->assertNull($sender->gate($message, $connection));
        $this->assertSame('invalid_admin_alert', $sender->gate($message->replicate()->forceFill(['recipient' => '+905321234567']), $connection));

        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.admin-handoff']]])]);
        $sender->send($message->id);
        Http::assertSent(fn ($call) => $call['to'] === ltrim($phone, '+')
            && $call['type'] === 'template' && $call['template']['name'] === $name
            && $call['template']['components'][0]['parameters'] === [['type' => 'text', 'text' => '38']]);
        $this->assertSame('accepted', $message->fresh()->status);
    }

    public function test_ai_conversations_show_latest_message_and_filter_across_the_archive(): void
    {
        $schema = \Illuminate\Support\Facades\Schema::getFacadeRoot();
        $schema->create('customers', function ($table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email');
            $table->softDeletes();
        });
        $migrations = base_path('Modules/Chat/database/migrations/');
        (require $migrations.'2026_02_13_100002_create_ai_chat_conversations_table.php')->up();
        (require $migrations.'2026_02_13_100003_create_ai_chat_messages_table.php')->up();
        (require $migrations.'2026_06_02_120000_add_support_notified_at_to_ai_chat_conversations.php')->up();

        $guest = \Modules\Chat\app\Models\AiChatConversation::create(['session_id' => 'guest', 'status' => 'active', 'support_notified_at' => now()]);
        $member = DB::table('customers')->insertGetId(['first_name' => 'Test', 'last_name' => 'Müşteri', 'email' => 'example@example.com']);
        $user = \Modules\Chat\app\Models\AiChatConversation::create(['session_id' => 'member', 'status' => 'active', 'customer_id' => $member]);
        $user->messages()->create(['role' => 'user', 'content' => 'Teslimat']);
        $guest->messages()->create(['role' => 'user', 'content' => 'Kargo sorusu']);
        $latest = $guest->messages()->create(['role' => 'assistant', 'content' => 'Destek ekibine ulaşabilirsiniz.']);

        $controller = app(\Modules\Chat\app\Http\Controllers\Api\AdminAiChatSettingsController::class);
        $get = fn (array $filters) => $controller->conversations(\Illuminate\Http\Request::create('/', 'GET', $filters))->getData(true)['data'];
        $this->assertSame(2, $get(['per_page' => 1])['total']);
        $this->assertSame(1, $get(['filter' => 'support'])['total']);
        $this->assertSame($user->id, $get(['filter' => 'account'])['data'][0]['id']);
        $this->assertSame($guest->id, $get(['search' => 'Kargo sorusu'])['data'][0]['id']);
        $this->assertSame($latest->id, $get(['search' => '#'.$guest->id])['data'][0]['latest_message']['id']);
        $this->assertSame(2, $get(['filter' => 'guest'])['data'][0]['messages_count']);
    }

    public function test_secrets_and_bodies_are_encrypted_and_hidden(): void
    {
        $c = $this->connection();
        $m = $this->message($c);
        $this->assertStringNotContainsString('test-token', DB::table('whatsapp_connections')->value('credentials'));
        $this->assertArrayNotHasKey('credentials', $c->toArray());
        $this->assertStringNotContainsString('Test', DB::table('whatsapp_messages')->value('payload'));
        $this->assertSame('Test', $m->fresh()->payload['body']);
    }

    public function test_duplicate_business_event_is_recorded_once(): void
    {
        $this->connection();
        $recorder = app(WhatsappMessageRecorder::class);
        $a = $recorder->record('payment_confirmed', 'master:1', 1, null, ['A', '1', '10 TRY']);
        $b = $recorder->record('payment_confirmed', 'master:1', 1, null, ['A', '1', '10 TRY']);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, WhatsappMessage::count());
        $this->assertSame('consent_missing', $a->reason);
        Queue::assertNothingPushed();
    }

    public function test_optout_suppresses_queued_messages(): void
    {
        $c = $this->connection();
        $m = $this->message($c);
        $service = app(WhatsappConsentService::class);
        $service->save(1, 'account:1', '+905321234567', true, 'test');
        $service->optOut('+905321234567');
        $this->assertNull($service->resolve(1, null));
        $this->assertSame('suppressed', $m->fresh()->status);
    }

    public function test_timeout_becomes_unknown_and_is_not_retried(): void
    {
        $c = $this->connection();
        $this->incoming($c);
        $m = $this->message($c);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));
        app(WhatsappSender::class)->send($m->id);
        $this->assertSame('unknown', $m->fresh()->status);
        app(WhatsappSender::class)->send($m->id);
        $this->assertSame(1, $m->fresh()->attempts);
    }

    public function test_success_sends_once(): void
    {
        $c = $this->connection();
        $this->incoming($c);
        $m = $this->message($c);
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.test']]])]);
        app(WhatsappSender::class)->send($m->id);
        app(WhatsappSender::class)->send($m->id);
        $this->assertSame('accepted', $m->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_early_and_out_of_order_statuses_reconcile_monotonically(): void
    {
        $c = $this->connection();
        $m = $this->message($c);
        $event = WhatsappWebhookEvent::create(['connection_id' => $c->id, 'event_hash' => hash('sha256', 'read'), 'payload' => ['entry' => [['id' => '123', 'changes' => [['value' => ['metadata' => ['phone_number_id' => '456'], 'statuses' => [['id' => 'wamid.test', 'status' => 'read', 'timestamp' => time()]]]]]]]]]);
        $processor = app(WhatsappWebhookProcessor::class);
        $processor->process($event->id);
        $this->assertSame('unmatched', $event->fresh()->status);
        $m->update(['provider_message_id' => 'wamid.test', 'status' => 'accepted']);
        $processor->reconcile($c->id, 'wamid.test');
        $this->assertSame('read', $m->fresh()->status);
        $payload = $event->payload;
        $payload['entry'][0]['changes'][0]['value']['statuses'][0]['status'] = 'sent';
        $event->update(['payload' => $payload, 'status' => 'pending']);
        $processor->process($event->id);
        $this->assertSame('read', $m->fresh()->status);
    }

    public function test_storefront_link_does_not_enable_whatsapp_sending_or_expose_private_settings(): void
    {
        config(['whatsapp.enabled' => false, 'whatsapp.storefront_enabled' => null]);
        $c = $this->connection();
        $c->update(['health' => [...$c->health, 'display_phone_number' => '+1 202 555 0123']]);
        $settings = fn () => (new SiteGeneralInfoResource([]))->resolve(request());
        $this->assertNull($settings()['whatsapp_business_phone']);
        $this->assertArrayNotHasKey('com_google_recaptcha_v3_secret_key', $settings());

        config(['whatsapp.storefront_enabled' => true]);
        $this->assertSame('+12025550123', $settings()['whatsapp_business_phone']);
        $this->assertSame('channel_disabled', app(WhatsappSender::class)->gate($this->message($c), $c));
        config(['whatsapp.enabled' => true, 'whatsapp.storefront_enabled' => false]);
        $this->assertNull($settings()['whatsapp_business_phone']);
        config(['whatsapp.storefront_enabled' => null]);
        $this->assertSame('+12025550123', $settings()['whatsapp_business_phone']);
        Http::assertNothingSent();
    }

    public function test_storefront_only_shows_a_fresh_available_line_for_the_current_installation(): void
    {
        config(['whatsapp.storefront_enabled' => true]);
        $phone = fn () => (new SiteGeneralInfoResource([]))->resolve(request())['whatsapp_business_phone'];
        $this->assertNull($phone());
        $c = $this->connection();
        $health = [...$c->health, 'display_phone_number' => '+1 202 555 0199'];
        $c->update(['health' => $health]);
        $this->assertSame('+12025550199', $phone());
        foreach ([
            ['enabled' => false],
            ['subscribed' => false],
            ['checked_at' => now()->subMinutes(config('whatsapp.health_ttl_minutes') + 1)],
            ['health' => [...$health, 'connected' => false]],
            ['health' => [...$health, 'messaging_status' => 'BLOCKED']],
            ['health' => [...$health, 'display_phone_number' => 'invalid']],
            ['environment' => 'other-installation'],
        ] as $change) {
            $c->update($change);
            $this->assertNull($phone());
            $c->update(['enabled' => true, 'subscribed' => true, 'checked_at' => now(), 'health' => $health,
                'environment' => app()->environment()]);
        }
        Http::assertNothingSent();
    }

    public function test_pilot_and_kill_switch_prevent_network_requests(): void
    {
        $c = $this->connection();
        $this->incoming($c);
        $m = $this->message($c);
        $c->update(['pilot_numbers' => []]);
        app(WhatsappSender::class)->send($m->id);
        $this->assertSame('outside_pilot', $m->fresh()->reason);
        Http::assertNothingSent();
        $m2 = $this->message($c);
        config(['whatsapp.enabled' => false]);
        app(WhatsappSender::class)->send($m2->id);
        $this->assertSame('channel_disabled', $m2->fresh()->reason);
    }

    public function test_admin_reply_uses_open_conversation_with_order_notifications_disabled(): void
    {
        $c = $this->connection();
        $c->update(['enabled' => false, 'pilot_numbers' => []]);
        $incoming = $this->incoming($c);
        $request = \Illuminate\Http\Request::create('/', 'POST', ['body' => 'Test yanıtı', 'request_id' => (string) Str::uuid()]);
        $user = (new \App\Models\User)->forceFill(['id' => 1]);
        $request->setUserResolver(fn () => $user);
        $controller = app(\App\Http\Controllers\Api\V1\Whatsapp\AdminController::class);
        $response = $controller->reply($request, $incoming->id, app(WhatsappMessageRecorder::class));
        $this->assertSame(202, $response->status());
        $reply = WhatsappMessage::findOrFail($response->getData()->data->id);
        $sender = app(WhatsappSender::class);
        $this->assertNull($sender->gate($reply, $c));
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.admin-reply']]])]);
        $sender->send($reply->id);
        $this->assertSame('accepted', $reply->fresh()->status);
        Http::assertSentCount(1);

        $automaticReply = $this->message($c);
        $automaticReply->update(['event_type' => 'auto_reply']);
        $this->assertSame('channel_disabled', $sender->gate($automaticReply, $c));

        $this->travel(25)->hours();
        $c->update(['checked_at' => now()]);
        $reply->update(['expires_at' => now()->addHour()]);
        $this->assertSame('conversation_window_closed', $sender->gate($reply, $c));

        config(['whatsapp.enabled' => false]);
        $this->assertSame('channel_disabled', $sender->gate($reply, $c));
    }

    public function test_template_draft_has_fixed_parameters_and_rejects_stale_edits(): void
    {
        $connection = $this->connection();
        $originalStorage = $this->app->storagePath();
        $storage = sys_get_temp_dir().'/wa-draft-'.Str::uuid();
        $this->app->useStoragePath($storage);

        try {
            $drafts = app(\App\Services\Whatsapp\WhatsappTemplateDrafts::class);
            $initial = $drafts->all($connection)[0];
            $this->assertSame('payment_confirmed', $initial['event']);
            $support = collect($drafts->all($connection))->firstWhere('event', 'support_followup');
            $this->assertSame(config('whatsapp.support_followup_template'), $support['name']);
            $this->assertSame([], $support['variables']);
            $supportBody = 'Sportoonline destek talebiniz hakkında size ulaşıyoruz.';
            $this->assertSame($supportBody, $drafts->save($connection, 'support_followup', $supportBody, $support['revision'])['body']);
            $saved = $drafts->save($connection, $initial['event'], 'Merhaba {{1}}, sipariş {{2}} için {{3}} alındı.', $initial['revision']);
            $this->assertNotSame($initial['revision'], $saved['revision']);
            $this->assertSame($saved, $drafts->all($connection)[0]);
            $otherAccount = clone $connection;
            $otherAccount->business_account_id = '321';
            $this->assertSame($initial, $drafts->all($otherAccount)[0]);

            try {
                $drafts->save($connection, $initial['event'], '{{3}} alındı. Sipariş {{2}}, müşteri {{1}}.', $saved['revision']);
                $this->fail('Out-of-order placeholders were accepted');
            } catch (\Illuminate\Validation\ValidationException $error) {
                $this->assertArrayHasKey('body', $error->errors());
            }

            try {
                $drafts->save($connection, $initial['event'], $initial['body'], $initial['revision']);
                $this->fail('An outdated draft revision was accepted');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
                $this->assertSame(409, $error->getStatusCode());
            }
            $this->assertSame($saved, $drafts->all($connection)[0]);
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($storage);
            $this->app->useStoragePath($originalStorage);
        }
    }

    public function test_notification_settings_preserve_pilot_list_when_not_edited(): void
    {
        $connection = $this->connection();
        $controller = app(\App\Http\Controllers\Api\V1\Whatsapp\AdminController::class);
        $request = \Illuminate\Http\Request::create('/', 'POST', ['enabled' => false, 'pilot_mode' => true, 'enabled_events' => []]);
        $controller->settings($request, app(WhatsappConnectionService::class));

        $this->assertSame(['+905321234567'], $connection->fresh()->pilot_numbers);
        $this->assertSame([], $connection->fresh()->enabled_events);
    }

    public function test_rolled_back_event_does_not_dispatch(): void
    {
        $this->connection();
        DB::beginTransaction();
        app(WhatsappMessageRecorder::class)->record('payment_confirmed', 'master:1', 1, null, ['A', '1', '10 TRY']);
        DB::rollBack();
        $this->assertSame(0, WhatsappMessage::count());
        Queue::assertNothingPushed();
    }

    public function test_webhook_signature_and_account_isolation(): void
    {
        $this->connection();
        $controller = app(\App\Http\Controllers\Api\V1\Whatsapp\WebhookController::class);
        $payload = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => 'OTHER', 'changes' => [['value' => ['metadata' => ['phone_number_id' => '456']]]]]]]);
        $request = \Illuminate\Http\Request::create('/api/v1/webhooks/whatsapp', 'POST', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'test-secret')], $payload);
        $this->assertSame(200, $controller->receive($request)->getStatusCode());
        $controller->receive($request);
        $this->assertSame(1, WhatsappWebhookEvent::count());
        $this->assertSame('quarantined', WhatsappWebhookEvent::first()->status);
        $request->headers->set('X-Hub-Signature-256', 'sha256=invalid');
        try {
            $controller->receive($request);
            $this->fail('Invalid signature accepted');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    private function enableAiReplies(): void
    {
        $this->aiTestStorage = sys_get_temp_dir().'/sportoonline-whatsapp-ai-'.Str::uuid();
        \Illuminate\Support\Facades\File::ensureDirectoryExists($this->aiTestStorage);
        touch($this->aiTestStorage.'/installed');
        $this->app->useStoragePath($this->aiTestStorage);
        (require database_path('migrations/2024_08_19_101423_create_settings_table.php'))->up();
        (require database_path('migrations/2024_09_01_040725_create_common_table.php'))->up();
        config([
            'whatsapp.ai_replies_since' => now()->subMinutes(2)->toIso8601String(),
            'whatsapp.ai_support_admin_phone' => '+905321234567',
        ]);
        com_option_update('com_ai_chat_enabled', 'on');
        com_option_update('com_ai_chat_active_provider', 'openai');
        com_option_update('com_ai_chat_model', 'gpt-6-luna');
        com_option_update('com_ai_chat_system_prompt', 'Her zaman nazik ol.');
        app(\App\Services\OpenAI\OpenAiCredentials::class)->save('sk-fake-local-test-key');
    }

    private function inboundAiText(string $providerId, string $text, string $number = '905551234567', ?int $timestamp = null): void
    {
        $json = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '123', 'changes' => [['value' => [
            'metadata' => ['phone_number_id' => '456'],
            'messages' => [['id' => $providerId, 'from' => $number, 'type' => 'text',
                'timestamp' => $timestamp ?? now()->timestamp, 'text' => ['body' => $text]]],
        ]]]]]], JSON_THROW_ON_ERROR);
        $request = \Illuminate\Http\Request::create('/api/v1/webhooks/whatsapp', 'POST', [], [], [],
            ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $json, 'test-secret')], $json);
        $this->assertSame(200, app(\App\Http\Controllers\Api\V1\Whatsapp\WebhookController::class)->receive($request)->getStatusCode());
    }

    public function test_whatsapp_ai_uses_shared_knowledge_and_same_thread_context_then_sends_once(): void
    {
        $this->connection();
        $this->enableAiReplies();
        (require base_path('Modules/Chat/database/migrations/2026_02_13_100001_create_ai_chat_knowledge_table.php'))->up();
        \Illuminate\Support\Facades\Schema::create('payment_gateways', function ($table) {
            $table->id();
            $table->string('name');
            $table->boolean('status');
            $table->boolean('is_test_mode');
        });
        \Illuminate\Support\Facades\Schema::create('products', function ($table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('name');
            $table->string('slug');
            $table->boolean('status');
            $table->softDeletes();
        });
        \Illuminate\Support\Facades\Schema::create('stores', function ($table) {
            $table->id();
            $table->string('subscription_type');
            $table->softDeletes();
        });
        \Illuminate\Support\Facades\Schema::create('store_subscriptions', function ($table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->boolean('status');
            $table->date('expire_date');
            $table->integer('order_limit');
            $table->softDeletes();
        });
        \Modules\Chat\app\Models\AiChatKnowledge::create([
            'category' => 'shipping', 'question' => 'Teslimat nedir?', 'answer' => 'Doğrulanan kargo bilgisi.', 'is_active' => true,
        ]);
        // Same-thread context predates activation. A separate customer's record is never supplied to the model.
        $this->inboundAiText('wamid.history', 'Daha önce kargo sormuştum.', timestamp: now()->subMinutes(4)->timestamp);
        $this->inboundAiText('wamid.other', 'BAŞKA MÜŞTERİ', '905531234567', now()->subMinutes(4)->timestamp);
        $this->inboundAiText('wamid.current', 'Teslimat nedir? e-posta: test@example.com');
        $this->inboundAiText('wamid.current', 'Teslimat nedir? e-posta: test@example.com');
        Queue::assertPushed(\App\Jobs\SendWhatsappMessageJob::class, 1);
        $outgoing = WhatsappMessage::where('event_type', 'ai_reply')->sole();

        Http::fake([
            'api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'Doğrulanan kargo bilgisi.\nSiparişinizi hesabınızdan takip edin.']]], 'model' => 'gpt-6-luna']),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.ai-out']]]),
        ]);
        $this->travel(4)->seconds();
        app(WhatsappSender::class)->send($outgoing->id);
        app(WhatsappSender::class)->send($outgoing->id);

        Http::assertSent(fn ($call) => str_contains($call->url(), 'api.openai.com')
            && str_contains($call['messages'][0]['content'], 'Her zaman nazik ol.')
            && str_contains($call['messages'][0]['content'], 'Doğrulanan kargo bilgisi.')
            && str_contains(json_encode($call['messages'], JSON_UNESCAPED_UNICODE), 'Daha önce kargo sormuştum.')
            && !str_contains(json_encode($call['messages'], JSON_UNESCAPED_UNICODE), 'BAŞKA MÜŞTERİ')
            && !str_contains(json_encode($call['messages']), 'test@example.com'));
        Http::assertSent(fn ($call) => str_contains($call->url(), 'graph.facebook.com') && $call['to'] === '905551234567' && $call['context']['message_id'] === 'wamid.current'
            && $call['text']['body'] === "Sportoonline yapay zekâ asistanı\n\nDoğrulanan kargo bilgisi.\nSiparişinizi hesabınızdan takip edin.");
        Http::assertSentCount(2);
        $this->assertSame('accepted', $outgoing->fresh()->status);
    }

    public function test_whatsapp_ai_pauses_for_human_support_and_respects_opt_out(): void
    {
        $this->connection();
        $this->enableAiReplies();
        \Illuminate\Support\Facades\Schema::create('users', function ($table) {
            $table->id();
            $table->string('activity_scope');
            $table->boolean('status');
            $table->softDeletes();
        });
        $this->inboundAiText('wamid.stop', 'DUR', '905531234567');
        $this->inboundAiText('wamid.blocked', 'Merhaba', '905531234567');
        $this->inboundAiText('wamid.agent', 'TEMSİLCİ');
        $this->inboundAiText('wamid.agent-next', 'Siparişim için yardım istiyorum.');
        $row = WhatsappMessage::where('direction', 'outbound')->sole();
        $this->assertSame('ai_handoff', $row->event_type);

        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.handoff']]])]);
        app(WhatsappSender::class)->send($row->id);
        Http::assertSentCount(1);
        Http::assertSent(fn ($call) => $call['to'] === '905551234567' && str_contains($call['text']['body'], 'destek ekibimiz')
            && str_contains($call['text']['body'], 'https://wa.me/905321234567'));
        $this->assertSame('accepted', $row->fresh()->status);
        $ai = app(\App\Services\Whatsapp\WhatsappAiReply::class);
        $pause = $ai->pause($row);
        $this->assertSame('requested', $pause['reason']);
        $ai->resume($row, $pause['version'], 'user:2');
        $this->assertNull($ai->pause($row));
    }

    private function seedWhatsappCatalog(): void
    {
        config(['app.frontend_url' => 'https://sportoonline.com']);
        $schema = DB::connection()->getSchemaBuilder();
        $schema->create('stores', function ($table) {
            $table->id();
            $table->boolean('status');
            $table->string('subscription_type');
            $table->timestamp('sales_suspended_at')->nullable();
            $table->softDeletes();
        });
        $schema->create('store_subscriptions', function ($table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->boolean('status');
            $table->date('expire_date');
            $table->unsignedInteger('order_limit');
            $table->softDeletes();
        });
        $schema->create('products', function ($table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('name');
            $table->string('slug');
            $table->string('status');
            $table->string('image');
            $table->text('search_text');
            $table->text('delivery_time_text')->nullable();
            $table->unsignedInteger('delivery_time_min')->nullable();
            $table->unsignedInteger('delivery_time_max')->nullable();
            $table->unsignedInteger('order_count')->default(0);
            $table->softDeletes();
        });
        $schema->create('product_variants', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->boolean('status');
            $table->unsignedInteger('stock_quantity');
            $table->decimal('price');
            $table->decimal('special_price')->nullable();
            $table->softDeletes();
        });
        $schema->create('currencies', function ($table) {
            $table->id();
            $table->string('code');
            $table->boolean('is_default');
            $table->boolean('status');
        });
        DB::table('stores')->insert(['id' => 1, 'status' => true, 'subscription_type' => 'commission']);
        DB::table('currencies')->insert(['code' => 'TRY', 'is_default' => true, 'status' => true]);
        $products = [
            [1, 'Mecitefendi Biberiye Şampuanı 400ml', 'mecitefendi-biberiye-Şampuanı', 'approved', 'mecitefendi biberiye sampuani 400ml', 5],
            [2, 'Stokta Olmayan Biberiye Şampuanı', 'stoksuz', 'approved', 'biberiye sampuani', 0],
            [3, 'Onaysız Biberiye Şampuanı', 'onaysiz', 'pending', 'biberiye sampuani', 9],
            [5, 'BCAA Elma 300 g', 'bcaa-elma-300', 'approved', 'bcaa elma 300 g', 3],
            [6, 'BCAA Portakal 500 g', 'bcaa-portakal-500', 'approved', 'bcaa portakal 500 g', 2],
            [4, 'Lavanta Sabunu', 'lavanta-sabunu', 'approved', 'lavanta sabunu biberiye sampuani ile birlikte', 9],
        ];
        foreach ($products as [$id, $name, $slug, $status, $searchText, $stock]) {
            DB::table('products')->insert([
                'id' => $id, 'name' => $name, 'slug' => $slug, 'status' => $status, 'search_text' => $searchText,
                'store_id' => 1, 'image' => 'example.png',
            ]);
            DB::table('product_variants')->insert([
                'product_id' => $id, 'status' => true, 'stock_quantity' => $stock, 'price' => 299, 'special_price' => 249.90,
            ]);
        }
    }

    public function test_whatsapp_recovers_product_across_price_delivery_and_lookup_requests(): void
    {
        $this->connection();
        $this->enableAiReplies();
        $this->seedWhatsappCatalog();
        Http::fake([
            'api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'Ürün kataloğuna erişemiyorum.']]]]),
            'graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => (string) Str::uuid()]]]),
        ]);
        $catalog = app(\App\Services\Whatsapp\WhatsappCatalogReply::class);
        $this->assertSame('bcaa', $catalog->answer('BCAA')['query']);
        $this->assertSame('bcaa', $catalog->productQueryFromQuestion('BCCA protein tozu hakkında bilgi alabilir miyim?'));
        $this->assertSame('biberiye sampuani', $catalog->productQueryFromQuestion('Biberiye şampuanı fiyatı ve teslimat süresi nedir?'));
        $this->assertNull($catalog->answer('Siparişim kaç günde teslim edilir?', 'bcaa'));
        $this->assertNull($catalog->answer('İade süresi ne kadar?', 'bcaa'));
        $this->assertNull($catalog->answer('kaç günde teslim edilir')['query'] ?? null);
        $this->assertSame('lavanta sabunu', $catalog->answer('Lavanta sabunu hakkında bilgi verir misin?', 'bcaa')['query']);

        $questions = [
            'bcca protein tozu ile ilgili bilgi verir misin bana',
            'fiyati nedir acaba? stokta var mi kac gunde teslim edilir',
            'sen bul ürünlerden benm bulamama simdi',
        ];
        foreach ($questions as $i => $question) {
            if ($i === 1) {
                DB::table('products')->where('id', 6)->update(['delivery_time_text' => 'Tahmini teslimat 3-6 iş günüdür.']);
                DB::table('product_variants')->where('product_id', 5)->update(['stock_quantity' => 0]);
                DB::table('product_variants')->where('product_id', 6)->update(['special_price' => 219]);
            }
            $this->travel(10)->seconds();
            $this->inboundAiText('wamid.product-'.$i, $question);
            $this->travel(4)->seconds();
            $row = WhatsappMessage::where('event_type', 'ai_reply')->where('status', 'pending')->sole();
            app(WhatsappSender::class)->send($row->id);
            $row->refresh();
            $this->assertSame('accepted', $row->status);
            $this->assertSame('bcaa', $row->payload['catalog_query']);
            $body = $row->payload['body'];
            $this->assertStringContainsString('/tr/urun/bcaa-portakal-500', $body);
            $this->assertStringNotContainsString('erişemiyorum', $body);
            $this->assertStringNotContainsString('kac%20gunde', $body);
            $this->assertStringContainsString('stokta', $body);
            if ($i === 0) {
                $this->assertStringContainsString('/tr/urun/bcaa-elma-300', $body);
            } else {
                $this->assertStringNotContainsString('bcaa-elma', $body);
                $this->assertStringContainsString('219,00 TL', $body);
            }
            if ($i === 1) {
                $this->assertStringContainsString('/tr/kargo-politikasi', $body);
                $this->assertStringContainsString('3-6 iş günü', $body);
            } else {
                $this->assertStringNotContainsString('3-6 iş günü', $body);
            }
        }
    }

    public function test_whatsapp_model_answers_product_questions_using_live_stock_and_verified_links(): void
    {
        $this->connection();
        $this->enableAiReplies();
        $this->seedWhatsappCatalog();
        Http::fake([
            'api.openai.com/*' => Http::sequence()
                ->push(['choices' => [['message' => ['content' => 'Evet, Mecitefendi Biberiye Şampuanı 400ml satışta.']]]])
                ->push(['choices' => [['message' => ['content' => 'Katalog fiyatı 249,90 TL.']]]])
                ->push(['choices' => [['message' => ['content' => 'Satışta bir eşleşme bulamadım.']]]]),
            'graph.facebook.com/*' => Http::sequence()
                ->push(['messages' => [['id' => 'wamid.catalog-answer']]])
                ->push(['messages' => [['id' => 'wamid.catalog-price']]])
                ->push(['messages' => [['id' => 'wamid.catalog-empty']]]),
        ]);

        $this->inboundAiText('wamid.catalog-question', 'biberiye sampuani var mi');
        $this->travel(4)->seconds();
        app(WhatsappSender::class)->send(WhatsappMessage::where('event_type', 'ai_reply')->sole()->id);
        $link = 'https://sportoonline.com/tr/urun/mecitefendi-biberiye-%C5%9Eampuan%C4%B1';
        Http::assertSent(fn ($call) => str_contains($call->url(), 'api.openai.com')
            && str_contains($call['messages'][0]['content'], "Mecitefendi Biberiye Şampuanı 400ml\n{$link}")
            && !str_contains($call['messages'][0]['content'], 'lavanta-sabunu')
            && !str_contains($call['messages'][0]['content'], 'stoksuz')
            && !str_contains($call['messages'][0]['content'], 'onaysiz'));
        Http::assertSent(fn ($call) => str_contains($call->url(), 'graph.facebook.com')
            && $call['context']['message_id'] === 'wamid.catalog-question'
            && str_contains($call['text']['body'], "Evet, Mecitefendi Biberiye Şampuanı 400ml satışta.\n\n{$link}"));

        $this->travel(7)->seconds();
        $this->inboundAiText('wamid.catalog-price-question', 'Peki fiyatı ne kadar?');
        $this->travel(4)->seconds();
        app(WhatsappSender::class)->send(WhatsappMessage::where('event_type', 'ai_reply')->where('status', 'pending')->sole()->id);
        Http::assertSent(fn ($call) => str_contains($call->url(), 'api.openai.com')
            && str_contains($call['messages'][0]['content'], 'Katalog fiyatı 249,90 TL.'));
        Http::assertSent(fn ($call) => str_contains($call->url(), 'graph.facebook.com')
            && $call['context']['message_id'] === 'wamid.catalog-price-question'
            && str_contains($call['text']['body'], "Katalog fiyatı 249,90 TL.\n\n{$link}"));

        DB::table('product_variants')->where('product_id', 1)->update(['stock_quantity' => 0]);
        $this->travel(7)->seconds();
        $this->inboundAiText('wamid.catalog-empty-question', 'Biberiye şampuanı var mı?');
        $this->travel(4)->seconds();
        app(WhatsappSender::class)->send(WhatsappMessage::where('event_type', 'ai_reply')->where('status', 'pending')->sole()->id);
        Http::assertSent(fn ($call) => str_contains($call->url(), 'graph.facebook.com')
            && $call['context']['message_id'] === 'wamid.catalog-empty-question'
            && str_contains($call['text']['body'], 'Satışta bir eşleşme bulamadım')
            && str_contains($call['text']['body'], 'https://sportoonline.com/tr/ara?q=biberiye%20sampuani')
            && !str_contains($call['text']['body'], 'wa.me'));
        Http::assertSentCount(6);
    }

    public function test_whatsapp_retry_recovers_an_older_catalog_question_after_an_automatic_handoff(): void
    {
        $this->connection();
        $this->enableAiReplies();
        $this->seedWhatsappCatalog();
        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'Tekrar kontrol ettim, Mecitefendi Biberiye Şampuanı 400ml satışta.']]],
            ]),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.retry-product']]]),
        ]);

        $this->inboundAiText('wamid.original-product', 'biberiye sampuani var mi');
        $legacyReply = WhatsappMessage::where('direction', 'outbound')->sole();
        $legacyPayload = $legacyReply->payload;
        unset($legacyPayload['human_requested']);
        $legacyReply->update(['status' => 'read', 'payload' => $legacyPayload + ['body' => 'Stok doğrulanamadı.']]);

        $this->travel(13)->minutes();
        $this->inboundAiText('wamid.legacy-retry', 'tekrar bakar misin');
        $legacyHandoff = WhatsappMessage::where('direction', 'outbound')->where('status', 'pending')->sole();
        $handoffPayload = $legacyHandoff->payload;
        unset($handoffPayload['human_requested']);
        $legacyHandoff->update([
            'event_type' => 'ai_handoff', 'status' => 'read',
            'payload' => $handoffPayload + ['body' => 'Destek ekibimiz yardımcı olabilir.'],
        ]);

        $this->travel(10)->seconds();
        $question = 'tekrar bak gözünü seveyim. beni admine baglama';
        $this->inboundAiText('wamid.false-handoff', $question);
        $priorFalseHandoff = WhatsappMessage::where('status', 'pending')->sole();
        $priorFalseHandoff->update([
            'event_type' => 'ai_handoff', 'status' => 'read',
            'payload' => array_replace($priorFalseHandoff->payload, ['human_requested' => true, 'body' => 'Destek ekibimiz yardımcı olabilir.']),
        ]);

        $this->travel(10)->seconds();
        $this->inboundAiText('wamid.new-retry', $question);
        $retry = WhatsappMessage::where('event_type', 'ai_reply')->where('status', 'pending')->sole();
        $this->travel(4)->seconds();
        app(WhatsappSender::class)->send($retry->id);

        Http::assertSentCount(2);
        Http::assertSent(fn ($call) => str_contains($call->url(), 'api.openai.com')
            && str_contains($call['messages'][0]['content'], 'Müşteri temsilciye aktarılmak istemiyor')
            && str_contains($call['messages'][0]['content'], 'Mecitefendi Biberiye Şampuanı 400ml')
            && collect($call['messages'])->last()['content'] === $question);
        Http::assertSent(fn ($call) => str_contains($call->url(), 'graph.facebook.com')
            && $call['context']['message_id'] === 'wamid.new-retry'
            && str_contains($call['text']['body'], 'Tekrar kontrol ettim, Mecitefendi Biberiye Şampuanı 400ml satışta.')
            && str_contains($call['text']['body'], 'https://sportoonline.com/tr/urun/mecitefendi-biberiye-%C5%9Eampuan%C4%B1')
            && !str_contains($call['text']['body'], 'wa.me'));
        $this->assertFalse($retry->fresh()->payload['human_requested']);
        $this->assertSame('accepted', $retry->fresh()->status);
    }

    public function test_resume_only_releases_current_thread_and_next_staff_message_pauses_again(): void
    {
        $c = $this->connection();
        $this->enableAiReplies();
        $ai = app(\App\Services\Whatsapp\WhatsappAiReply::class);
        $other = $this->message($c);
        $other->update(['actor_id' => 3, 'status' => 'read']);
        $staff = $this->message($c);
        $staff->update(['recipient' => '+905551234567', 'actor_id' => 2, 'status' => 'read']);
        $this->inboundAiText('wamid.paused', 'Merhaba');
        $anchor = WhatsappMessage::where('direction', 'inbound')->sole();
        $pause = $ai->pause($anchor);
        $this->assertSame('staff', $pause['reason']);
        $this->assertSame($staff->created_at->addDay()->timestamp, strtotime($pause['until']));
        $ai->resume($anchor, $pause['version'], 'user:2');
        $this->assertNull($ai->pause($anchor));
        $this->assertNotNull($ai->pause($other));
        $this->assertSame('Test', $staff->fresh()->payload['body']);
        $this->assertSame(0, WhatsappMessage::where('event_type', 'ai_reply')->count());
        $this->travel(2)->seconds();
        $this->inboundAiText('wamid.after', 'Yeni soru');
        $this->assertSame(1, WhatsappMessage::where('event_type', 'ai_reply')->count());
        $this->message($c)->update(['recipient' => $anchor->recipient, 'actor_id' => 3, 'status' => 'sent']);
        $this->assertNotNull($ai->pause($anchor));
        Http::assertNothingSent();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $ai->resume($anchor, $pause['version'], 'user:2');
    }

    public function test_resume_does_not_send_a_previously_queued_ai_reply(): void
    {
        $c = $this->connection();
        $this->enableAiReplies();
        $this->inboundAiText('wamid.before-staff', 'Merhaba');
        $queued = WhatsappMessage::where('event_type', 'ai_reply')->sole();
        $this->message($c)->update(['recipient' => $queued->recipient, 'actor_id' => 1, 'status' => 'read']);
        $ai = app(\App\Services\Whatsapp\WhatsappAiReply::class);
        $ai->resume($queued, $ai->pause($queued)['version'], 'user:1');
        $this->travel(5)->seconds();
        app(WhatsappSender::class)->send($queued->id);
        $this->assertSame('suppressed', $queued->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_whatsapp_ai_cancels_a_prepared_job_if_staff_takes_over(): void
    {
        $connection = $this->connection();
        $this->enableAiReplies();
        $this->inboundAiText('wamid.staff', 'Kargo konusunda bir sorum var.');
        $row = WhatsappMessage::where('event_type', 'ai_reply')->sole();

        $this->message($connection)->update(['recipient' => $row->recipient, 'actor_id' => 1, 'status' => 'pending']);
        $this->travel(4)->seconds();
        app(WhatsappSender::class)->send($row->id);
        Http::assertNothingSent();
        $this->assertSame('suppressed', $row->fresh()->status);
        $this->assertSame('human_support_active', $row->fresh()->reason);
    }

    public function test_reconnect_invalidates_old_messages_and_preserves_secret_encryption(): void
    {
        $c = $this->connection();
        $m = $this->message($c);
        Http::fake(fn ($r) => Http::response(str_contains($r->url(), '/phone_numbers') ? ['data' => [['id' => '456']]] : (str_contains($r->url(), '/456') ? ['id' => '456', 'status' => 'CONNECTED', 'platform_type' => 'CLOUD_API'] : ['health_status' => ['can_send_message' => 'AVAILABLE']])));
        $updated = app(WhatsappConnectionService::class)->connect(['business_account_id' => '123', 'phone_number_id' => '456', 'access_token' => 'new-test-token', 'app_secret' => 'new-test-secret']);
        $this->assertSame(2, $updated->version);
        $this->assertFalse($updated->enabled);
        $this->assertSame('new-test-token', $updated->fresh()->credentials['access_token']);
        $updated->update(['enabled' => true]);
        app(WhatsappSender::class)->send($m->id);
        $this->assertSame('connection_changed', $m->fresh()->reason);
    }

    public function test_shared_waba_is_rejected_without_subscription_write(): void
    {
        Http::fake(['*' => Http::response(['data' => [['id' => '456'], ['id' => '789']]])]);
        try {
            app(WhatsappConnectionService::class)->connect(['business_account_id' => '123', 'phone_number_id' => '456', 'access_token' => 'test', 'app_secret' => 'test']);
            $this->fail('Shared account accepted');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame(0, WhatsappConnection::count());
        }
        Http::assertSentCount(1);
    }

    public function test_inbound_optout_is_idempotent(): void
    {
        $c = $this->connection();
        $m = $this->message($c);
        app(WhatsappConsentService::class)->save(1, 'account:1', '+905321234567', true, 'test');
        $event = WhatsappWebhookEvent::create(['connection_id' => $c->id, 'event_hash' => hash('sha256', 'stop'), 'payload' => ['entry' => [['id' => '123', 'changes' => [['value' => ['metadata' => ['phone_number_id' => '456'], 'messages' => [['id' => 'wamid.stop', 'from' => '905321234567', 'timestamp' => time(), 'type' => 'text', 'text' => ['body' => 'DUR']]]]]]]]]]);
        $processor = app(WhatsappWebhookProcessor::class);
        $processor->process($event->id);
        $processor->process($event->id);
        $this->assertSame(1, WhatsappMessage::where('direction', 'inbound')->count());
        $this->assertSame('suppressed', $m->fresh()->status);
        $this->assertNull(app(WhatsappConsentService::class)->resolve(1, null));
    }

    public function test_expired_lease_becomes_unknown_without_send_retry(): void
    {
        $c = $this->connection();
        $m = $this->message($c);
        $m->update(['status' => 'sending', 'lease_until' => now()->subMinute()]);
        $this->artisan('whatsapp:dispatch')->assertSuccessful();
        $this->assertSame('unknown', $m->fresh()->status);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_order_consent_overrides_account_and_phone_change_blocks_old_snapshot(): void
    {
        $this->connection();
        $service = app(WhatsappConsentService::class);
        $service->save(1, 'account:1', '+905321234567', true, 'test');
        $service->save(1, 'order:7', '+905321234567', false, 'test');
        $this->assertNull($service->resolve(1, 7));
        $this->assertNotNull($service->resolve(1, 8));
        $service->save(1, 'account:1', '+905331234567', true, 'test');
        $this->assertSame('+905331234567', $service->resolve(1, null)->phone);
    }

    private function template(WhatsappConnection $c, string $status = 'APPROVED'): void
    {
        DB::table('whatsapp_templates')->insert(['connection_id' => $c->id, 'name' => self::PAYMENT_TEMPLATE, 'language' => 'tr', 'status' => $status, 'category' => 'UTILITY', 'components' => json_encode([['type' => 'BODY', 'text' => 'Merhaba {{1}}, sipariş {{2}}, tutar {{3}}.']]), 'content_hash' => hash('sha256', 'test'), 'checked_at' => now()]);
    }

    public function test_pending_template_and_wrong_parameter_schema_cannot_send(): void
    {
        $c = $this->connection();
        $this->template($c, 'PENDING');
        $templates = app(\App\Services\Whatsapp\WhatsappTemplateService::class);
        $this->assertNull($templates->approved($c->id, self::PAYMENT_TEMPLATE, 3));
        DB::table('whatsapp_templates')->update(['status' => 'APPROVED']);
        $this->assertNotNull($templates->approved($c->id, self::PAYMENT_TEMPLATE, 3));
        $this->assertNull($templates->approved($c->id, self::PAYMENT_TEMPLATE, 2));
        $this->assertNull($templates->approved($c->id, self::PAYMENT_TEMPLATE, 3, 'changed'));
        Http::assertNothingSent();
    }

    public function test_meta_order_templates_send_matching_header_and_event_values(): void
    {
        config(['app.frontend_url' => 'https://sportoonline.com']);
        $c = $this->connection();
        $specs = config('whatsapp.events');
        $events = ['payment_confirmed', 'cod_order_accepted', 'shipment_dispatched', 'shipment_delivered', 'order_cancelled', 'refund_confirmed'];
        $c->update(['enabled_events' => $events]);
        $texts = [
            'payment_confirmed' => 'Merhaba {{1}}, {{2}} numaralı siparişiniz için {{3}} tutarındaki ödemeniz alındı. Sipariş durumunu hesabınızdan takip edebilirsiniz.',
            'cod_order_accepted' => '{{1}} numaralı siparişinizi aldık.',
            'shipment_dispatched' => '{{1}} numaralı siparişiniz kargoda. Kargo firması: {{2}}. Takip numarası: {{3}}.',
            'shipment_delivered' => '{{1}} numaralı siparişiniz teslim edilmiştir.',
            'order_cancelled' => '{{1}} numaralı siparişiniz iptal edildi. İptal nedeni: {{2}}.',
            'refund_confirmed' => '{{1}} numaralı siparişiniz için {{2}} TL iade yapıldı.',
        ];
        $remote = [];
        foreach ($events as $event) {
            $spec = $specs[$event];
            $components = $event === 'payment_confirmed' ? [] : [['type' => 'HEADER', 'format' => 'IMAGE']];
            $components[] = ['type' => 'BODY', 'text' => $texts[$event]];
            if (isset($spec['button_label'])) {
                $components[] = ['type' => 'BUTTONS', 'buttons' => [[
                    'type' => 'URL', 'text' => $spec['button_label'], 'url' => 'https://sportoonline.com/tr/hesabim/siparislerim',
                ]]];
            }
            $name = $event === 'payment_confirmed' ? self::PAYMENT_TEMPLATE : $spec['template'];
            $remote[] = ['name' => $name, 'language' => 'tr', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => $components];
        }
        Http::fake(['*/message_templates*' => Http::response(['data' => $remote])]);
        $templates = app(\App\Services\Whatsapp\WhatsappTemplateService::class);
        $templates->sync($c);
        $inventory = $templates->inventory($c)['statuses'];
        foreach ($events as $event) {
            $this->assertSame('APPROVED', $inventory[$event]);
        }

        \Illuminate\Support\Facades\Schema::create('order_masters', function ($table) {
            $table->id();
            $table->string('payment_status');
        });
        \Illuminate\Support\Facades\Schema::create('orders', function ($table) {
            $table->id();
            $table->unsignedBigInteger('order_master_id');
            $table->string('status');
        });
        \Illuminate\Support\Facades\Schema::create('cargo_shipments', function ($table) {
            $table->id();
            $table->string('status');
        });
        DB::table('order_masters')->insert(['id' => 41, 'payment_status' => 'paid']);
        DB::table('orders')->insert(['id' => 56, 'order_master_id' => 41, 'status' => 'pending']);
        DB::table('cargo_shipments')->insert([['id' => 89, 'status' => 'in_transit'], ['id' => 90, 'status' => 'delivered']]);
        $master = new \App\Models\OrderMaster(['customer_id' => 1, 'payment_gateway' => 'cash_on_delivery', 'currency_code' => 'TRY']);
        $master->id = 41;
        $order = new \App\Models\Order;
        $order->id = 56;
        $order->setRelation('orderMaster', $master);
        $eventService = app(\App\Services\Whatsapp\WhatsappEventService::class);
        $eventService->created($master, ['whatsapp_updates' => true, 'whatsapp_phone' => '+905321234567']);
        $master->payment_status = 'paid';
        $master->paid_amount = 1249;
        $master->setRelation('customer', new \App\Models\Customer(['first_name' => 'Deniz']));
        $eventService->payment($master);
        foreach ([89 => 'in_transit', 90 => 'delivered'] as $id => $state) {
            $shipment = new \App\Models\CargoShipment(['status' => $state, 'carrier_name' => 'Yurtiçi Kargo', 'tracking_number' => '123456789']);
            $shipment->id = $id;
            $shipment->setRelation('order', $order);
            $eventService->shipment($shipment);
        }
        $order->status = 'cancelled';
        $eventService->cancelled($order);
        $eventService->refund($order, 'refund-try', 1249);
        $master->currency_code = 'USD';
        $eventService->refund($order, 'refund-usd', 12);
        $this->assertSame(count($events), WhatsappMessage::count());

        $expected = [
            'payment_confirmed' => ['Deniz', '41', '1.249,00 TRY'],
            'cod_order_accepted' => ['41'],
            'shipment_dispatched' => ['56', 'Yurtiçi Kargo', '123456789'],
            'shipment_delivered' => ['56'],
            'order_cancelled' => ['56', 'Belirtilmedi.'],
            'refund_confirmed' => ['56', '1.249,00'],
        ];
        $response = Http::sequence();
        foreach ($events as $event) {
            $response->push(['messages' => [['id' => 'wamid.'.$event]]]);
        }
        Http::fake(['*/messages' => $response]);
        $sender = app(WhatsappSender::class);
        foreach ($expected as $event => $parameters) {
            $message = WhatsappMessage::where('event_type', $event)->sole();
            $this->assertSame($parameters, $message->payload['parameters']);
            $sender->send($message->id);
            $this->assertSame('accepted', $message->fresh()->status);

            $components = $event === 'payment_confirmed' ? [] : [
                ['type' => 'header', 'parameters' => [['type' => 'image', 'image' => ['link' => 'https://sportoonline.com/tr/whatsapp/order-header.jpg?v=2']]]],
            ];
            $components[] = ['type' => 'body', 'parameters' => array_map(fn ($text) => ['type' => 'text', 'text' => $text], $parameters)];
            Http::assertSent(fn ($request) => $request['template']['name'] === $specs[$event]['template'] &&
                $request['template']['components'] === $components);
            $this->travel(7)->seconds();
        }
        Http::assertSentCount(count($events));
    }

    public function test_delivery_review_button_requires_the_exact_url_and_sends_only_the_suffix(): void
    {
        config([
            'app.frontend_url' => 'https://sportoonline.com',
            'whatsapp.events.shipment_delivered' => [
                'template' => \App\Services\Whatsapp\WhatsappReviewLink::TEMPLATE, 'parameters' => 2, 'ttl_hours' => 24,
            ],
        ]);
        $c = $this->connection();
        $c->update(['enabled_events' => ['shipment_delivered']]);
        $template = config('whatsapp.events.shipment_delivered.template');
        $templates = app(\App\Services\Whatsapp\WhatsappTemplateService::class);
        $drafts = app(\App\Services\Whatsapp\WhatsappTemplateDrafts::class);
        $draft = collect($drafts->all($c))->firstWhere('event', 'shipment_delivered');
        $this->assertSame('https://sportoonline.com/tr/degerlendir/{{1}}', $draft['button']['url']);
        $this->assertSame('https://sportoonline.com/tr/degerlendir/ornek', $draft['button']['example_url']);

        $body = ['type' => 'BODY', 'text' => '{{1}} numaralı siparişin {{2}} numaralı paketi teslim edildi.'];
        $buttons = ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Siparişi Değerlendir', 'url' => $draft['button']['url']]]];
        DB::table('whatsapp_templates')->insert([
            'connection_id' => $c->id, 'name' => $template, 'language' => 'tr', 'category' => 'UTILITY',
            'status' => 'APPROVED', 'checked_at' => now(), 'content_hash' => hash('sha256', $template),
            'components' => json_encode([$body, ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'url' => 'https://example.com/']]]]),
        ]);
        $this->assertSame('INCOMPATIBLE', $templates->inventory($c)['statuses']['shipment_delivered']);
        $this->assertNull($templates->approved($c->id, $template, 2));
        DB::table('whatsapp_templates')->update(['components' => json_encode([$body, $buttons, ['type' => 'HEADER', 'format' => 'IMAGE']])]);
        $this->assertNull($templates->approved($c->id, $template, 2));
        DB::table('whatsapp_templates')->update(['components' => json_encode([$body, $buttons])]);
        $this->assertNotNull($templates->approved($c->id, $template, 2));

        \Illuminate\Support\Facades\Schema::create('order_masters', function ($table) {
            $table->id();
        });
        \Illuminate\Support\Facades\Schema::create('cargo_shipments', function ($table) {
            $table->id();
            $table->string('status');
        });
        DB::table('order_masters')->insert(['id' => 41]);
        DB::table('cargo_shipments')->insert(['id' => 89, 'status' => 'delivered']);
        app(WhatsappConsentService::class)->save(1, 'order:41', '+905321234567', true, 'test');
        $master = new \App\Models\OrderMaster(['customer_id' => 1]);
        $master->id = 41;
        $order = new \App\Models\Order;
        $order->id = 56;
        $order->setRelation('orderMaster', $master);
        $shipment = new \App\Models\CargoShipment(['status' => 'delivered']);
        $shipment->id = 89;
        $shipment->setRelation('order', $order);
        app(\App\Services\Whatsapp\WhatsappEventService::class)->shipment($shipment);
        $message = WhatsappMessage::where('event_type', 'shipment_delivered')->sole();

        Http::fake(['*' => Http::sequence()->push(['messages' => [['id' => 'wamid.review']]])->push(['messages' => [['id' => 'wamid.review-pilot']]])]);
        $sender = app(WhatsappSender::class);
        $sender->send($message->id);
        $this->assertSame('accepted', $message->fresh()->status);

        $this->travel(7)->seconds();
        $pilot = $this->message($c);
        $pilot->update(['event_type' => 'pilot_test', 'template_name' => $template, 'payload' => ['parameters' => ['12345', '12346']]]);
        $sender->send($pilot->id);
        $this->assertSame('accepted', $pilot->fresh()->status);

        $requests = Http::recorded();
        $this->assertCount(2, $requests);
        foreach (['56', 'ornek'] as $index => $suffix) {
            $components = $requests[$index][0]['template']['components'];
            $this->assertSame('body', $components[0]['type']);
            $this->assertSame(['type' => 'button', 'sub_type' => 'url', 'index' => '0',
                'parameters' => [['type' => 'text', 'text' => $suffix]]], $components[1]);
        }
        $this->assertSame(['41', '56'], array_column($requests[0][0]['template']['components'][0]['parameters'], 'text'));
    }

    public function test_ready_outbox_is_only_dispatched_after_commit(): void
    {
        $c = $this->connection();
        $this->template($c);
        app(WhatsappConsentService::class)->save(1, 'account:1', '+905321234567', true, 'test');
        DB::beginTransaction();
        $m = app(WhatsappMessageRecorder::class)->record('payment_confirmed', 'master:7', 1, null, ['A', '7', '10 TRY']);
        $this->assertSame('pending', $m->status);
        Queue::assertNothingPushed();
        DB::commit();
        Queue::assertPushed(\App\Jobs\SendWhatsappMessageJob::class, 1);
        Http::assertNothingSent();
    }

    public function test_ready_outbox_rolls_back_without_queue_side_effect(): void
    {
        $c = $this->connection();
        $this->template($c);
        app(WhatsappConsentService::class)->save(1, 'account:1', '+905321234567', true, 'test');
        DB::beginTransaction();
        app(WhatsappMessageRecorder::class)->record('payment_confirmed', 'master:7', 1, null, ['A', '7', '10 TRY']);
        DB::rollBack();
        $this->assertSame(0, WhatsappMessage::count());
        Queue::assertNothingPushed();
    }

    public function test_definite_rate_limit_rejection_is_retryable_but_server_error_is_unknown(): void
    {
        $c = $this->connection();
        $this->incoming($c);
        $m = $this->message($c);
        Http::fake(['*' => Http::sequence()->push(['error' => ['code' => 130429]], 429)->push(['error' => ['code' => 1]], 500)]);
        app(WhatsappSender::class)->send($m->id);
        $this->assertSame('retry_wait', $m->fresh()->status);
        $this->assertTrue($m->fresh()->next_attempt_at->isFuture());
        $this->travel(11)->seconds();
        $n = $this->message($c);
        app(WhatsappSender::class)->send($n->id);
        $this->assertSame('unknown', $n->fresh()->status);
    }

    public function test_expired_window_and_stale_health_block_network(): void
    {
        $c = $this->connection();
        $in = $this->incoming($c);
        $in->update(['provider_at' => now()->subHours(25)]);
        $m = $this->message($c);
        app(WhatsappSender::class)->send($m->id);
        $this->assertSame('conversation_window_closed', $m->fresh()->reason);
        $c->update(['checked_at' => now()->subHour()]);
        $n = $this->message($c);
        app(WhatsappSender::class)->send($n->id);
        $this->assertSame('connection_not_ready', $n->fresh()->reason);
        Http::assertNothingSent();
    }

    public function test_unpaid_payment_and_label_only_shipment_create_no_event(): void
    {
        $this->connection();
        $master = new \App\Models\OrderMaster(['payment_status' => 'pending']);
        app(\App\Services\Whatsapp\WhatsappEventService::class)->payment($master);
        app(\App\Services\Whatsapp\WhatsappEventService::class)->shipment(new \App\Models\CargoShipment(['status' => 'created', 'barcode' => 'label']));
        $this->assertSame(0, WhatsappMessage::count());
        Http::assertNothingSent();
    }

    public function test_duplicate_payment_and_two_shipments_use_business_identity(): void
    {
        $c = $this->connection();
        $c->update(['enabled_events' => array_keys(config('whatsapp.events'))]);
        $master = new \App\Models\OrderMaster(['payment_status' => 'paid', 'customer_id' => 1, 'order_amount' => 100, 'currency_code' => 'TRY']);
        $master->id = 7;
        $master->setRelation('customer', new \App\Models\Customer(['first_name' => 'Test']));
        $events = app(\App\Services\Whatsapp\WhatsappEventService::class);
        for ($i = 0; $i < 10; $i++) {
            $events->payment($master);
        }
        foreach ([1, 2] as $id) {
            $order = new \App\Models\Order;
            $order->id = $id;
            $order->setRelation('orderMaster', $master);
            $shipment = new \App\Models\CargoShipment(['status' => 'in_transit', 'tracking_number' => 'track'.$id]);
            $shipment->id = $id;
            $shipment->setRelation('order', $order);
            $events->shipment($shipment);
        }
        $this->assertSame(1, WhatsappMessage::where('event_type', 'payment_confirmed')->count());
        $this->assertSame(2, WhatsappMessage::where('event_type', 'shipment_dispatched')->count());
    }

    public function test_inbound_international_sender_without_plus_is_stored(): void
    {
        $c = $this->connection();
        $event = WhatsappWebhookEvent::create([
            'connection_id' => $c->id,
            'event_hash' => hash('sha256', 'german-sender'),
            'payload' => ['entry' => [[
                'id' => '123',
                'changes' => [['value' => [
                    'metadata' => ['phone_number_id' => '456'],
                    'messages' => [[
                        'id' => 'wamid.german-sender',
                        'from' => '4915123456789',
                        'timestamp' => time(),
                        'type' => 'text',
                        'text' => ['body' => 'Test'],
                    ]],
                ]]],
            ]]],
        ]);

        app(WhatsappWebhookProcessor::class)->process($event->id);

        $this->assertSame('processed', $event->fresh()->status);
        $this->assertDatabaseHas('whatsapp_messages', [
            'provider_message_id' => 'wamid.german-sender',
            'direction' => 'inbound',
            'recipient' => '+4915123456789',
            'status' => 'received',
        ]);
    }

    public function test_unknown_inbound_identity_is_quarantined_without_fabricated_phone(): void
    {
        $c = $this->connection();
        $event = WhatsappWebhookEvent::create(['connection_id' => $c->id, 'event_hash' => hash('sha256', 'opaque'), 'payload' => ['entry' => [['id' => '123', 'changes' => [['value' => ['metadata' => ['phone_number_id' => '456'], 'messages' => [['id' => 'opaque', 'from' => 'opaque-identity', 'type' => 'text']]]]]]]]]);
        app(WhatsappWebhookProcessor::class)->process($event->id);
        $this->assertSame('quarantined', $event->fresh()->status);
        $this->assertSame(0, WhatsappMessage::count());
        $this->assertNotEmpty($event->fresh()->payload);
    }

    public function test_seller_cannot_access_whatsapp_admin_middleware(): void
    {
        $r = \Illuminate\Http\Request::create('/api/v1/admin/whatsapp');
        $r->setUserResolver(fn () => new \App\Models\User(['activity_scope' => 'store_level']));
        try {
            app(\App\Http\Middleware\WhatsappAdmin::class)->handle($r,fn () => response('unsafe'));
            $this->fail('Seller allowed');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
    }

    public function test_migration_rolls_back_only_whatsapp_tables(): void
    {
        $migration = require database_path('migrations/2026_11_08_170000_create_whatsapp_tables.php');
        $migration->down();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('whatsapp_messages'));
        $migration->up();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('whatsapp_messages'));
    }
    public function test_legacy_checkout_does_not_inherit_account_consent(): void
    {
        $this->connection();
        app(WhatsappConsentService::class)->save(1, 'account:1', '+905321234567', true, 'test');
        $master = new \App\Models\OrderMaster(['customer_id' => 1, 'payment_gateway' => 'iyzico']);
        $master->id = 7;
        app(\App\Services\Whatsapp\WhatsappEventService::class)->created($master, []);
        $this->assertNull(app(WhatsappConsentService::class)->resolve(1, 7));
        $this->assertNotNull(app(WhatsappConsentService::class)->resolve(1, null));
    }
    public function test_readonly_admin_mutation_is_rejected(): void
    {
        $roleQuery = \Mockery::mock(\Illuminate\Database\Eloquent\Relations\BelongsToMany::class);
        $roleQuery->shouldReceive('where')->with('read_only', true)->andReturnSelf();
        $roleQuery->shouldReceive('exists')->andReturnTrue();
        $user = \Mockery::mock(\App\Models\User::class)->makePartial();
        $user->shouldReceive('roles')->andReturn($roleQuery);
        $guard = \Mockery::mock(); $guard->shouldReceive('user')->andReturn($user);
        \Illuminate\Support\Facades\Auth::shouldReceive('guard')->with('sanctum')->andReturn($guard);
        $request = \Illuminate\Http\Request::create('/api/v1/admin/whatsapp/connect', 'POST');
        $response = app(\App\Http\Middleware\RestrictReadOnlyAdmin::class)->handle($request, fn () => response('unsafe'));
        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_read_callback_before_send_response_is_not_downgraded(): void
    {
        $c = $this->connection(); $this->incoming($c); $m = $this->message($c);
        Http::fake(function () use ($c, $m) {
            $event = WhatsappWebhookEvent::create(['connection_id' => $c->id, 'event_hash' => hash('sha256', 'early-correlated'),
                'payload' => ['entry' => [['id' => '123', 'changes' => [['value' => ['metadata' => ['phone_number_id' => '456'],
                    'statuses' => [['id' => 'wamid.early', 'status' => 'read', 'timestamp' => time(), 'biz_opaque_callback_data' => $m->id]]]]]]]]]);
            app(WhatsappWebhookProcessor::class)->process($event->id);
            return Http::response(['messages' => [['id' => 'wamid.early']]]);
        });
        app(WhatsappSender::class)->send($m->id);
        $this->assertSame('read', $m->fresh()->status);
        $this->assertSame('wamid.early', $m->fresh()->provider_message_id);
    }
    public function test_customer_optin_stays_hidden_until_public_activation(): void
    {
        $guard = \Mockery::mock(\Illuminate\Contracts\Auth\Guard::class);
        $guard->shouldReceive('id')->andReturn(1);
        \Illuminate\Support\Facades\Auth::shouldReceive('guard')->with('api_customer')->andReturn($guard);
        $controller = app(\App\Http\Controllers\Api\V1\Whatsapp\PreferenceController::class);
        $request = \Illuminate\Http\Request::create('/preferences');
        $this->assertFalse($controller->show($request)->getData(true)['available']);
        $c = $this->connection();
        $this->assertFalse($controller->show($request)->getData(true)['available']);
        $c->update(['pilot_mode' => false]);
        $this->assertTrue($controller->show($request)->getData(true)['available']);
        $c->update(['enabled' => false]);
        $this->assertFalse($controller->show($request)->getData(true)['available']);
    }

    public function test_inventory_distinguishes_unchecked_missing_pending_and_usable_templates(): void
    {
        $connection = $this->connection();
        $service = app(\App\Services\Whatsapp\WhatsappTemplateService::class);
        $this->assertSame('UNSYNCED', $service->inventory($connection)['statuses']['payment_confirmed']);
        $body = [['type' => 'BODY', 'text' => 'Merhaba {{1}}, {{2}} için {{3}} ödeme alındı.']];
        Http::fake(['*' => Http::sequence()->push(['data' => [
            ['name' => config('whatsapp.events.payment_confirmed.template'), 'language' => 'tr', 'status' => 'APPROVED', 'category' => 'UTILITY', 'components' => $body],
            ['name' => config('whatsapp.events.cod_order_accepted.template'), 'language' => 'tr', 'status' => 'APPROVED', 'category' => 'MARKETING', 'components' => $body],
            ['name' => config('whatsapp.support_followup_template'), 'language' => 'tr', 'status' => 'PENDING', 'category' => 'UTILITY', 'components' => [['type' => 'BODY', 'text' => 'Destek görüşmeniz.']]],
        ]])->push(['data' => []])]);
        $service->sync($connection);
        $status = $service->inventory($connection);
        $this->assertNotNull($status['synced_at']);
        $this->assertSame('APPROVED', $status['statuses']['payment_confirmed']);
        $this->assertSame('INCOMPATIBLE', $status['statuses']['cod_order_accepted']);
        $this->assertSame('NOT_FOUND', $status['statuses']['shipment_dispatched']);
        $this->assertSame('PENDING', $status['statuses']['support_followup']);

        $this->travel(61)->minutes();
        $this->assertSame('STALE', $service->inventory($connection)['statuses']['payment_confirmed']);
        Http::fake(['*' => Http::sequence()->push(['data' => []])]);
        $service->sync($connection);
        $this->assertSame('NOT_FOUND', $service->inventory($connection)['statuses']['payment_confirmed']);
        $request = \Illuminate\Http\Request::create('/', 'GET');
        $controller = app(\App\Http\Controllers\Api\V1\Whatsapp\AdminController::class);
        $this->assertSame([], $controller->templates($service, $request)->getData(true)['data']);
    }

    public function test_panel_activation_requires_approved_event_templates(): void
    {
        $c = $this->connection();
        $c->update(['enabled' => false]);
        $request = \Illuminate\Http\Request::create('/settings', 'POST', [
            'enabled' => true, 'pilot_mode' => true, 'pilot_numbers' => ['+905321234567'],
            'enabled_events' => ['payment_confirmed'],
        ]);
        try {
            app(\App\Http\Controllers\Api\V1\Whatsapp\AdminController::class)->settings($request, app(WhatsappConnectionService::class));
            $this->fail('Unapproved template activated');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertFalse($c->fresh()->enabled);
        Http::assertNothingSent();
    }
}
