<?php

namespace App\Models;

use Database\Factories\WeddingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'user_id',
    'slug',
    'partner_1_name',
    'partner_2_name',
    'wedding_date',
    'city',
    'state',
    'venue_name',
    'estimated_guests',
    'wedding_style',
    'couple_brief',
    'public_profile_enabled',
    'estimated_budget',
    'gift_fee_mode',
    'gift_fee_acknowledged_at',
    'pix_key_type',
    'pix_key',
    'wallet_balance_available',
    'wallet_total_received',
    'wallet_total_withdrawn',
])]
class Wedding extends Model
{
    /** @use HasFactory<WeddingFactory> */
    use HasFactory;

    public const GIFT_FEE_MODE_ABSORB = 'absorb';

    public const PIX_KEY_CPF = 'cpf';

    public const PIX_KEY_EMAIL = 'email';

    public const PIX_KEY_PHONE = 'phone';

    public const PIX_KEY_RANDOM = 'random';

    public const PIX_KEY_TYPES = [
        self::PIX_KEY_CPF,
        self::PIX_KEY_EMAIL,
        self::PIX_KEY_PHONE,
        self::PIX_KEY_RANDOM,
    ];

    public const STYLE_CLASSICO = 'classico';

    public const STYLE_CAMPO = 'campo';

    public const STYLE_PRAIA = 'praia';

    public const STYLE_MINIMALISTA = 'minimalista';

    public const STYLE_BOHO = 'boho';

    public const STYLE_URBANO = 'urbano';

    public const STYLE_INTIMO = 'intimo';

    public const STYLE_DESTINATION = 'destination';

    public const STYLES = [
        self::STYLE_CLASSICO,
        self::STYLE_CAMPO,
        self::STYLE_PRAIA,
        self::STYLE_MINIMALISTA,
        self::STYLE_BOHO,
        self::STYLE_URBANO,
        self::STYLE_INTIMO,
        self::STYLE_DESTINATION,
    ];

    /**
     * Bootstrap the model and automatically provision slug and normalized state.
     */
    protected static function booted(): void
    {
        static::creating(function (Wedding $wedding): void {
            if (filled($wedding->state)) {
                $wedding->state = Str::upper(trim($wedding->state));
            }

            if (blank($wedding->slug)) {
                $wedding->slug = self::generateUniqueSlug(
                    (string) $wedding->partner_1_name,
                    (string) $wedding->partner_2_name,
                );
            }

            $wedding->gift_fee_mode = self::GIFT_FEE_MODE_ABSORB;
            $wedding->pix_key_type = filled($wedding->pix_key_type) ? $wedding->pix_key_type : self::PIX_KEY_CPF;
            $wedding->public_profile_enabled ??= true;
        });

        static::updating(function (Wedding $wedding): void {
            if (filled($wedding->state)) {
                $wedding->state = Str::upper(trim($wedding->state));
            }

            $wedding->gift_fee_mode = self::GIFT_FEE_MODE_ABSORB;
        });
    }

    /**
     * Generate a unique URL-friendly slug from the couple's names.
     */
    public static function generateUniqueSlug(string $partner1, string $partner2): string
    {
        $base = Str::slug(trim($partner1).' e '.trim($partner2));

        if ($base === '') {
            $base = 'casamento';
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

    public function vendors(): HasMany
    {
        return $this->hasMany(WeddingVendor::class);
    }

    public function weddingVendors(): HasMany
    {
        return $this->hasMany(WeddingVendor::class);
    }

    public function pinterestInspirations(): HasMany
    {
        return $this->hasMany(PinterestInspiration::class);
    }

    public function inspirations(): HasMany
    {
        return $this->hasMany(PinterestInspiration::class);
    }

    public function giftItems(): HasMany
    {
        return $this->hasMany(GiftItem::class);
    }

    public function giftPurchases(): HasMany
    {
        return $this->hasMany(GiftPurchase::class);
    }

    public function walletWithdrawals(): HasMany
    {
        return $this->hasMany(WalletWithdrawal::class);
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(WeddingChecklistItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(WeddingEvent::class);
    }

    public function weddingEvents(): HasMany
    {
        return $this->hasMany(WeddingEvent::class);
    }

    public function recommendedChecklistPhase(): ?string
    {
        return WeddingChecklistItem::recommendedPhaseForDays($this->daysUntilWedding());
    }

    public function hasAcknowledgedGiftFee(): bool
    {
        return $this->gift_fee_acknowledged_at !== null;
    }

    public function hasPixKeyConfigured(): bool
    {
        return filled($this->pix_key) && in_array($this->pix_key_type, self::PIX_KEY_TYPES, true);
    }

    public function publicGiftsUrl(): string
    {
        return route('gifts.public', ['slug' => $this->slug]);
    }

    public function publicProfileUrl(): ?string
    {
        if (! $this->public_profile_enabled || blank($this->slug)) {
            return null;
        }

        return route('couple.public-profile', ['slug' => $this->slug]);
    }

    /**
     * @return array<string, string>
     */
    public static function styleLabels(): array
    {
        return [
            self::STYLE_CLASSICO => 'Clássico',
            self::STYLE_CAMPO => 'No Campo / Fazenda',
            self::STYLE_PRAIA => 'Na Praia',
            self::STYLE_MINIMALISTA => 'Minimalista',
            self::STYLE_BOHO => 'Boho Chic',
            self::STYLE_URBANO => 'Urbano / Contemporâneo',
            self::STYLE_INTIMO => 'Íntimo / Mini Wedding',
            self::STYLE_DESTINATION => 'Destination Wedding',
        ];
    }

    public function styleLabel(): ?string
    {
        if (blank($this->wedding_style)) {
            return null;
        }

        return self::styleLabels()[$this->wedding_style] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public static function pixKeyTypeLabels(): array
    {
        return [
            self::PIX_KEY_CPF => 'CPF / CNPJ',
            self::PIX_KEY_EMAIL => 'E-mail',
            self::PIX_KEY_PHONE => 'Celular',
            self::PIX_KEY_RANDOM => 'Chave Aleatória',
        ];
    }

    public function coupleTitle(): string
    {
        return trim("{$this->partner_1_name} & {$this->partner_2_name}");
    }

    public function daysUntilWedding(): ?int
    {
        if ($this->wedding_date === null) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->wedding_date->copy()->startOfDay(), false);
    }

    public function totalEstimatedVendors(): float
    {
        return round((float) $this->vendors()->sum('estimated_amount'), 2);
    }

    public function totalContracted(): float
    {
        return round((float) $this->vendors()->sum('contracted_amount'), 2);
    }

    public function totalPaid(): float
    {
        return round((float) $this->vendors()->sum('paid_amount'), 2);
    }

    public function remainingToPay(): float
    {
        return round($this->totalContracted() - $this->totalPaid(), 2);
    }

    public function budgetBalance(): float
    {
        return round((float) $this->estimated_budget - $this->totalContracted(), 2);
    }

    public function isOverBudget(): bool
    {
        return $this->totalContracted() > (float) $this->estimated_budget;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'wedding_date' => 'date',
            'estimated_guests' => 'integer',
            'public_profile_enabled' => 'boolean',
            'estimated_budget' => 'decimal:2',
            'gift_fee_acknowledged_at' => 'datetime',
            'wallet_balance_available' => 'decimal:2',
            'wallet_total_received' => 'decimal:2',
            'wallet_total_withdrawn' => 'decimal:2',
        ];
    }
}
