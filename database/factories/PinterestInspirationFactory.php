<?php

namespace Database\Factories;

use App\Models\PinterestInspiration;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PinterestInspiration>
 */
class PinterestInspirationFactory extends Factory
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
            'category' => fake()->randomElement(PinterestInspiration::CATEGORIES),
            'categories' => fn (array $attributes): array => [
                isset($attributes['category']) && is_string($attributes['category'])
                    ? $attributes['category']
                    : PinterestInspiration::CATEGORY_DECORACAO,
            ],
            'type' => PinterestInspiration::TYPE_PIN,
            'title' => fake()->sentence(4),
            'pinterest_url' => 'https://br.pinterest.com/pin/'.fake()->numerify('##########').'/',
            'image_url' => 'https://i.pinimg.com/736x/'.fake()->bothify('##/##/##/########').'.jpg',
            'bride_notes' => fake()->sentence(8),
            'source' => PinterestInspiration::SOURCE_WEB,
        ];
    }

    /**
     * @param  array<int, string>  $categories
     */
    public function categories(array $categories): static
    {
        $clean = PinterestInspiration::sanitizeCategories($categories);

        if ($clean === []) {
            $clean = [PinterestInspiration::CATEGORY_DECORACAO];
        }

        return $this->state(fn (): array => [
            'category' => $clean[0],
            'categories' => $clean,
        ]);
    }

    public function decoracao(): static
    {
        return $this->categories([PinterestInspiration::CATEGORY_DECORACAO]);
    }

    public function maquiagem(): static
    {
        return $this->categories([PinterestInspiration::CATEGORY_MAQUIAGEM]);
    }

    public function penteado(): static
    {
        return $this->categories([PinterestInspiration::CATEGORY_PENTEADO]);
    }

    public function fotografia(): static
    {
        return $this->categories([PinterestInspiration::CATEGORY_FOTOGRAFIA]);
    }

    public function vestidoTrajes(): static
    {
        return $this->categories([PinterestInspiration::CATEGORY_VESTIDO_TRAJES]);
    }

    public function convitesPapelaria(): static
    {
        return $this->categories([PinterestInspiration::CATEGORY_CONVITES_PAPELARIA]);
    }

    public function buqueFlores(): static
    {
        return $this->categories([PinterestInspiration::CATEGORY_BUQUE_FLORES]);
    }

    public function lembrancinhasMimos(): static
    {
        return $this->categories([PinterestInspiration::CATEGORY_LEMBRANCINHAS_MIMOS]);
    }

    public function cerimoniaEspaco(): static
    {
        return $this->categories([PinterestInspiration::CATEGORY_CERIMONIA_ESPACO]);
    }

    public function aliancasAcessorios(): static
    {
        return $this->categories([PinterestInspiration::CATEGORY_ALIANCAS_ACESSORIOS]);
    }

    public function board(): static
    {
        return $this->state(fn (): array => [
            'type' => PinterestInspiration::TYPE_BOARD,
            'pinterest_url' => 'https://br.pinterest.com/noivaterracota/'.fake()->slug(2).'/',
        ]);
    }

    public function fromChromeExtension(): static
    {
        return $this->state(fn (): array => [
            'source' => PinterestInspiration::SOURCE_CHROME_EXTENSION,
        ]);
    }

    public function fromPwaShare(): static
    {
        return $this->state(fn (): array => [
            'source' => PinterestInspiration::SOURCE_PWA_SHARE,
        ]);
    }
}
