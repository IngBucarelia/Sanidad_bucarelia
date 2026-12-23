<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('form_screens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_form_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('title');
            $table->text('help_text')->nullable();
            $table->boolean('is_required')->default(false);
            $table->string('options_display', 20)->default('text_only');
            $table->foreignId('catalog_id')->nullable()->constrained('catalogs')->nullOnDelete();
            $table->decimal('min_value', 14, 4)->nullable();
            $table->decimal('max_value', 14, 4)->nullable();
            $table->unsignedTinyInteger('max_photos')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['project_form_id', 'sort_order']);
        });

        Schema::create('form_screen_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_screen_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('icon', 50)->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['form_screen_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_screen_options');
        Schema::dropIfExists('form_screens');
        Schema::dropIfExists('project_forms');
    }
};
