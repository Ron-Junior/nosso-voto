<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\VendorContactClick;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;
use App\Support\BrazilLocations;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VendorProfile>
 */
class VendorProfileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $businessName = fake()->company();

        return [
            'user_id' => User::factory()->vendor(),
            'business_name' => $businessName,
            'slug' => fn (array $attributes) => VendorProfile::generateUniqueSlug(
                (string) ($attributes['business_name'] ?? $businessName)
            ),
            'category' => fake()->randomElement(WeddingVendor::CATEGORIES),
            'categories' => fn (array $attributes): array => [(string) ($attributes['category'] ?? 'outros')],
            'state' => 'SP',
            'city' => fn (array $attributes) => fake()->randomElement(
                BrazilLocations::citiesForState((string) ($attributes['state'] ?? 'SP'))
            ),
            'whatsapp' => fake()->numerify('(11) 9####-####'),
            'instagram' => '@'.fake()->userName(),
            'preferred_contact_channel' => VendorContactClick::CHANNEL_WHATSAPP,
            'description' => fake()->sentence(12),
            'cover_image_url' => null,
            'serves_nationwide' => false,
            'is_hidden_from_directory' => false,
            'is_regional_highlight' => false,
            'highlight_expires_at' => null,
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
            'instagram_user_id' => null,
            'instagram_client_business_id' => null,
            'instagram_access_token' => null,
            'instagram_token_expires_at' => null,
            'instagram_last_synced_at' => null,
            'instagram_verified_at' => null,
            'instagram_verified_username' => null,
        ];
    }

    public function nationwide(bool $serves = true): static
    {
        return $this->state(fn (): array => [
            'serves_nationwide' => $serves,
        ]);
    }

    public function hiddenFromDirectory(): static
    {
        return $this->state(fn (): array => [
            'is_hidden_from_directory' => true,
        ]);
    }

    public function whatsappOnly(?string $whatsapp = null): static
    {
        return $this->state(fn (): array => [
            'whatsapp' => $whatsapp ?? fake()->numerify('(11) 9####-####'),
            'instagram' => null,
            'preferred_contact_channel' => VendorContactClick::CHANNEL_WHATSAPP,
        ]);
    }

    public function instagramOnly(?string $instagram = null): static
    {
        return $this->state(fn (): array => [
            'whatsapp' => null,
            'instagram' => $instagram ?? '@'.fake()->userName(),
            'preferred_contact_channel' => VendorContactClick::CHANNEL_INSTAGRAM,
        ]);
    }

    public function preferringChannel(string $channel): static
    {
        return $this->state(fn (): array => [
            'preferred_contact_channel' => $channel,
        ]);
    }

    /**
     * @param  list<string>  $regionSlugs
     */
    public function withRegions(array $regionSlugs): static
    {
        return $this->afterCreating(function (VendorProfile $profile) use ($regionSlugs): void {
            $profile->syncServiceRegions($regionSlugs);
        });
    }

    public function withRegionalHighlight(
        string $regionSlug,
        ?CarbonInterface $expiresAt = null,
        ?float $pricePaid = 69.90,
    ): static {
        return $this->afterCreating(function (VendorProfile $profile) use ($regionSlug, $expiresAt, $pricePaid): void {
            $profile->regionalHighlights()->updateOrCreate(
                ['region_slug' => $regionSlug],
                [
                    'starts_at' => now(),
                    'expires_at' => $expiresAt ?? now()->addMonth(),
                    'price_paid' => $pricePaid,
                ],
            );
        });
    }

    public function regionalHighlight(?CarbonInterface $expiresAt = null, ?string $regionSlug = null): static
    {
        $resolvedExpiry = $expiresAt ?? now()->addMonth();

        return $this->state(fn (): array => [
            'is_regional_highlight' => true,
            'highlight_expires_at' => $resolvedExpiry,
        ])->afterCreating(function (VendorProfile $profile) use ($resolvedExpiry, $regionSlug): void {
            $targetRegion = $regionSlug ?? $profile->baseRegionSlug();

            if ($targetRegion !== null) {
                $profile->regionalHighlights()->updateOrCreate(
                    ['region_slug' => $targetRegion],
                    [
                        'starts_at' => now(),
                        'expires_at' => $resolvedExpiry,
                        'price_paid' => 69.90,
                    ],
                );
            }
        });
    }

    public function paidPortfolio(?CarbonInterface $expiresAt = null): static
    {
        return $this->state(fn (): array => [
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => $expiresAt ?? now()->addMonth(),
        ]);
    }

    public function expiredPortfolio(?CarbonInterface $expiredAt = null): static
    {
        return $this->state(fn (): array => [
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => $expiredAt ?? now()->subDay(),
        ]);
    }

    public function withInstagramConnected(
        ?string $instagramUserId = null,
        string $accessToken = 'ig_test_token_12345',
        ?CarbonInterface $tokenExpiresAt = null,
        ?CarbonInterface $lastSyncedAt = null,
        ?CarbonInterface $verifiedAt = null,
        ?string $verifiedUsername = null,
    ): static {
        return $this->state(fn (array $attributes): array => [
            'instagram_user_id' => $instagramUserId ?? '178414'.fake()->unique()->numerify('###########'),
            'instagram_access_token' => $accessToken,
            'instagram_token_expires_at' => $tokenExpiresAt ?? now()->addDays(60),
            'instagram_last_synced_at' => $lastSyncedAt,
            'instagram_verified_at' => $verifiedAt ?? now(),
            'instagram_verified_username' => $verifiedUsername ?? (
                filled($attributes['instagram'] ?? null)
                    ? '@'.ltrim(trim((string) $attributes['instagram']), '@')
                    : '@perfil_verificado'
            ),
        ]);
    }

    public function verified(
        ?CarbonInterface $expiresAt = null,
        ?string $instagramUserId = null,
        ?string $verifiedUsername = null,
    ): static {
        return $this->paidPortfolio($expiresAt)
            ->withInstagramConnected(
                instagramUserId: $instagramUserId,
                verifiedUsername: $verifiedUsername,
            );
    }

    /**
     * @param  list<string>  $categories
     */
    public function withCategories(array $categories): static
    {
        $sanitized = VendorProfile::sanitizeCategories($categories);
        $resolved = $sanitized !== [] ? $sanitized : ['outros'];

        return $this->state(fn (): array => [
            'category' => $resolved[0],
            'categories' => $resolved,
        ]);
    }
}
