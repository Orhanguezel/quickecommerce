<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * BDDK mevzuatı ve ödeme sağlayıcı kısıtları gereği varsayılan olarak taksite
     * kapalı (yalnız tek çekim) tutulması gereken kök kategori slug'ları.
     */
    private const RESTRICTED_ROOT_SLUGS = [
        'spor-beslenmesi' => 'Gıda ve takviye edici gıda grubu (BDDK taksit kısıtı)',
        'market' => 'Gıda / market grubu (BDDK taksit kısıtı)',
        'firin-pastane' => 'Gıda grubu (BDDK taksit kısıtı)',
        'eczane-saglik' => 'Sağlık / takviye ürün grubu (taksit kısıtı)',
        'makyaj-guzellik' => 'Kozmetik grubu (BDDK taksit kısıtı)',
        'fast-food' => 'Gıda grubu (BDDK taksit kısıtı)',
        'kasap' => 'Gıda grubu (BDDK taksit kısıtı)',
        'dondurma' => 'Gıda grubu (BDDK taksit kısıtı)',
        'cilt-ve-vucut-bakimi' => 'Kozmetik / kişisel bakım grubu (BDDK taksit kısıtı)',
        'temizlik' => 'Temizlik / tüketim grubu (taksit kısıtı)',
        'hazir-yemekler' => 'Gıda grubu (BDDK taksit kısıtı)',
        'dijital-urunler' => 'Dijital ürün grubu (taksit kısıtı)',
        'kisisel-bakim' => 'Kişisel bakım / kozmetik grubu (BDDK taksit kısıtı)',
        'telefon-bataryasi-aksesuar' => 'Telefon kategorisi / aksesuar kısıtı (doğrulama sonrası güncellenebilir)',
    ];

    public function up(): void
    {
        if (Schema::hasTable('product_category')) {
            Schema::table('product_category', function (Blueprint $table) {
                if (! Schema::hasColumn('product_category', 'installment_allowed')) {
                    $table->boolean('installment_allowed')->nullable()->after('status');
                }
                if (! Schema::hasColumn('product_category', 'max_installment')) {
                    $table->unsignedTinyInteger('max_installment')->nullable()->after('installment_allowed');
                }
                if (! Schema::hasColumn('product_category', 'installment_note')) {
                    $table->string('installment_note', 255)->nullable()->after('max_installment');
                }
            });

            foreach (self::RESTRICTED_ROOT_SLUGS as $slug => $note) {
                DB::table('product_category')
                    ->where('category_slug', $slug)
                    ->whereNull('installment_allowed')
                    ->update([
                        'installment_allowed' => false,
                        'max_installment' => 1,
                        'installment_note' => $note,
                    ]);
            }
        }

        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (! Schema::hasColumn('products', 'installment_allowed')) {
                    $table->boolean('installment_allowed')->nullable()->after('status');
                }
                if (! Schema::hasColumn('products', 'max_installment')) {
                    $table->unsignedTinyInteger('max_installment')->nullable()->after('installment_allowed');
                }
            });
        }

        if (Schema::hasTable('order_masters')) {
            Schema::table('order_masters', function (Blueprint $table) {
                if (! Schema::hasColumn('order_masters', 'installment_count')) {
                    $table->unsignedTinyInteger('installment_count')->default(1)->after('paid_amount');
                }
                if (! Schema::hasColumn('order_masters', 'installment_fee_amount')) {
                    $table->decimal('installment_fee_amount', 12, 2)->default(0)->after('installment_count');
                }
                if (! Schema::hasColumn('order_masters', 'card_family')) {
                    $table->string('card_family', 64)->nullable()->after('installment_fee_amount');
                }
                if (! Schema::hasColumn('order_masters', 'card_association')) {
                    $table->string('card_association', 64)->nullable()->after('card_family');
                }
                if (! Schema::hasColumn('order_masters', 'bin_number')) {
                    $table->string('bin_number', 12)->nullable()->after('card_association');
                }
                if (! Schema::hasColumn('order_masters', 'enabled_installments_json')) {
                    $table->text('enabled_installments_json')->nullable()->after('bin_number');
                }
            });
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive to preserve order payment audit trails and category rules.
    }
};
