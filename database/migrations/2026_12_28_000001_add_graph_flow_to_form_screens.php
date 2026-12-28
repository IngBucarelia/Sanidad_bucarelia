<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_screens', function (Blueprint $table) {
            $table->foreignId('next_screen_id')
                ->nullable()
                ->after('branch_catalog_item_id')
                ->constrained('form_screens')
                ->nullOnDelete();
            $table->string('source_guid')->nullable()->after('type');
            $table->string('source_type')->nullable()->after('source_guid');
            $table->json('source_metadata')->nullable()->after('source_type');

            $table->index(['project_form_id', 'source_guid']);
        });

        Schema::table('form_screen_options', function (Blueprint $table) {
            $table->foreignId('target_screen_id')
                ->nullable()
                ->after('form_screen_id')
                ->constrained('form_screens')
                ->nullOnDelete();
            $table->string('source_guid')->nullable()->after('target_screen_id');
            $table->string('source_type')->nullable()->after('source_guid');
        });

        Schema::create('form_screen_buttons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_screen_id')->constrained()->cascadeOnDelete();
            $table->foreignId('target_screen_id')->nullable()->constrained('form_screens')->nullOnDelete();
            $table->string('label');
            $table->string('color', 100)->nullable();
            $table->string('source_guid')->nullable();
            $table->string('source_type')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['form_screen_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_screen_buttons');

        Schema::table('form_screen_options', function (Blueprint $table) {
            $table->dropConstrainedForeignId('target_screen_id');
            $table->dropColumn(['source_guid', 'source_type']);
        });

        Schema::table('form_screens', function (Blueprint $table) {
            $table->dropIndex(['project_form_id', 'source_guid']);
            $table->dropConstrainedForeignId('next_screen_id');
            $table->dropColumn(['source_guid', 'source_type', 'source_metadata']);
        });
    }
};
