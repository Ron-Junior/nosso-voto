<?php

namespace Database\Factories;

use App\Models\BannerCycle;
use App\Support\BrazilRegions;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BannerCycle>
 */
class BannerCycleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Ciclo Bimestral • São Paulo e Grande SP',
            'region_slug' => fn (array $attributes): string => BrazilRegions::resolveRegion(
                $attributes['city'] ?? null,
                $attributes['state'] ?? null,
            ) ?? 'sao-paulo-e-grande-sp',
            'state' => null,
            'city' => null,
            'duration_months' => 2,
            'max_slots' => BannerCycle::HARD_MAX_SLOTS,
            'price' => 149.90,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonths(2),
            'is_active' => true,
        ];
    }

    public function forRegion(string $regionSlug): static
    {
        return $this->state(fn (): array => [
            'region_slug' => $regionSlug,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
