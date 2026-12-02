<?php

namespace App\Services\Whatsapp;

use App\Models\WhatsappConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

final class WhatsappTemplateDrafts
{
    private const CUSTOMER = ['Müşteri adı', 'Deniz'];
    private const ORDER = ['Sipariş numarası', '12345'];
    private const SUBORDER = ['Alt sipariş numarası', '12346'];
    private const AMOUNT = ['Tutar', '1.249,00 TL'];

    private const DEFINITIONS = [
        'payment_confirmed' => [
            'Merhaba {{1}}, {{2}} numaralı siparişiniz için {{3}} tutarındaki ödemeniz alındı. Sipariş durumunu hesabınızdan takip edebilirsiniz.',
            [self::CUSTOMER, self::ORDER, self::AMOUNT],
        ],
        'cod_order_accepted' => [
            'Merhaba {{1}}, {{2}} numaralı kapıda ödemeli siparişiniz alındı. Teslimat sırasında {{3}} ödemeniz gerekir. Sipariş durumunu hesabınızdan takip edebilirsiniz.',
            [self::CUSTOMER, self::ORDER, self::AMOUNT],
        ],
        'shipment_dispatched' => [
            'Sportoonline siparişiniz {{1}} için {{2}} numaralı alt siparişin paketi {{3}} kargo firmasına teslim edildi. Gönderinizi {{4}} takip numarasıyla kargo firmasından takip edebilirsiniz.',
            [self::ORDER, self::SUBORDER, ['Kargo firması', 'Yurtiçi Kargo'], ['Takip numarası', '123456789']],
        ],
        'shipment_delivered' => [
            'Sportoonline siparişiniz {{1}} için {{2}} numaralı alt siparişin paketi kargo firması tarafından teslim edildi olarak bildirildi. Teslim aldığınız ürünleri değerlendirmek için aşağıdaki düğmeyi kullanabilirsiniz. Paket size ulaşmadıysa bu mesaja yanıt verebilirsiniz.',
            [self::ORDER, self::SUBORDER],
        ],
        'order_cancelled' => [
            'Sportoonline siparişiniz {{1}} içinde yer alan {{2}} numaralı alt sipariş iptal edildi. Siparişinizin güncel durumunu hesabınızdan kontrol edebilirsiniz.',
            [self::ORDER, self::SUBORDER],
        ],
        'refund_confirmed' => [
            'Sportoonline siparişiniz {{1}} için {{2}} tutarındaki iade ödeme sağlayıcısı tarafından işlendi. Hesabınıza yansıma süresi bankanıza bağlıdır.',
            [self::ORDER, self::AMOUNT],
        ],
        WhatsappFollowup::EVENT => [
            'Merhaba, Sportoonline destek ekibi olarak daha önce bize ilettiğiniz destek talebinizle ilgili size ulaşıyoruz. Talebiniz hakkında görüşmeye devam etmek için bu mesaja yanıt verebilirsiniz.',
            [],
        ],
    ];

    public function all(WhatsappConnection $connection): array
    {
        return array_map(fn ($event) => $this->draft($connection, $event), array_keys(self::DEFINITIONS));
    }

    public function save(WhatsappConnection $connection, string $event, string $body, string $revision): array
    {
        abort_unless(isset(self::DEFINITIONS[$event]), 404);
        $body = trim($body);
        $count = count(self::DEFINITIONS[$event][1]);
        preg_match_all('/\{\{([1-9][0-9]*)\}\}/', $body, $matches);
        $rest = preg_replace('/\{\{[1-9][0-9]*\}\}/', '', $body);
        if ($body === '' || $matches[1] !== ($count ? array_map('strval', range(1, $count)) : []) || strpbrk($rest, '{}') !== false) {
            throw ValidationException::withMessages(['body' => 'Numaralı alanları birer kez ve gösterilen sırayla kullanın.']);
        }

        $path = $this->path($connection, $event);

        return Cache::lock('whatsapp-draft:'.hash('sha256', $path), 10)->block(3, function () use ($connection, $event, $body, $revision, $path) {
            $existing = $this->draft($connection, $event);
            abort_unless(hash_equals($existing['revision'], $revision), 409, 'Taslak başka bir oturumda değişti. Güncel sürümü yükleyin.');
            if ($existing['body'] === $body) {
                return $existing;
            }

            File::ensureDirectoryExists(dirname($path), 0700, true);
            File::replace($path, json_encode(['body' => $body, 'saved_at' => now()->toISOString()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 0600);

            return $this->draft($connection, $event);
        });
    }

    private function draft(WhatsappConnection $connection, string $event): array
    {
        [$default, $variables] = self::DEFINITIONS[$event];
        $path = $this->path($connection, $event);
        $stored = File::isFile($path) ? json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR) : [];
        $body = $stored['body'] ?? $default;
        $savedAt = $stored['saved_at'] ?? null;
        $name = $event === WhatsappFollowup::EVENT ? config('whatsapp.support_followup_template') : config("whatsapp.events.$event.template");

        return [
            'event' => $event,
            'name' => $name,
            'body' => $body,
            'variables' => array_map(fn ($variable) => ['label' => $variable[0], 'sample' => $variable[1]], $variables),
            'button' => $this->button($event),
            'saved_at' => $savedAt,
            'revision' => hash('sha256', json_encode([$body, $savedAt], JSON_THROW_ON_ERROR)),
        ];
    }

    private function button(string $event): ?array
    {
        if ($event === 'shipment_delivered') {
            return [
                'label' => 'Siparişi Değerlendir',
                'type' => 'dynamic',
                'url' => WhatsappReviewLink::url(),
                'example_url' => WhatsappReviewLink::url(WhatsappReviewLink::EXAMPLE),
            ];
        }

        $label = match ($event) {
            'shipment_dispatched' => 'Siparişi Takip Et',
            'cod_order_accepted', 'order_cancelled', 'refund_confirmed' => 'Siparişlerimi Gör',
            default => null,
        };

        return $label === null ? null : [
            'label' => $label,
            'type' => 'static',
            'url' => rtrim(config('app.frontend_url'), '/').'/tr/siparislerim',
        ];
    }

    private function path(WhatsappConnection $connection, string $event): string
    {
        $account = hash('sha256', $connection->environment.':'.$connection->business_account_id);

        return storage_path("app/whatsapp-template-drafts/$account/$event.json");
    }
}
