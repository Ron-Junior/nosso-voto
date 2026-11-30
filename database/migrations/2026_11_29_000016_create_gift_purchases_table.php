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
        Schema::create('gift_purchases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wedding_id')->constrained('weddings')->cascadeOnDelete();
            $table->foreignId('gift_item_id')->constrained('gift_items')->cascadeOnDelete();
            $table->string('guest_name');
            $table->string('guest_email')->nullable();
            $table->text('guest_message')->nullable();
            $table->string('payment_method', 20);
            $table->decimal('gross_amount', 10, 2);
            $table->decimal('platform_fee_amount', 10, 2);
            $table->decimal('net_couple_amount', 10, 2);
            $table->decimal('fee_percent_snapshot', 5, 2);
            $table->string('fee_mode_snapshot', 32)->default('absorb');
            $table->string('gateway_provider', 32)->default('asaas');
            $table->string('gateway_transaction_id', 191)->nullable()->unique();
            $table->string('status', 20)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['wedding_id', 'status', 'paid_at']);
            $table->index(['gift_item_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gift_purchases');
    }
};
