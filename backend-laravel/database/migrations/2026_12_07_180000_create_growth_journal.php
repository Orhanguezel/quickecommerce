<?php

use App\Services\GrowthJournal\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_tasks', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 240);
            $table->text('detail');
            $table->date('due_date')->nullable();
            $table->string('owner', 16);
            $table->string('status', 16)->default('acik');
            $table->date('done_date')->nullable();
            $table->text('done_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('mcp_key', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['status', 'due_date', 'id']);
        });

        Schema::create('growth_stories', function (Blueprint $table): void {
            $table->id();
            $table->date('entry_date');
            $table->string('kind', 24);
            $table->string('title', 240);
            $table->text('body');
            $table->foreignId('task_id')->nullable()->constrained('growth_tasks')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['entry_date', 'id']);
        });

        Schema::create('growth_story_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('story_id')->constrained('growth_stories')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        $permission = DB::table('permissions')->insertGetId([
            'name' => Access::PERMISSION,
            'guard_name' => 'api',
            'available_for' => 'system_level',
            'module_title' => 'Büyüme Günlüğü',
            'perm_title' => 'Büyüme Günlüğü',
            'icon' => 'BookOpen',
            'options' => json_encode(Access::ACTIONS, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $role = DB::table('roles')->where('name', 'Super Admin')->where('guard_name', 'api')->value('id');
        if ($role !== null) {
            DB::table('role_has_permissions')->insert([
                'role_id' => $role, 'permission_id' => $permission,
                ...array_fill_keys(Access::ACTIONS, true),
            ]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', Access::PERMISSION)->where('guard_name', 'api')
            ->where('available_for', 'system_level')->delete();
        Schema::dropIfExists('growth_story_comments');
        Schema::dropIfExists('growth_stories');
        Schema::dropIfExists('growth_tasks');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
