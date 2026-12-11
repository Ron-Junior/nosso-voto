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
        Schema::table('gift_purchases', function (Blueprint $table): void {
            $table->unsignedTinyInteger('installments')->default(1)->after('payment_method');
            $table->decimal('installment_amount', 10, 2)->nullable()->after('installments');
            $table->decimal('installment_interest_amount', 10, 2)->default(0)->after('installment_amount');
            $table->decimal('buyer_total_amount', 10, 2)->default(0)->after('installment_interest_amount');
            $table->string('card_brand', 32)->nullable()->after('buyer_total_amount');
            $table->string('card_last_four', 4)->nullable()->after('card_brand');
            $table->string('gateway_status', 40)->nullable()->after('gateway_transaction_id');
            $table->string('gateway_status_detail', 100)->nullable()->after('gateway_status');
            $table->text('pix_qr_code')->nullable()->after('gateway_status_detail');
            $table->text('pix_qr_code_base64')->nullable()->after('pix_qr_code');
        });

        DB::table('gift_purchases')->update([
            'buyer_total_amount' => DB::raw('gross_amount + installment_interest_amount'),
            'installment_amount' => DB::raw('gross_amount'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('gift_purchases', function (Blueprint $table): void {
            $table->dropColumn([
                'installments',
                'installment_amount',
                'installment_interest_amount',
                'buyer_total_amount',
                'card_brand',
                'card_last_four',
                'gateway_status',
                'gateway_status_detail',
                'pix_qr_code',
                'pix_qr_code_base64',
            ]);
        });
    }
};

