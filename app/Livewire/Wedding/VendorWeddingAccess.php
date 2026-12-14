<?php

namespace App\Livewire\Wedding;

use App\Models\Wedding;
use App\Models\WeddingEvent;
use App\Models\WeddingVendor;
use App\Services\WeddingChecklistService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Acesso do Profissional — Nosso Voto')]
class VendorWeddingAccess extends Component
{
    #[Locked]
    public string $token = '';

    #[Url(as: 'aba', except: 'vendors')]
    public string $activeSection = 'vendors';

    public bool $openNewVendorOnMount = false;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->activeSection = in_array($this->activeSection, ['vendors', 'checklist', 'calendar', 'inspirations'], true)
            ? $this->activeSection
            : 'vendors';

        $this->accessVendor;
    }

    #[Computed]
    public function accessVendor(): WeddingVendor
    {
        $vendor = WeddingVendor::query()
            ->with('wedding')
            ->where('invite_token', $this->token)
            ->firstOrFail();

        abort_if($vendor->wedding === null, 404);

        return $vendor;
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return $this->accessVendor->wedding;
    }

    /**
     * Aggregate contract counts and financial totals via SQL without hydrating vendor rows.
     *
     * @return array{
     *     totalVendorsCount: int,
     *     quotingCount: int,
     *     contractedCount: int,
     *     paidCount: int,
     *     totalContracted: float,
     *     totalPaid: float,
     *     remainingToPay: float,
     * }
     */
    #[Computed]
    public function executiveSummary(): array
    {
        $row = $this->wedding->vendors()
            ->selectRaw(
                'COUNT(*) as total_count,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as quoting_count,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as contracted_count,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as paid_count,
                COALESCE(SUM(contracted_amount), 0) as total_contracted,
                COALESCE(SUM(paid_amount), 0) as total_paid',
                [
                    WeddingVendor::STATUS_QUOTING,
                    WeddingVendor::STATUS_CONTRACTED,
                    WeddingVendor::STATUS_PAID,
                ],
            )
            ->first();

        $totalContracted = round((float) ($row->total_contracted ?? 0), 2);
        $totalPaid = round((float) ($row->total_paid ?? 0), 2);

        return [
            'totalVendorsCount' => (int) ($row->total_count ?? 0),
            'quotingCount' => (int) ($row->quoting_count ?? 0),
            'contractedCount' => (int) ($row->contracted_count ?? 0),
            'paidCount' => (int) ($row->paid_count ?? 0),
            'totalContracted' => $totalContracted,
            'totalPaid' => $totalPaid,
            'remainingToPay' => round($totalContracted - $totalPaid, 2),
        ];
    }

    /**
     * @return array<string, int|float>
     */
    #[Computed]
    public function checklistSummary(): array
    {
        return app(WeddingChecklistService::class)->summarizeForWedding($this->wedding);
    }

    #[Computed]
    public function calendarScheduledCount(): int
    {
        return $this->wedding->events()
            ->where('status', WeddingEvent::STATUS_AGENDADO)
            ->count();
    }

    #[Computed]
    public function pinterestTotalCount(): int
    {
        $allowed = $this->accessVendor->pinterestCategories();

        if ($allowed === []) {
            return 0;
        }

        return $this->wedding->pinterestInspirations()
            ->whereIn('category', $allowed)
            ->count();
    }

    public function setActiveSection(string $section): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->openNewVendorOnMount = false;
        $this->activeSection = in_array($section, ['vendors', 'checklist', 'calendar', 'inspirations'], true)
            ? $section
            : 'vendors';
    }

    #[On('access-switch-section')]
    public function switchSection(string $section): void
    {
        $this->setActiveSection($section);
    }

    public function openNewVendorFromHeader(): void
    {
        $this->authorizeCerimonialistaAccess();

        if ($this->activeSection === 'vendors') {
            $this->dispatch('open-new-vendor-modal');

            return;
        }

        $this->activeSection = 'vendors';
        $this->openNewVendorOnMount = true;
    }

    #[On('access-vendors-updated')]
    public function refreshVendorCounters(): void
    {
        unset($this->executiveSummary);
    }

    #[On('access-checklist-updated')]
    public function refreshChecklistCounter(): void
    {
        unset($this->checklistSummary);
    }

    #[On('access-calendar-updated')]
    public function refreshCalendarCounter(): void
    {
        unset($this->calendarScheduledCount);
    }

    public function render(): View
    {
        $accessVendor = $this->accessVendor;
        $wedding = $this->wedding;
        $isCerimonialista = $accessVendor->isCerimonialista();
        $supportsPinterestMoodboard = $accessVendor->supportsPinterestMoodboard();

        $summary = $isCerimonialista
            ? $this->executiveSummary
            : [
                'totalVendorsCount' => 0,
                'quotingCount' => 0,
                'contractedCount' => 0,
                'paidCount' => 0,
                'totalContracted' => 0.0,
                'totalPaid' => 0.0,
                'remainingToPay' => 0.0,
            ];

        return view('livewire.wedding.vendor-wedding-access', [
            'accessVendor' => $accessVendor,
            'wedding' => $wedding,
            'isCerimonialista' => $isCerimonialista,
            'daysUntilWedding' => $wedding->daysUntilWedding(),
            'supportsPinterestMoodboard' => $supportsPinterestMoodboard,
            'checklistSummary' => $isCerimonialista ? $this->checklistSummary : null,
            'calendarScheduledCount' => $isCerimonialista ? $this->calendarScheduledCount : 0,
            'pinterestTotalCount' => ($isCerimonialista && $supportsPinterestMoodboard) ? $this->pinterestTotalCount : 0,
            ...$summary,
        ]);
    }

    private function authorizeCerimonialistaAccess(): WeddingVendor
    {
        $vendor = $this->accessVendor;

        abort_unless($vendor->isCerimonialista(), 403);

        return $vendor;
    }
}
