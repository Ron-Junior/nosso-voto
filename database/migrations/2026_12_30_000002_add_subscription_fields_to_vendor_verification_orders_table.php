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
        Schema::table('vendor_verification_orders', function (Blueprint $table): void {
            $table->foreignId('vendor_subscription_id')
                ->nullable()
                ->after('user_id')
                ->constrained('vendor_subscriptions')
                ->nullOnDelete();
            $table->text('gateway_invoice_url')->nullable()->after('gateway_status_detail');
            $table->unsignedInteger('cycle_number')->nullable()->after('plan_days');

            $table->index('vendor_subscription_id', 'vendor_verification_orders_subscription_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vendor_verification_orders', function (Blueprint $table): void {
            $table->dropIndex('vendor_verification_orders_subscription_idx');
            $table->dropConstrainedForeignId('vendor_subscription_id');
            $table->dropColumn(['gateway_invoice_url', 'cycle_number']);
        });
    }
};
