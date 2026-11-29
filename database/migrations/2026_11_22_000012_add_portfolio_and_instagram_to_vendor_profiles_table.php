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
        Schema::table('vendor_profiles', function (Blueprint $table) {
            $table->boolean('has_paid_portfolio')->default(false)->index()->after('highlight_expires_at');
            $table->timestamp('portfolio_expires_at')->nullable()->after('has_paid_portfolio');
            $table->string('instagram_user_id')->nullable()->after('portfolio_expires_at');
            $table->text('instagram_access_token')->nullable()->after('instagram_user_id');
            $table->timestamp('instagram_token_expires_at')->nullable()->after('instagram_access_token');
            $table->timestamp('instagram_last_synced_at')->nullable()->after('instagram_token_expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vendor_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'has_paid_portfolio',
                'portfolio_expires_at',
                'instagram_user_id',
                'instagram_access_token',
                'instagram_token_expires_at',
                'instagram_last_synced_at',
            ]);
        });
    }
};

