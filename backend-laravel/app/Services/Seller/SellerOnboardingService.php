<?php

namespace App\Services\Seller;

use App\Models\ProductCategory;
use App\Models\SellerApplication;
use App\Models\SellerApplicationDocument;
use App\Models\SellerApplicationEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SellerOnboardingService
{
    public const MAX_DOCUMENT_BYTES = 5 * 1024 * 1024; // 5 MB

    public const ALLOWED_MIMES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    public const COMPANY_TYPES = [
        'sahis' => ['label' => 'Şahıs İşletmesi', 'business_type' => 'company'],
        'limited' => ['label' => 'Limited Şirket (Ltd. Şti.)', 'business_type' => 'company'],
        'anonim' => ['label' => 'Anonim Şirket (A.Ş.)', 'business_type' => 'company'],
        'bireysel' => ['label' => 'Bireysel Satıcı (TCKN)', 'business_type' => 'individual'],
        'diger' => ['label' => 'Diğer Ticari İşletme', 'business_type' => 'company'],
    ];

    public const SELLER_ROLES = [
        'uretici' => 'Üretici',
        'distributor' => 'Yetkili Distribütör',
        'marka_sahibi' => 'Marka Sahibi',
        'perakendeci' => 'Perakendeci / Bayi',
    ];

    public const SALES_CHANNELS = [
        'kendi_sitesi' => 'Kendi E-Ticaret Sitesi',
        'fiziksel_magaza' => 'Fiziksel Mağaza / Depo',
        'pazaryeri' => 'Diğer Pazaryerleri',
        'toptan' => 'Toptan / B2B Dağıtım',
    ];

    public function generateTrackingCode(): string
    {
        for ($i = 0; $i < 10; $i++) {
            $code = 'SO-BAS-' . strtoupper(Str::random(8));
            if (! SellerApplication::where('tracking_code', $code)->exists()) {
                return $code;
            }
        }

        return 'SO-BAS-' . strtoupper(dechex((int) (microtime(true) * 1000)));
    }

    /**
     * TR IBAN formatı (TR + 24 rakam) ve ISO-7064 Mod-97 kontrolü.
     *
     * @return array{valid: bool, normalized: ?string, message: ?string}
     */
    public function validateTurkishIban(?string $iban): array
    {
        if ($iban === null || trim($iban) === '') {
            return ['valid' => true, 'normalized' => null, 'message' => null];
        }

        $normalized = strtoupper(preg_replace('/\s+/', '', trim($iban)) ?? '');
        if (! preg_match('/^TR\d{24}$/', $normalized)) {
            return [
                'valid' => false,
                'normalized' => $normalized,
                'message' => 'TR IBAN 26 karakter (TR + 24 rakam) olmalıdır.',
            ];
        }

        // ISO-7064 Mod-97: ilk 4 karakteri sona taşı, harfleri sayıya çevir (T=29, R=27)
        $rearranged = substr($normalized, 4) . substr($normalized, 0, 4);
        $numeric = '';
        for ($i = 0; $i < strlen($rearranged); $i++) {
            $ch = $rearranged[$i];
            if (ctype_alpha($ch)) {
                $numeric .= (string) (ord($ch) - 55);
            } else {
                $numeric .= $ch;
            }
        }

        $remainder = 0;
        for ($i = 0; $i < strlen($numeric); $i++) {
            $remainder = ($remainder * 10 + (int) $numeric[$i]) % 97;
        }

        if ($remainder !== 1) {
            return [
                'valid' => false,
                'normalized' => $normalized,
                'message' => 'Geçersiz IBAN kontrol hanesi. Lütfen IBAN numaranızı kontrol edin.',
            ];
        }

        return ['valid' => true, 'normalized' => $normalized, 'message' => null];
    }

    /**
     * 10 haneli VKN veya 11 haneli TCKN doğrulaması.
     *
     * @return array{valid: bool, normalized: string, message: ?string}
     */
    public function validateTaxOrIdentityNumber(string $value, string $companyType): array
    {
        $digits = preg_replace('/\D/', '', $value) ?? '';
        $isIndividual = $companyType === 'bireysel' || $companyType === 'individual';
        $isSoleProp = $companyType === 'sahis';

        if ($isIndividual) {
            if (! $this->isValidTckn($digits)) {
                return [
                    'valid' => false,
                    'normalized' => $digits,
                    'message' => 'Bireysel başvurularda geçerli 11 haneli T.C. Kimlik Numarası girilmelidir.',
                ];
            }

            return ['valid' => true, 'normalized' => $digits, 'message' => null];
        }

        if ($isSoleProp) {
            if (strlen($digits) === 11 && $this->isValidTckn($digits)) {
                return ['valid' => true, 'normalized' => $digits, 'message' => null];
            }
            if (strlen($digits) === 10) {
                return ['valid' => true, 'normalized' => $digits, 'message' => null];
            }

            return [
                'valid' => false,
                'normalized' => $digits,
                'message' => 'Şahıs işletmesi için 10 haneli Vergi Numarası veya geçerli 11 haneli T.C. Kimlik Numarası girilmelidir.',
            ];
        }

        if (strlen($digits) !== 10) {
            return [
                'valid' => false,
                'normalized' => $digits,
                'message' => 'Şirket başvurularında 10 haneli Vergi Kimlik Numarası (VKN) girilmelidir.',
            ];
        }

        return ['valid' => true, 'normalized' => $digits, 'message' => null];
    }

    public function isValidTckn(string $digits): bool
    {
        if (! preg_match('/^[1-9]\d{10}$/', $digits)) {
            return false;
        }
        $d = array_map('intval', str_split($digits));
        $oddSum = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
        $evenSum = $d[1] + $d[3] + $d[5] + $d[7];
        $d10 = (($oddSum * 7) - $evenSum) % 10;
        if ($d10 < 0) {
            $d10 += 10;
        }
        if ($d[9] !== $d10) {
            return false;
        }
        $sum10 = array_sum(array_slice($d, 0, 10));

        return $d[10] === ($sum10 % 10);
    }

    /**
     * Başvuru belgesini yalnızca özel (public olmayan) diskte saklar ve audit kaydı açar.
     */
    public function storeDocument(
        SellerApplication $application,
        UploadedFile $file,
        string $docType,
        ?int $uploadedBy = null,
        string $actorType = 'applicant'
    ): SellerApplicationDocument {
        if (! array_key_exists($docType, SellerApplicationDocument::ALLOWED_DOC_TYPES)) {
            throw new \InvalidArgumentException('Desteklenmeyen belge türü: ' . $docType);
        }

        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());
        if (! array_key_exists($mime, self::ALLOWED_MIMES)) {
            throw new \InvalidArgumentException('Yalnızca PDF, JPG ve PNG formatındaki belgeler yüklenebilir.');
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_DOCUMENT_BYTES) {
            throw new \InvalidArgumentException('Belge boyutu en fazla 5 MB olabilir.');
        }

        $extension = self::ALLOWED_MIMES[$mime];
        $fileName = sprintf('%s_%s.%s', $docType, Str::uuid()->toString(), $extension);
        $directory = sprintf('private/seller-applications/%d', $application->id);
        $storedPath = Storage::disk('local')->putFileAs($directory, $file, $fileName);

        if (! $storedPath) {
            throw new \RuntimeException('Belge sunucuya kaydedilemedi.');
        }

        $originalName = Str::limit(
            preg_replace('/[^\p{L}\p{N}._\- ]/u', '_', (string) $file->getClientOriginalName()) ?: $fileName,
            240,
            ''
        );

        $doc = SellerApplicationDocument::create([
            'seller_application_id' => $application->id,
            'doc_type' => $docType,
            'original_name' => $originalName,
            'stored_path' => $storedPath,
            'disk' => 'local',
            'mime_type' => $mime,
            'file_size' => $size,
            'status' => SellerApplicationDocument::STATUS_PENDING,
            'uploaded_by' => $uploadedBy,
        ]);

        $this->recordEvent(
            $application,
            'document_uploaded',
            $application->status,
            $application->status,
            sprintf('%s yüklendi (%s).', $doc->docTypeLabel(), $originalName),
            $uploadedBy,
            $actorType,
            false,
            ['document_id' => $doc->id, 'doc_type' => $docType]
        );

        return $doc;
    }

    /**
     * Başvuru olayını audit geçmişine ekler.
     *
     * @param  array<string, mixed>|null  $meta
     */
    public function recordEvent(
        SellerApplication $application,
        string $eventType,
        ?int $fromStatus = null,
        ?int $toStatus = null,
        ?string $note = null,
        ?int $actorId = null,
        string $actorType = 'system',
        bool $isInternal = false,
        ?array $meta = null
    ): SellerApplicationEvent {
        return SellerApplicationEvent::create([
            'seller_application_id' => $application->id,
            'actor_id' => $actorId,
            'actor_type' => $actorType,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note,
            'is_internal' => $isInternal,
            'meta_json' => $meta,
            'created_at' => now(),
        ]);
    }

    /**
     * Şirket türüne göre beklenen belge listesini döner.
     *
     * @return array<int, array{doc_type: string, label: string, required: bool, note: string}>
     */
    public function requiredDocumentsForCompanyType(string $companyType): array
    {
        if ($companyType === 'bireysel' || $companyType === 'individual') {
            return [
                [
                    'doc_type' => 'kimlik_belgesi',
                    'label' => 'Yetkili Kimlik Fotokopisi',
                    'required' => true,
                    'note' => 'T.C. Kimlik Kartı ön yüz (yalnızca kimlik doğrulama amacıyla özel kasada saklanır).',
                ],
                [
                    'doc_type' => 'diger',
                    'label' => 'Destekleyici Belge (İsteğe Bağlı)',
                    'required' => false,
                    'note' => 'Varsa esnaf muafiyet veya satış yetki belgesi.',
                ],
            ];
        }

        $docs = [
            [
                'doc_type' => 'vergi_levhasi',
                'label' => 'Güncel Vergi Levhası',
                'required' => true,
                'note' => 'Gelir İdaresi Başkanlığı onaylı güncel vergi levhası (PDF/JPG/PNG).',
            ],
            [
                'doc_type' => 'imza_sirkuleri',
                'label' => $companyType === 'sahis' ? 'İmza Beyannamesi' : 'İmza Sirküleri',
                'required' => true,
                'note' => 'Yetkili kişi imza doğrulaması için.',
            ],
        ];

        if (in_array($companyType, ['limited', 'anonim'], true)) {
            $docs[] = [
                'doc_type' => 'ticaret_sicil',
                'label' => 'Ticaret Sicil Gazetesi / Faaliyet Belgesi',
                'required' => true,
                'note' => 'Kuruluş veya güncel ortaklık yapısını gösteren sicil kaydı.',
            ];
        }

        $docs[] = [
            'doc_type' => 'marka_yetki',
            'label' => 'Marka Tescil / Yetkili Satıcı Belgesi (İsteğe Bağlı)',
            'required' => false,
            'note' => 'Üretici, distribütör veya yetkili satıcı olduğunuz markalar için önerilir.',
        ];

        return $docs;
    }

    /**
     * Başvuru formu için güncel SportoOnline kök kategorilerini ve kurumsal seçenekleri döner.
     *
     * @return array<string, mixed>
     */
    public function getOnboardingOptions(): array
    {
        $categories = ProductCategory::query()
            ->whereNull('parent_id')
            ->where('status', 1)
            ->orderBy('display_order')
            ->orderBy('category_name')
            ->get(['id', 'category_name', 'category_slug'])
            ->map(fn (ProductCategory $cat) => [
                'id' => (int) $cat->id,
                'name' => $cat->category_name,
                'slug' => $cat->category_slug,
            ])
            ->values()
            ->all();

        $companyTypes = [];
        foreach (self::COMPANY_TYPES as $key => $meta) {
            $companyTypes[] = [
                'value' => $key,
                'label' => $meta['label'],
                'business_type' => $meta['business_type'],
                'documents' => $this->requiredDocumentsForCompanyType($key),
            ];
        }

        $sellerRoles = [];
        foreach (self::SELLER_ROLES as $key => $label) {
            $sellerRoles[] = ['value' => $key, 'label' => $label];
        }

        $salesChannels = [];
        foreach (self::SALES_CHANNELS as $key => $label) {
            $salesChannels[] = ['value' => $key, 'label' => $label];
        }

        return [
            'categories' => $categories,
            'company_types' => $companyTypes,
            'seller_roles' => $sellerRoles,
            'sales_channels' => $salesChannels,
            'document_types' => SellerApplicationDocument::ALLOWED_DOC_TYPES,
            'max_document_mb' => 5,
            'allowed_extensions' => ['pdf', 'jpg', 'jpeg', 'png'],
            'standards' => [
                'commission' => 'Komisyon oranları ürün kategorisine göre belirlenir ve mağaza aktivasyonu öncesinde satıcı sözleşmesinde açıkça paylaşılır.',
                'payout' => 'Ödemeler iyzico Pazaryeri alt üye işyeri altyapısı üzerinden tahsil edilir; sipariş teslimatı ve yasal cayma/onay süreci tamamlandığında tanımlı IBAN hesabınıza aktarılır.',
                'shipping_returns' => 'Satıcılar kargolama termin süresine, faturalı ve orijinal ürün gönderimine ve 6502 sayılı Tüketicinin Korunması Hakkında Kanun kapsamındaki iade süreçlerine uymakla yükümlüdür.',
                'review_process' => 'Başvurular operasyon ekibi tarafından belge ve kategori uygunluğu açısından incelenir; eksik belge varsa takip ekranı üzerinden tamamlanabilir.',
            ],
        ];
    }

    /**
     * Satıcı onboarding dönüşüm KPI metrikleri (yalnızca gerçek veritabanı kayıtlarından).
     *
     * @return array<string, mixed>
     */
    public function computeFunnelMetrics(int $days = 90): array
    {
        $days = max(1, min(365, $days));
        $since = now()->subDays($days);

        $statusRows = DB::table('seller_applications')
            ->where('created_at', '>=', $since)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->get();

        $byStatus = [];
        $totalApplications = 0;
        foreach (SellerApplication::STATUS_META as $code => $meta) {
            $byStatus[$meta['key']] = 0;
        }
        foreach ($statusRows as $row) {
            $key = SellerApplication::STATUS_META[(int) $row->status]['key'] ?? 'unknown';
            $count = (int) $row->total;
            $byStatus[$key] = $count;
            $totalApplications += $count;
        }

        $approvedCount = $byStatus['approved'] ?? 0;
        $approvalRate = $totalApplications > 0
            ? round(($approvedCount / $totalApplications) * 100, 1)
            : 0.0;

        $reviewedApps = DB::table('seller_applications')
            ->where('created_at', '>=', $since)
            ->whereNotNull('reviewed_at')
            ->get(['created_at', 'reviewed_at']);

        $avgReviewHours = null;
        if ($reviewedApps->count() > 0) {
            $totalMinutes = 0;
            foreach ($reviewedApps as $item) {
                $start = strtotime((string) $item->created_at);
                $end = strtotime((string) $item->reviewed_at);
                if ($start && $end && $end >= $start) {
                    $totalMinutes += ($end - $start) / 60;
                }
            }
            $avgReviewHours = round(($totalMinutes / $reviewedApps->count()) / 60, 1);
        }

        $approvedUserIds = DB::table('seller_applications')
            ->where('created_at', '>=', $since)
            ->where('status', SellerApplication::STATUS_APPROVED)
            ->pluck('user_id')
            ->filter()
            ->unique()
            ->values();

        $sellersWithStore = 0;
        $sellersWithProduct = 0;
        $sellersWithOrder = 0;

        if ($approvedUserIds->isNotEmpty() && DB::getSchemaBuilder()->hasTable('stores')) {
            $storeRows = DB::table('stores')
                ->whereIn('store_seller_id', $approvedUserIds)
                ->get(['id', 'store_seller_id']);

            $sellersWithStore = $storeRows->pluck('store_seller_id')->unique()->count();
            $storeIds = $storeRows->pluck('id')->all();

            if (! empty($storeIds) && DB::getSchemaBuilder()->hasTable('products')) {
                $productStoreIds = DB::table('products')
                    ->whereIn('store_id', $storeIds)
                    ->whereNull('deleted_at')
                    ->distinct()
                    ->pluck('store_id')
                    ->all();
                $sellersWithProduct = $storeRows
                    ->whereIn('id', $productStoreIds)
                    ->pluck('store_seller_id')
                    ->unique()
                    ->count();
            }

            if (! empty($storeIds) && DB::getSchemaBuilder()->hasTable('orders')) {
                $orderStoreIds = DB::table('orders')
                    ->whereIn('store_id', $storeIds)
                    ->distinct()
                    ->pluck('store_id')
                    ->all();
                $sellersWithOrder = $storeRows
                    ->whereIn('id', $orderStoreIds)
                    ->pluck('store_seller_id')
                    ->unique()
                    ->count();
            }
        }

        return [
            'period_days' => $days,
            'total_applications' => $totalApplications,
            'by_status' => $byStatus,
            'approval_rate_pct' => $approvalRate,
            'avg_review_hours' => $avgReviewHours,
            'funnel' => [
                'submitted' => $totalApplications,
                'approved' => $approvedCount,
                'store_created' => $sellersWithStore,
                'first_product_listed' => $sellersWithProduct,
                'first_sale_completed' => $sellersWithOrder,
            ],
        ];
    }
}
