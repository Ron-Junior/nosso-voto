<?php

namespace Database\Factories;

use App\Models\VendorBlockedDate;
use App\Models\VendorProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VendorBlockedDate>
 */
class VendorBlockedDateFactory extends Factory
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
            'blocked_date' => now()->addDays(15)->toDateString(),
            'block_type' => VendorBlockedDate::TYPE_INDISPONIVEL,
            'reason' => 'Data reservada',
            'notes' => null,
        ];
    }
}
