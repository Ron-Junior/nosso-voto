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
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('gift_card_max_installments')->default(12)->after('platform_gift_fee_percent');
            $table->decimal('gift_card_min_installment_amount', 10, 2)->default(20.00)->after('gift_card_max_installments');
            $table->decimal('gift_card_simulated_monthly_interest_percent', 5, 2)->default(2.99)->after('gift_card_min_installment_amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'gift_card_max_installments',
                'gift_card_min_installment_amount',
                'gift_card_simulated_monthly_interest_percent',
            ]);
        });
    }
};

