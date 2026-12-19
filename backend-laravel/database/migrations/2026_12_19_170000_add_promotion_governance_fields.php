<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('coupons')) {
            Schema::table('coupons', function (Blueprint $table) {
                if (! Schema::hasColumn('coupons', 'funding_source')) {
                    $table->string('funding_source', 24)->default('platform')->after('status');
                }
                if (! Schema::hasColumn('coupons', 'stackable')) {
                    $table->boolean('stackable')->default(false)->after('funding_source');
                }
            });
        }

        if (Schema::hasTable('flash_sales')) {
            Schema::table('flash_sales', function (Blueprint $table) {
                if (! Schema::hasColumn('flash_sales', 'funding_source')) {
                    $table->string('funding_source', 24)->default('platform')->after('status');
                }
                if (! Schema::hasColumn('flash_sales', 'stackable')) {
                    $table->boolean('stackable')->default(false)->after('funding_source');
                }
            });
        }

        if (Schema::hasTable('shipping_campaigns')) {
            Schema::table('shipping_campaigns', function (Blueprint $table) {
                if (! Schema::hasColumn('shipping_campaigns', 'funding_source')) {
                    $table->string('funding_source', 24)->default('platform')->after('status');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('coupons')) {
            Schema::table('coupons', function (Blueprint $table) {
                foreach (['stackable', 'funding_source'] as $col) {
                    if (Schema::hasColumn('coupons', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('flash_sales')) {
            Schema::table('flash_sales', function (Blueprint $table) {
                foreach (['stackable', 'funding_source'] as $col) {
                    if (Schema::hasColumn('flash_sales', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('shipping_campaigns')) {
            Schema::table('shipping_campaigns', function (Blueprint $table) {
                if (Schema::hasColumn('shipping_campaigns', 'funding_source')) {
                    $table->dropColumn('funding_source');
                }
            });
        }
    }
};
