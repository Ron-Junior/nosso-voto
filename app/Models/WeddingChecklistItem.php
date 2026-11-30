<?php

namespace App\Models;

use Database\Factories\WeddingChecklistItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'wedding_id',
    'wedding_vendor_id',
    'task_type',
    'title',
    'category',
    'timeline_phase',
    'is_essential',
    'status',
    'quantity_needed',
    'quantity_acquired',
    'assigned_to',
    'due_date',
    'notes',
    'display_order',
    'completed_at',
])]
class WeddingChecklistItem extends Model
{
    /** @use HasFactory<WeddingChecklistItemFactory> */
    use HasFactory;

    public const TASK_TYPE_GENERAL = 'geral';

    public const TASK_TYPE_VENDOR_CONTRACT = 'contratacao_fornecedor';

    public const TASK_TYPE_VENDOR_PAYMENT = 'pagamento_fornecedor';

    public const TASK_TYPES = [
        self::TASK_TYPE_GENERAL,
        self::TASK_TYPE_VENDOR_CONTRACT,
        self::TASK_TYPE_VENDOR_PAYMENT,
    ];

    public const CATEGORY_FORNECEDORES_CONTRATOS = 'fornecedores_contratos';

    public const CATEGORY_PAGAMENTOS_FORNECEDORES = 'pagamentos_fornecedores';

    public const CATEGORY_DOCUMENTOS_CERIMONIA = 'documentos_cerimonia';

    public const CATEGORY_TRAJES_BELEZA = 'trajes_beleza';

    public const CATEGORY_RECEPCAO_FESTA = 'recepcao_festa';

    public const CATEGORY_ITENS_GRANDE_DIA = 'itens_grande_dia';

    public const CATEGORY_CONVIDADOS_CONVITES = 'convidados_convites';

    public const CATEGORY_OUTROS = 'outros';

    public const CATEGORIES = [
        self::CATEGORY_FORNECEDORES_CONTRATOS,
        self::CATEGORY_PAGAMENTOS_FORNECEDORES,
        self::CATEGORY_DOCUMENTOS_CERIMONIA,
        self::CATEGORY_TRAJES_BELEZA,
        self::CATEGORY_RECEPCAO_FESTA,
        self::CATEGORY_ITENS_GRANDE_DIA,
        self::CATEGORY_CONVIDADOS_CONVITES,
        self::CATEGORY_OUTROS,
    ];

    public const PHASE_12_MESES = '12_meses';

    public const PHASE_9_MESES = '9_meses';

    public const PHASE_6_MESES = '6_meses';

    public const PHASE_3_MESES = '3_meses';

    public const PHASE_1_MES = '1_mes';

    public const PHASE_SEMANA_GRANDE_DIA = 'semana_grande_dia';

    public const TIMELINE_PHASES = [
        self::PHASE_12_MESES,
        self::PHASE_9_MESES,
        self::PHASE_6_MESES,
        self::PHASE_3_MESES,
        self::PHASE_1_MES,
        self::PHASE_SEMANA_GRANDE_DIA,
    ];

    public const STATUS_PENDENTE = 'pendente';

    public const STATUS_EM_ANDAMENTO = 'em_andamento';

    public const STATUS_CONCLUIDO = 'concluido';

    public const STATUSES = [
        self::STATUS_PENDENTE,
        self::STATUS_EM_ANDAMENTO,
        self::STATUS_CONCLUIDO,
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

    /**
     * Normalize defaults when persisting checklist items.
     */
    protected static function booted(): void
    {
        static::creating(function (WeddingChecklistItem $item): void {
            $item->task_type = filled($item->task_type) ? $item->task_type : self::TASK_TYPE_GENERAL;
            $item->category = filled($item->category) ? $item->category : self::CATEGORY_ITENS_GRANDE_DIA;
            $item->timeline_phase = filled($item->timeline_phase) ? $item->timeline_phase : self::PHASE_1_MES;
            $item->is_essential ??= true;
            $item->status = filled($item->status) ? $item->status : self::STATUS_PENDENTE;
            $item->quantity_needed = max(1, (int) ($item->quantity_needed ?? 1));
            $item->quantity_acquired = max(0, min($item->quantity_needed, (int) ($item->quantity_acquired ?? 0)));
            $item->assigned_to = filled($item->assigned_to) ? $item->assigned_to : self::ASSIGNED_AMBOS;
            $item->display_order = (int) ($item->display_order ?? 0);

            if ($item->status === self::STATUS_CONCLUIDO && $item->completed_at === null) {
                $item->completed_at = now();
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
    public static function categoryLabels(): array
    {
        return [
            self::CATEGORY_FORNECEDORES_CONTRATOS => 'Fornecedores & Contratações',
            self::CATEGORY_PAGAMENTOS_FORNECEDORES => 'Pagamentos & Quitação de Fornecedores',
            self::CATEGORY_DOCUMENTOS_CERIMONIA => 'Cerimônia & Documentos',
            self::CATEGORY_TRAJES_BELEZA => 'Trajes, Alianças & Beleza',
            self::CATEGORY_RECEPCAO_FESTA => 'Festa, Recepção & Decoração',
            self::CATEGORY_ITENS_GRANDE_DIA => 'Itens Físicos para Levar no Grande Dia',
            self::CATEGORY_CONVIDADOS_CONVITES => 'Convidados, Padrinhos & Convites',
            self::CATEGORY_OUTROS => 'Outros Preparativos',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function timelinePhaseLabels(): array
    {
        return [
            self::PHASE_12_MESES => '12+ meses antes (1 ano antes)',
            self::PHASE_9_MESES => '9 a 10 meses antes',
            self::PHASE_6_MESES => '6 meses antes',
            self::PHASE_3_MESES => '3 a 4 meses antes',
            self::PHASE_1_MES => '1 mês antes (30 dias)',
            self::PHASE_SEMANA_GRANDE_DIA => 'Semana do Casamento & Grande Dia',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function timelinePhaseShortLabels(): array
    {
        return [
            self::PHASE_12_MESES => '12+ meses',
            self::PHASE_9_MESES => '9 meses',
            self::PHASE_6_MESES => '6 meses',
            self::PHASE_3_MESES => '3 meses',
            self::PHASE_1_MES => '1 mês',
            self::PHASE_SEMANA_GRANDE_DIA => 'Semana do Casamento',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function timelinePhaseDescriptions(): array
    {
        return [
            self::PHASE_12_MESES => 'Definir orçamento, lista preliminar e fechar os fornecedores principais de agenda disputada.',
            self::PHASE_9_MESES => 'Pesquisar e fechar decoração, música/DJ, vestido, padrinhos e levantamento da documentação.',
            self::PHASE_6_MESES => 'Enviar Save the Date, produzir convites, definir Dia da Noiva, bolo/doces e traje do noivo.',
            self::PHASE_3_MESES => 'Entregar convites oficiais, gravar alianças, dar entrada no cartório e encomendar mimos.',
            self::PHASE_1_MES => 'Confirmar RSVP final, escrever votos, prova final dos trajes, montar kit toalete e alinhar roteiro.',
            self::PHASE_SEMANA_GRANDE_DIA => 'Quitar todos os fornecedores pendentes e separar todos os itens físicos para levar ao local.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDENTE => 'Precisa',
            self::STATUS_EM_ANDAMENTO => 'Completando',
            self::STATUS_CONCLUIDO => 'Já Tem',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function taskTypeLabels(): array
    {
        return [
            self::TASK_TYPE_GENERAL => 'Item do Checklist',
            self::TASK_TYPE_VENDOR_CONTRACT => 'Fornecedor',
            self::TASK_TYPE_VENDOR_PAYMENT => 'Pagamento',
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

    public static function phaseOrder(string $phase): int
    {
        $index = array_search($phase, self::TIMELINE_PHASES, true);

        return $index === false ? count(self::TIMELINE_PHASES) : $index;
    }

    public static function recommendedPhaseForDays(?int $daysUntilWedding): ?string
    {
        if ($daysUntilWedding === null) {
            return null;
        }

        if ($daysUntilWedding >= 300) {
            return self::PHASE_12_MESES;
        }

        if ($daysUntilWedding >= 210) {
            return self::PHASE_9_MESES;
        }

        if ($daysUntilWedding >= 135) {
            return self::PHASE_6_MESES;
        }

        if ($daysUntilWedding >= 46) {
            return self::PHASE_3_MESES;
        }

        if ($daysUntilWedding >= 15) {
            return self::PHASE_1_MES;
        }

        return self::PHASE_SEMANA_GRANDE_DIA;
    }

    public function categoryLabel(): string
    {
        return self::categoryLabels()[$this->category] ?? 'Outros Preparativos';
    }

    public function timelinePhaseLabel(): string
    {
        return self::timelinePhaseLabels()[$this->timeline_phase] ?? '1 mês antes (30 dias)';
    }

    public function statusLabel(): string
    {
        return self::statusLabels()[$this->status] ?? 'Precisa';
    }

    public function taskTypeLabel(): string
    {
        return self::taskTypeLabels()[$this->task_type] ?? 'Item do Checklist';
    }

    public function assignedToLabel(?Wedding $wedding = null): string
    {
        return self::assignedToLabels($wedding)[$this->assigned_to] ?? 'Ambos os noivos';
    }

    public function isVendorTask(): bool
    {
        return in_array($this->task_type, [
            self::TASK_TYPE_VENDOR_CONTRACT,
            self::TASK_TYPE_VENDOR_PAYMENT,
        ], true);
    }

    public function isOverdueForRecommendedPhase(?string $recommendedPhase): bool
    {
        if ($recommendedPhase === null || ! $this->is_essential || $this->status === self::STATUS_CONCLUIDO) {
            return false;
        }

        return self::phaseOrder($this->timeline_phase) < self::phaseOrder($recommendedPhase);
    }

    public function progressPercent(): int
    {
        if ($this->status === self::STATUS_CONCLUIDO) {
            return 100;
        }

        $needed = max(1, (int) $this->quantity_needed);

        if ($needed > 1) {
            return min(99, (int) round(((int) $this->quantity_acquired / $needed) * 100));
        }

        return $this->status === self::STATUS_EM_ANDAMENTO ? 50 : 0;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_essential' => 'boolean',
            'quantity_needed' => 'integer',
            'quantity_acquired' => 'integer',
            'display_order' => 'integer',
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }
}
