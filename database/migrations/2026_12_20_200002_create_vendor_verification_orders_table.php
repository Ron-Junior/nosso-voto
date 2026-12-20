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
        Schema::create('vendor_verification_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')->constrained('vendor_profiles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('plan_days')->default(30);
            $table->decimal('amount', 10, 2);
            $table->string('payment_method', 20);
            $table->string('status', 20)->default('pending')->index();
            $table->string('gateway_provider', 40)->default('mercadopago');
            $table->string('gateway_transaction_id', 120)->nullable()->unique();
            $table->string('gateway_status', 60)->nullable();
            $table->string('gateway_status_detail', 120)->nullable();
            $table->text('pix_qr_code')->nullable();
            $table->text('pix_qr_code_base64')->nullable();
            $table->timestamp('pix_expires_at')->nullable();
            $table->string('card_brand', 40)->nullable();
            $table->string('card_last_four', 4)->nullable();
            $table->string('payer_email', 255)->nullable();
            $table->timestamp('period_starts_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(
                ['vendor_profile_id', 'status', 'created_at'],
                'vendor_verification_orders_profile_status_created_idx',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vendor_verification_orders');
    }
};
