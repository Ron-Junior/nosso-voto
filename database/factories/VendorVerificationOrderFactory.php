<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorVerificationOrder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<VendorVerificationOrder>
 */
class VendorVerificationOrderFactory extends Factory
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
            'plan_days' => VendorVerificationOrder::DEFAULT_PLAN_DAYS,
            'amount' => 39.90,
            'payment_method' => VendorVerificationOrder::METHOD_PIX,
            'status' => VendorVerificationOrder::STATUS_PENDING,
            'gateway_provider' => VendorVerificationOrder::PROVIDER_SIMULATED,
            'gateway_transaction_id' => 'sim_verif_'.Str::lower(Str::random(18)),
            'gateway_status' => 'pending',
            'gateway_status_detail' => 'pending_waiting_transfer',
            'pix_qr_code' => '00020126580014BR.GOV.BCB.PIX0136nossovoto-verificacao-simulada',
            'pix_qr_code_base64' => null,
            'pix_expires_at' => now()->addMinutes(30),
            'card_brand' => null,
            'card_last_four' => null,
            'payer_email' => fake()->safeEmail(),
            'period_starts_at' => null,
            'period_ends_at' => null,
            'paid_at' => null,
        ];
    }

    public function paid(): static
    {
        $startsAt = now();
        $endsAt = $startsAt->copy()->addDays(VendorVerificationOrder::DEFAULT_PLAN_DAYS);

        return $this->state(fn (): array => [
            'status' => VendorVerificationOrder::STATUS_PAID,
            'gateway_status' => 'approved',
            'gateway_status_detail' => 'accredited',
            'period_starts_at' => $startsAt,
            'period_ends_at' => $endsAt,
            'paid_at' => $startsAt,
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => VendorVerificationOrder::STATUS_FAILED,
            'gateway_status' => 'rejected',
            'gateway_status_detail' => 'cc_rejected_insufficient_amount',
        ]);
    }

    public function creditCard(string $brand = 'visa', string $lastFour = '4242'): static
    {
        return $this->state(fn (): array => [
            'payment_method' => VendorVerificationOrder::METHOD_CREDIT_CARD,
            'pix_qr_code' => null,
            'pix_qr_code_base64' => null,
            'pix_expires_at' => null,
            'card_brand' => $brand,
            'card_last_four' => $lastFour,
        ]);
    }
}
