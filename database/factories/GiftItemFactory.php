<?php

namespace Database\Factories;

use App\Models\GiftItem;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GiftItem>
 */
class GiftItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'wedding_id' => Wedding::factory(),
            'title' => fake()->randomElement([
                'Jantar Romântico na Lua de Mel',
                'Passeio de Barco ao Pôr do Sol',
                'Jogo de Panelas Inox',
                'Cafeteira Expresso para a Casa Nova',
                'Diária em Hotel Fazenda',
            ]),
            'description' => fake()->sentence(12),
            'category' => fake()->randomElement(GiftItem::CATEGORIES),
            'image_url' => null,
            'base_price' => 200.00,
            'quota_total' => 5,
            'quota_sold' => 0,
            'is_active' => true,
        ];
    }

    public function soldOut(): static
    {
        return $this->state(fn (array $attributes): array => [
            'quota_total' => max(1, (int) ($attributes['quota_total'] ?? 1)),
            'quota_sold' => max(1, (int) ($attributes['quota_total'] ?? 1)),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
