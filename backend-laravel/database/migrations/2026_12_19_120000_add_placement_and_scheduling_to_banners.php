<?php

use App\Support\BannerSlotRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            if (!Schema::hasColumn('banners', 'mobile_image')) {
                $table->string('mobile_image')->nullable()->after('thumbnail_image');
            }
            if (!Schema::hasColumn('banners', 'starts_at')) {
                $table->timestamp('starts_at')->nullable()->after('desktop_columns');
            }
            if (!Schema::hasColumn('banners', 'ends_at')) {
                $table->timestamp('ends_at')->nullable()->after('starts_at');
            }
            if (!Schema::hasColumn('banners', 'target_audience')) {
                $table->string('target_audience', 16)->default('all')->after('ends_at');
            }
            if (!Schema::hasColumn('banners', 'device_visibility')) {
                $table->string('device_visibility', 16)->default('all')->after('target_audience');
            }
            if (!Schema::hasColumn('banners', 'campaign_type')) {
                $table->string('campaign_type', 32)->nullable()->after('device_visibility');
            }
            if (!Schema::hasColumn('banners', 'campaign_id')) {
                $table->unsignedBigInteger('campaign_id')->nullable()->after('campaign_type');
            }
        });

        if (!Schema::hasTable('banner_placements')) {
            Schema::create('banner_placements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('banner_id')->constrained('banners')->cascadeOnDelete();
                $table->string('slot_key', 64);
                $table->integer('sort_order')->default(0);
                $table->unsignedTinyInteger('columns')->default(1);
                $table->string('device_visibility', 16)->default('all');
                $table->string('target_audience', 16)->default('all');
                $table->tinyInteger('status')->default(1);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->timestamps();

                $table->index(['slot_key', 'status', 'sort_order'], 'banner_placements_slot_lookup');
                $table->index(['banner_id', 'slot_key'], 'banner_placements_banner_slot');
            });
        }

        // Backfill existing home_page banners cleanly if no placements exist yet.
        if (DB::table('banner_placements')->count() === 0) {
            $now = now();
            $banners = DB::table('banners')
                ->where('location', 'home_page')
                ->orderBy('desktop_row')
                ->orderBy('display_order')
                ->orderBy('id')
                ->get(['id', 'desktop_row', 'desktop_columns', 'display_order', 'status']);

            foreach ($banners as $idx => $banner) {
                $slotKey = BannerSlotRegistry::defaultSlotForDesktopRow($banner->desktop_row);
                $cols = (int) ($banner->desktop_columns ?? 3);
                $cols = max(1, min(3, $cols));

                DB::table('banner_placements')->insert([
                    'banner_id' => $banner->id,
                    'slot_key' => $slotKey,
                    'sort_order' => (int) ($banner->display_order ?? $idx),
                    'columns' => $cols,
                    'device_visibility' => 'all',
                    'target_audience' => 'all',
                    'status' => (int) ($banner->status ?? 1),
                    'starts_at' => null,
                    'ends_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('banner_placements');

        Schema::table('banners', function (Blueprint $table) {
            foreach (['campaign_id', 'campaign_type', 'device_visibility', 'target_audience', 'ends_at', 'starts_at', 'mobile_image'] as $col) {
                if (Schema::hasColumn('banners', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
