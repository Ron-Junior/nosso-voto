<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<VendorSubscription>
 */
class VendorSubscriptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_profile_id' => VendorProfile::factory(),
            'user_id' => fn (array $attributes) => VendorProfile::query()
                ->whereKey($attributes['vendor_profile_id'])
                ->value('user_id') ?? User::factory()->vendor(),
            'status' => VendorSubscription::STATUS_PENDING,
            'gateway_provider' => VendorSubscription::PROVIDER_SIMULATED,
            'gateway_customer_id' => null,
            'gateway_checkout_id' => 'chk_sim_'.Str::lower(Str::random(16)),
            'gateway_subscription_id' => null,
            'amount' => 39.90,
            'billing_cycle' => VendorSubscription::CYCLE_MONTHLY,
            'card_brand' => null,
            'card_last_four' => null,
            'payer_email' => fake()->safeEmail(),
            'started_at' => null,
            'current_period_starts_at' => null,
            'current_period_ends_at' => null,
            'grace_period_ends_at' => null,
            'next_billing_date' => now()->toDateString(),
            'cancel_at_period_end' => false,
            'cancelled_at' => null,
            'last_payment_failed_at' => null,
            'last_invoice_url' => null,
            'replaces_subscription_id' => null,
        ];
    }

    public function active(): static
    {
        $startsAt = now();
        $endsAt = $startsAt->copy()->addMonthNoOverflow();

        return $this->state(fn (): array => [
            'status' => VendorSubscription::STATUS_ACTIVE,
            'gateway_subscription_id' => 'sub_sim_'.Str::lower(Str::random(16)),
            'card_brand' => 'visa',
            'card_last_four' => '4242',
            'started_at' => $startsAt,
            'current_period_starts_at' => $startsAt,
            'current_period_ends_at' => $endsAt,
            'next_billing_date' => $endsAt->toDateString(),
            'grace_period_ends_at' => null,
            'cancel_at_period_end' => false,
            'cancelled_at' => null,
            'last_payment_failed_at' => null,
        ]);
    }

    public function pastDue(): static
    {
        $periodEnd = now()->subHour();
        $graceEnd = now()->addDays(VendorSubscription::GRACE_PERIOD_DAYS);

        return $this->state(fn (): array => [
            'status' => VendorSubscription::STATUS_PAST_DUE,
            'gateway_subscription_id' => 'sub_sim_'.Str::lower(Str::random(16)),
            'card_brand' => 'visa',
            'card_last_four' => '4242',
            'started_at' => now()->subMonthNoOverflow(),
            'current_period_starts_at' => now()->subMonthNoOverflow(),
            'current_period_ends_at' => $periodEnd,
            'grace_period_ends_at' => $graceEnd,
            'next_billing_date' => $periodEnd->toDateString(),
            'last_payment_failed_at' => now(),
            'last_invoice_url' => 'https://sandbox.asaas.com/i/fatura-pendente-123',
        ]);
    }

    public function cancelled(): static
    {
        $endsAt = now()->addDays(15);

        return $this->state(fn (): array => [
            'status' => VendorSubscription::STATUS_CANCELLED,
            'gateway_subscription_id' => 'sub_sim_'.Str::lower(Str::random(16)),
            'card_brand' => 'visa',
            'card_last_four' => '4242',
            'started_at' => now()->subDays(15),
            'current_period_starts_at' => now()->subDays(15),
            'current_period_ends_at' => $endsAt,
            'grace_period_ends_at' => null,
            'cancel_at_period_end' => true,
            'cancelled_at' => now(),
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => [
            'status' => VendorSubscription::STATUS_SUSPENDED,
            'gateway_subscription_id' => 'sub_sim_'.Str::lower(Str::random(16)),
            'grace_period_ends_at' => null,
            'last_payment_failed_at' => now()->subDays(6),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'status' => VendorSubscription::STATUS_EXPIRED,
            'grace_period_ends_at' => null,
            'current_period_ends_at' => now()->subDay(),
        ]);
    }

    public function asaas(): static
    {
        return $this->state(fn (): array => [
            'gateway_provider' => VendorSubscription::PROVIDER_ASAAS,
            'gateway_customer_id' => 'cus_'.Str::lower(Str::random(12)),
            'gateway_checkout_id' => 'chk_'.Str::lower(Str::random(16)),
        ]);
    }

    public function simulated(): static
    {
        return $this->state(fn (): array => [
            'gateway_provider' => VendorSubscription::PROVIDER_SIMULATED,
        ]);
    }
}
