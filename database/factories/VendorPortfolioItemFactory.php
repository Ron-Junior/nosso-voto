<?php

namespace Database\Factories;

use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VendorPortfolioItem>
 */
class VendorPortfolioItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $mediaId = (string) fake()->unique()->numerify('179##########');

        return [
            'vendor_profile_id' => VendorProfile::factory(),
            'source' => VendorPortfolioItem::SOURCE_INSTAGRAM,
            'instagram_media_id' => $mediaId,
            'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
            'media_url' => "https://cdn.nossovoto.test/portfolio/{$mediaId}.jpg",
            'thumbnail_url' => null,
            'permalink' => "https://www.instagram.com/p/{$mediaId}/",
            'caption' => fake()->sentence(10),
            'display_order' => 1,
            'is_visible' => true,
            'published_at' => now()->subDays(fake()->numberBetween(1, 30)),
        ];
    }

    public function fromInstagram(?string $mediaId = null): static
    {
        return $this->state(function () use ($mediaId): array {
            $resolvedId = $mediaId ?? (string) fake()->unique()->numerify('179##########');

            return [
                'source' => VendorPortfolioItem::SOURCE_INSTAGRAM,
                'instagram_media_id' => $resolvedId,
                'permalink' => "https://www.instagram.com/p/{$resolvedId}/",
            ];
        });
    }

    public function hidden(): static
    {
        return $this->state(fn (): array => [
            'is_visible' => false,
        ]);
    }

    public function video(): static
    {
        return $this->state(fn (array $attributes): array => [
            'media_type' => VendorPortfolioItem::MEDIA_TYPE_VIDEO,
            'thumbnail_url' => 'https://cdn.nossovoto.test/portfolio/thumb-'.($attributes['instagram_media_id'] ?? 'video').'.jpg',
        ]);
    }

    public function carousel(): static
    {
        return $this->state(fn (): array => [
            'media_type' => VendorPortfolioItem::MEDIA_TYPE_CAROUSEL_ALBUM,
        ]);
    }
}
