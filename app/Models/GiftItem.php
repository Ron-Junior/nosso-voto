<?php

namespace App\Models;

use Database\Factories\GiftItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'wedding_id',
    'title',
    'description',
    'category',
    'image_url',
    'base_price',
    'quota_total',
    'quota_sold',
    'is_active',
])]
class GiftItem extends Model
{
    /** @use HasFactory<GiftItemFactory> */
    use HasFactory;

    public const CATEGORY_LUA_DE_MEL = 'lua_de_mel';

    public const CATEGORY_CASA_NOVA = 'casa_nova';

    public const CATEGORY_EXPERIENCIAS = 'experiencias';

    public const CATEGORY_JANTAR = 'jantar';

    public const CATEGORY_OUTROS = 'outros';

    public const CATEGORIES = [
        self::CATEGORY_LUA_DE_MEL,
        self::CATEGORY_CASA_NOVA,
        self::CATEGORY_EXPERIENCIAS,
        self::CATEGORY_JANTAR,
        self::CATEGORY_OUTROS,
    ];

    /**
     * Normalize defaults on creation.
     */
    protected static function booted(): void
    {
        static::creating(function (GiftItem $item): void {
            $item->category = filled($item->category) ? $item->category : self::CATEGORY_OUTROS;
            $item->quota_total = max(1, (int) ($item->quota_total ?? 1));
            $item->quota_sold = max(0, (int) ($item->quota_sold ?? 0));
            $item->is_active ??= true;
        });
    }

    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(GiftPurchase::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function remainingQuotas(): int
    {
        return max(0, (int) $this->quota_total - (int) $this->quota_sold);
    }

    public function isSoldOut(): bool
    {
        return $this->remainingQuotas() === 0;
    }

    public function progressPercent(): int
    {
        $total = max(1, (int) $this->quota_total);

        return min(100, (int) round(((int) $this->quota_sold / $total) * 100));
    }

    /**
     * @return array<string, string>
     */
    public static function categoryLabels(): array
    {
        return [
            self::CATEGORY_LUA_DE_MEL => 'Lua de Mel',
            self::CATEGORY_CASA_NOVA => 'Casa Nova',
            self::CATEGORY_EXPERIENCIAS => 'Experiências',
            self::CATEGORY_JANTAR => 'Jantares & Brindes',
            self::CATEGORY_OUTROS => 'Outros Presentes',
        ];
    }

    public function categoryLabel(): string
    {
        return self::categoryLabels()[$this->category ?? self::CATEGORY_OUTROS] ?? 'Outros Presentes';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'quota_total' => 'integer',
            'quota_sold' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
