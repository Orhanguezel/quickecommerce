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

    public function headerImageUrl(string $name): ?string
    {
        if (! ($this->eventSpec($name)['image_header'] ?? false)) {
            return null;
        }

        $frontend = rtrim((string) config('app.frontend_url'), '/');

        return str_starts_with($frontend, 'https://') ? $frontend.'/tr/whatsapp/order-header.jpg?v=2' : null;
    }

    public function legacyOrdersUrl(): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/tr/hesabim/siparislerim';
    }

    public function buttonPreview(object $template): ?array
    {
        $buttons = collect(json_decode($template->components, true))->firstWhere('type', 'BUTTONS')['buttons'] ?? [];
        $button = collect($buttons)->firstWhere('type', 'URL');
        if (! is_string($button['url'] ?? null) || ! str_starts_with($button['url'], 'https://')) {
            return null;
        }

        return [
            'label' => $button['text'] ?? 'Bağlantıyı aç',
            'url' => WhatsappReviewLink::isTemplate($template->name) ? WhatsappReviewLink::url(WhatsappReviewLink::EXAMPLE) : $button['url'],
        ];
    }

    private function eventSpec(string $template): array
    {
        return collect(config('whatsapp.events'))->firstWhere('template', $template) ?? [];
    }

    private function matches(object $template, int $count): bool
    {
        $spec = $this->eventSpec($template->name);
        if ($template->category !== 'UTILITY' || ($spec['parameters'] ?? $count) !== $count) {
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
        if ($numbers !== ($count ? range(1, $count) : []) || preg_match('/\{\{[^0-9]/', $body['text'])) {
            return false;
        }

        $review = WhatsappReviewLink::isTemplate($template->name);
        $image = $this->headerImageUrl($template->name);
        if (($spec['image_header'] ?? false) && ! $image) {
            return false;
        }
        $expectedButton = $spec['button_label'] ?? null;
        $foundButton = false;
        $foundHeader = false;
        foreach ($components as $component) {
            $type = $component['type'] ?? '';
            if ($type === 'BODY') {
                continue;
            }

            if ($image && $type === 'HEADER') {
                if ($foundHeader || ($component['format'] ?? null) !== 'IMAGE') {
                    return false;
                }
                $foundHeader = true;

                continue;
            }

            if ($type === 'BUTTONS' && ($review || $image)) {
                $buttons = $component['buttons'] ?? [];
                $url = $buttons[0]['url'] ?? null;
                if ($foundButton || count($buttons) !== 1 || ($buttons[0]['type'] ?? null) !== 'URL') {
                    return false;
                }
                if ($review ? $url !== WhatsappReviewLink::url() : (
                    ! $expectedButton || ($buttons[0]['text'] ?? null) !== $expectedButton || ! in_array($url, [
                        $this->legacyOrdersUrl(),
                        rtrim((string) config('app.frontend_url'), '/').'/tr/siparislerim',
                    ], true)
                )) {
                    return false;
                }
                $foundButton = true;

                continue;
            }

            if (str_contains(json_encode($component), '{{') || in_array($component['format'] ?? '', ['IMAGE', 'DOCUMENT', 'VIDEO', 'LOCATION'])) {
                return false;
            }
        }

        return (! $image || $foundHeader) && (! ($review || $expectedButton) || $foundButton);
    }
}
