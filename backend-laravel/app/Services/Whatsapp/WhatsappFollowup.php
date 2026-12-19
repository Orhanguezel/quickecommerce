<?php

namespace App\Services\Whatsapp;

use App\Models\WhatsappConnection;
use App\Models\WhatsappMessage;

final class WhatsappFollowup
{
    public const EVENT = 'support_followup';

    public function __construct(private WhatsappTemplateService $templates) {}

    public function latestInbound(WhatsappConnection $connection, string $recipient): ?WhatsappMessage
    {
        return WhatsappMessage::where([
            'connection_id' => $connection->id, 'connection_version' => $connection->version,
            'recipient' => $recipient, 'direction' => 'inbound',
        ])->whereNotNull('provider_at')->latest('provider_at')->latest()->orderByDesc('id')->first();
    }

    public function key(WhatsappMessage $incoming): string
    {
        return self::EVENT.':'.$incoming->id;
    }

    public function template(WhatsappConnection $connection): ?object
    {
        $template = $this->templates->approved($connection->id, config('whatsapp.support_followup_template'), 0);

        return $template && trim($this->body($template)) !== '' ? $template : null;
    }

    public function body(object $template): string
    {
        return collect(json_decode($template->components, true))->firstWhere('type', 'BODY')['text'] ?? '';
    }
}
