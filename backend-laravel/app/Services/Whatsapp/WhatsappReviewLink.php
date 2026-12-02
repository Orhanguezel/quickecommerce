<?php

namespace App\Services\Whatsapp;

final class WhatsappReviewLink
{
    public const EXAMPLE = 'ornek';

    public const TEMPLATE = 'sportoonline_shipment_delivered_v1';

    public static function url(string $reference = '{{1}}'): string
    {
        return rtrim(config('app.frontend_url'), '/').'/tr/degerlendir/'.$reference;
    }

    public static function isTemplate(string $name): bool
    {
        return $name === self::TEMPLATE;
    }
}
