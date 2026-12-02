<?php

namespace App\Services\Whatsapp;

use App\Models\WhatsappConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class WhatsappTemplateService
{
    public function __construct(private WhatsappCloudClient $client) {}

    public function sync(WhatsappConnection $c): void
    {
        $templates = $this->client->pages($c, $c->business_account_id.'/message_templates', ['fields' => 'id,name,status,language,category,components']);
        DB::transaction(function () use ($c, $templates) {
            DB::table('whatsapp_templates')->where('connection_id', $c->id)->update(['status' => 'NOT_FOUND']);
            foreach ($templates as $t) {
                if (! isset($t['name'], $t['language'], $t['status'], $t['category'])) {
                    continue;
                }
                DB::table('whatsapp_templates')->updateOrInsert(['connection_id' => $c->id, 'name' => $t['name'], 'language' => $t['language']], [
                    'provider_id' => $t['id'] ?? null, 'status' => $t['status'], 'category' => $t['category'],
                    'components' => json_encode($t['components'] ?? [], JSON_UNESCAPED_UNICODE),
                    'content_hash' => hash('sha256', json_encode($t['components'] ?? [])), 'checked_at' => now(),
                ]);
            }
        });
        Cache::put($this->syncKey($c), now()->toIso8601String(), now()->addDays(7));
    }

    public function inventory(WhatsappConnection $connection): array
    {
        $rows = DB::table('whatsapp_templates')->where('connection_id', $connection->id)
            ->where('status', '<>', 'NOT_FOUND')->get();
        $latest = $rows->max('checked_at');
        $syncedAt = Cache::get($this->syncKey($connection)) ?? ($latest ? \Illuminate\Support\Carbon::parse($latest)->toIso8601String() : null);
        $turkish = $rows->where('language', 'tr')->keyBy('name');
        $requirements = config('whatsapp.events') + [
            WhatsappFollowup::EVENT => ['template' => config('whatsapp.support_followup_template'), 'parameters' => 0],
        ];
        $statuses = [];
        foreach ($requirements as $event => $requirement) {
            $template = $turkish->get($requirement['template']);
            $status = $template?->status ?? ($syncedAt ? 'NOT_FOUND' : 'UNSYNCED');
            if ($status === 'APPROVED') {
                $status = match (true) {
                    ! $this->matches($template, $requirement['parameters']) => 'INCOMPATIBLE',
                    \Illuminate\Support\Carbon::parse($template->checked_at)->lt(now()->subMinutes(config('whatsapp.template_ttl_minutes'))) => 'STALE',
                    default => 'APPROVED',
                };
            }
            $statuses[$event] = $status;
        }

        return ['synced_at' => $syncedAt, 'statuses' => $statuses];
    }

    private function syncKey(WhatsappConnection $connection): string
    {
        return "whatsapp:templates:synced:{$connection->id}:{$connection->version}";
    }

    public function approved(int $connectionId, string $name, int $count, ?string $hash = null): ?object
    {
        $t = DB::table('whatsapp_templates')->where(['connection_id' => $connectionId, 'name' => $name, 'language' => 'tr', 'status' => 'APPROVED', 'category' => 'UTILITY'])
            ->where('checked_at', '>=', now()->subMinutes(config('whatsapp.template_ttl_minutes')))->first();
        return $t && (! $hash || hash_equals($hash, $t->content_hash)) && $this->matches($t, $count) ? $t : null;
    }

    private function matches(object $template, int $count): bool
    {
        if ($template->category !== 'UTILITY') {
            return false;
        }
        $components = json_decode($template->components, true) ?: [];
        $body = collect($components)->firstWhere('type', 'BODY');
        if (! is_string($body['text'] ?? null) || trim($body['text']) === '') {
            return false;
        }
        preg_match_all('/\{\{(\d+)\}\}/', $body['text'], $matches);
        $numbers = array_values(array_unique(array_map('intval', $matches[1])));
        sort($numbers);
        if ($numbers !== ($count ? range(1, $count) : [])) {
            return false;
        }
        $reviewButton = false;
        foreach ($components as $component) {
            if (($component['type'] ?? '') === 'BUTTONS' && WhatsappReviewLink::isTemplate($template->name)) {
                $buttons = $component['buttons'] ?? [];
                if ($reviewButton || count($buttons) !== 1 || ($buttons[0]['type'] ?? null) !== 'URL'
                    || ($buttons[0]['url'] ?? null) !== WhatsappReviewLink::url()) {
                    return false;
                }
                $reviewButton = true;

                continue;
            }

            if (($component['type'] ?? '') !== 'BODY' && (str_contains(json_encode($component), '{{') || in_array($component['format'] ?? '', ['IMAGE', 'DOCUMENT', 'VIDEO', 'LOCATION']))) {
                return false;
            }
        }
        return (! WhatsappReviewLink::isTemplate($template->name) || $reviewButton) && ! preg_match('/\{\{[^0-9]/', $body['text']);
    }
}
