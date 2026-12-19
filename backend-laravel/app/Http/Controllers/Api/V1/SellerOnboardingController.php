<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SellerApplication;
use App\Models\SellerApplicationDocument;
use App\Services\Seller\SellerOnboardingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SellerOnboardingController extends Controller
{
    public function __construct(
        private readonly SellerOnboardingService $onboardingService,
    ) {
    }

    /**
     * GET /api/v1/seller/onboarding/options
     * Güncel SportoOnline kök kategorileri, şirket türleri, belge listesi ve şeffaf pazaryeri standartları.
     */
    public function options(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->onboardingService->getOnboardingOptions(),
        ]);
    }

    /**
     * POST /api/v1/seller/onboarding/status
     * Takip kodu + e-posta eşleşmesi ile başvuru durumu ve dışa açık işlem geçmişi.
     * Hassas alanlar (IBAN, VKN/TCKN) maskelenir; admin iç notları (internal_note / is_internal) asla döndürülmez.
     */
    public function checkStatus(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'tracking_code' => ['required', 'string', 'max:32'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'errors' => $validator->errors()], 422);
        }

        $application = $this->findVerifiedApplication(
            (string) $request->input('tracking_code'),
            (string) $request->input('email')
        );

        if (! $application) {
            return response()->json([
                'status' => false,
                'message' => 'Takip kodu ve e-posta ile eşleşen bir satıcı başvurusu bulunamadı.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $this->serializePublicStatus($application),
        ]);
    }

    /**
     * POST /api/v1/seller/onboarding/documents
     * Başvuru sonrası veya eksik belge aşamasında güvenli belge yükleme (özel disk, MIME + 5MB sınırı).
     */
    public function uploadDocument(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'tracking_code' => ['required', 'string', 'max:32'],
            'email' => ['required', 'email', 'max:255'],
            'doc_type' => ['required', 'string', 'in:' . implode(',', array_keys(SellerApplicationDocument::ALLOWED_DOC_TYPES))],
            'file' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'errors' => $validator->errors()], 422);
        }

        $application = $this->findVerifiedApplication(
            (string) $request->input('tracking_code'),
            (string) $request->input('email')
        );

        if (! $application) {
            return response()->json([
                'status' => false,
                'message' => 'Başvuru doğrulanamadı.',
            ], 404);
        }

        if (! in_array((int) $application->status, [
            SellerApplication::STATUS_PENDING,
            SellerApplication::STATUS_UNDER_REVIEW,
            SellerApplication::STATUS_MISSING_DOCS,
            SellerApplication::STATUS_RESUBMITTED,
        ], true)) {
            return response()->json([
                'status' => false,
                'message' => 'Bu aşamadaki başvuruya yeni belge yüklenemez.',
            ], 422);
        }

        try {
            $doc = $this->onboardingService->storeDocument(
                $application,
                $request->file('file'),
                (string) $request->input('doc_type'),
                $application->user_id,
                'applicant'
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => true,
            'message' => 'Belge güvenli olarak yüklendi.',
            'document' => [
                'id' => $doc->id,
                'doc_type' => $doc->doc_type,
                'doc_type_label' => $doc->docTypeLabel(),
                'original_name' => $doc->original_name,
                'file_size' => $doc->file_size,
                'status' => $doc->status,
                'created_at' => $doc->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * POST /api/v1/seller/onboarding/resubmit
     * Eksik belge / bilgi durumundaki başvuruyu tamamlayarak yeniden incelemeye gönderir.
     */
    public function resubmit(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'tracking_code' => ['required', 'string', 'max:32'],
            'email' => ['required', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:1500'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'bank_account_holder' => ['nullable', 'string', 'max:255'],
            'bank_iban' => ['nullable', 'string', 'max:50'],
            'tax_office' => ['nullable', 'string', 'max:255'],
            'mersis_number' => ['nullable', 'string', 'max:50'],
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'errors' => $validator->errors()], 422);
        }

        $application = $this->findVerifiedApplication(
            (string) $request->input('tracking_code'),
            (string) $request->input('email')
        );

        if (! $application) {
            return response()->json([
                'status' => false,
                'message' => 'Başvuru doğrulanamadı.',
            ], 404);
        }

        if ((int) $application->status !== SellerApplication::STATUS_MISSING_DOCS) {
            return response()->json([
                'status' => false,
                'message' => 'Yalnızca eksik belge / bilgi istenen başvurular yeniden gönderilebilir.',
            ], 422);
        }

        $updates = [];
        if ($request->filled('bank_iban')) {
            $ibanCheck = $this->onboardingService->validateTurkishIban((string) $request->input('bank_iban'));
            if (! $ibanCheck['valid']) {
                return response()->json([
                    'status' => false,
                    'errors' => ['bank_iban' => [$ibanCheck['message']]],
                    'message' => $ibanCheck['message'],
                ], 422);
            }
            $updates['bank_iban'] = $ibanCheck['normalized'];
        }
        foreach (['bank_name', 'bank_account_holder', 'tax_office', 'mersis_number'] as $field) {
            if ($request->filled($field)) {
                $updates[$field] = trim((string) $request->input($field));
            }
        }
        if ($request->filled('note')) {
            $updates['note'] = trim((string) $request->input('note'));
        }

        $previousStatus = (int) $application->status;
        $updates['status'] = SellerApplication::STATUS_RESUBMITTED;
        $updates['resubmitted_at'] = now();
        $application->update($updates);

        $this->onboardingService->recordEvent(
            $application,
            'resubmitted',
            $previousStatus,
            SellerApplication::STATUS_RESUBMITTED,
            $request->filled('note')
                ? 'Başvuru sahibi eksik bilgileri tamamlayıp yeniden incelemeye gönderdi: ' . trim((string) $request->input('note'))
                : 'Başvuru sahibi eksik belge/bilgileri tamamlayıp yeniden incelemeye gönderdi.',
            $application->user_id,
            'applicant',
            false
        );

        $application->refresh();

        return response()->json([
            'status' => true,
            'message' => 'Başvurunuz yeniden incelemeye alındı.',
            'data' => $this->serializePublicStatus($application),
        ]);
    }

    private function findVerifiedApplication(string $trackingCode, string $email): ?SellerApplication
    {
        $cleanCode = strtoupper(trim($trackingCode));
        $cleanEmail = strtolower(trim($email));

        return SellerApplication::with(['user', 'documents', 'events'])
            ->where('tracking_code', $cleanCode)
            ->whereHas('user', function ($q) use ($cleanEmail) {
                $q->whereRaw('LOWER(email) = ?', [$cleanEmail]);
            })
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePublicStatus(SellerApplication $application): array
    {
        $publicEvents = $application->events
            ->where('is_internal', false)
            ->values()
            ->map(fn ($ev) => [
                'event_type' => $ev->event_type,
                'from_status' => $ev->from_status,
                'to_status' => $ev->to_status,
                'note' => $ev->note,
                'created_at' => $ev->created_at?->toIso8601String(),
            ])
            ->all();

        $documents = $application->documents->map(fn (SellerApplicationDocument $doc) => [
            'id' => $doc->id,
            'doc_type' => $doc->doc_type,
            'doc_type_label' => $doc->docTypeLabel(),
            'original_name' => $doc->original_name,
            'file_size' => $doc->file_size,
            'status' => $doc->status,
            'review_note' => $doc->review_note,
            'created_at' => $doc->created_at?->toIso8601String(),
        ])->values()->all();

        return [
            'tracking_code' => $application->tracking_code,
            'status' => (int) $application->status,
            'status_key' => $application->statusKey(),
            'status_label' => $application->statusLabel(),
            'can_resubmit' => (int) $application->status === SellerApplication::STATUS_MISSING_DOCS,
            'can_upload_documents' => in_array((int) $application->status, [
                SellerApplication::STATUS_PENDING,
                SellerApplication::STATUS_UNDER_REVIEW,
                SellerApplication::STATUS_MISSING_DOCS,
                SellerApplication::STATUS_RESUBMITTED,
            ], true),
            'company_name' => $application->company_name,
            'brand_name' => $application->brand_name,
            'company_type' => $application->company_type ?? ($application->business_type === 'individual' ? 'bireysel' : 'limited'),
            'seller_role' => $application->seller_role,
            'sector' => $application->sector,
            'masked_tax_number' => $application->maskedTaxNumber(),
            'masked_iban' => $application->maskedIban(),
            'has_bank_info' => ! empty($application->bank_iban),
            'admin_note' => $application->admin_note,
            'missing_docs_list' => $application->missing_docs_list ?? [],
            'documents' => $documents,
            'timeline' => $publicEvents,
            'created_at' => $application->created_at?->toIso8601String(),
            'reviewed_at' => $application->reviewed_at?->toIso8601String(),
            'resubmitted_at' => $application->resubmitted_at?->toIso8601String(),
        ];
    }
}
