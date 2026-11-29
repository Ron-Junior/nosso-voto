<?php

namespace App\Models;

use Database\Factories\VendorPortfolioItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'vendor_profile_id',
    'source',
    'instagram_media_id',
    'media_type',
    'media_url',
    'thumbnail_url',
    'permalink',
    'caption',
    'display_order',
    'is_visible',
    'published_at',
])]
class VendorPortfolioItem extends Model
{
    /** @use HasFactory<VendorPortfolioItemFactory> */
    use HasFactory;

    public const SOURCE_INSTAGRAM = 'instagram';

    public const SOURCES = [
        self::SOURCE_INSTAGRAM,
    ];

    public const MEDIA_TYPE_IMAGE = 'IMAGE';

    public const MEDIA_TYPE_CAROUSEL_ALBUM = 'CAROUSEL_ALBUM';

    public const MEDIA_TYPE_VIDEO = 'VIDEO';

    public const MEDIA_TYPES = [
        self::MEDIA_TYPE_IMAGE,
        self::MEDIA_TYPE_CAROUSEL_ALBUM,
        self::MEDIA_TYPE_VIDEO,
    ];

    /**
     * Bootstrap the model with normalized defaults.
     */
    protected static function booted(): void
    {
        static::creating(function (VendorPortfolioItem $item): void {
            $item->source = in_array($item->source, self::SOURCES, true)
                ? $item->source
                : self::SOURCE_INSTAGRAM;

            $item->media_type = in_array($item->media_type, self::MEDIA_TYPES, true)
                ? $item->media_type
                : self::MEDIA_TYPE_IMAGE;

            $item->display_order ??= 0;
            $item->is_visible ??= true;
        });
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderBy('display_order')
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    public function isFromInstagram(): bool
    {
        return $this->source === self::SOURCE_INSTAGRAM;
    }

    public function isVideo(): bool
    {
        return $this->media_type === self::MEDIA_TYPE_VIDEO;
    }

    public function isCarousel(): bool
    {
        return $this->media_type === self::MEDIA_TYPE_CAROUSEL_ALBUM;
    }

    public function displayImageUrl(): string
    {
        if ($this->isVideo() && filled($this->thumbnail_url)) {
            return (string) $this->thumbnail_url;
        }

        return (string) $this->media_url;
    }

    public function sourceLabel(): string
    {
        return 'Instagram';
    }

    public function mediaTypeLabel(): string
    {
        return match ($this->media_type) {
            self::MEDIA_TYPE_CAROUSEL_ALBUM => 'Carrossel',
            self::MEDIA_TYPE_VIDEO => 'Vídeo',
            default => 'Foto',
        };
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'is_visible' => 'boolean',
            'published_at' => 'datetime',
        ];
    }
}
