<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_screens', function (Blueprint $table) {
            $table->foreignId('branch_owner_screen_id')
                ->nullable()
                ->after('project_form_id')
                ->constrained('form_screens')
                ->nullOnDelete();
            $table->foreignId('branch_option_id')
                ->nullable()
                ->after('branch_owner_screen_id')
                ->constrained('form_screen_options')
                ->nullOnDelete();
            $table->foreignId('branch_catalog_item_id')
                ->nullable()
                ->after('branch_option_id')
                ->constrained('catalog_items')
                ->nullOnDelete();
            $table->boolean('is_return_point')
                ->default(false)
                ->after('max_photos');

            $table->index(['project_form_id', 'branch_owner_screen_id', 'branch_option_id'], 'form_screens_branch_option_index');
            $table->index(['project_form_id', 'branch_owner_screen_id', 'branch_catalog_item_id'], 'form_screens_branch_catalog_item_index');
        });
    }

    public function down(): void
    {
        Schema::table('form_screens', function (Blueprint $table) {
            $table->dropForeign(['branch_owner_screen_id']);
            $table->dropForeign(['branch_option_id']);
            $table->dropForeign(['branch_catalog_item_id']);
            $table->dropIndex('form_screens_branch_option_index');
            $table->dropIndex('form_screens_branch_catalog_item_index');
            $table->dropColumn([
                'branch_owner_screen_id',
                'branch_option_id',
                'branch_catalog_item_id',
                'is_return_point',
            ]);
        });
    }
};
