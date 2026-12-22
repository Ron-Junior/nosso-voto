<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'vendor_profile_id',
    'user_id',
    'wedding_id',
    'channel',
    'source',
    'category_context',
    'region_context',
    'visitor_hash',
    'created_at',
])]
class VendorContactClick extends Model
{
    public const UPDATED_AT = null;

    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const CHANNEL_INSTAGRAM = 'instagram';

    public const CHANNELS = [
        self::CHANNEL_WHATSAPP,
        self::CHANNEL_INSTAGRAM,
    ];

    public const SOURCE_CARD = 'card';

    public const SOURCE_DETAIL = 'detail';

    public const SOURCE_BANNER = 'banner';

    public const SOURCES = [
        self::SOURCE_CARD,
        self::SOURCE_DETAIL,
        self::SOURCE_BANNER,
    ];

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
