<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'last_synced_at')) {
                $table->timestamp('last_synced_at')->nullable()->after('is_active');
            }
        });

        Schema::create('records', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('project_version_id')->constrained('project_versions')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->json('answers');
            $table->decimal('gps_latitude', 10, 7)->nullable();
            $table->decimal('gps_longitude', 10, 7)->nullable();
            $table->unsignedInteger('gps_accuracy')->nullable();
            $table->string('gps_flag', 20)->default('missing');
            $table->timestamp('gps_captured_at')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('synced_at')->nullable(); // <-- Cambio aplicado aquí
            $table->timestamps();

            $table->index(['project_id', 'version_number']);
            $table->index(['user_id', 'synced_at']);
        });

        Schema::create('record_photos', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('record_id')->constrained('records')->cascadeOnDelete();
            $table->unsignedBigInteger('screen_id');
            $table->string('path');
            $table->string('mime_type', 64)->default('image/jpeg');
            $table->unsignedInteger('size')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamps();

            $table->index(['record_id', 'screen_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('record_photos');
        Schema::dropIfExists('records');

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'last_synced_at')) {
                $table->dropColumn('last_synced_at');
            }
        });
    }
};