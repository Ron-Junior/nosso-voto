<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VendorFeeExemption>
 */
class VendorFeeExemptionFactory extends Factory
{
    protected $model = VendorFeeExemption::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_profile_id' => VendorProfile::factory(),
            'fee_type' => VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO,
            'expires_at' => null,
            'reason' => 'Parceiro fundador',
            'granted_by_user_id' => User::factory()->admin(),
            'granted_at' => now(),
            'revoked_by_user_id' => null,
            'revoked_at' => null,
        ];
    }

    public function forFeeType(string $feeType): static
    {
        return $this->state(fn (): array => [
            'fee_type' => $feeType,
        ]);
    }

    public function permanent(): static
    {
        return $this->state(fn (): array => [
            'expires_at' => null,
        ]);
    }

    public function expiringIn(int $days): static
    {
        return $this->state(fn (): array => [
            'expires_at' => now()->addDays($days)->endOfDay(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'granted_at' => now()->subDays(15),
            'expires_at' => now()->subDay(),
            'revoked_by_user_id' => null,
            'revoked_at' => null,
        ]);
    }

    public function revoked(?User $admin = null): static
    {
        return $this->state(fn (): array => [
            'revoked_by_user_id' => $admin?->id ?? User::factory()->admin(),
            'revoked_at' => now(),
        ]);
    }
}
