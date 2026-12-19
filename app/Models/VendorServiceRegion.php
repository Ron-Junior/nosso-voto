<?php

namespace App\Models;

use App\Support\BrazilRegions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'vendor_profile_id',
    'region_slug',
])]
class VendorServiceRegion extends Model
{
    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function regionName(): string
    {
        return BrazilRegions::name($this->region_slug) ?? $this->region_slug;
    }
}
