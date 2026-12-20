<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('pinterest_inspirations', function (Blueprint $table) {
            $table->jsonb('categories')->default('[]')->after('category');
        });

        DB::statement("UPDATE pinterest_inspirations SET categories = jsonb_build_array(category) WHERE categories = '[]'::jsonb AND category IS NOT NULL AND category <> ''");
        DB::statement('CREATE INDEX pinterest_inspirations_categories_gin_index ON pinterest_inspirations USING GIN (categories)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS pinterest_inspirations_categories_gin_index');

        Schema::table('pinterest_inspirations', function (Blueprint $table) {
            $table->dropColumn('categories');
        });
    }
};
