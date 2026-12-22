<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('estimated_guests')->nullable()->after('venue_name');
            $table->string('wedding_style', 40)->nullable()->after('estimated_guests');
            $table->text('couple_brief')->nullable()->after('wedding_style');
            $table->boolean('public_profile_enabled')->default(true)->after('couple_brief');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->dropColumn([
                'estimated_guests',
                'wedding_style',
                'couple_brief',
                'public_profile_enabled',
            ]);
        });
    }
};
