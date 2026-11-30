<?php

namespace App\Models;

use Database\Factories\WalletWithdrawalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'wedding_id',
    'amount',
    'pix_key_type',
    'pix_key',
    'status',
    'requested_at',
    'processed_at',
])]
class WalletWithdrawal extends Model
{
    /** @use HasFactory<WalletWithdrawalFactory> */
    use HasFactory;

    public const STATUS_REQUESTED = 'requested';

    public const STATUS_APPROVED_PAID = 'approved_paid';

    public const STATUSES = [
        self::STATUS_REQUESTED,
        self::STATUS_APPROVED_PAID,
    ];

    /**
     * Ensure defaults for status and request timestamp.
     */
    protected static function booted(): void
    {
        static::creating(function (WalletWithdrawal $withdrawal): void {
            $withdrawal->status = filled($withdrawal->status) ? $withdrawal->status : self::STATUS_REQUESTED;
            $withdrawal->requested_at ??= now();
        });
    }

    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    public function isApprovedPaid(): bool
    {
        return $this->status === self::STATUS_APPROVED_PAID;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED_PAID => 'Pago via Pix',
            default => 'Solicitado',
        };
    }

    public function pixKeyTypeLabel(): string
    {
        return Wedding::pixKeyTypeLabels()[$this->pix_key_type] ?? strtoupper((string) $this->pix_key_type);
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
            'requested_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
