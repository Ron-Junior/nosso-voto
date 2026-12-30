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
        Schema::create('vendor_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_profile_id')
                ->constrained('vendor_profiles')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->string('gateway_provider', 40)->default('asaas');
            $table->string('gateway_customer_id', 120)->nullable()->index();
            $table->string('gateway_checkout_id', 120)->nullable()->unique();
            $table->string('gateway_subscription_id', 120)->nullable()->unique();
            $table->decimal('amount', 10, 2);
            $table->string('billing_cycle', 20)->default('monthly');
            $table->string('card_brand', 40)->nullable();
            $table->string('card_last_four', 4)->nullable();
            $table->string('payer_email', 255)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('current_period_starts_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable()->index();
            $table->timestamp('grace_period_ends_at')->nullable()->index();
            $table->date('next_billing_date')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('last_payment_failed_at')->nullable();
            $table->text('last_invoice_url')->nullable();
            $table->foreignId('replaces_subscription_id')
                ->nullable()
                ->constrained('vendor_subscriptions')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['vendor_profile_id', 'status', 'created_at'], 'vendor_subscriptions_profile_status_created_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                CREATE UNIQUE INDEX vendor_subscriptions_one_live_per_profile
                ON vendor_subscriptions (vendor_profile_id)
                WHERE status IN ('active', 'past_due')
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS vendor_subscriptions_one_live_per_profile');
        }

        Schema::dropIfExists('vendor_subscriptions');
    }
};
