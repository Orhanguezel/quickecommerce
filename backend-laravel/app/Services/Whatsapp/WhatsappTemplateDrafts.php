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
            "Merhaba,\n\n{{1}} numaralı siparişinizi aldık ✅\n\nSiparişiniz hazırlanmaya başlanmıştır.\n\nSipariş durumunuzu aşağıdaki bağlantıdan görüntüleyebilirsiniz.\n\nSPORTOONLINE'ı tercih ettiğiniz için teşekkür ederiz.",
            [self::ORDER],
        ],
        'shipment_dispatched' => [
            "Merhaba,\n\n{{1}} numaralı siparişiniz kargoya verilmiştir 📦\n\nKargo firması: {{2}}\nTakip numarası: {{3}}\n\nSiparişinizi aşağıdaki bağlantıdan görüntüleyebilirsiniz.\n\nSPORTOONLINE'ı tercih ettiğiniz için teşekkür ederiz.",
            [self::SUBORDER, ['Kargo firması', 'Yurtiçi Kargo'], ['Takip numarası', '123456789']],
        ],
        'shipment_delivered' => [
            "Merhaba,\n\n{{1}} numaralı siparişiniz teslim edilmiştir 📦\n\nTeslimatla ilgili herhangi bir sorun yaşarsanız bu mesaja yanıt vererek bizimle iletişime geçebilirsiniz.\n\nSPORTOONLINE'ı tercih ettiğiniz için teşekkür ederiz.",
            [self::SUBORDER],
        ],
        'order_cancelled' => [
            "Merhaba,\n\n{{1}} numaralı siparişiniz iptal edilmiştir.\n\nİptal nedeni: {{2}}\n\nDetayları aşağıdaki bağlantıdan görüntüleyebilirsiniz.\n\nSPORTOONLINE'ı tercih ettiğiniz için teşekkür ederiz.",
            [self::SUBORDER, ['İptal nedeni', 'Belirtilmedi.']],
        ],
        'refund_confirmed' => [
            "Merhaba,\n\n{{1}} numaralı siparişiniz için {{2}} TL tutarındaki iade işlemi tamamlanmıştır ✅\n\nÖdemeniz, bankanızın işlem sürelerine bağlı olarak hesabınıza yansıyacaktır.\n\nDetayları aşağıdaki bağlantıdan görüntüleyebilirsiniz.\n\nSPORTOONLINE'ı tercih ettiğiniz için teşekkür ederiz.",
            [self::SUBORDER, ['Tutar (para birimi hariç)', '1.249,00']],
        ],
        WhatsappFollowup::EVENT => [
            'Merhaba, Sportoonline destek ekibi olarak daha önce bize ilettiğiniz destek talebinizle ilgili size ulaşıyoruz. Talebiniz hakkında görüşmeye devam etmek için bu mesaja yanıt verebilirsiniz.',
            [],
        ],
    ];

    public function __construct(private WhatsappTemplateService $templates) {}

    private function definition(string $event): array
    {
        if ($event === 'shipment_delivered' && WhatsappReviewLink::isTemplate(config('whatsapp.events.shipment_delivered.template'))) {
            return [
                'Sportoonline siparişiniz {{1}} için {{2}} numaralı alt siparişin paketi kargo firması tarafından teslim edildi olarak bildirildi. Teslim aldığınız ürünleri değerlendirmek için aşağıdaki düğmeyi kullanabilirsiniz. Paket size ulaşmadıysa bu mesaja yanıt verebilirsiniz.',
                [self::ORDER, self::SUBORDER],
            ];
        }

        return self::DEFINITIONS[$event];
    }

    public function all(WhatsappConnection $connection): array
    {
        return array_map(fn ($event) => $this->draft($connection, $event), array_keys(self::DEFINITIONS));
    }

    public function save(WhatsappConnection $connection, string $event, string $body, string $revision): array
    {
        abort_unless(isset(self::DEFINITIONS[$event]), 404);
        $body = trim($body);
        $count = count($this->definition($event)[1]);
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
        [$default, $variables] = $this->definition($event);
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
            'button' => $this->button($event, $name),
            'header_image_url' => $this->templates->headerImageUrl($name),
            'saved_at' => $savedAt,
            'revision' => hash('sha256', json_encode([$body, $savedAt], JSON_THROW_ON_ERROR)),
        ];
    }

    private function button(string $event, string $name): ?array
    {
        if (WhatsappReviewLink::isTemplate($name)) {
            return [
                'label' => 'Siparişi Değerlendir',
                'type' => 'dynamic',
                'url' => WhatsappReviewLink::url(),
                'example_url' => WhatsappReviewLink::url(WhatsappReviewLink::EXAMPLE),
            ];
        }

        $label = config("whatsapp.events.$event.button_label");

        return $label === null ? null : [
            'label' => $label,
            'type' => 'static',
            'url' => $this->templates->legacyOrdersUrl(),
        ];
    }

    private function path(WhatsappConnection $connection, string $event): string
    {
        $account = hash('sha256', $connection->environment.':'.$connection->business_account_id);

        $file = config("whatsapp.events.$event.image_header") ? "$event-image" : $event;

        return storage_path("app/whatsapp-template-drafts/$account/$file.json");
    }
}
