<?php

namespace App\Services\Whatsapp;

use App\Models\WhatsappConnection;
use App\Models\WhatsappMessage;
use App\Services\AdminNotifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Chat\app\Services\AiChatService;
use Throwable;

final class WhatsappAiReply
{
    public const REPLY = 'ai_reply';
    public const HANDOFF = 'ai_handoff';
    private const MAX_DELAY_MINUTES = 5;

    public function __construct(
        private AiChatService $chat,
        private WhatsappCatalogReply $catalog,
        private WhatsappConsentService $consents,
        private WhatsappMessageRecorder $recorder,
    ) {}

    public static function enabled(): bool
    {
        return config('whatsapp.enabled') && self::since() !== null
            && WhatsappAiSupportAlert::phone() !== null && com_option_get('com_ai_chat_enabled') === 'on';
    }

    private static function since(): ?int
    {
        $value = config('whatsapp.ai_replies_since');
        $timestamp = is_string($value) ? strtotime($value) : false;

        return $timestamp !== false && $timestamp <= now()->timestamp ? $timestamp : null;
    }

    public function record(WhatsappConnection $connection, WhatsappMessage $inbound): bool
    {
        if (! self::enabled() || ! $connection->enabled || ($inbound->payload['type'] ?? null) !== 'text') {
            return false;
        }
        if (! $this->isFreshText($inbound) || $this->consents->blocked($inbound->recipient) || $this->humanInCharge($inbound)) {
            return true;
        }

        $text = (string) data_get($inbound->payload, 'text.body');
        $handoff = $this->chat->wantsHumanSupport($text);
        $expires = Carbon::createFromTimestamp((int) $inbound->payload['timestamp'], now()->timezone)->addMinutes(self::MAX_DELAY_MINUTES);
        $message = WhatsappMessage::createOrFirst(['event_key' => $this->eventKey($inbound)], [
            'id' => (string) Str::uuid(),
            'connection_id' => $connection->id,
            'connection_version' => $connection->version,
            'event_type' => $handoff ? self::HANDOFF : self::REPLY,
            'recipient' => $inbound->recipient,
            'payload' => ['inbound_id' => $inbound->id, 'reply_to' => $inbound->provider_message_id, 'human_requested' => $handoff],
            'status' => 'pending',
            'expires_at' => $expires,
            'next_attempt_at' => $handoff ? now() : now()->addSeconds(3),
        ]);
        if ($message->wasRecentlyCreated) {
            $this->recorder->queue($message->id, $message->next_attempt_at);
        }

        return true;
    }

    public function gate(WhatsappMessage $message, WhatsappConnection $connection): ?string
    {
        if (! self::enabled()) {
            return 'ai_replies_disabled';
        }
        $inbound = $this->inbound($message);
        if (! $inbound || $inbound->connection_version !== $connection->version
            || $message->event_key !== $this->eventKey($inbound) || ! $this->isFreshText($inbound)) {
            return 'invalid_ai_inbound';
        }
        if ($this->humanInCharge($inbound, $message->id)) {
            return 'human_support_active';
        }
        if ($message->event_type === self::REPLY) {
            $latest = $this->thread($inbound)->where('direction', 'inbound')
                ->orderByDesc('provider_at')->orderByDesc('created_at')->orderByDesc('id')->value('id');
            if ($latest !== $inbound->id) {
                return 'newer_customer_message';
            }
        }

        return null;
    }

    public function prepare(string $id, WhatsappSender $sender): void
    {
        $message = WhatsappMessage::whereKey($id)->whereIn('event_type', [self::REPLY, self::HANDOFF])
            ->whereIn('status', ['pending', 'retry_wait'])->where('next_attempt_at', '<=', now())->first();
        if (! $message || filled($message->payload['body'] ?? null)) {
            return;
        }

        Cache::lock('whatsapp-ai-reply:'.$id, 30)->get(function () use ($id, $sender) {
            $message = WhatsappMessage::find($id);
            if (! $message || ! in_array($message->status, ['pending', 'retry_wait'], true)
                || filled($message->payload['body'] ?? null)) {
                return;
            }
            $connection = WhatsappConnection::find($message->connection_id);
            if (! $connection || $sender->gate($message, $connection) !== null || ! ($inbound = $this->inbound($message))) {
                return;
            }

            $answer = null;
            $catalogReply = null;
            if ($message->event_type === self::REPLY) {
                $text = $this->cleanText((string) data_get($inbound->payload, 'text.body'));
                $searchText = $this->chat->withoutHumanSupportDecline($text);
                try {
                    $previousQuery = $this->catalog->isFollowup($searchText) ? $this->previousCatalogQuery($inbound) : null;
                    $catalogReply = $this->catalog->answer($searchText, $previousQuery);
                } catch (Throwable $error) {
                    logger()->warning('whatsapp_catalog_lookup_unavailable', ['message_id' => $id, 'exception_type' => $error::class]);
                }

                try {
                    if ($catalogReply['direct'] ?? false) {
                        $answer = $catalogReply['text'];
                    } else {
                        $history = $this->history($inbound);
                        $answer = $this->chat->answerForWhatsapp(
                            $text, $catalogReply ? array_slice($history, -2) : $history, $catalogReply['text'] ?? null
                        );
                    }
                } catch (Throwable $error) {
                    logger()->warning('whatsapp_ai_reply_unavailable', ['message_id' => $id, 'exception_type' => $error::class]);
                }
                if (! $answer && $catalogReply !== null) {
                    $answer = $catalogReply['text'];
                } elseif (! $answer && $searchText !== $text) {
                    $answer = 'Buradan yardımcı olayım. Sorunuzu biraz daha ayrıntılı yazar mısınız?';
                }
            }

            $phone = WhatsappAiSupportAlert::phone();
            if (! $phone) {
                return;
            }
            $humanUrl = 'https://wa.me/'.ltrim($phone, '+');
            $payload = $message->payload;
            if (isset($catalogReply['query'])) {
                $payload['catalog_query'] = $catalogReply['query'];
            }
            $payload['body'] = $answer
                ? "Sportoonline yapay zekâ asistanı\n\n".str_replace(['\\r\\n', '\\n'], "\n", $answer)
                : "Bu konuda destek ekibimiz yardımcı olabilir. Talebinizi bu sohbetten takip edebilir veya {$humanUrl} üzerinden ekibimize doğrudan ulaşabilirsiniz.";
            $message->update(['payload' => $payload, 'event_type' => $answer ? self::REPLY : self::HANDOFF]);

            if (! $answer) {
                try {
                    AdminNotifier::notifyPrimarySiteAdmin('WhatsApp destek talebi', 'WhatsApp gelen kutusunda insan desteği bekleyen bir konuşma var.', [
                        'type' => 'whatsapp_live_support', 'message_id' => $inbound->id, 'screen' => 'whatsapp',
                    ]);
                } catch (Throwable $error) {
                    logger()->warning('whatsapp_ai_handoff_notification_unavailable', ['message_id' => $id, 'exception_type' => $error::class]);
                }
            }
        });
    }

    private function inbound(WhatsappMessage $message): ?WhatsappMessage
    {
        return WhatsappMessage::where([
            'id' => $message->payload['inbound_id'] ?? null,
            'connection_id' => $message->connection_id,
            'recipient' => $message->recipient,
            'direction' => 'inbound',
        ])->first();
    }

    private function isFreshText(WhatsappMessage $inbound): bool
    {
        $since = self::since();
        $timestamp = $inbound->payload['timestamp'] ?? null;
        $text = data_get($inbound->payload, 'text.body');

        return $since !== null && is_numeric($timestamp) && (int) $timestamp >= $since
            && (int) $timestamp > now()->subMinutes(self::MAX_DELAY_MINUTES)->timestamp
            && (int) $timestamp <= now()->addSeconds(30)->timestamp
            && ($inbound->payload['type'] ?? null) === 'text' && is_string($text) && trim($text) !== '';
    }

    private function eventKey(WhatsappMessage $inbound): string
    {
        return 'ai:'.hash('sha256', $inbound->id);
    }

    private function thread(WhatsappMessage $message): \Illuminate\Database\Eloquent\Builder
    {
        return WhatsappMessage::where('connection_id', $message->connection_id)->where('recipient', $message->recipient);
    }

    private function humanInCharge(WhatsappMessage $inbound, ?string $exceptId = null): bool
    {
        return $this->holds($inbound, $exceptId) !== [];
    }

    private function holds(WhatsappMessage $anchor, ?string $exceptId = null, bool $lock = false): array
    {
        $recent = $this->thread($anchor)->where('direction', 'outbound')->where('created_at', '>', now()->subHours(24))
            ->when($exceptId, fn ($query) => $query->where('id', '<>', $exceptId))
            ->whereNotIn('status', ['failed', 'suppressed'])
            ->where(fn ($query) => $query->where('event_type', self::HANDOFF)
                ->orWhere(fn ($staff) => $staff->whereNotNull('actor_id')->whereIn('event_type', ['reply', 'media', WhatsappFollowup::EVENT])))
            ->latest()->orderByDesc('id')->when($lock, fn ($query) => $query->lockForUpdate())->get()
            ->reject(fn ($row) => isset($row->payload['ai_resumed']));
        $ids = $recent->where('event_type', self::HANDOFF)->pluck('payload.inbound_id')->filter();
        $requests = $ids->isEmpty() ? [] : $this->thread($anchor)->where('direction', 'inbound')->whereKey($ids->all())
            ->get()->filter(fn ($row) => $this->chat->wantsHumanSupport((string) data_get($row->payload, 'text.body')))
            ->keyBy('id')->all();

        return $recent->filter(fn ($row) => $row->event_type !== self::HANDOFF ||
            (($row->payload['human_requested'] ?? null) !== false && isset($requests[$row->payload['inbound_id'] ?? ''])))
            ->values()->all();
    }

    private function describe(array $holds): ?array
    {
        if (!$holds) return null;

        return [
            'reason' => $holds[0]->event_type === self::HANDOFF ? 'requested' : 'staff',
            'until' => $holds[0]->created_at->copy()->addHours(24)->toIso8601String(),
            'version' => hash('sha256', implode(',', array_map(fn ($row) => $row->id, $holds))),
        ];
    }

    public function pause(WhatsappMessage $anchor): ?array
    {
        return $this->describe($this->holds($anchor));
    }

    public function resume(WhatsappMessage $anchor, string $version, string $actor): void
    {
        DB::transaction(function () use ($anchor, $version, $actor) {
            $connection = WhatsappConnection::current();
            abort_unless($connection?->id === $anchor->connection_id && $connection->enabled && self::enabled()
                && $connection->subscribed && ($connection->health['connected'] ?? false)
                && ($connection->health['messaging_status'] ?? null) === 'AVAILABLE'
                && $connection->checked_at?->gte(now()->subMinutes(config('whatsapp.health_ttl_minutes')))
                && !$this->consents->blocked($anchor->recipient), 422, 'Bu konuşmada otomatik yanıt kullanılamıyor.');
            $holds = $this->holds($anchor, null, true);
            abort_unless(($this->describe($holds)['version'] ?? null) === $version, 409, 'Konuşma değişti. Güncel durumu kontrol edin.');
            // A reply queued before staff took over must not wake up after release.
            $this->thread($anchor)->whereIn('event_type', [self::REPLY, self::HANDOFF])
                ->whereIn('status', ['pending', 'retry_wait'])
                ->update(['status' => 'suppressed', 'reason' => 'human_support_active']);
            foreach ($holds as $row) {
                $payload = $row->payload;
                $payload['ai_resumed'] = ['at' => now()->toIso8601String(), 'by' => $actor];
                WhatsappMessage::withoutTimestamps(fn () => $row->update(['payload' => $payload]));
            }
        });
    }

    private function history(WhatsappMessage $inbound): array
    {
        return $this->thread($inbound)->where('created_at', '>=', now()->subHours(24))->where('id', '<>', $inbound->id)
            ->where(fn ($query) => $query->where('direction', 'inbound')
                ->orWhere(fn ($sent) => $sent->whereIn('event_type', [self::REPLY, 'reply'])
                    ->whereIn('status', ['accepted', 'sent', 'delivered', 'read'])))
            ->latest('created_at')->orderByDesc('id')->limit(6)->get()->reverse()
            ->map(function (WhatsappMessage $message) {
                $body = $message->direction === 'inbound' ? data_get($message->payload, 'text.body') : ($message->payload['body'] ?? null);

                return is_string($body) && filled($body) ? ['role' => $message->direction === 'inbound' ? 'user' : 'assistant', 'content' => $this->cleanText($body)] : null;
            })->filter()->values()->all();
    }

    private function previousCatalogQuery(WhatsappMessage $inbound): ?string
    {
        if (! $inbound->provider_at) {
            return null;
        }
        $window = [$inbound->provider_at->copy()->subHour(), $inbound->provider_at];
        $previous = $this->thread($inbound)->where('direction', 'inbound')
            ->where('id', '<>', $inbound->id)->whereBetween('provider_at', $window)
            ->orderByDesc('provider_at')->orderByDesc('created_at')->orderByDesc('id')
            ->limit(8)->get(['id', 'payload'])
            ->first(fn (WhatsappMessage $row) => ! $this->catalog->isFollowup(
                $this->chat->withoutHumanSupportDecline((string) data_get($row->payload, 'text.body'))
            ));
        if (! $previous) {
            return null;
        }

        $previousText = $this->cleanText((string) data_get($previous->payload, 'text.body'));
        $query = $this->catalog->productQueryFromQuestion($this->chat->withoutHumanSupportDecline($previousText));
        if ($query !== null) {
            return $query;
        }

        $catalogReply = $this->thread($inbound)->where('direction', 'outbound')->where('event_type', self::REPLY)
            ->whereIn('status', ['accepted', 'sent', 'delivered', 'read'])
            ->whereBetween('created_at', [$inbound->created_at->copy()->subHour(), $inbound->created_at])->latest('created_at')->orderByDesc('id')
            ->limit(8)->get(['payload'])
            ->first(fn (WhatsappMessage $row) => ($row->payload['inbound_id'] ?? null) === $previous->id);

        return $catalogReply?->payload['catalog_query'] ?? null;
    }

    private function cleanText(string $text): string
    {
        $text = mb_substr($text, 0, 1600);

        return preg_replace([
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu',
            '/(?<!\pL)\+?\d(?:[ ().\-]*\d){6,}(?!\pL)/u',
            '/((?:doğrulama|onay|güvenlik|OTP)\s*(?:kodu|kodum|kod)?\s*[:=]?\s*)\d{4,8}/iu',
        ], ['[e-posta]', '[numara]', '$1[kod]'], $text) ?? $text;
    }
}
