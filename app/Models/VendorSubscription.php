<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\VendorSubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'vendor_profile_id',
    'user_id',
    'status',
    'gateway_provider',
    'gateway_customer_id',
    'gateway_checkout_id',
    'gateway_subscription_id',
    'amount',
    'billing_cycle',
    'card_brand',
    'card_last_four',
    'payer_email',
    'started_at',
    'current_period_starts_at',
    'current_period_ends_at',
    'grace_period_ends_at',
    'next_billing_date',
    'cancel_at_period_end',
    'cancelled_at',
    'last_payment_failed_at',
    'last_invoice_url',
    'replaces_subscription_id',
])]
class VendorSubscription extends Model
{
    /** @use HasFactory<VendorSubscriptionFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAST_DUE = 'past_due';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_EXPIRED = 'expired';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACTIVE,
        self::STATUS_PAST_DUE,
        self::STATUS_CANCELLED,
        self::STATUS_SUSPENDED,
        self::STATUS_EXPIRED,
    ];

    public const LIVE_STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_PAST_DUE,
    ];

    public const CYCLE_MONTHLY = 'monthly';

    public const PROVIDER_ASAAS = 'asaas';

    public const PROVIDER_SIMULATED = 'simulated';

    public const PROVIDERS = [
        self::PROVIDER_ASAAS,
        self::PROVIDER_SIMULATED,
    ];

    public const GRACE_PERIOD_DAYS = 5;

    public const EXTERNAL_REFERENCE_PREFIX = 'vendor_subscription:';

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(VendorVerificationOrder::class)->latest('id');
    }

    public function replacesSubscription(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_subscription_id');
    }

    public function externalReference(): string
    {
        return self::EXTERNAL_REFERENCE_PREFIX.$this->id;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isPastDue(): bool
    {
        return $this->status === self::STATUS_PAST_DUE;
    }

    public function isInGracePeriod(?CarbonInterface $at = null): bool
    {
        if (! $this->isPastDue() || $this->grace_period_ends_at === null) {
            return false;
        }

        return $this->grace_period_ends_at->greaterThan($at ?? now());
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'Ativa',
            self::STATUS_PAST_DUE => 'Pagamento pendente',
            self::STATUS_CANCELLED => 'Cancelada',
            self::STATUS_SUSPENDED => 'Suspensa',
            self::STATUS_EXPIRED => 'Expirada',
            default => 'Aguardando confirmação',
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
            'amount' => 'decimal:2',
            'cancel_at_period_end' => 'boolean',
            'next_billing_date' => 'date',
            'started_at' => 'datetime',
            'current_period_starts_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'grace_period_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'last_payment_failed_at' => 'datetime',
        ];
    }
}
