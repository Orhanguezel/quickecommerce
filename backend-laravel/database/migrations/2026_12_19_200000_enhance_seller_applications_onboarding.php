<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('seller_applications', function (Blueprint $table) {
            if (! Schema::hasColumn('seller_applications', 'tracking_code')) {
                $table->string('tracking_code', 32)->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('seller_applications', 'company_type')) {
                $table->string('company_type', 32)->nullable()->after('business_type');
            }
            if (! Schema::hasColumn('seller_applications', 'seller_role')) {
                $table->string('seller_role', 32)->nullable()->after('company_type');
            }
            if (! Schema::hasColumn('seller_applications', 'category_ids')) {
                $table->json('category_ids')->nullable()->after('sector');
            }
            if (! Schema::hasColumn('seller_applications', 'allowed_category_ids')) {
                $table->json('allowed_category_ids')->nullable()->after('category_ids');
            }
            if (! Schema::hasColumn('seller_applications', 'brands_summary')) {
                $table->string('brands_summary', 500)->nullable()->after('brand_name');
            }
            if (! Schema::hasColumn('seller_applications', 'estimated_sku_count')) {
                $table->string('estimated_sku_count', 32)->nullable()->after('brands_summary');
            }
            if (! Schema::hasColumn('seller_applications', 'sales_channels')) {
                $table->json('sales_channels')->nullable()->after('estimated_sku_count');
            }
            if (! Schema::hasColumn('seller_applications', 'internal_note')) {
                $table->text('internal_note')->nullable()->after('admin_note');
            }
            if (! Schema::hasColumn('seller_applications', 'missing_docs_list')) {
                $table->json('missing_docs_list')->nullable()->after('internal_note');
            }
            if (! Schema::hasColumn('seller_applications', 'utm_source')) {
                $table->string('utm_source', 120)->nullable()->after('note');
            }
            if (! Schema::hasColumn('seller_applications', 'utm_medium')) {
                $table->string('utm_medium', 120)->nullable()->after('utm_source');
            }
            if (! Schema::hasColumn('seller_applications', 'utm_campaign')) {
                $table->string('utm_campaign', 120)->nullable()->after('utm_medium');
            }
            if (! Schema::hasColumn('seller_applications', 'referral_code')) {
                $table->string('referral_code', 64)->nullable()->after('utm_campaign');
            }
            if (! Schema::hasColumn('seller_applications', 'consent_disclosure_at')) {
                $table->timestamp('consent_disclosure_at')->nullable()->after('consent_at');
            }
            if (! Schema::hasColumn('seller_applications', 'consent_membership_at')) {
                $table->timestamp('consent_membership_at')->nullable()->after('consent_disclosure_at');
            }
            if (! Schema::hasColumn('seller_applications', 'consent_kvkk_at')) {
                $table->timestamp('consent_kvkk_at')->nullable()->after('consent_membership_at');
            }
            if (! Schema::hasColumn('seller_applications', 'consent_marketing_at')) {
                $table->timestamp('consent_marketing_at')->nullable()->after('consent_kvkk_at');
            }
            if (! Schema::hasColumn('seller_applications', 'consent_ip')) {
                $table->string('consent_ip', 45)->nullable()->after('consent_marketing_at');
            }
            if (! Schema::hasColumn('seller_applications', 'resubmitted_at')) {
                $table->timestamp('resubmitted_at')->nullable()->after('reviewed_at');
            }
        });

        // Mevcut başvurulara deterministik/benzersiz takip kodu üret
        $existing = DB::table('seller_applications')
            ->whereNull('tracking_code')
            ->select('id')
            ->get();

        foreach ($existing as $row) {
            $code = 'SO-BAS-' . strtoupper(Str::padLeft(base_convert((string) ((int) $row->id + 100000), 10, 36), 6, '0'));
            DB::table('seller_applications')
                ->where('id', $row->id)
                ->update(['tracking_code' => $code]);
        }

        if (! Schema::hasTable('seller_application_documents')) {
            Schema::create('seller_application_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('seller_application_id')
                    ->constrained('seller_applications')
                    ->onDelete('cascade');
                $table->string('doc_type', 64);
                $table->string('original_name', 255);
                $table->string('stored_path', 500);
                $table->string('disk', 32)->default('local');
                $table->string('mime_type', 120);
                $table->unsignedBigInteger('file_size');
                $table->string('status', 32)->default('pending'); // pending, approved, rejected
                $table->string('review_note', 500)->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['seller_application_id', 'doc_type'], 'sad_app_doctype_idx');
            });
        }

        if (! Schema::hasTable('seller_application_events')) {
            Schema::create('seller_application_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('seller_application_id')
                    ->constrained('seller_applications')
                    ->onDelete('cascade');
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_type', 32)->default('system'); // applicant, admin, system
                $table->string('event_type', 64);
                $table->tinyInteger('from_status')->nullable();
                $table->tinyInteger('to_status')->nullable();
                $table->text('note')->nullable();
                $table->boolean('is_internal')->default(false);
                $table->json('meta_json')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['seller_application_id', 'created_at'], 'sae_app_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_application_events');
        Schema::dropIfExists('seller_application_documents');

        Schema::table('seller_applications', function (Blueprint $table) {
            $columns = [
                'tracking_code',
                'company_type',
                'seller_role',
                'category_ids',
                'allowed_category_ids',
                'brands_summary',
                'estimated_sku_count',
                'sales_channels',
                'internal_note',
                'missing_docs_list',
                'utm_source',
                'utm_medium',
                'utm_campaign',
                'referral_code',
                'consent_disclosure_at',
                'consent_membership_at',
                'consent_kvkk_at',
                'consent_marketing_at',
                'consent_ip',
                'resubmitted_at',
            ];
            foreach ($columns as $column) {
                if (Schema::hasColumn('seller_applications', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
