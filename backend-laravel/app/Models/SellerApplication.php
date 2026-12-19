<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SellerApplication extends Model
{
    use HasFactory;

    protected $table = 'seller_applications';

    protected $guarded = [];

    public const STATUS_PENDING = 0;
    public const STATUS_APPROVED = 1;
    public const STATUS_REJECTED = 2;
    public const STATUS_UNDER_REVIEW = 3;
    public const STATUS_MISSING_DOCS = 4;
    public const STATUS_RESUBMITTED = 5;
    public const STATUS_SUSPENDED = 6;

    public const STATUS_META = [
        self::STATUS_PENDING => ['key' => 'pending', 'label' => 'Alındı / Beklemede'],
        self::STATUS_APPROVED => ['key' => 'approved', 'label' => 'Onaylandı'],
        self::STATUS_REJECTED => ['key' => 'rejected', 'label' => 'Reddedildi'],
        self::STATUS_UNDER_REVIEW => ['key' => 'under_review', 'label' => 'İncelemede'],
        self::STATUS_MISSING_DOCS => ['key' => 'missing_docs', 'label' => 'Eksik Belge / Bilgi'],
        self::STATUS_RESUBMITTED => ['key' => 'resubmitted', 'label' => 'Yeniden İncelemede'],
        self::STATUS_SUSPENDED => ['key' => 'suspended', 'label' => 'Askıda'],
    ];

    protected $casts = [
        'status' => 'integer',
        'category_ids' => 'array',
        'allowed_category_ids' => 'array',
        'sales_channels' => 'array',
        'missing_docs_list' => 'array',
        'reviewed_at' => 'datetime',
        'resubmitted_at' => 'datetime',
        'iyzico_registered_at' => 'datetime',
        'consent_at' => 'datetime',
        'consent_disclosure_at' => 'datetime',
        'consent_membership_at' => 'datetime',
        'consent_kvkk_at' => 'datetime',
        'consent_marketing_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function documents()
    {
        return $this->hasMany(SellerApplicationDocument::class, 'seller_application_id')->latest();
    }

    public function events()
    {
        return $this->hasMany(SellerApplicationEvent::class, 'seller_application_id')->orderByDesc('created_at');
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function scopeRejected($query)
    {
        return $query->where('status', self::STATUS_REJECTED);
    }

    public function statusKey(): string
    {
        return self::STATUS_META[(int) $this->status]['key'] ?? 'unknown';
    }

    public function statusLabel(): string
    {
        return self::STATUS_META[(int) $this->status]['label'] ?? 'Bilinmiyor';
    }

    public function canBeReviewed(): bool
    {
        return in_array((int) $this->status, [
            self::STATUS_PENDING,
            self::STATUS_UNDER_REVIEW,
            self::STATUS_MISSING_DOCS,
            self::STATUS_RESUBMITTED,
        ], true);
    }

    public function maskedIban(): ?string
    {
        $raw = preg_replace('/\s+/', '', strtoupper((string) ($this->bank_iban ?? '')));
        if ($raw === '') {
            return null;
        }
        if (strlen($raw) <= 8) {
            return str_repeat('*', strlen($raw));
        }

        return substr($raw, 0, 4) . str_repeat('*', strlen($raw) - 8) . substr($raw, -4);
    }

    public function maskedTaxNumber(): ?string
    {
        $raw = preg_replace('/\D/', '', (string) ($this->tax_number ?? ''));
        if ($raw === '') {
            return null;
        }
        if (strlen($raw) <= 4) {
            return str_repeat('*', strlen($raw));
        }

        return substr($raw, 0, 2) . str_repeat('*', strlen($raw) - 4) . substr($raw, -2);
    }
}
