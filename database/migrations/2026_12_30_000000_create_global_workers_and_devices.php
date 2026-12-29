<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workers', function (Blueprint $table) {
            $table->id();
            $table->string('document_number', 50)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('installation_id')->unique();
            $table->string('name');
            $table->string('token_hash', 64)->nullable()->unique();
            $table->string('app_version', 50)->nullable();
            $table->timestamp('activated_at');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->foreignId('deactivated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('project_workers', function (Blueprint $table) {
            $table->foreignId('worker_id')->nullable()->after('id')->constrained('workers')->cascadeOnDelete();
            $table->index(['project_id', 'worker_id']);
        });

        Schema::table('project_devices', function (Blueprint $table) {
            $table->foreignId('device_id')->nullable()->after('id')->constrained('devices')->cascadeOnDelete();
            $table->index(['project_id', 'device_id']);
        });

        $this->migrateWorkers();
        $this->migrateDevices();
    }

    public function down(): void
    {
        Schema::table('project_devices', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'device_id']);
            $table->dropConstrainedForeignId('device_id');
        });

        Schema::table('project_workers', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'worker_id']);
            $table->dropConstrainedForeignId('worker_id');
        });

        Schema::dropIfExists('devices');
        Schema::dropIfExists('workers');
    }

    private function migrateWorkers(): void
    {
        $assignments = DB::table('project_workers')->orderBy('id')->get();

        $workerIds = [];
        foreach ($assignments as $assignment) {
            $document = preg_replace('/[^0-9]/', '', trim((string) $assignment->document_number)) ?? '';
            if ($document === '') {
                continue;
            }

            if (! isset($workerIds[$document])) {
                $workerIds[$document] = DB::table('workers')->insertGetId([
                    'document_number' => $document,
                    'name' => trim((string) $assignment->name),
                    'is_active' => true,
                    'created_at' => $assignment->created_at,
                    'updated_at' => $assignment->updated_at,
                ]);
            }

            DB::table('project_workers')
                ->where('id', $assignment->id)
                ->update(['worker_id' => $workerIds[$document]]);
        }
    }

    private function migrateDevices(): void
    {
        $assignments = DB::table('project_devices')->orderBy('id')->get();

        $deviceIds = [];
        foreach ($assignments as $assignment) {
            $installationId = (string) $assignment->installation_id;

            if (! isset($deviceIds[$installationId])) {
                $installationAssignments = $assignments
                    ->where('installation_id', $installationId)
                    ->sortByDesc(fn ($item) => $item->last_seen_at ?? $item->activated_at)
                    ->values();
                $current = $installationAssignments->first();
                $activeAssignments = $installationAssignments->whereNull('deactivated_at');

                $deviceIds[$installationId] = DB::table('devices')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'installation_id' => $installationId,
                    'name' => trim((string) $current->name),
                    'token_hash' => $current->token_hash,
                    'app_version' => $current->app_version,
                    'activated_at' => $current->activated_at,
                    'last_seen_at' => $current->last_seen_at,
                    'deactivated_at' => $activeAssignments->isNotEmpty() ? null : $current->deactivated_at,
                    'deactivated_by' => $activeAssignments->isNotEmpty() ? null : $current->deactivated_by,
                    'created_at' => $current->created_at,
                    'updated_at' => $current->updated_at,
                ]);
            }

            DB::table('project_devices')
                ->where('id', $assignment->id)
                ->update(['device_id' => $deviceIds[$installationId]]);
        }
    }
};
