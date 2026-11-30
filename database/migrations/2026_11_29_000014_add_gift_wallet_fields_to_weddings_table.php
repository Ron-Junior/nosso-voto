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
            $table->string('gift_fee_mode', 32)->default('absorb')->after('estimated_budget');
            $table->timestamp('gift_fee_acknowledged_at')->nullable()->after('gift_fee_mode');
            $table->string('pix_key_type', 20)->default('cpf')->after('gift_fee_acknowledged_at');
            $table->string('pix_key', 191)->nullable()->after('pix_key_type');
            $table->decimal('wallet_balance_available', 12, 2)->default(0)->after('pix_key');
            $table->decimal('wallet_total_received', 12, 2)->default(0)->after('wallet_balance_available');
            $table->decimal('wallet_total_withdrawn', 12, 2)->default(0)->after('wallet_total_received');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->dropColumn([
                'gift_fee_mode',
                'gift_fee_acknowledged_at',
                'pix_key_type',
                'pix_key',
                'wallet_balance_available',
                'wallet_total_received',
                'wallet_total_withdrawn',
            ]);
        });
    }
};
