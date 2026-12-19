<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Controller;
use App\Http\Resources\Admin\SellerListForDropdownResource;
use App\Http\Resources\Com\Pagination\PaginationResource;
use App\Http\Resources\Dashboard\SellerStoreSummaryResource;
use App\Http\Resources\Seller\SellerApplicationResource;
use App\Http\Resources\Seller\SellerDetailsResource;
use App\Http\Resources\Seller\SellerResource;
use App\Interfaces\StoreManageInterface;
use App\Jobs\SendDynamicEmailJob;
use App\Models\EmailTemplate;
use App\Models\Media;
use App\Models\SellerApplication;
use App\Models\SellerApplicationDocument;
use App\Services\Seller\SellerOnboardingService;
use Illuminate\Support\Facades\Storage;
use App\Models\User;
use App\Models\Store;
use App\Services\IyzicoService;
use Illuminate\Support\Facades\DB;
use App\Services\TrashService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Modules\PaymentGateways\app\Models\PaymentGateway;

class AdminSellerManageController extends Controller
{
    private $trashService;

    public function __construct(protected StoreManageInterface $storeRepo, TrashService $trashService)
    {
        $this->trashService = $trashService;
    }

    public function listSellers(Request $request)
    {
        $query = User::isSeller();

        if (isset($request->status)) {
            $query->where('status', $request->status);
        }
        if (isset($request->search)) {
            $query->where(function ($q) use ($request) {
                $q->where('first_name', 'like', '%' . $request->search . '%')
                    ->orWhere('last_name', 'like', '%' . $request->search . '%')
                    ->orWhere('email', 'like', '%' . $request->search . '%');
            });
        }
        $sellers = $query
            ->where('deleted_at', null)
            ->latest()
            ->paginate($request->per_page ?? 10);
        return response()->json([
            'sellers' => SellerResource::collection($sellers),
            'meta' => new PaginationResource($sellers),
        ]);
    }

    public function listActiveSellers(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'search' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $query = User::isSeller()
            ->whereNull('deleted_at')
            ->where('status', 1);

        if ($request->filled('search')) {
            $query->where('first_name', 'like', '%' . $request->search . '%')
                ->orWhere('last_name', 'like', '%' . $request->search . '%');
        }

        $sellers = $query->orderBy('first_name')
            ->limit(50)
            ->get();

        return response()->json(SellerListForDropdownResource::collection($sellers));
    }

    public function getSellerById(Request $request)
    {
        $seller = User::isSeller()->where('id', $request->id)->first();
        if ($seller) {
            return response()->json(new SellerDetailsResource($seller));
        } else {
            return response()->json([
                'message' => __('messages.data_not_found')
            ]);
        }
    }

    // Approve Seller
    public function approveSeller(Request $request)
    {
        $seller = User::isSeller()->findOrFail($request->id);
        $seller->update(['status' => 1]); // 1=Active
        return response()->json([
            'status' => true,
            'status_code' => 200,
            'message' => __('messages.approve.success', ['name' => 'Seller'])
        ]);
    }

    // Reject Seller
    public function rejectSeller(Request $request)
    {
        $seller = User::isSeller()->findOrFail($request->id);
        $seller->update(['status' => 2]); // 2=Suspended
        return response()->json([
            'status' => true,
            'status_code' => 200,
            'message' => __('messages.reject.success', ['name' => 'Seller'])
        ]);
    }

    // Get Pending Sellers
    public function listPendingSellers()
    {
        $sellers = User::isSeller()
            ->where('status', 0)
            ->where('deleted_at', null)
            ->paginate(10); // 0=Inactive
        return response()->json([
            'sellers' => SellerResource::collection($sellers),
            'meta' => new PaginationResource($sellers),
        ]);
    }

    public function changeSellerStatus(Request $request)
    {
        $user = User::findOrFail($request->id);
        $user->status = $request->status;
        $user->save();
        return $this->success(translate('messages.update_success', ['name' => 'User']));
    }

    public function deleteSellers(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'seller_ids' => 'required|array|min:1',
            'seller_ids.*' => 'exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 422);
        }

        $failed = [];
        $runningOrderExists = [];
        foreach ($request->seller_ids as $seller_id) {
            $seller = User::find($seller_id);
            if (!$seller) {
                $failed[] = $seller_id;
                continue;
            }
            if (runningOrderExists(null, $seller_id)) {
                $runningOrderExists[] = $seller_id;
                continue;
            }

            $success = $this->storeRepo->deleteSellerRelatedAllData($seller_id);
            if (!$success) {
                $failed[] = $seller_id;
            }
        }

        if (count($failed)) {
            return response()->json([
                'message' => __('messages.partial_delete_failed', ['name' => 'Seller']),
                'failed_ids' => $failed,
            ], 207); // 207 Multi-Status (partial success)
        }
        if (count($runningOrderExists)) {
            return response()->json([
                'message' => __('messages.has_running_orders', ['name' => implode(', ', $runningOrderExists) . 'sellers'])
            ]);
        }

        return response()->json([
            'message' => __('messages.delete_success', ['name' => 'Sellers']),
        ]);
    }

    public function changeSellerPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:users,id',
            'password' => 'required|string|min:8|max:32'
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }
        $user = User::find($request->id);
        if (!$user) {
            return response()->json([
                'message' => __('messages.data_not_found'),
            ], 404);
        }
        if ($user->store_owner == 0) {
            return response()->json([
                'message' => __('messages.user_invalid', ['user' => 'Seller'])
            ], 422);
        }
        $user->password = \Illuminate\Support\Facades\Hash::make($request->password);
        $user->save();
        return response()->json([
            'message' => __('messages.update_success', ['name' => 'Password']),
        ]);
    }

    public function updateSellerProfile(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id'           => 'required|exists:users,id',
            'first_name'   => 'required|string|max:255',
            'last_name'    => 'nullable|string|max:255',
            'email'        => 'required|string|email|max:255|unique:users,email,' . $request->id,
            'phone'        => 'nullable|string',
            'image'        => 'nullable',
            // KYC fields
            'business_type'       => 'nullable|in:individual,company',
            'company_name'        => 'nullable|string|max:255',
            'brand_name'          => 'nullable|string|max:255',
            'sector'              => 'nullable|string|max:255',
            'tax_office'          => 'nullable|string|max:255',
            'tax_number'          => 'nullable|string|max:100',
            'mersis_number'       => 'nullable|string|max:100',
            'website_url'         => 'nullable|string|max:255',
            'address_country'     => 'nullable|string|max:100',
            'address_city'        => 'nullable|string|max:100',
            'address_district'    => 'nullable|string|max:100',
            'address_postal_code' => 'nullable|string|max:20',
            'address_line1'       => 'nullable|string|max:500',
            'address_line2'       => 'nullable|string|max:500',
            'bank_name'           => 'nullable|string|max:255',
            'bank_account_holder' => 'nullable|string|max:255',
            'bank_iban'           => 'nullable|string|max:50',
            'bank_account_number' => 'nullable|string|max:50',
            'bank_branch_code'    => 'nullable|string|max:50',
            'bank_swift_code'     => 'nullable|string|max:20',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $user = User::find($request->id);
        if (!$user) {
            return response()->json(['message' => __('messages.data_not_found')], 404);
        }
        if ($user->store_owner == 0) {
            return response()->json(['message' => __('messages.user_invalid', ['user' => 'Seller'])], 422);
        }

        $user->update($request->only('first_name', 'last_name', 'phone', 'email', 'image'));

        if (!empty($user->image)) {
            $mainImage = Media::find($user->image);
            if ($mainImage) {
                $mainImage->update([
                    'user_id'    => $user->id,
                    'user_type'  => User::class,
                    'usage_type' => 'seller_profile',
                ]);
            }
        }

        // Save KYC fields to seller_applications
        $kycFields = [
            'business_type',
            'company_name', 'brand_name', 'sector', 'tax_office', 'tax_number',
            'mersis_number', 'website_url', 'address_country', 'address_city',
            'address_district', 'address_postal_code', 'address_line1', 'address_line2',
            'bank_name', 'bank_account_holder', 'bank_iban', 'bank_account_number',
            'bank_branch_code', 'bank_swift_code',
        ];
        $kycData = $request->only($kycFields);
        if (!empty(array_filter($kycData, fn($v) => $v !== null && $v !== ''))) {
            $application = SellerApplication::where('user_id', $user->id)->latest()->first();
            if ($application) {
                $sensitiveFields = ['business_type', 'tax_number', 'bank_iban', 'bank_account_holder'];
                $sensitiveChanged = collect($sensitiveFields)
                    ->contains(fn($field) => $request->filled($field) && $request->input($field) !== $application->{$field});
                $application->update($kycData);
                if ($sensitiveChanged) {
                    $application->update([
                        'status' => SellerApplication::STATUS_PENDING,
                        'admin_note' => null,
                        'reviewed_by' => null,
                        'reviewed_at' => null,
                    ]);
                }
            } else {
                SellerApplication::create(array_merge($kycData, [
                    'user_id' => $user->id,
                    'status'  => SellerApplication::STATUS_PENDING,
                ]));
            }
        }

        return response()->json([
            'message' => __('messages.update_success', ['name' => 'Seller'])
        ]);
    }

    public function sellerDashboard(Request $request)
    {
        $validator = Validator::make(['id' => $request->id, 'slug' => $request->slug], [
            'id' => 'required|exists:users,id',
            'slug' => 'nullable|exists:stores,slug',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $seller = User::where('id', $request->id)->where('activity_scope', 'store_level')->first();
        if (!$seller) {
            return response()->json([
                'message' => __('messages.user_invalid', ['user' => 'seller'])
            ], 422);
        }
        $data = $this->storeRepo->getSummaryData($request->slug, $request->id);
        return response()->json(new SellerStoreSummaryResource((object)$data));
    }

    public function getSellerTrashList(Request $request)
    {
        $trash = $this->trashService->listTrashed('seller', $request->per_page ?? 10);
        return response()->json([
            'data' => SellerResource::collection($trash),
            'meta' => new PaginationResource($trash)
        ]);
    }

    public function restoreSellerTrashed(Request $request)
    {
        $ids = $request->ids;
        $restored = $this->trashService->restore('seller', $ids);
        return response()->json([
            'message' => __('messages.restore_success', ['name' => 'Sellers']),
            'restored' => $restored,
        ]);
    }

    public function deleteSellerTrashed(Request $request)
    {
        $ids = $request->ids;
        $deleted = $this->trashService->forceDelete('seller', $ids);
        return response()->json([
            'message' => __('messages.force_delete_success', ['name' => 'Sellers']),
            'deleted' => $deleted,
        ]);
    }

    // ─── Seller Applications ───

    public function sellerApplicationMetrics(Request $request)
    {
        $days = (int) $request->query('days', 90);
        $metrics = app(SellerOnboardingService::class)->computeFunnelMetrics($days);

        return response()->json([
            'status' => true,
            'metrics' => $metrics,
        ]);
    }

    public function listSellerApplications(Request $request)
    {
        $query = SellerApplication::with(['user', 'documents']);

        if (isset($request->status) && $request->status !== '') {
            $query->where('status', (int) $request->status);
        }

        if ($request->filled('company_type')) {
            $query->where('company_type', $request->company_type);
        }

        if ($request->filled('seller_role')) {
            $query->where('seller_role', $request->seller_role);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('company_name', 'like', "%{$search}%")
                    ->orWhere('brand_name', 'like', "%{$search}%")
                    ->orWhere('tracking_code', 'like', "%{$search}%")
                    ->orWhere('sector', 'like', "%{$search}%")
                    ->orWhere('tax_number', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $applications = $query->latest()->paginate($request->per_page ?? 10);

        return response()->json([
            'applications' => SellerApplicationResource::collection($applications),
            'meta' => new PaginationResource($applications),
        ]);
    }

    public function getSellerApplicationById(Request $request)
    {
        $application = SellerApplication::with(['user', 'documents', 'events.actor'])->find($request->id);

        if (!$application) {
            return response()->json([
                'message' => __('messages.data_not_found'),
            ], 404);
        }

        return response()->json([
            'application' => new SellerApplicationResource($application),
        ]);
    }

    public function markApplicationUnderReview(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:seller_applications,id',
            'internal_note' => 'nullable|string|max:1500',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $application = SellerApplication::findOrFail($request->id);
        if (!in_array((int) $application->status, [
            SellerApplication::STATUS_PENDING,
            SellerApplication::STATUS_RESUBMITTED,
        ], true)) {
            return response()->json([
                'message' => 'Yalnızca beklemede veya yeniden incelemede olan başvurular incelemeye alınabilir.',
            ], 422);
        }

        $prev = (int) $application->status;
        $updates = [
            'status' => SellerApplication::STATUS_UNDER_REVIEW,
            'reviewed_by' => auth('sanctum')->id(),
        ];
        if ($request->filled('internal_note')) {
            $updates['internal_note'] = trim((string) $request->internal_note);
        }
        $application->update($updates);

        app(SellerOnboardingService::class)->recordEvent(
            $application,
            'under_review',
            $prev,
            SellerApplication::STATUS_UNDER_REVIEW,
            'Başvuru operasyon ekibi tarafından incelemeye alındı.',
            auth('sanctum')->id(),
            'admin',
            false
        );

        return response()->json([
            'status' => true,
            'message' => 'Başvuru incelemeye alındı.',
            'application' => new SellerApplicationResource($application->fresh(['user', 'documents', 'events.actor'])),
        ]);
    }

    public function requestMissingDocuments(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:seller_applications,id',
            'admin_note' => 'required|string|max:1500',
            'missing_docs_list' => 'nullable|array|max:15',
            'missing_docs_list.*' => 'string|max:120',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $application = SellerApplication::with('user')->findOrFail($request->id);
        if (!$application->canBeReviewed()) {
            return response()->json([
                'message' => 'Bu durumdaki başvurudan eksik belge talep edilemez.',
            ], 422);
        }

        $prev = (int) $application->status;
        $missingDocs = array_values(array_unique(array_filter(array_map('strval', (array) $request->input('missing_docs_list', [])))));

        $application->update([
            'status' => SellerApplication::STATUS_MISSING_DOCS,
            'admin_note' => trim((string) $request->admin_note),
            'missing_docs_list' => $missingDocs,
            'reviewed_by' => auth('sanctum')->id(),
            'reviewed_at' => now(),
        ]);

        app(SellerOnboardingService::class)->recordEvent(
            $application,
            'missing_docs_requested',
            $prev,
            SellerApplication::STATUS_MISSING_DOCS,
            trim((string) $request->admin_note),
            auth('sanctum')->id(),
            'admin',
            false,
            ['missing_docs_list' => $missingDocs]
        );

        try {
            if ($application->user?->email) {
                $siteTitle = com_option_get('com_site_title') ?: 'SportoOnline';
                $subject = "{$siteTitle} Satıcı Başvurunuzda Eksik Belge / Bilgi Talebi ({$application->tracking_code})";
                $body = sprintf(
                    "Merhaba %s,

%s takip kodlu satıcı başvurunuzun değerlendirilmesi için eksik belge/bilgi talep edilmiştir:

%s

Takip kodunuz (%s) ve e-posta adresiniz ile satici-basvuru sayfasındaki Başvuru Takip ekranından eksikleri tamamlayabilirsiniz.",
                    $application->user->full_name ?: $application->user->first_name,
                    $application->tracking_code,
                    trim((string) $request->admin_note),
                    $application->tracking_code
                );
                dispatch(new SendDynamicEmailJob($application->user->email, $subject, nl2br(e($body))));
            }
        } catch (\Throwable $e) {
            Log::warning('Missing docs notification email failed', ['application_id' => $application->id, 'error' => $e->getMessage()]);
        }

        return response()->json([
            'status' => true,
            'message' => 'Eksik belge / bilgi talebi kaydedildi.',
            'application' => new SellerApplicationResource($application->fresh(['user', 'documents', 'events.actor'])),
        ]);
    }

    public function suspendSellerApplication(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:seller_applications,id',
            'admin_note' => 'required|string|max:1500',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $application = SellerApplication::with('user')->findOrFail($request->id);
        if ((int) $application->status !== SellerApplication::STATUS_APPROVED) {
            return response()->json([
                'message' => 'Yalnızca onaylı satıcı başvuruları askıya alınabilir.',
            ], 422);
        }

        $prev = (int) $application->status;
        DB::transaction(function () use ($application, $request) {
            $application->update([
                'status' => SellerApplication::STATUS_SUSPENDED,
                'admin_note' => trim((string) $request->admin_note),
                'reviewed_by' => auth('sanctum')->id(),
                'reviewed_at' => now(),
            ]);
            if ($application->user) {
                $application->user->update(['status' => 2]);
            }
        });

        app(SellerOnboardingService::class)->recordEvent(
            $application,
            'suspended',
            $prev,
            SellerApplication::STATUS_SUSPENDED,
            trim((string) $request->admin_note),
            auth('sanctum')->id(),
            'admin',
            false
        );

        return response()->json([
            'status' => true,
            'message' => 'Satıcı başvurusu askıya alındı.',
            'application' => new SellerApplicationResource($application->fresh(['user', 'documents', 'events.actor'])),
        ]);
    }

    public function updateApplicationInternalNote(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:seller_applications,id',
            'internal_note' => 'nullable|string|max:3000',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $application = SellerApplication::findOrFail($request->id);
        $note = trim((string) ($request->internal_note ?? ''));
        $application->update(['internal_note' => $note !== '' ? $note : null]);

        app(SellerOnboardingService::class)->recordEvent(
            $application,
            'internal_note_added',
            (int) $application->status,
            (int) $application->status,
            $note !== '' ? $note : 'İç not temizlendi.',
            auth('sanctum')->id(),
            'admin',
            true
        );

        return response()->json([
            'status' => true,
            'message' => 'İç not güncellendi.',
            'application' => new SellerApplicationResource($application->fresh(['user', 'documents', 'events.actor'])),
        ]);
    }

    public function updateApplicationCategories(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:seller_applications,id',
            'allowed_category_ids' => 'required|array',
            'allowed_category_ids.*' => 'integer|min:1',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $application = SellerApplication::findOrFail($request->id);
        $ids = array_values(array_unique(array_map('intval', $request->input('allowed_category_ids', []))));
        $application->update(['allowed_category_ids' => $ids]);

        app(SellerOnboardingService::class)->recordEvent(
            $application,
            'categories_updated',
            (int) $application->status,
            (int) $application->status,
            'İzin verilen satış kategorileri güncellendi.',
            auth('sanctum')->id(),
            'admin',
            true,
            ['allowed_category_ids' => $ids]
        );

        return response()->json([
            'status' => true,
            'message' => 'Kategori satış izinleri güncellendi.',
            'application' => new SellerApplicationResource($application->fresh(['user', 'documents', 'events.actor'])),
        ]);
    }

    public function reviewApplicationDocument(Request $request, int $docId)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:approved,rejected,pending',
            'review_note' => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $document = SellerApplicationDocument::with('application')->find($docId);
        if (!$document || !$document->application) {
            return response()->json(['message' => __('messages.data_not_found')], 404);
        }

        $document->update([
            'status' => $request->status,
            'review_note' => $request->filled('review_note') ? trim((string) $request->review_note) : null,
            'reviewed_by' => auth('sanctum')->id(),
            'reviewed_at' => now(),
        ]);

        app(SellerOnboardingService::class)->recordEvent(
            $document->application,
            'document_reviewed',
            (int) $document->application->status,
            (int) $document->application->status,
            sprintf(
                '%s inceleme sonucu: %s%s',
                $document->docTypeLabel(),
                $request->status,
                $document->review_note ? ' (' . $document->review_note . ')' : ''
            ),
            auth('sanctum')->id(),
            'admin',
            false,
            ['document_id' => $document->id, 'doc_type' => $document->doc_type, 'doc_status' => $request->status]
        );

        return response()->json([
            'status' => true,
            'message' => 'Belge inceleme durumu güncellendi.',
            'document' => [
                'id' => $document->id,
                'doc_type' => $document->doc_type,
                'status' => $document->status,
                'review_note' => $document->review_note,
                'reviewed_at' => $document->reviewed_at,
            ],
        ]);
    }

    public function downloadApplicationDocument(int $docId)
    {
        $document = SellerApplicationDocument::find($docId);
        if (!$document) {
            return response()->json(['message' => __('messages.data_not_found')], 404);
        }

        $disk = Storage::disk($document->disk ?: 'local');
        if (!$disk->exists($document->stored_path)) {
            return response()->json(['message' => 'Belge dosyası sunucuda bulunamadı.'], 404);
        }

        return $disk->download($document->stored_path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function approveSellerApplication(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:seller_applications,id',
            'admin_note' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $application = SellerApplication::findOrFail($request->id);

        if (!$application->canBeReviewed() && (int) $application->status !== SellerApplication::STATUS_SUSPENDED) {
            return response()->json([
                'message' => 'Bu başvuru zaten işlem görmüş.',
            ], 422);
        }

        $iyzicoService = app(IyzicoService::class);
        $marketplaceActive = $iyzicoService->isMarketplaceMode();

        // Marketplace mode kapalıysa onayı tek başına yap (iyzico'suz).
        // Açıksa: önce sub-merchant oluştur, sonra onay state'ini yaz.
        // Sub-merchant fail olursa hiçbir şeye dokunma — başvuru pending kalsın
        // ki admin sebep düzeltip yeniden onaylayabilsin.
        //
        // 2026-06-05: Daha onceki bir denemede (ornegin reject sonrasi tekrar
        // pending'e dusen veya manuel reset) sub_merchant_key zaten DB'de
        // kayitliysa, yeniden createSubMerchant cagirmayalim — iyzico
        // 'duplicate subMerchantExternalId' hatasi verir. Mevcut key'i koru.
        $subMerchantKey = null;
        if ($marketplaceActive) {
            if (empty($application->bank_iban)) {
                return response()->json([
                    'status' => false,
                    'status_code' => 422,
                    'message' => 'iyzico alt üye işyeri kaydı için satıcının IBAN bilgisi eksiktir. Önce eksik bilgi talep edin.',
                ], 422);
            }
            if (!empty($application->iyzico_sub_merchant_key)) {
                $subMerchantKey = $application->iyzico_sub_merchant_key;
                Log::info('SellerApprove: iyzico sub-merchant zaten kayitli, yeniden olusturulmadi.', [
                    'seller_application_id' => $application->id,
                    'sub_merchant_key' => $subMerchantKey,
                ]);
            } else {
                try {
                    $subMerchantKey = $iyzicoService->createSubMerchant($application);
                } catch (\Exception $e) {
                    Log::warning('iyzico sub-merchant oluşturulamadı (seller_id=' . $application->user_id . '): ' . $e->getMessage());
                    return response()->json([
                        'status'      => false,
                        'status_code' => 422,
                        'message'     => 'iyzico alt üye hesabı oluşturulamadı, onay iptal edildi: ' . $e->getMessage(),
                        'iyzico_error' => $e->getMessage(),
                    ], 422);
                }
            }
        }

        $previousStatus = (int) $application->status;
        DB::transaction(function () use ($application, $request, $marketplaceActive, $subMerchantKey) {
            $updateData = [
                'status' => SellerApplication::STATUS_APPROVED,
                'admin_note' => $request->admin_note,
                'reviewed_by' => auth('sanctum')->id(),
                'reviewed_at' => now(),
            ];
            if ($request->has('allowed_category_ids') && is_array($request->allowed_category_ids)) {
                $updateData['allowed_category_ids'] = array_values(array_unique(array_map('intval', $request->allowed_category_ids)));
            } elseif (empty($application->allowed_category_ids) && !empty($application->category_ids)) {
                $updateData['allowed_category_ids'] = $application->category_ids;
            }
            $application->update($updateData);

            $application->user->update(['status' => 1]);

            if ($marketplaceActive && !empty($subMerchantKey)) {
                $application->update([
                    'iyzico_sub_merchant_key' => $subMerchantKey,
                    'iyzico_registered_at'    => now(),
                ]);

                $this->syncIyzicoStoreMap($application, $subMerchantKey);
            }
        });

        app(SellerOnboardingService::class)->recordEvent(
            $application,
            'approved',
            $previousStatus,
            SellerApplication::STATUS_APPROVED,
            $request->filled('admin_note') ? trim((string) $request->admin_note) : 'Satıcı başvurusu onaylandı ve hesap aktif edildi.',
            auth('sanctum')->id(),
            'admin',
            false
        );

        $this->sendApprovalEmail($application);

        return response()->json([
            'status'      => true,
            'status_code' => 200,
            'message'     => 'Satıcı başvurusu onaylandı.',
        ]);
    }

    /**
     * KYC zaten onaylı ama iyzico sub-merchant oluşturulamadığı durumda
     * yeniden dene. Sebep: ilk onayda iyzico API hata döndürmüş olabilir.
     */
    public function retrySellerSubMerchant(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:seller_applications,id',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $application = SellerApplication::findOrFail($request->id);

        if ($application->status !== SellerApplication::STATUS_APPROVED) {
            return response()->json([
                'message' => 'Sadece onaylanmış başvurular için sub-merchant yeniden oluşturulabilir.',
            ], 422);
        }

        if (!empty($application->iyzico_sub_merchant_key)) {
            return response()->json([
                'message' => 'Bu satıcı için sub-merchant zaten mevcut.',
                'sub_merchant_key' => $application->iyzico_sub_merchant_key,
            ], 422);
        }

        $iyzicoService = app(IyzicoService::class);

        if (!$iyzicoService->isMarketplaceMode()) {
            return response()->json([
                'message' => 'iyzico marketplace mode kapalı; yeniden deneme yapılamaz.',
            ], 422);
        }

        try {
            $subMerchantKey = $iyzicoService->createSubMerchant($application);
        } catch (\Exception $e) {
            Log::warning('iyzico sub-merchant retry başarısız (seller_id=' . $application->user_id . '): ' . $e->getMessage());
            return response()->json([
                'status' => false,
                'message' => 'iyzico hatası: ' . $e->getMessage(),
            ], 422);
        }

        DB::transaction(function () use ($application, $subMerchantKey) {
            $application->update([
                'iyzico_sub_merchant_key' => $subMerchantKey,
                'iyzico_registered_at'    => now(),
            ]);
            $this->syncIyzicoStoreMap($application, $subMerchantKey);
        });

        return response()->json([
            'status'  => true,
            'message' => 'Sub-merchant başarıyla oluşturuldu.',
            'sub_merchant_key' => $subMerchantKey,
        ]);
    }

    /**
     * Satıcının tüm store'larını payment_gateways.auth_credentials.store_sub_merchant_keys
     * map'inde sub-merchant key'iyle eşler. iyzico checkout flow'u burayı okur.
     */
    private function syncIyzicoStoreMap(SellerApplication $application, string $subMerchantKey): void
    {
        $gateway = PaymentGateway::where('slug', 'iyzico')->first();
        if (!$gateway) return;

        $credentials = json_decode($gateway->auth_credentials ?? '{}', true);
        $credentials = is_array($credentials) ? $credentials : [];
        $storeMap = $credentials['store_sub_merchant_keys'] ?? [];
        if (is_string($storeMap)) {
            $storeMap = json_decode($storeMap, true) ?? [];
        }

        $storeIds = Store::where('store_seller_id', $application->user_id)->pluck('id')->toArray();
        foreach ($storeIds as $storeId) {
            $storeMap[(string)$storeId] = $subMerchantKey;
        }

        $credentials['store_sub_merchant_keys'] = $storeMap;
        $gateway->update(['auth_credentials' => json_encode($credentials)]);
    }

    private function sendApprovalEmail(SellerApplication $application): void
    {
        try {
            $seller_name = $application->user->full_name;
            $seller_email = $application->user->email;
            $seller_phone = $application->user->phone ?? '';
            $system_global_title = com_option_get('com_site_title');

            $template = EmailTemplate::where('type', 'seller-register')->where('status', 1)->first();
            if ($template) {
                $subject = str_replace(["@name", "@site_name"], [$seller_name, $system_global_title], $template->subject);
                $message = str_replace(["@name", "@site_name", "@email", "@phone"], [$seller_name, $system_global_title, $seller_email, $seller_phone], $template->body);
                dispatch(new SendDynamicEmailJob($seller_email, $subject, $message));
            }
        } catch (\Exception $th) {
        }
    }

    public function rejectSellerApplication(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:seller_applications,id',
            'admin_note' => 'required|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $application = SellerApplication::findOrFail($request->id);

        if (!$application->canBeReviewed()) {
            return response()->json([
                'message' => 'Bu başvuru zaten işlem görmüş.',
            ], 422);
        }

        $previousStatus = (int) $application->status;
        $application->update([
            'status' => SellerApplication::STATUS_REJECTED,
            'admin_note' => $request->admin_note,
            'reviewed_by' => auth('sanctum')->id(),
            'reviewed_at' => now(),
        ]);

        app(SellerOnboardingService::class)->recordEvent(
            $application,
            'rejected',
            $previousStatus,
            SellerApplication::STATUS_REJECTED,
            trim((string) $request->admin_note),
            auth('sanctum')->id(),
            'admin',
            false
        );

        // Suspend the seller user
        $application->user->update(['status' => 2]);

        // Send rejection notification email
        try {
            $seller_name = $application->user->full_name;
            $seller_email = $application->user->email;
            $system_global_title = com_option_get('com_site_title');

            $template = EmailTemplate::where('type', 'seller-application-rejected')->where('status', 1)->first();
            if ($template) {
                $subject = str_replace(["@name", "@site_name"], [$seller_name, $system_global_title], $template->subject);
                $message = str_replace(["@name", "@site_name", "@reason"], [$seller_name, $system_global_title, $request->admin_note], $template->body);
                dispatch(new SendDynamicEmailJob($seller_email, $subject, $message));
            }
        } catch (\Exception $th) {
        }

        return response()->json([
            'status' => true,
            'status_code' => 200,
            'message' => 'Satıcı başvurusu reddedildi.',
        ]);
    }
}
