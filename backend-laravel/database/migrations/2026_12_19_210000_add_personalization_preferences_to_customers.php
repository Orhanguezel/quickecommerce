<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (! Schema::hasColumn('customers', 'personalization_enabled')) {
                $table->boolean('personalization_enabled')->default(true)->after('status');
            }
            if (! Schema::hasColumn('customers', 'marketing_consent')) {
                $table->boolean('marketing_consent')->default(false)->after('personalization_enabled');
            }
            if (! Schema::hasColumn('customers', 'personalization_updated_at')) {
                $table->timestamp('personalization_updated_at')->nullable()->after('marketing_consent');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            foreach (['personalization_enabled', 'marketing_consent', 'personalization_updated_at'] as $column) {
                if (Schema::hasColumn('customers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
