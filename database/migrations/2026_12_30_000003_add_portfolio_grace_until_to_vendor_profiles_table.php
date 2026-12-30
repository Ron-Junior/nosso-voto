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
        Schema::table('vendor_profiles', function (Blueprint $table): void {
            $table->timestamp('portfolio_grace_until')
                ->nullable()
                ->after('portfolio_expires_at')
                ->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vendor_profiles', function (Blueprint $table): void {
            $table->dropIndex(['portfolio_grace_until']);
            $table->dropColumn('portfolio_grace_until');
        });
    }
};
