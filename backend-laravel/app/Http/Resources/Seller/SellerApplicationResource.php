<?php

namespace App\Http\Resources\Seller;

use App\Models\SellerApplicationDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SellerApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tracking_code' => $this->tracking_code,
            'user_id' => $this->user_id,
            'user' => $this->user ? [
                'id' => $this->user->id,
                'first_name' => $this->user->first_name,
                'last_name' => $this->user->last_name,
                'full_name' => $this->user->full_name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
            ] : null,
            'business_type' => $this->business_type ?? 'company',
            'company_type' => $this->company_type ?? (($this->business_type ?? 'company') === 'individual' ? 'bireysel' : 'limited'),
            'seller_role' => $this->seller_role,
            'company_name' => $this->company_name,
            'brand_name' => $this->brand_name,
            'brands_summary' => $this->brands_summary,
            'estimated_sku_count' => $this->estimated_sku_count,
            'sales_channels' => $this->sales_channels ?? [],
            'sector' => $this->sector,
            'category_ids' => $this->category_ids ?? [],
            'allowed_category_ids' => $this->allowed_category_ids ?? [],
            'tax_office' => $this->tax_office,
            'tax_number' => $this->tax_number,
            'masked_tax_number' => $this->maskedTaxNumber(),
            'mersis_number' => $this->mersis_number,
            'website_url' => $this->website_url,
            'address' => [
                'country' => $this->address_country,
                'city' => $this->address_city,
                'district' => $this->address_district,
                'postal_code' => $this->address_postal_code,
                'address_line1' => $this->address_line1,
                'address_line2' => $this->address_line2,
            ],
            'bank' => [
                'bank_name' => $this->bank_name,
                'account_holder' => $this->bank_account_holder,
                'iban' => $this->bank_iban,
                'masked_iban' => $this->maskedIban(),
                'account_number' => $this->bank_account_number,
                'branch_code' => $this->bank_branch_code,
                'swift_code' => $this->bank_swift_code,
            ],
            'note' => $this->note,
            'utm' => [
                'source' => $this->utm_source,
                'medium' => $this->utm_medium,
                'campaign' => $this->utm_campaign,
                'referral_code' => $this->referral_code,
            ],
            'consents' => [
                'consent_at' => $this->consent_at,
                'disclosure_at' => $this->consent_disclosure_at,
                'membership_at' => $this->consent_membership_at,
                'kvkk_at' => $this->consent_kvkk_at,
                'marketing_at' => $this->consent_marketing_at,
            ],
            'status' => (int) $this->status,
            'status_key' => $this->statusKey(),
            'status_label' => $this->statusLabel(),
            'admin_note' => $this->admin_note,
            'internal_note' => $this->internal_note,
            'missing_docs_list' => $this->missing_docs_list ?? [],
            'iyzico_sub_merchant_key' => $this->iyzico_sub_merchant_key,
            'iyzico_registered_at' => $this->iyzico_registered_at,
            'documents' => $this->whenLoaded('documents', function () {
                return $this->documents->map(fn (SellerApplicationDocument $doc) => [
                    'id' => $doc->id,
                    'doc_type' => $doc->doc_type,
                    'doc_type_label' => $doc->docTypeLabel(),
                    'original_name' => $doc->original_name,
                    'mime_type' => $doc->mime_type,
                    'file_size' => $doc->file_size,
                    'status' => $doc->status,
                    'review_note' => $doc->review_note,
                    'reviewed_at' => $doc->reviewed_at,
                    'created_at' => $doc->created_at,
                ])->values();
            }),
            'events' => $this->whenLoaded('events', function () {
                return $this->events->map(fn ($ev) => [
                    'id' => $ev->id,
                    'actor_type' => $ev->actor_type,
                    'actor_name' => $ev->actor?->full_name,
                    'event_type' => $ev->event_type,
                    'from_status' => $ev->from_status,
                    'to_status' => $ev->to_status,
                    'note' => $ev->note,
                    'is_internal' => (bool) $ev->is_internal,
                    'meta_json' => $ev->meta_json,
                    'created_at' => $ev->created_at,
                ])->values();
            }),
            'reviewed_by' => $this->reviewed_by,
            'reviewed_at' => $this->reviewed_at,
            'resubmitted_at' => $this->resubmitted_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
