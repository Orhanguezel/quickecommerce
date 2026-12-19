<?php

namespace App\Services\Whatsapp;

use App\Models\WhatsappConnection;
use App\Models\WhatsappMessage;
use Illuminate\Support\Str;

final class WhatsappAiSupportAlert
{
    public const EVENT = 'ai_support_admin';

    public function __construct(
        private WhatsappTemplateService $templates,
        private WhatsappMessageRecorder $recorder,
    ) {}

    public static function phone(): ?string
    {
        $phone = config('whatsapp.ai_support_admin_phone');

        return is_string($phone) && preg_match('/^\+[1-9]\d{7,14}$/D', $phone) ? $phone : null;
    }

    public static function eventKey(int $conversationId): string
    {
        return hash('sha256', app()->environment().':'.self::EVENT.':'.$conversationId);
    }

    public function record(int $conversationId): ?WhatsappMessage
    {
        if (! config('whatsapp.enabled') || ! ($phone = self::phone()) || ! ($connection = WhatsappConnection::current())) {
            return null;
        }
        $template = $this->template($connection);
        if (! $template) {
            return null;
        }

        $message = WhatsappMessage::createOrFirst(['event_key' => self::eventKey($conversationId)], [
            'id' => (string) Str::uuid(),
            'connection_id' => $connection->id,
            'connection_version' => $connection->version,
            'event_type' => self::EVENT,
            'recipient' => $phone,
            'template_name' => $template->name,
            'language' => 'tr',
            'payload' => [
                'parameters' => [(string) $conversationId],
                'template_hash' => $template->content_hash,
                'body' => 'Yeni canlı destek talebi. Konuşma #'.$conversationId,
            ],
            'status' => 'pending',
            'expires_at' => now()->addMinutes(30),
            'next_attempt_at' => now(),
        ]);
        if ($message->wasRecentlyCreated) {
            $this->recorder->queue($message->id);
        }

        return $message;
    }

    public function status(): array
    {
        $connection = WhatsappConnection::current();
        $phone = self::phone();
        $approved = $connection && $this->template($connection);
        $ready = $approved && $phone && config('whatsapp.enabled') && $connection->enabled && $connection->subscribed
            && ($connection->health['connected'] ?? false)
            && ($connection->health['messaging_status'] ?? null) === 'AVAILABLE'
            && $connection->checked_at?->gte(now()->subMinutes(config('whatsapp.health_ttl_minutes')))
            && ! app(WhatsappConsentService::class)->blocked($phone);

        return ['phone' => $phone, 'template_approved' => (bool) $approved, 'ready' => (bool) $ready];
    }

    private function template(WhatsappConnection $connection): ?object
    {
        return $this->templates->approved($connection->id, config('whatsapp.ai_support_admin_template'), 1);
    }
}
