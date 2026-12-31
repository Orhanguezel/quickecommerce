<?php

use App\Http\Controllers\Api\V1\Whatsapp\InboxController;
use App\Models\WhatsappConnection;
use App\Models\WhatsappMessage;
use App\Services\OpenAI\OpenAiCredentials;
use App\Services\OpenAI\OpenAiChatCompletions;
use Illuminate\Support\Facades\Http;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = WhatsappConnection::current();
$status = app(InboxController::class)->status()->getData(true);
$model = com_option_get('com_ai_chat_model') ?: OpenAiChatCompletions::DEFAULT_MODEL;
$key = app(OpenAiCredentials::class)->sharedOpenAiKey() ?: trim((string) com_option_get('com_ai_chat_api_key'));
$accessible = false;
if (com_option_get('com_ai_chat_active_provider') === 'openai' && filled($key)) {
    try {
        $response = Http::withoutRedirecting()->timeout(8)->withToken($key)
            ->get('https://api.openai.com/v1/models/'.rawurlencode($model));
        $accessible = $response->successful() && $response->json('id') === $model;
    } catch (Throwable) {
        $accessible = false;
    }
}
$workers = [];
exec('pm2 pid sportoonline-whatsapp', $workers, $exit);
$running = array_filter($workers, fn ($pid) => ctype_digit($pid) && (int) $pid > 0 && is_dir('/proc/'.$pid));
$messages = WhatsappMessage::where('connection_id', $c?->id)->whereIn('event_type', ['ai_reply', 'ai_handoff', 'ai_support_admin', 'reply']);
$since = now()->subMinutes(15);
$logsOk = true;
$catalog = app(\App\Services\Whatsapp\WhatsappCatalogReply::class);
$catalogOk = $catalog->isFollowup('Fiyatı nedir, stokta var mı, kaç günde teslim edilir?')
    && $catalog->isFollowup('Sen bul ürünlerden');
foreach (array_unique([$since->toDateString(), now()->toDateString()]) as $date) {
    $file = storage_path("logs/laravel-$date.log");
    if (!is_file($file)) continue;
    foreach (new SplFileObject($file) as $line) {
        if (substr($line, 1, 19) < $since->toDateTimeString()) continue;
        if (str_contains($line, 'whatsapp_ai_reply_unavailable')) $logsOk = false;
        if (str_contains($line, 'whatsapp_catalog_lookup_unavailable')) $catalogOk = false;
    }
}
$checks = [
    'ready' => $status['ready'],
    'ai' => $status['ai_replies_enabled'],
    'model' => $accessible,
    'workers' => $exit === 0 && count($running) >= 2,
    'queue' => !(clone $messages)->whereIn('status', ['pending', 'retry_wait', 'sending'])->where('created_at', '<', now()->subMinutes(5))->exists(),
    'delivery' => !(clone $messages)->where('status', 'failed')->where('updated_at', '>=', $since)->exists(),
    'generation' => $logsOk,
    'catalog' => $catalogOk,
];
if (getenv('WA_ACTIVATE') === 'yes') {
    if (!$app->environment('production') || !$c?->enabled || !$c->subscribed ||
        !($c->health['connected'] ?? false) || ($c->health['messaging_status'] ?? null) !== 'AVAILABLE' ||
        !$c->checked_at?->gte(now()->subMinutes(config('whatsapp.health_ttl_minutes'))) ||
        !$accessible || !$checks['workers'] || com_option_get('com_ai_chat_enabled') !== 'on' ||
        $app->configurationIsCached() || is_link('.env')) {
        throw new RuntimeException('Activation prerequisites failed');
    }
    if ($checks['ai'] && $checks['ready']) exit(0);
    $phones = WhatsappMessage::where('connection_id', $c->id)->where('event_type', 'ai_support_admin')
        ->where('status', 'read')->distinct()->pluck('recipient');
    if ($phones->count() !== 1 || !preg_match('/^\+[1-9]\d{7,14}$/D', $phones->first())) {
        throw new RuntimeException('Support recipient not verified');
    }
    $env = file_get_contents('.env');
    if (!$env || preg_match('/^\s*(?:export\s+)?WHATSAPP_(ENABLED|AI_REPLIES_SINCE|AI_SUPPORT_ADMIN_PHONE)\s*=/m', $env)) {
        throw new RuntimeException('Existing configuration requires review');
    }
    $env .= "\nWHATSAPP_ENABLED=true\nWHATSAPP_AI_REPLIES_SINCE=".gmdate('c')."\nWHATSAPP_AI_SUPPORT_ADMIN_PHONE=".$phones->first()."\n";
    umask(0077);
    $tmp = tempnam(getcwd(), '.wa-');
    try {
        if (file_put_contents($tmp, $env) !== strlen($env) || !chown($tmp, fileowner('.env')) ||
            !chgrp($tmp, filegroup('.env')) || !chmod($tmp, 0640) || !rename($tmp, '.env')) {
            throw new RuntimeException('Configuration write failed');
        }
    } finally {
        if (file_exists($tmp)) unlink($tmp);
    }
    exit(0);
}
echo json_encode($checks, JSON_THROW_ON_ERROR);
