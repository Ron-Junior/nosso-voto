<?php

namespace App\Models;

use Database\Factories\GiftPurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'wedding_id',
    'gift_item_id',
    'guest_name',
    'guest_email',
    'guest_message',
    'payment_method',
    'gross_amount',
    'platform_fee_amount',
    'net_couple_amount',
    'fee_percent_snapshot',
    'fee_mode_snapshot',
    'gateway_provider',
    'gateway_transaction_id',
    'status',
    'paid_at',
])]
class GiftPurchase extends Model
{
    /** @use HasFactory<GiftPurchaseFactory> */
    use HasFactory;

    public const METHOD_PIX = 'pix';

    public const METHOD_CREDIT_CARD = 'credit_card';

    public const PAYMENT_METHODS = [
        self::METHOD_PIX,
        self::METHOD_CREDIT_CARD,
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PAID,
    ];

    public const PROVIDER_ASAAS = 'asaas';

    public const PROVIDER_MERCADOPAGO = 'mercadopago';

    public const PROVIDERS = [
        self::PROVIDER_ASAAS,
        self::PROVIDER_MERCADOPAGO,
    ];

    /**
     * Enforce automatic fee-absorption snapshot defaults.
     */
    protected static function booted(): void
    {
        static::creating(function (GiftPurchase $purchase): void {
            $purchase->fee_mode_snapshot = Wedding::GIFT_FEE_MODE_ABSORB;
            $purchase->status = filled($purchase->status) ? $purchase->status : self::STATUS_PENDING;
            $purchase->gateway_provider = filled($purchase->gateway_provider)
                ? $purchase->gateway_provider
                : self::PROVIDER_ASAAS;
        });
    }

    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    public function giftItem(): BelongsTo
    {
        return $this->belongsTo(GiftItem::class);
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PAID);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function paymentMethodLabel(): string
    {
        return match ($this->payment_method) {
            self::METHOD_CREDIT_CARD => 'Cartão de Crédito',
            default => 'Pix',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PAID => 'Confirmado',
            default => 'Aguardando pagamento',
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
            'gross_amount' => 'decimal:2',
            'platform_fee_amount' => 'decimal:2',
            'net_couple_amount' => 'decimal:2',
            'fee_percent_snapshot' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }
}
