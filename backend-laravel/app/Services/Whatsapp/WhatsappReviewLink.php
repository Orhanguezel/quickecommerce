<?php

namespace App\Services\Whatsapp;

final class WhatsappReviewLink
{
    public const EXAMPLE = 'ornek';

    public static function url(string $reference = '{{1}}'): string
    {
        return rtrim(config('app.frontend_url'), '/').'/tr/degerlendir/'.$reference;
    }

    public static function isTemplate(string $name): bool
    {
        return $name === config('whatsapp.events.shipment_delivered.template');
    }
}
