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
    'installments',
    'installment_amount',
    'installment_interest_amount',
    'buyer_total_amount',
    'card_brand',
    'card_last_four',
    'gross_amount',
    'platform_fee_amount',
    'net_couple_amount',
    'fee_percent_snapshot',
    'fee_mode_snapshot',
    'gateway_provider',
    'gateway_transaction_id',
    'gateway_status',
    'gateway_status_detail',
    'pix_qr_code',
    'pix_qr_code_base64',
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

    public const STATUS_FAILED = 'failed';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PAID,
        self::STATUS_FAILED,
    ];

    public const PROVIDER_ASAAS = 'asaas';

    public const PROVIDER_MERCADOPAGO = 'mercadopago';

    public const PROVIDER_SIMULATED = 'simulated';

    public const PROVIDERS = [
        self::PROVIDER_ASAAS,
        self::PROVIDER_MERCADOPAGO,
        self::PROVIDER_SIMULATED,
    ];

    public const WEBHOOK_PROVIDERS = [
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
            $purchase->installments = max(1, (int) ($purchase->installments ?? 1));
            $purchase->installment_interest_amount = round(max(0.0, (float) ($purchase->installment_interest_amount ?? 0)), 2);

            if ($purchase->buyer_total_amount === null) {
                $purchase->buyer_total_amount = round(
                    (float) $purchase->gross_amount + (float) $purchase->installment_interest_amount,
                    2,
                );
            }

            if ($purchase->installment_amount === null && (float) $purchase->buyer_total_amount > 0) {
                $purchase->installment_amount = round(
                    (float) $purchase->buyer_total_amount / $purchase->installments,
                    2,
                );
            }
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

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_FAILED);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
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
            self::STATUS_FAILED => 'Recusado',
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
            'installments' => 'integer',
            'installment_amount' => 'decimal:2',
            'installment_interest_amount' => 'decimal:2',
            'buyer_total_amount' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'platform_fee_amount' => 'decimal:2',
            'net_couple_amount' => 'decimal:2',
            'fee_percent_snapshot' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }
}
