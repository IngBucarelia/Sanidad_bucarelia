<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_activations', function (Blueprint $table) {
            $table->unsignedSmallInteger('uses')->default(0)->after('max_attempts');
            $table->unsignedSmallInteger('max_uses')->default(1)->after('uses');
        });

        Schema::create('device_activation_project', function (Blueprint $table) {
            $table->foreignId('device_activation_id')->constrained('device_activations')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['device_activation_id', 'project_id']);
        });

        $timestamp = now();
        DB::table('device_activations')
            ->select(['id', 'project_id'])
            ->orderBy('id')
            ->chunkById(500, function ($activations) use ($timestamp): void {
                $rows = $activations->map(fn ($activation): array => [
                    'device_activation_id' => $activation->id,
                    'project_id' => $activation->project_id,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ])->all();

                DB::table('device_activation_project')->insertOrIgnore($rows);
            }, 'id');
    }

    public function down(): void
    {
        Schema::dropIfExists('device_activation_project');

        Schema::table('device_activations', function (Blueprint $table) {
            $table->dropColumn(['uses', 'max_uses']);
        });
    }
};
