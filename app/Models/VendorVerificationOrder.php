<?php

namespace App\Models;

use Database\Factories\VendorVerificationOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'vendor_profile_id',
    'user_id',
    'vendor_subscription_id',
    'plan_days',
    'cycle_number',
    'amount',
    'payment_method',
    'status',
    'gateway_provider',
    'gateway_transaction_id',
    'gateway_status',
    'gateway_status_detail',
    'gateway_invoice_url',
    'pix_qr_code',
    'pix_qr_code_base64',
    'pix_expires_at',
    'card_brand',
    'card_last_four',
    'payer_email',
    'period_starts_at',
    'period_ends_at',
    'paid_at',
])]
#[Hidden(['pix_qr_code_base64'])]
class VendorVerificationOrder extends Model
{
    /** @use HasFactory<VendorVerificationOrderFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PAID,
        self::STATUS_FAILED,
        self::STATUS_EXPIRED,
        self::STATUS_CANCELLED,
    ];

    public const METHOD_PIX = 'pix';

    public const METHOD_CREDIT_CARD = 'credit_card';

    public const PAYMENT_METHODS = [
        self::METHOD_PIX,
        self::METHOD_CREDIT_CARD,
    ];

    public const PROVIDER_ASAAS = 'asaas';

    public const PROVIDER_MERCADOPAGO = 'mercadopago';

    public const PROVIDER_SIMULATED = 'simulated';

    public const PROVIDERS = [
        self::PROVIDER_ASAAS,
        self::PROVIDER_MERCADOPAGO,
        self::PROVIDER_SIMULATED,
    ];

    public const DEFAULT_PLAN_DAYS = 30;

    public const EXTERNAL_REFERENCE_PREFIX = 'vendor_verification:';

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(VendorSubscription::class, 'vendor_subscription_id');
    }

    public function externalReference(): string
    {
        return self::EXTERNAL_REFERENCE_PREFIX.$this->id;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function statusLabel(): string
    {
        if (
            $this->status === self::STATUS_CANCELLED
            && strtolower((string) $this->gateway_status) === 'refunded'
        ) {
            return 'Estornado';
        }

        return match ($this->status) {
            self::STATUS_PAID => 'Pago',
            self::STATUS_FAILED => 'Recusado',
            self::STATUS_EXPIRED => 'Expirado',
            self::STATUS_CANCELLED => 'Cancelado',
            default => 'Aguardando pagamento',
        };
    }

    public function paymentMethodLabel(): string
    {
        if ($this->payment_method === self::METHOD_CREDIT_CARD) {
            return $this->vendor_subscription_id !== null
                ? 'Cartão de Crédito (mensal)'
                : 'Cartão de Crédito (1x)';
        }

        return 'Pix';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan_days' => 'integer',
            'cycle_number' => 'integer',
            'amount' => 'decimal:2',
            'pix_expires_at' => 'datetime',
            'period_starts_at' => 'datetime',
            'period_ends_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }
}
