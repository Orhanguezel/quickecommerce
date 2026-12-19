<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Admin\AdminSellerManageController;
use App\Http\Controllers\Api\V1\SellerOnboardingController;
use App\Interfaces\StoreManageInterface;
use App\Models\SellerApplication;
use App\Models\SellerApplicationDocument;
use App\Models\User;
use App\Services\Seller\SellerOnboardingService;
use App\Services\TrashService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class SellerOnboardingWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        Storage::fake('local');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->tinyInteger('status')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_category', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('category_name');
            $table->string('category_slug')->unique();
            $table->integer('display_order')->default(0);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('seller_applications', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_code', 32)->nullable()->unique();
            $table->unsignedBigInteger('user_id');
            $table->string('business_type')->default('company');
            $table->string('company_type', 32)->nullable();
            $table->string('seller_role', 32)->nullable();
            $table->string('company_name')->nullable();
            $table->string('brand_name')->nullable();
            $table->string('brands_summary', 500)->nullable();
            $table->string('estimated_sku_count', 32)->nullable();
            $table->json('sales_channels')->nullable();
            $table->string('sector')->nullable();
            $table->json('category_ids')->nullable();
            $table->json('allowed_category_ids')->nullable();
            $table->string('tax_office')->nullable();
            $table->string('tax_number')->nullable();
            $table->string('mersis_number')->nullable();
            $table->string('website_url')->nullable();
            $table->string('address_country')->default('Türkiye');
            $table->string('address_city')->nullable();
            $table->string('address_district')->nullable();
            $table->string('address_postal_code')->nullable();
            $table->text('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account_holder')->nullable();
            $table->string('bank_iban')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_branch_code')->nullable();
            $table->string('bank_swift_code')->nullable();
            $table->text('note')->nullable();
            $table->string('utm_source', 120)->nullable();
            $table->string('utm_medium', 120)->nullable();
            $table->string('utm_campaign', 120)->nullable();
            $table->string('referral_code', 64)->nullable();
            $table->tinyInteger('status')->default(0);
            $table->text('admin_note')->nullable();
            $table->text('internal_note')->nullable();
            $table->json('missing_docs_list')->nullable();
            $table->string('iyzico_sub_merchant_key')->nullable();
            $table->timestamp('iyzico_registered_at')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->timestamp('consent_disclosure_at')->nullable();
            $table->timestamp('consent_membership_at')->nullable();
            $table->timestamp('consent_kvkk_at')->nullable();
            $table->timestamp('consent_marketing_at')->nullable();
            $table->string('consent_ip', 45)->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('resubmitted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_application_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_application_id');
            $table->string('doc_type', 64);
            $table->string('original_name', 255);
            $table->string('stored_path', 500);
            $table->string('disk', 32)->default('local');
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('file_size');
            $table->string('status', 32)->default('pending');
            $table->string('review_note', 500)->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_application_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_application_id');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_type', 32)->default('system');
            $table->string('event_type', 64);
            $table->tinyInteger('from_status')->nullable();
            $table->tinyInteger('to_status')->nullable();
            $table->text('note')->nullable();
            $table->boolean('is_internal')->default(false);
            $table->json('meta_json')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function test_turkish_iban_and_vkn_tckn_validation_rules(): void
    {
        $service = new SellerOnboardingService();

        // Valid official sample TR IBAN (Mod-97 = 1)
        $validIban = $service->validateTurkishIban('tr33 0006 1005 1978 6457 8413 26');
        $this->assertTrue($validIban['valid']);
        $this->assertSame('TR330006100519786457841326', $validIban['normalized']);

        // Invalid checksum IBAN
        $badChecksum = $service->validateTurkishIban('TR330006100519786457841327');
        $this->assertFalse($badChecksum['valid']);

        // Non-TR IBAN rejected
        $nonTr = $service->validateTurkishIban('DE89370400440532013000');
        $this->assertFalse($nonTr['valid']);

        // 10-digit VKN valid for limited company
        $vknOk = $service->validateTaxOrIdentityNumber('1234567890', 'limited');
        $this->assertTrue($vknOk['valid']);

        // 9-digit VKN invalid for limited company
        $vknBad = $service->validateTaxOrIdentityNumber('123456789', 'limited');
        $this->assertFalse($vknBad['valid']);

        // Valid TCKN algorithm check (10000000146 is mathematically valid TCKN)
        $tcknOk = $service->validateTaxOrIdentityNumber('10000000146', 'bireysel');
        $this->assertTrue($tcknOk['valid']);

        $tcknBad = $service->validateTaxOrIdentityNumber('10000000147', 'bireysel');
        $this->assertFalse($tcknBad['valid']);
    }

    public function test_public_status_tracker_masks_sensitive_data_and_hides_internal_notes(): void
    {
        $userId = DB::table('users')->insertGetId([
            'first_name' => 'Deniz',
            'last_name' => 'Kaya',
            'email' => 'deniz@spormarka.com',
            'status' => 0,
        ]);

        $app = SellerApplication::create([
            'tracking_code' => 'SO-BAS-TEST1234',
            'user_id' => $userId,
            'business_type' => 'company',
            'company_type' => 'limited',
            'seller_role' => 'distributor',
            'company_name' => 'Spor Marka Ltd.',
            'brand_name' => 'SporMarka',
            'sector' => 'Fitness & Egzersiz',
            'tax_number' => '1234567890',
            'bank_iban' => 'TR330006100519786457841326',
            'status' => SellerApplication::STATUS_MISSING_DOCS,
            'admin_note' => 'Lütfen güncel vergi levhanızı yükleyin.',
            'internal_note' => 'GİZLİ İÇ NOT: Telefon teyidi bekleniyor.',
            'missing_docs_list' => ['vergi_levhasi'],
        ]);

        $service = new SellerOnboardingService();
        $service->recordEvent($app, 'submitted', null, 0, 'Başvuru alındı.', $userId, 'applicant', false);
        $service->recordEvent($app, 'internal_note_added', 0, 0, 'GİZLİ İÇ OLAY', 1, 'admin', true);

        $controller = new SellerOnboardingController($service);

        // Wrong email must return 404 (prevents tracking code enumeration/IDOR)
        $wrongEmail = $controller->checkStatus(Request::create('/api/v1/seller/onboarding/status', 'POST', [
            'tracking_code' => 'SO-BAS-TEST1234',
            'email' => 'baska@example.com',
        ]));
        $this->assertSame(404, $wrongEmail->getStatusCode());

        // Matching tracking code + email succeeds with masked fields and zero internal leaks
        $ok = $controller->checkStatus(Request::create('/api/v1/seller/onboarding/status', 'POST', [
            'tracking_code' => 'so-bas-test1234',
            'email' => 'DENIZ@spormarka.com',
        ]));
        $this->assertSame(200, $ok->getStatusCode());
        $data = $ok->getData(true)['data'];

        $this->assertSame('missing_docs', $data['status_key']);
        $this->assertTrue($data['can_resubmit']);
        $this->assertSame('12******90', $data['masked_tax_number']);
        $this->assertSame('TR33******************1326', $data['masked_iban']);
        $this->assertArrayNotHasKey('internal_note', $data);
        $this->assertCount(1, $data['timeline']);
        $this->assertSame('Başvuru alındı.', $data['timeline'][0]['note']);
    }

    public function test_document_upload_private_storage_and_resubmission_workflow(): void
    {
        $userId = DB::table('users')->insertGetId([
            'first_name' => 'Mert',
            'last_name' => 'Yilmaz',
            'email' => 'mert@outdoor.com',
            'status' => 0,
        ]);

        $app = SellerApplication::create([
            'tracking_code' => 'SO-BAS-RESUB001',
            'user_id' => $userId,
            'business_type' => 'company',
            'company_type' => 'sahis',
            'company_name' => 'Mert Outdoor',
            'sector' => 'Outdoor & Kamp',
            'tax_number' => '9876543210',
            'status' => SellerApplication::STATUS_MISSING_DOCS,
            'missing_docs_list' => ['vergi_levhasi'],
        ]);

        $service = new SellerOnboardingService();
        $controller = new SellerOnboardingController($service);

        $fakePdf = UploadedFile::fake()->create('vergi-levhasi.pdf', 120, 'application/pdf');
        $uploadReq = Request::create('/api/v1/seller/onboarding/documents', 'POST', [
            'tracking_code' => 'SO-BAS-RESUB001',
            'email' => 'mert@outdoor.com',
            'doc_type' => 'vergi_levhasi',
        ], [], ['file' => $fakePdf]);

        $uploadResp = $controller->uploadDocument($uploadReq);
        $this->assertSame(201, $uploadResp->getStatusCode());

        $doc = SellerApplicationDocument::firstOrFail();
        $this->assertSame('local', $doc->disk);
        $this->assertStringStartsWith('private/seller-applications/' . $app->id . '/', $doc->stored_path);
        Storage::disk('local')->assertExists($doc->stored_path);

        // Resubmit with valid TR IBAN transitions status 4 -> 5 (RESUBMITTED)
        $resubResp = $controller->resubmit(Request::create('/api/v1/seller/onboarding/resubmit', 'POST', [
            'tracking_code' => 'SO-BAS-RESUB001',
            'email' => 'mert@outdoor.com',
            'bank_name' => 'Garanti BBVA',
            'bank_account_holder' => 'Mert Outdoor',
            'bank_iban' => 'TR330006100519786457841326',
            'note' => 'Vergi levhası ve IBAN eklendi.',
        ]));
        $this->assertSame(200, $resubResp->getStatusCode());
        $app->refresh();
        $this->assertSame(SellerApplication::STATUS_RESUBMITTED, (int) $app->status);
        $this->assertSame('TR330006100519786457841326', $app->bank_iban);
        $this->assertNotNull($app->resubmitted_at);
    }

    public function test_admin_workflow_transitions_internal_notes_categories_and_funnel_metrics(): void
    {
        DB::table('product_category')->insert([
            ['id' => 373, 'parent_id' => null, 'category_name' => 'Fitness & Egzersiz', 'category_slug' => 'fitness-egzersiz', 'status' => 1],
            ['id' => 378, 'parent_id' => null, 'category_name' => 'Outdoor & Kamp', 'category_slug' => 'outdoor-kamp', 'status' => 1],
        ]);

        $userId = DB::table('users')->insertGetId([
            'first_name' => 'Elif',
            'last_name' => 'Demir',
            'email' => 'elif@fitness.com',
            'status' => 0,
        ]);

        $app = SellerApplication::create([
            'tracking_code' => 'SO-BAS-ADMIN01',
            'user_id' => $userId,
            'business_type' => 'company',
            'company_type' => 'limited',
            'company_name' => 'Elif Fitness Ltd.',
            'sector' => 'Fitness & Egzersiz',
            'category_ids' => [373, 378],
            'tax_number' => '1122334455',
            'status' => SellerApplication::STATUS_PENDING,
        ]);

        $adminController = new AdminSellerManageController(
            Mockery::mock(StoreManageInterface::class),
            Mockery::mock(TrashService::class)
        );

        // 1. Mark under review
        $reviewResp = $adminController->markApplicationUnderReview(
            Request::create('/api/v1/admin/seller/applications/under-review', 'PATCH', [
                'id' => $app->id,
                'internal_note' => 'Belgeler ilk kontrolden geçti.',
            ])
        );
        $this->assertSame(200, $reviewResp->getStatusCode());
        $this->assertSame(SellerApplication::STATUS_UNDER_REVIEW, (int) $app->fresh()->status);

        // 2. Update allowed categories
        $catResp = $adminController->updateApplicationCategories(
            Request::create('/api/v1/admin/seller/applications/categories', 'PATCH', [
                'id' => $app->id,
                'allowed_category_ids' => [373],
            ])
        );
        $this->assertSame(200, $catResp->getStatusCode());
        $this->assertSame([373], $app->fresh()->allowed_category_ids);

        // 3. Request missing docs
        $docsResp = $adminController->requestMissingDocuments(
            Request::create('/api/v1/admin/seller/applications/request-documents', 'PATCH', [
                'id' => $app->id,
                'admin_note' => 'İmza sirküleri eksik.',
                'missing_docs_list' => ['imza_sirkuleri'],
            ])
        );
        $this->assertSame(200, $docsResp->getStatusCode());
        $this->assertSame(SellerApplication::STATUS_MISSING_DOCS, (int) $app->fresh()->status);

        // 4. Onboarding options returns live root categories
        $publicController = new SellerOnboardingController(new SellerOnboardingService());
        $optResp = $publicController->options();
        $this->assertSame(200, $optResp->getStatusCode());
        $this->assertCount(2, $optResp->getData(true)['data']['categories']);

        // 5. Funnel metrics returns real DB counts
        $metricsResp = $adminController->sellerApplicationMetrics(
            Request::create('/api/v1/admin/seller/applications/metrics', 'GET', ['days' => 30])
        );
        $this->assertSame(200, $metricsResp->getStatusCode());
        $metrics = $metricsResp->getData(true)['metrics'];
        $this->assertSame(1, $metrics['total_applications']);
        $this->assertSame(1, $metrics['by_status']['missing_docs']);
    }
}
