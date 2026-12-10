<?php

namespace App\Models;

use Database\Factories\VendorBlockedDateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'vendor_profile_id',
    'blocked_date',
    'block_type',
    'reason',
    'notes',
])]
class VendorBlockedDate extends Model
{
    /** @use HasFactory<VendorBlockedDateFactory> */
    use HasFactory;

    public const TYPE_INDISPONIVEL = 'indisponivel';

    public const TYPE_EVENTO_EXTERNO = 'evento_externo';

    public const TYPE_PESSOAL = 'pessoal';

    public const BLOCK_TYPES = [
        self::TYPE_INDISPONIVEL,
        self::TYPE_EVENTO_EXTERNO,
        self::TYPE_PESSOAL,
    ];

    public const MAX_RANGE_DAYS = 31;

    /**
     * Normalize defaults when persisting blocked dates.
     */
    protected static function booted(): void
    {
        static::creating(function (VendorBlockedDate $blockedDate): void {
            $blockedDate->block_type = filled($blockedDate->block_type)
                ? $blockedDate->block_type
                : self::TYPE_INDISPONIVEL;
        });
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    /**
     * @return array<string, string>
     */
    public static function blockTypeLabels(): array
    {
        return [
            self::TYPE_INDISPONIVEL => 'Data Indisponível',
            self::TYPE_EVENTO_EXTERNO => 'Evento Externo',
            self::TYPE_PESSOAL => 'Compromisso Pessoal',
        ];
    }

    public function blockTypeLabel(): string
    {
        return self::blockTypeLabels()[$this->block_type] ?? 'Data Indisponível';
    }

    public function displayLabel(): string
    {
        return filled($this->reason) ? trim((string) $this->reason) : $this->blockTypeLabel();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'blocked_date' => 'date',
        ];
    }
}
