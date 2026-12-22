<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\VendorFeeExemptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'vendor_profile_id',
    'fee_type',
    'expires_at',
    'reason',
    'granted_by_user_id',
    'granted_at',
    'revoked_by_user_id',
    'revoked_at',
])]
class VendorFeeExemption extends Model
{
    /** @use HasFactory<VendorFeeExemptionFactory> */
    use HasFactory;

    public const TYPE_VERIFIED_PORTFOLIO = 'verified_portfolio';

    public const TYPE_REGIONAL_HIGHLIGHT = 'regional_highlight';

    public const TYPE_BANNER_CYCLE = 'banner_cycle';

    public const TYPE_PINTEREST_PAYWALL = 'pinterest_paywall';

    public const FEE_TYPES = [
        self::TYPE_VERIFIED_PORTFOLIO,
        self::TYPE_REGIONAL_HIGHLIGHT,
        self::TYPE_BANNER_CYCLE,
        self::TYPE_PINTEREST_PAYWALL,
    ];

    /**
     * Human-readable labels for each fee exemption module.
     *
     * @return array<string, string>
     */
    public static function feeTypeLabels(): array
    {
        return [
            self::TYPE_VERIFIED_PORTFOLIO => 'Perfil Verificado & Portfólio',
            self::TYPE_REGIONAL_HIGHLIGHT => 'Destaque Regional',
            self::TYPE_BANNER_CYCLE => 'Banner Principal',
            self::TYPE_PINTEREST_PAYWALL => 'Acesso às Inspirações do Pinterest',
        ];
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_user_id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    public function scopeActive(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $moment = $at ?? now();

        return $query
            ->whereNull('vendor_fee_exemptions.revoked_at')
            ->where(function (Builder $expiry) use ($moment): void {
                $expiry->whereNull('vendor_fee_exemptions.expires_at')
                    ->orWhere('vendor_fee_exemptions.expires_at', '>', $moment);
            });
    }

    public function scopeForFeeType(Builder $query, string $feeType): Builder
    {
        return $query->where('vendor_fee_exemptions.fee_type', $feeType);
    }

    public function scopeExpiringSoon(Builder $query, int $days = 7, ?CarbonInterface $at = null): Builder
    {
        $moment = $at ?? now();

        return $query
            ->active($moment)
            ->whereNotNull('vendor_fee_exemptions.expires_at')
            ->where('vendor_fee_exemptions.expires_at', '<=', $moment->copy()->addDays($days));
    }

    public function feeTypeLabel(): string
    {
        return self::feeTypeLabels()[$this->fee_type] ?? ucfirst($this->fee_type);
    }

    public function isActive(?CarbonInterface $at = null): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        if ($this->expires_at === null) {
            return true;
        }

        return $this->expires_at->greaterThan($at ?? now());
    }

    public function isPermanent(): bool
    {
        return $this->expires_at === null;
    }

    public function isExpired(?CarbonInterface $at = null): bool
    {
        return $this->expires_at !== null && $this->expires_at->lessThanOrEqualTo($at ?? now());
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function statusLabel(?CarbonInterface $at = null): string
    {
        $moment = $at ?? now();

        if ($this->isActive($moment)) {
            return 'Ativa';
        }

        if ($this->isExpired($moment) && ($this->revoked_at === null || $this->revoked_by_user_id === null)) {
            return 'Expirada';
        }

        if ($this->isRevoked()) {
            return 'Revogada';
        }

        return 'Expirada';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'granted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
