<?php

namespace App\Models;

use App\Support\BrazilRegions;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'vendor_profile_id',
    'region_slug',
    'starts_at',
    'expires_at',
    'price_paid',
])]
class VendorRegionalHighlight extends Model
{
    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function scopeActive(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $moment = ($at ?? now())->format('Y-m-d H:i:s');

        return $query->where('vendor_regional_highlights.expires_at', '>', $moment);
    }

    public function scopeForRegion(Builder $query, string $regionSlug): Builder
    {
        return $query->where('vendor_regional_highlights.region_slug', trim($regionSlug));
    }

    public function isActive(?CarbonInterface $at = null): bool
    {
        return $this->expires_at !== null && $this->expires_at->greaterThan($at ?? now());
    }

    public function regionName(): string
    {
        return BrazilRegions::name($this->region_slug) ?? $this->region_slug;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'price_paid' => 'decimal:2',
        ];
    }
}
