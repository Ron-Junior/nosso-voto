<?php

namespace App\Models;

use Database\Factories\WeddingEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'wedding_id',
    'wedding_vendor_id',
    'title',
    'event_type',
    'event_date',
    'start_time',
    'end_time',
    'location',
    'assigned_to',
    'status',
    'notes',
    'created_by_side',
    'completed_at',
])]
class WeddingEvent extends Model
{
    /** @use HasFactory<WeddingEventFactory> */
    use HasFactory;

    public const TYPE_REUNIAO = 'reuniao';

    public const TYPE_DEGUSTACAO = 'degustacao';

    public const TYPE_PROVA = 'prova';

    public const TYPE_PAGAMENTO = 'pagamento';

    public const TYPE_DOCUMENTO = 'documento';

    public const TYPE_OUTRO = 'outro';

    public const EVENT_TYPES = [
        self::TYPE_REUNIAO,
        self::TYPE_DEGUSTACAO,
        self::TYPE_PROVA,
        self::TYPE_PAGAMENTO,
        self::TYPE_DOCUMENTO,
        self::TYPE_OUTRO,
    ];

    public const STATUS_AGENDADO = 'agendado';

    public const STATUS_CONCLUIDO = 'concluido';

    public const STATUS_CANCELADO = 'cancelado';

    public const STATUSES = [
        self::STATUS_AGENDADO,
        self::STATUS_CONCLUIDO,
        self::STATUS_CANCELADO,
    ];

    public const ASSIGNED_PARTNER_1 = 'partner_1';

    public const ASSIGNED_PARTNER_2 = 'partner_2';

    public const ASSIGNED_AMBOS = 'ambos';

    public const ASSIGNED_CERIMONIALISTA = 'cerimonialista';

    public const ASSIGNED_OPTIONS = [
        self::ASSIGNED_AMBOS,
        self::ASSIGNED_PARTNER_1,
        self::ASSIGNED_PARTNER_2,
        self::ASSIGNED_CERIMONIALISTA,
    ];

    public const SIDE_COUPLE = 'couple';

    public const SIDE_CERIMONIALISTA = 'cerimonialista';

    public const CREATED_BY_SIDES = [
        self::SIDE_COUPLE,
        self::SIDE_CERIMONIALISTA,
    ];

    /**
     * Normalize defaults when creating wedding events.
     */
    protected static function booted(): void
    {
        static::creating(function (WeddingEvent $event): void {
            $event->event_type = filled($event->event_type) ? $event->event_type : self::TYPE_REUNIAO;
            $event->assigned_to = filled($event->assigned_to) ? $event->assigned_to : self::ASSIGNED_AMBOS;
            $event->status = filled($event->status) ? $event->status : self::STATUS_AGENDADO;
            $event->created_by_side = filled($event->created_by_side) ? $event->created_by_side : self::SIDE_COUPLE;

            if ($event->status === self::STATUS_CONCLUIDO && $event->completed_at === null) {
                $event->completed_at = now();
            }
        });
    }

    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(WeddingVendor::class, 'wedding_vendor_id');
    }

    /**
     * @return array<string, string>
     */
    public static function eventTypeLabels(): array
    {
        return [
            self::TYPE_REUNIAO => 'Reunião',
            self::TYPE_DEGUSTACAO => 'Degustação',
            self::TYPE_PROVA => 'Prova',
            self::TYPE_PAGAMENTO => 'Pagamento',
            self::TYPE_DOCUMENTO => 'Documentação',
            self::TYPE_OUTRO => 'Outro',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_AGENDADO => 'Agendado',
            self::STATUS_CONCLUIDO => 'Concluído',
            self::STATUS_CANCELADO => 'Cancelado',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function assignedToLabels(?Wedding $wedding = null): array
    {
        $partner1 = filled($wedding?->partner_1_name) ? trim((string) $wedding->partner_1_name) : 'Noivo(a) 1';
        $partner2 = filled($wedding?->partner_2_name) ? trim((string) $wedding->partner_2_name) : 'Noivo(a) 2';

        return [
            self::ASSIGNED_AMBOS => 'Ambos os noivos',
            self::ASSIGNED_PARTNER_1 => $partner1,
            self::ASSIGNED_PARTNER_2 => $partner2,
            self::ASSIGNED_CERIMONIALISTA => 'Cerimonialista',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function createdBySideLabels(): array
    {
        return [
            self::SIDE_COUPLE => 'Noivos',
            self::SIDE_CERIMONIALISTA => 'Cerimonialista',
        ];
    }

    public function eventTypeLabel(): string
    {
        return self::eventTypeLabels()[$this->event_type] ?? 'Compromisso';
    }

    public function statusLabel(): string
    {
        return self::statusLabels()[$this->status] ?? 'Agendado';
    }

    public function assignedToLabel(?Wedding $wedding = null): string
    {
        return self::assignedToLabels($wedding)[$this->assigned_to] ?? 'Ambos os noivos';
    }

    public function createdBySideLabel(): string
    {
        return self::createdBySideLabels()[$this->created_by_side] ?? 'Noivos';
    }

    public function formattedStartTime(): ?string
    {
        return filled($this->start_time) ? substr((string) $this->start_time, 0, 5) : null;
    }

    public function formattedEndTime(): ?string
    {
        return filled($this->end_time) ? substr((string) $this->end_time, 0, 5) : null;
    }

    public function timeRangeLabel(): ?string
    {
        $start = $this->formattedStartTime();
        $end = $this->formattedEndTime();

        if ($start === null) {
            return null;
        }

        return $end !== null ? "{$start} às {$end}" : $start;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_CONCLUIDO;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELADO;
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_AGENDADO;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }
}
