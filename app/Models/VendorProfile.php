<?php

namespace App\Models;

use App\Services\VendorContactService;
use App\Support\BrazilRegions;
use Carbon\CarbonInterface;
use Database\Factories\VendorProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable([
    'user_id',
    'business_name',
    'slug',
    'category',
    'categories',
    'city',
    'state',
    'whatsapp',
    'instagram',
    'preferred_contact_channel',
    'description',
    'cover_image_url',
    'serves_nationwide',
    'is_hidden_from_directory',
    'is_regional_highlight',
    'highlight_expires_at',
    'has_paid_portfolio',
    'portfolio_expires_at',
    'portfolio_grace_until',
    'instagram_user_id',
    'instagram_client_business_id',
    'instagram_access_token',
    'instagram_token_expires_at',
    'instagram_last_synced_at',
    'instagram_verified_at',
    'instagram_verified_username',
])]
#[Hidden(['instagram_access_token'])]
class VendorProfile extends Model
{
    /** @use HasFactory<VendorProfileFactory> */
    use HasFactory;

    /**
     * Bootstrap the model and automatically provision slug and normalized defaults.
     */
    protected static function booted(): void
    {
        static::creating(function (VendorProfile $profile): void {
            if (filled($profile->state)) {
                $profile->state = Str::upper(trim($profile->state));
            }

            if (filled($profile->city)) {
                $profile->city = trim($profile->city);
            }

            $explicitPrimary = filled($profile->category) && in_array($profile->category, WeddingVendor::CATEGORIES, true)
                ? $profile->category
                : null;
            $normalizedCategories = self::sanitizeCategories($profile->categories);

            if ($normalizedCategories === [] && $explicitPrimary !== null) {
                $normalizedCategories = [$explicitPrimary];
            } elseif ($normalizedCategories === []) {
                $normalizedCategories = ['outros'];
                $explicitPrimary = 'outros';
            } elseif ($explicitPrimary === null || ! in_array($explicitPrimary, $normalizedCategories, true)) {
                $explicitPrimary = $explicitPrimary !== null
                    ? $explicitPrimary
                    : $normalizedCategories[0];
                $normalizedCategories = array_values(array_unique([$explicitPrimary, ...$normalizedCategories]));
            }

            $profile->category = $explicitPrimary;
            $profile->categories = $normalizedCategories;
            $profile->serves_nationwide ??= false;
            $profile->is_hidden_from_directory ??= false;
            $profile->is_regional_highlight ??= false;
            $profile->has_paid_portfolio ??= false;

            if (blank($profile->slug)) {
                $profile->slug = self::generateUniqueSlug((string) $profile->business_name);
            }
        });

        static::created(function (VendorProfile $profile): void {
            $baseRegion = $profile->baseRegionSlug();

            if ($baseRegion !== null && ! $profile->serviceRegions()->exists()) {
                $profile->serviceRegions()->create([
                    'region_slug' => $baseRegion,
                ]);
            }
        });

        static::updating(function (VendorProfile $profile): void {
            if (filled($profile->state)) {
                $profile->state = Str::upper(trim($profile->state));
            }

            if (filled($profile->city)) {
                $profile->city = trim($profile->city);
            }

            if ($profile->isDirty('categories')) {
                $normalizedCategories = self::sanitizeCategories($profile->categories);

                if ($normalizedCategories === []) {
                    $fallback = filled($profile->category) && in_array($profile->category, WeddingVendor::CATEGORIES, true)
                        ? $profile->category
                        : 'outros';
                    $normalizedCategories = [$fallback];
                }

                if (! in_array($profile->category, $normalizedCategories, true)) {
                    $profile->category = $normalizedCategories[0];
                }

                $profile->categories = $normalizedCategories;
            } elseif ($profile->isDirty('category')) {
                $primary = filled($profile->category) && in_array($profile->category, WeddingVendor::CATEGORIES, true)
                    ? $profile->category
                    : 'outros';
                $originalPrimary = $profile->getOriginal('category');
                $current = self::sanitizeCategories($profile->categories);

                if ($current === [] || $current === [$originalPrimary]) {
                    $current = [$primary];
                } elseif (! in_array($primary, $current, true)) {
                    $current = array_values(array_unique([$primary, ...$current]));
                }

                $profile->category = $primary;
                $profile->categories = $current;
            }
        });
    }

    /**
     * Filter and deduplicate a list of category slugs against valid platform categories.
     *
     * @return list<string>
     */
    public static function sanitizeCategories(mixed $categories): array
    {
        if (! is_array($categories)) {
            return [];
        }

        $clean = [];

        foreach ($categories as $item) {
            if (! is_string($item)) {
                continue;
            }

            $normalized = trim($item);

            if (in_array($normalized, WeddingVendor::CATEGORIES, true) && ! in_array($normalized, $clean, true)) {
                $clean[] = $normalized;
            }
        }

        return $clean;
    }

    /**
     * Generate a unique URL-friendly slug from the vendor business name.
     */
    public static function generateUniqueSlug(string $businessName): string
    {
        $base = Str::slug(trim($businessName));

        if ($base === '') {
            $base = 'fornecedor';
        }

        $slug = $base;
        $counter = 2;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function weddingVendors(): HasMany
    {
        return $this->hasMany(WeddingVendor::class);
    }

    public function scheduleEntries(): HasMany
    {
        return $this->hasMany(WeddingVendor::class);
    }

    public function blockedDates(): HasMany
    {
        return $this->hasMany(VendorBlockedDate::class);
    }

    public function bannerSubmissions(): HasMany
    {
        return $this->hasMany(BannerSubmission::class);
    }

    public function serviceRegions(): HasMany
    {
        return $this->hasMany(VendorServiceRegion::class)->orderBy('region_slug');
    }

    public function regionalHighlights(): HasMany
    {
        return $this->hasMany(VendorRegionalHighlight::class)->orderBy('region_slug');
    }

    public function activeRegionalHighlights(?CarbonInterface $at = null): HasMany
    {
        return $this->hasMany(VendorRegionalHighlight::class)
            ->active($at)
            ->orderBy('region_slug');
    }

    public function portfolioItems(): HasMany
    {
        return $this->hasMany(VendorPortfolioItem::class)->ordered();
    }

    public function visiblePortfolioItems(): HasMany
    {
        return $this->hasMany(VendorPortfolioItem::class)->visible()->ordered();
    }

    public function verificationOrders(): HasMany
    {
        return $this->hasMany(VendorVerificationOrder::class)->latest('id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(VendorSubscription::class)->latest('id');
    }

    public function activeSubscription(): HasOne
    {
        return $this->hasOne(VendorSubscription::class)
            ->whereIn('status', VendorSubscription::LIVE_STATUSES)
            ->orderByDesc('id');
    }

    public function latestSubscription(): HasOne
    {
        return $this->hasOne(VendorSubscription::class)->latestOfMany();
    }

    public function contactClicks(): HasMany
    {
        return $this->hasMany(VendorContactClick::class);
    }

    public function feeExemptions(): HasMany
    {
        return $this->hasMany(VendorFeeExemption::class)
            ->latest('granted_at')
            ->latest('id');
    }

    public function activeFeeExemptions(?CarbonInterface $at = null): HasMany
    {
        return $this->hasMany(VendorFeeExemption::class)->active($at);
    }

    public function activeFeeExemption(string $feeType, ?CarbonInterface $at = null): ?VendorFeeExemption
    {
        $moment = $at ?? now();

        if ($this->relationLoaded('activeFeeExemptions')) {
            return $this->activeFeeExemptions->first(
                fn (VendorFeeExemption $exemption): bool => $exemption->fee_type === $feeType
                    && $exemption->isActive($moment),
            );
        }

        if ($this->relationLoaded('feeExemptions')) {
            return $this->feeExemptions->first(
                fn (VendorFeeExemption $exemption): bool => $exemption->fee_type === $feeType
                    && $exemption->isActive($moment),
            );
        }

        if (! $this->exists) {
            return null;
        }

        return $this->activeFeeExemptions($moment)
            ->forFeeType($feeType)
            ->first();
    }

    public function hasFeeExemption(string $feeType, ?CarbonInterface $at = null): bool
    {
        return $this->activeFeeExemption($feeType, $at) !== null;
    }

    public function scopeWithActivePaidPortfolio(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $moment = ($at ?? now())->format('Y-m-d H:i:s');

        return $query->where(function (Builder $builder) use ($moment): void {
            $builder->where(function (Builder $paid) use ($moment): void {
                $paid->where('vendor_profiles.has_paid_portfolio', true)
                    ->where(function (Builder $validity) use ($moment): void {
                        $validity->where(function (Builder $period) use ($moment): void {
                            $period->whereNotNull('vendor_profiles.portfolio_expires_at')
                                ->where('vendor_profiles.portfolio_expires_at', '>', $moment);
                        })->orWhere(function (Builder $grace) use ($moment): void {
                            $grace->whereNotNull('vendor_profiles.portfolio_grace_until')
                                ->where('vendor_profiles.portfolio_grace_until', '>', $moment);
                        });
                    });
            })->orWhereExists(function ($subQuery) use ($moment): void {
                $subQuery->selectRaw('1')
                    ->from('vendor_fee_exemptions')
                    ->whereColumn('vendor_fee_exemptions.vendor_profile_id', 'vendor_profiles.id')
                    ->where('vendor_fee_exemptions.fee_type', VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)
                    ->whereNull('vendor_fee_exemptions.revoked_at')
                    ->where(function ($expiry) use ($moment): void {
                        $expiry->whereNull('vendor_fee_exemptions.expires_at')
                            ->orWhere('vendor_fee_exemptions.expires_at', '>', $moment);
                    });
            });
        });
    }

    public function scopeWithActiveFeeExemption(
        Builder $query,
        ?string $feeType = null,
        ?CarbonInterface $at = null,
    ): Builder {
        $moment = ($at ?? now())->format('Y-m-d H:i:s');

        return $query->whereExists(function ($subQuery) use ($feeType, $moment): void {
            $subQuery->selectRaw('1')
                ->from('vendor_fee_exemptions')
                ->whereColumn('vendor_fee_exemptions.vendor_profile_id', 'vendor_profiles.id')
                ->whereNull('vendor_fee_exemptions.revoked_at')
                ->when($feeType !== null, fn ($q) => $q->where('vendor_fee_exemptions.fee_type', $feeType))
                ->where(function ($expiry) use ($moment): void {
                    $expiry->whereNull('vendor_fee_exemptions.expires_at')
                        ->orWhere('vendor_fee_exemptions.expires_at', '>', $moment);
                });
        });
    }

    public function scopeVisibleInDirectory(Builder $query): Builder
    {
        return $query->where('vendor_profiles.is_hidden_from_directory', false);
    }

    public function scopeVerified(Builder $query, ?CarbonInterface $at = null): Builder
    {
        return $query
            ->withActivePaidPortfolio($at)
            ->whereNotNull('vendor_profiles.instagram_user_id')
            ->where('vendor_profiles.instagram_user_id', '<>', '')
            ->whereNotNull('vendor_profiles.instagram_verified_at');
    }

    public function scopeEligibleForInstagramAutoSync(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $moment = ($at ?? now())->format('Y-m-d H:i:s');

        return $query
            ->withActivePaidPortfolio($at)
            ->whereNotNull('vendor_profiles.instagram_user_id')
            ->where('vendor_profiles.instagram_user_id', '<>', '')
            ->whereNotNull('vendor_profiles.instagram_access_token')
            ->where(function (Builder $builder) use ($moment): void {
                $builder->whereNull('vendor_profiles.instagram_token_expires_at')
                    ->orWhere('vendor_profiles.instagram_token_expires_at', '>', $moment);
            });
    }

    public function scopeForCategory(Builder $query, string $category): Builder
    {
        return $query->where(function (Builder $builder) use ($category): void {
            $builder->where('vendor_profiles.category', $category)
                ->orWhereRaw('vendor_profiles.categories @> ?::jsonb', [json_encode([$category])]);
        });
    }

    public function scopeForRegion(
        Builder $query,
        string $regionSlug,
        ?CarbonInterface $at = null,
        bool $includeHighlights = true,
    ): Builder {
        $slug = trim($regionSlug);
        $moment = ($at ?? now())->format('Y-m-d H:i:s');

        return $query->where(function (Builder $builder) use ($slug, $moment, $includeHighlights): void {
            $builder->whereExists(function ($subQuery) use ($slug): void {
                $subQuery->selectRaw('1')
                    ->from('vendor_service_regions')
                    ->whereColumn('vendor_service_regions.vendor_profile_id', 'vendor_profiles.id')
                    ->where('vendor_service_regions.region_slug', $slug);
            })->orWhere('vendor_profiles.serves_nationwide', true);

            if ($includeHighlights) {
                $builder->orWhereExists(function ($subQuery) use ($slug, $moment): void {
                    $subQuery->selectRaw('1')
                        ->from('vendor_regional_highlights')
                        ->whereColumn('vendor_regional_highlights.vendor_profile_id', 'vendor_profiles.id')
                        ->where('vendor_regional_highlights.region_slug', $slug)
                        ->where('vendor_regional_highlights.expires_at', '>', $moment);
                });
            }
        });
    }

    public function scopeWithHighlightFlagForRegion(
        Builder $query,
        ?string $regionSlug = null,
        ?CarbonInterface $at = null,
    ): Builder {
        $slug = filled($regionSlug) ? trim((string) $regionSlug) : null;
        $moment = ($at ?? now())->format('Y-m-d H:i:s');

        if ($slug !== null) {
            return $query->selectRaw(
                'EXISTS (SELECT 1 FROM vendor_regional_highlights WHERE vendor_regional_highlights.vendor_profile_id = vendor_profiles.id AND vendor_regional_highlights.region_slug = ? AND vendor_regional_highlights.expires_at > ?) AS has_active_highlight_for_filter',
                [$slug, $moment],
            );
        }

        return $query->selectRaw(
            'EXISTS (SELECT 1 FROM vendor_regional_highlights WHERE vendor_regional_highlights.vendor_profile_id = vendor_profiles.id AND vendor_regional_highlights.expires_at > ?) AS has_active_highlight_for_filter',
            [$moment],
        );
    }

    public function scopeOrderedForShowcase(
        Builder $query,
        ?CarbonInterface $at = null,
        ?string $shuffleSeed = null,
        ?string $regionSlug = null,
        bool $includeHighlights = true,
    ): Builder {
        $moment = ($at ?? now())->format('Y-m-d H:i:s');
        $slug = filled($regionSlug) ? trim((string) $regionSlug) : null;

        if ($slug !== null) {
            if ($includeHighlights) {
                $query->orderByRaw(
                    'CASE '
                    .'WHEN EXISTS (SELECT 1 FROM vendor_regional_highlights WHERE vendor_regional_highlights.vendor_profile_id = vendor_profiles.id AND vendor_regional_highlights.region_slug = ? AND vendor_regional_highlights.expires_at > ?) THEN 3 '
                    .'WHEN EXISTS (SELECT 1 FROM vendor_service_regions WHERE vendor_service_regions.vendor_profile_id = vendor_profiles.id AND vendor_service_regions.region_slug = ?) THEN 2 '
                    .'ELSE 1 '
                    .'END DESC',
                    [$slug, $moment, $slug],
                );
            } else {
                $query->orderByRaw(
                    'CASE '
                    .'WHEN EXISTS (SELECT 1 FROM vendor_service_regions WHERE vendor_service_regions.vendor_profile_id = vendor_profiles.id AND vendor_service_regions.region_slug = ?) THEN 2 '
                    .'ELSE 1 '
                    .'END DESC',
                    [$slug],
                );
            }
        } elseif ($includeHighlights) {
            $query->orderByRaw(
                'CASE WHEN EXISTS (SELECT 1 FROM vendor_regional_highlights WHERE vendor_regional_highlights.vendor_profile_id = vendor_profiles.id AND vendor_regional_highlights.expires_at > ?) THEN 1 ELSE 0 END DESC',
                [$moment],
            );
        }

        if (filled($shuffleSeed)) {
            return $query->orderByRaw(
                "md5(vendor_profiles.id::text || '-' || ?)",
                [$shuffleSeed],
            );
        }

        return $query->inRandomOrder();
    }

    /**
     * Return all categories assigned to this vendor with the primary category first.
     *
     * @return list<string>
     */
    public function allCategories(): array
    {
        $categories = self::sanitizeCategories($this->categories);
        $primary = filled($this->category) ? $this->category : null;

        if ($primary !== null && in_array($primary, WeddingVendor::CATEGORIES, true)) {
            $categories = array_values(array_unique([$primary, ...$categories]));
        }

        return $categories !== [] ? $categories : ['outros'];
    }

    /**
     * Return human-readable labels indexed by category slug for all vendor areas.
     *
     * @return array<string, string>
     */
    public function categoryLabelsList(): array
    {
        $allLabels = WeddingVendor::categoryLabels();
        $result = [];

        foreach ($this->allCategories() as $slug) {
            $result[$slug] = $allLabels[$slug] ?? ucfirst($slug);
        }

        return $result;
    }

    public function hasCategory(string $category): bool
    {
        return in_array($category, $this->allCategories(), true);
    }

    public function categoryLabel(): string
    {
        return WeddingVendor::categoryLabels()[$this->category] ?? ucfirst($this->category);
    }

    public function whatsappDigits(): string
    {
        return WeddingVendor::extractPhoneDigits($this->whatsapp);
    }

    public function whatsappUrl(): ?string
    {
        return WeddingVendor::buildWhatsappUrl($this->whatsapp);
    }

    public function baseRegionSlug(): ?string
    {
        return BrazilRegions::resolveRegion($this->city, $this->state);
    }

    /**
     * Return all service region slugs assigned to this vendor.
     *
     * @return list<string>
     */
    public function serviceRegionSlugs(): array
    {
        if ($this->relationLoaded('serviceRegions')) {
            return $this->serviceRegions
                ->pluck('region_slug')
                ->filter(fn (mixed $slug): bool => is_string($slug) && BrazilRegions::isValid($slug))
                ->unique()
                ->values()
                ->all();
        }

        return $this->serviceRegions()
            ->pluck('region_slug')
            ->filter(fn (mixed $slug): bool => is_string($slug) && BrazilRegions::isValid($slug))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Return human-readable region names indexed by region slug.
     *
     * @return array<string, string>
     */
    public function serviceRegionNames(): array
    {
        $names = [];

        foreach ($this->serviceRegionSlugs() as $slug) {
            $names[$slug] = BrazilRegions::name($slug) ?? $slug;
        }

        return $names;
    }

    /**
     * Determine whether this vendor serves the given region slug.
     */
    public function servesRegion(?string $regionSlug): bool
    {
        if (blank($regionSlug)) {
            return false;
        }

        $normalized = Str::lower(trim((string) $regionSlug));

        if (! BrazilRegions::isValid($normalized)) {
            return false;
        }

        if ($this->serves_nationwide) {
            return true;
        }

        return in_array($normalized, $this->serviceRegionSlugs(), true);
    }

    /**
     * Synchronize the vendor's service regions against the valid catalog.
     *
     * @param  list<string>  $regionSlugs
     */
    public function syncServiceRegions(array $regionSlugs): void
    {
        $sanitized = BrazilRegions::sanitizeSlugs($regionSlugs);

        if ($sanitized === []) {
            $this->serviceRegions()->delete();
        } else {
            $this->serviceRegions()
                ->whereNotIn('region_slug', $sanitized)
                ->delete();

            $existing = $this->serviceRegions()
                ->pluck('region_slug')
                ->all();

            foreach (array_diff($sanitized, $existing) as $slug) {
                $this->serviceRegions()->create([
                    'region_slug' => $slug,
                ]);
            }
        }

        $this->unsetRelation('serviceRegions');
    }

    public function hasActiveRegionalHighlight(?string $regionSlug = null, ?CarbonInterface $at = null): bool
    {
        $moment = $at ?? now();

        if ($regionSlug !== null) {
            $slug = Str::lower(trim($regionSlug));

            if ($slug === '') {
                return false;
            }

            if ($this->relationLoaded('regionalHighlights')) {
                return $this->regionalHighlights->contains(
                    fn (VendorRegionalHighlight $highlight): bool => $highlight->region_slug === $slug && $highlight->isActive($moment)
                );
            }

            if ($this->relationLoaded('activeRegionalHighlights')) {
                return $this->activeRegionalHighlights->contains(
                    fn (VendorRegionalHighlight $highlight): bool => $highlight->region_slug === $slug && $highlight->isActive($moment)
                );
            }

            return $this->regionalHighlights()
                ->forRegion($slug)
                ->active($moment)
                ->exists();
        }

        if ($this->relationLoaded('regionalHighlights')) {
            if ($this->regionalHighlights->isNotEmpty()) {
                return $this->regionalHighlights->contains(
                    fn (VendorRegionalHighlight $highlight): bool => $highlight->isActive($moment)
                );
            }
        } elseif ($this->relationLoaded('activeRegionalHighlights')) {
            if ($this->activeRegionalHighlights->contains(
                fn (VendorRegionalHighlight $highlight): bool => $highlight->isActive($moment)
            )) {
                return true;
            }
        } elseif ($this->exists) {
            if ($this->regionalHighlights()->active($moment)->exists()) {
                return true;
            }

            if ($this->regionalHighlights()->exists()) {
                return false;
            }
        }

        return (bool) $this->is_regional_highlight
            && ($this->highlight_expires_at === null || $this->highlight_expires_at->greaterThan($moment));
    }

    public function hasActiveHighlightInFilteredRegion(?string $regionSlug = null, ?CarbonInterface $at = null): bool
    {
        if (array_key_exists('has_active_highlight_for_filter', $this->attributes)) {
            return (bool) $this->attributes['has_active_highlight_for_filter'];
        }

        return $this->hasActiveRegionalHighlight($regionSlug, $at);
    }

    public function isInSubscriptionGracePeriod(?CarbonInterface $at = null): bool
    {
        $moment = $at ?? now();

        return $this->has_paid_portfolio
            && $this->portfolio_grace_until !== null
            && $this->portfolio_grace_until->greaterThan($moment);
    }

    public function hasActivePaidPortfolio(?CarbonInterface $at = null): bool
    {
        $moment = $at ?? now();

        $hasPaid = $this->has_paid_portfolio
            && (
                ($this->portfolio_expires_at !== null && $this->portfolio_expires_at->greaterThan($moment))
                || ($this->portfolio_grace_until !== null && $this->portfolio_grace_until->greaterThan($moment))
            );

        return $hasPaid || $this->hasFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO, $moment);
    }

    public function hasActivePaidSubscription(?CarbonInterface $at = null): bool
    {
        return $this->hasActivePaidPortfolio($at);
    }

    public function hasExpiredPaidPortfolio(?CarbonInterface $at = null): bool
    {
        return $this->portfolio_expires_at !== null && ! $this->hasActivePaidPortfolio($at);
    }

    public function hasVerifiedInstagram(): bool
    {
        return filled($this->instagram_user_id) && $this->instagram_verified_at !== null;
    }

    public function isVerified(?CarbonInterface $at = null): bool
    {
        return $this->hasActivePaidSubscription($at) && $this->hasVerifiedInstagram();
    }

    public function canDisplayPublicPortfolio(?CarbonInterface $at = null): bool
    {
        return $this->isVerified($at);
    }

    public function hasExpiredInstagramToken(?CarbonInterface $at = null): bool
    {
        return $this->hasVerifiedInstagram() && ! $this->hasConnectedInstagram($at);
    }

    public function officialInstagramHandle(): ?string
    {
        if (! $this->hasVerifiedInstagram() || blank($this->instagram_verified_username)) {
            return null;
        }

        return '@'.ltrim(trim((string) $this->instagram_verified_username), '@');
    }

    public function instagramProfileUrl(): ?string
    {
        $handle = $this->officialInstagramHandle();

        if ($handle === null) {
            return null;
        }

        return 'https://www.instagram.com/'.ltrim($handle, '@').'/';
    }

    public function publicInstagramHandle(): ?string
    {
        $official = VendorContactService::normalizeInstagramHandle($this->officialInstagramHandle());

        if ($official !== null) {
            return $official;
        }

        return VendorContactService::normalizeInstagramHandle($this->instagram);
    }

    public function publicInstagramUsername(): ?string
    {
        $handle = $this->publicInstagramHandle();

        if ($handle === null) {
            return null;
        }

        $username = ltrim($handle, '@');

        if (preg_match('/^[a-zA-Z0-9._]{1,30}$/', $username) !== 1) {
            return null;
        }

        return $username;
    }

    public function instagramContactUrl(): ?string
    {
        $username = $this->publicInstagramUsername();

        if ($username === null) {
            return null;
        }

        return 'https://ig.me/m/'.$username;
    }

    public function resolvedPreferredContactChannel(): ?string
    {
        $hasWhatsapp = $this->whatsappUrl() !== null;
        $hasInstagram = $this->instagramContactUrl() !== null;

        if ($this->preferred_contact_channel === VendorContactClick::CHANNEL_WHATSAPP && $hasWhatsapp) {
            return VendorContactClick::CHANNEL_WHATSAPP;
        }

        if ($this->preferred_contact_channel === VendorContactClick::CHANNEL_INSTAGRAM && $hasInstagram) {
            return VendorContactClick::CHANNEL_INSTAGRAM;
        }

        if ($hasWhatsapp) {
            return VendorContactClick::CHANNEL_WHATSAPP;
        }

        if ($hasInstagram) {
            return VendorContactClick::CHANNEL_INSTAGRAM;
        }

        return null;
    }

    /**
     * Return available contact channels ordered with the preferred channel first.
     *
     * @return list<string>
     */
    public function availableContactChannels(): array
    {
        $available = [];

        if ($this->whatsappUrl() !== null) {
            $available[] = VendorContactClick::CHANNEL_WHATSAPP;
        }

        if ($this->instagramContactUrl() !== null) {
            $available[] = VendorContactClick::CHANNEL_INSTAGRAM;
        }

        $preferred = $this->resolvedPreferredContactChannel();

        if ($preferred !== null && count($available) > 1) {
            $others = array_values(array_filter(
                $available,
                static fn (string $channel): bool => $channel !== $preferred,
            ));

            return [$preferred, ...$others];
        }

        return $available;
    }

    public function hasAnyContactChannel(): bool
    {
        return count($this->availableContactChannels()) > 0;
    }

    public function hasConnectedInstagram(?CarbonInterface $at = null): bool
    {
        return filled($this->instagram_user_id)
            && filled($this->instagram_access_token)
            && ($this->instagram_token_expires_at === null || $this->instagram_token_expires_at->greaterThan($at ?? now()));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'categories' => 'array',
            'serves_nationwide' => 'boolean',
            'is_hidden_from_directory' => 'boolean',
            'is_regional_highlight' => 'boolean',
            'highlight_expires_at' => 'datetime',
            'has_paid_portfolio' => 'boolean',
            'portfolio_expires_at' => 'datetime',
            'portfolio_grace_until' => 'datetime',
            'instagram_access_token' => 'encrypted',
            'instagram_token_expires_at' => 'datetime',
            'instagram_last_synced_at' => 'datetime',
            'instagram_verified_at' => 'datetime',
            'instagram_verified_username' => 'string',
        ];
    }
}
