<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_workers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('document_number', 50);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['project_id', 'document_number']);
            $table->index(['project_id', 'is_active']);
        });

        Schema::create('device_activations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('code', 12)->unique();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(10);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['project_id', 'expires_at']);
        });

        Schema::create('project_devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->uuid('installation_id');
            $table->string('name');
            $table->string('token_hash', 64)->unique();
            $table->string('app_version', 50)->nullable();
            $table->timestamp('activated_at');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->foreignId('deactivated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'installation_id']);
            $table->index(['project_id', 'deactivated_at']);
        });

        Schema::table('records', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->foreignId('project_device_id')->nullable()->after('user_id')->constrained('project_devices')->restrictOnDelete();
            $table->string('worker_document', 50)->nullable()->after('project_device_id');
            $table->string('worker_name')->nullable()->after('worker_document');
            $table->string('app_version', 50)->nullable()->after('worker_name');
            $table->boolean('needs_review')->default(false)->after('app_version');

            $table->index(['project_id', 'worker_document']);
            $table->index(['project_id', 'project_device_id']);
            $table->index(['project_id', 'needs_review']);
        });

        $formIds = DB::table('project_forms')->pluck('id');
        foreach ($formIds as $formId) {
            $mainQuery = DB::table('form_screens')
                ->where('project_form_id', $formId)
                ->whereNull('branch_owner_screen_id')
                ->whereNull('branch_option_id')
                ->whereNull('branch_catalog_item_id');

            if (! (clone $mainQuery)->where('type', 'worker_document')->exists()) {
                (clone $mainQuery)->where('sort_order', '>=', 1)->increment('sort_order');
                DB::table('form_screens')->insert([
                    'project_form_id' => $formId,
                    'type' => 'worker_document',
                    'title' => 'Cédula del trabajador',
                    'help_text' => 'Escribe la cédula y confirma el nombre antes de continuar.',
                    'is_required' => true,
                    'options_display' => 'text_only',
                    'sort_order' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('records', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'worker_document']);
            $table->dropIndex(['project_id', 'project_device_id']);
            $table->dropIndex(['project_id', 'needs_review']);
            $table->dropConstrainedForeignId('project_device_id');
            $table->dropColumn(['worker_document', 'worker_name', 'app_version', 'needs_review']);
        });

        Schema::dropIfExists('project_devices');
        Schema::dropIfExists('device_activations');
        Schema::dropIfExists('project_workers');
    }
};
