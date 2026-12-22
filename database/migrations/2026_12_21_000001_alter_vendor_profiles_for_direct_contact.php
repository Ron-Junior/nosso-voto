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
        Schema::table('vendor_profiles', function (Blueprint $table): void {
            $table->dropColumn('price_from');
            $table->string('whatsapp')->nullable()->change();
            $table->string('preferred_contact_channel', 20)->nullable()->after('instagram');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('vendor_profiles')->whereNull('whatsapp')->update(['whatsapp' => '']);

        Schema::table('vendor_profiles', function (Blueprint $table): void {
            $table->dropColumn('preferred_contact_channel');
            $table->string('whatsapp')->nullable(false)->change();
            $table->decimal('price_from', 10, 2)->nullable()->after('cover_image_url');
        });
    }
};
