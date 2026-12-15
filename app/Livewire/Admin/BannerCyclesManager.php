<?php

namespace App\Livewire\Admin;

use App\Exceptions\BannerCycleFullException;
use App\Models\BannerCycle;
use App\Models\BannerSubmission;
use App\Models\PlatformSetting;
use App\Services\BannerCycleService;
use App\Support\BrazilLocations;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

class BannerCyclesManager extends Component
{
    use WithPagination;

    public string $cycle_title = '';

    public string $cycle_state = 'SP';

    public string $cycle_city = 'São Paulo';

    public int $cycle_duration_months = 2;

    public int $cycle_max_slots = 5;

    public string $cycle_price = '149.90';

    public string $cycle_starts_at = '';

    public string $cycle_ends_at = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $this->resetCycleDefaults(PlatformSetting::current());
    }

    public function updatedCycleState(): void
    {
        $this->cycle_state = Str::upper(trim($this->cycle_state));

        if (! BrazilLocations::isValidCityForState($this->cycle_state, $this->cycle_city)) {
            $this->cycle_city = '';
        }
    }

    public function updatedCycleDurationMonths(): void
    {
        $this->syncCycleEndDate();
    }

    public function updatedCycleStartsAt(): void
    {
        $this->syncCycleEndDate();
    }

    public function createBannerCycle(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $this->cycle_state = Str::upper(trim($this->cycle_state));
        $this->cycle_city = trim($this->cycle_city);

        $validated = $this->validate([
            'cycle_title' => ['required', 'string', 'max:255'],
            'cycle_state' => ['required', 'string', Rule::in(BrazilLocations::stateCodes())],
            'cycle_city' => ['required', 'string', Rule::in(BrazilLocations::citiesForState($this->cycle_state))],
            'cycle_duration_months' => ['required', 'integer', 'min:1', 'max:24'],
            'cycle_max_slots' => ['required', 'integer', 'min:1', 'max:'.BannerCycle::HARD_MAX_SLOTS],
            'cycle_price' => ['required', 'numeric', 'min:0'],
            'cycle_starts_at' => ['required', 'date'],
            'cycle_ends_at' => ['required', 'date', 'after:cycle_starts_at'],
        ], [
            'cycle_title.required' => 'Informe o título do ciclo do banner.',
            'cycle_state.required' => 'Selecione o estado (UF) do ciclo.',
            'cycle_city.required' => 'Selecione a cidade do ciclo.',
            'cycle_city.in' => 'Selecione uma cidade válida para o estado escolhido.',
            'cycle_max_slots.max' => 'Cada ciclo do banner permite no máximo '.BannerCycle::HARD_MAX_SLOTS.' vagas.',
            'cycle_ends_at.after' => 'A data final do ciclo deve ser posterior à data inicial.',
        ]);

        BannerCycle::query()->create([
            'title' => trim($validated['cycle_title']),
            'state' => $validated['cycle_state'],
            'city' => $validated['cycle_city'],
            'duration_months' => (int) $validated['cycle_duration_months'],
            'max_slots' => (int) $validated['cycle_max_slots'],
            'price' => $validated['cycle_price'],
            'starts_at' => Carbon::parse($validated['cycle_starts_at'])->startOfDay(),
            'ends_at' => Carbon::parse($validated['cycle_ends_at'])->endOfDay(),
            'is_active' => true,
        ]);

        $this->cycle_title = '';
        $this->resetCycleDefaults(PlatformSetting::current());
        $this->resetPage('cyclesPage');
        unset($this->bannerCycles);

        $this->dispatch('toast', message: 'Ciclo do banner criado com sucesso.');
    }

    public function toggleBannerCycleActive(int $cycleId): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $cycle = BannerCycle::query()->findOrFail($cycleId);
        $cycle->update(['is_active' => ! $cycle->is_active]);
        unset($this->bannerCycles);

        $this->dispatch(
            'toast',
            message: $cycle->is_active ? "Ciclo {$cycle->title} reativado." : "Ciclo {$cycle->title} pausado.",
        );
    }

    public function approveBannerSubmission(int $submissionId, BannerCycleService $bannerCycleService): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $submission = BannerSubmission::query()->with('vendorProfile')->findOrFail($submissionId);
        $vendorName = $submission->vendorProfile?->business_name ?? 'Fornecedor';

        try {
            $activated = $bannerCycleService->activateSubmission($submission);
        } catch (BannerCycleFullException $exception) {
            if ($submission->status === BannerSubmission::STATUS_PENDING) {
                $bannerCycleService->moveToWaitlist($submission);
            }

            unset($this->bannerCycles);
            $this->addError('banner_slot_limit', $exception->getMessage());
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        unset($this->bannerCycles);
        $this->dispatch('toast', message: "Candidatura de {$vendorName} aprovada na Vaga #{$activated->slot_number}.");
    }

    public function waitlistBannerSubmission(int $submissionId, BannerCycleService $bannerCycleService): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $submission = BannerSubmission::query()->with('vendorProfile')->findOrFail($submissionId);
        $bannerCycleService->moveToWaitlist($submission);
        unset($this->bannerCycles);

        $vendorName = $submission->vendorProfile?->business_name ?? 'Fornecedor';
        $this->dispatch('toast', message: "{$vendorName} movido para a Lista de Espera.");
    }

    public function rejectBannerSubmission(int $submissionId, BannerCycleService $bannerCycleService): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $submission = BannerSubmission::query()->with('vendorProfile')->findOrFail($submissionId);
        $bannerCycleService->rejectSubmission($submission);
        unset($this->bannerCycles);

        $vendorName = $submission->vendorProfile?->business_name ?? 'Fornecedor';
        $this->dispatch('toast', message: "Candidatura de {$vendorName} recusada.");
    }

    #[Computed]
    public function bannerCycles(): LengthAwarePaginator
    {
        return BannerCycle::query()
            ->with([
                'submissions' => fn ($query) => $query
                    ->with('vendorProfile')
                    ->orderByRaw("CASE status WHEN 'active' THEN 1 WHEN 'pending' THEN 2 WHEN 'waitlist' THEN 3 ELSE 4 END")
                    ->orderBy('slot_number')
                    ->orderBy('id'),
            ])
            ->latest('starts_at')
            ->latest('id')
            ->paginate(10, ['*'], 'cyclesPage');
    }

    public function render(): View
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        return view('livewire.admin.banner-cycles-manager', [
            'states' => BrazilLocations::states(),
            'citiesForCycleState' => BrazilLocations::citiesForState($this->cycle_state),
            'bannerCycles' => $this->bannerCycles,
            'submissionStatusLabels' => BannerSubmission::statusLabels(),
        ]);
    }

    private function resetCycleDefaults(PlatformSetting $settings): void
    {
        $this->cycle_duration_months = max(1, (int) $settings->banner_cycle_months);
        $this->cycle_max_slots = min(max(1, (int) $settings->banner_max_slots), BannerCycle::HARD_MAX_SLOTS);
        $this->cycle_price = (string) $settings->banner_cycle_price;
        $this->cycle_starts_at = now()->toDateString();
        $this->cycle_ends_at = now()->addMonths($this->cycle_duration_months)->toDateString();
    }

    private function syncCycleEndDate(): void
    {
        if (blank($this->cycle_starts_at)) {
            return;
        }

        try {
            $start = Carbon::parse($this->cycle_starts_at);
            $months = max(1, (int) $this->cycle_duration_months);
            $this->cycle_ends_at = $start->copy()->addMonths($months)->toDateString();
        } catch (\Throwable) {
            // Keep manual date when intermediate input is incomplete
        }
    }
}
