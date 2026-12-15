<?php

namespace App\Livewire\Wedding\Modals;

use App\Models\User;
use App\Models\Wedding;
use App\Support\BrazilLocations;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

class WeddingSettingsModal extends Component
{
    public string $partner_1_name = '';

    public string $partner_2_name = '';

    public ?string $wedding_date = null;

    public string $state = '';

    public string $city = '';

    public ?string $venue_name = null;

    public string $estimated_budget = '0.00';

    public function mount(): void
    {
        $user = $this->authorizeCoupleAccess();
        $wedding = $this->wedding;

        if ($wedding !== null) {
            $this->partner_1_name = $wedding->partner_1_name;
            $this->partner_2_name = $wedding->partner_2_name;
            $this->wedding_date = $wedding->wedding_date?->format('Y-m-d');
            $this->state = $wedding->state;
            $this->city = $wedding->city;
            $this->venue_name = $wedding->venue_name;
            $this->estimated_budget = number_format((float) $wedding->estimated_budget, 2, '.', '');
        } else {
            $parts = preg_split('/\s*(?:&|e)\s*/iu', trim($user->name), 2);
            $this->partner_1_name = trim((string) ($parts[0] ?? ''));
            $this->partner_2_name = trim((string) ($parts[1] ?? ''));

            $userState = filled($user->state) ? Str::upper(trim((string) $user->state)) : '';
            $this->state = in_array($userState, BrazilLocations::stateCodes(), true) ? $userState : '';
            $this->city = ($this->state !== '' && BrazilLocations::isValidCityForState($this->state, $user->city))
                ? trim((string) $user->city)
                : '';
        }
    }

    #[Computed]
    public function wedding(): ?Wedding
    {
        return $this->authorizeCoupleAccess()->wedding()->first();
    }

    public function updatedState(): void
    {
        $this->state = Str::upper(trim($this->state));

        if (! BrazilLocations::isValidCityForState($this->state, $this->city)) {
            $this->city = '';
        }
    }

    public function save(): void
    {
        $user = $this->authorizeCoupleAccess();

        $this->state = Str::upper(trim($this->state));
        $this->city = trim($this->city);

        $validated = $this->validate([
            'partner_1_name' => ['required', 'string', 'max:120'],
            'partner_2_name' => ['required', 'string', 'max:120'],
            'wedding_date' => ['nullable', 'date'],
            'state' => ['required', 'string', Rule::in(BrazilLocations::stateCodes())],
            'city' => ['required', 'string', Rule::in(BrazilLocations::citiesForState($this->state))],
            'venue_name' => ['nullable', 'string', 'max:255'],
            'estimated_budget' => ['required', 'numeric', 'min:0'],
        ], [
            'partner_1_name.required' => 'Informe o nome do primeiro noivo(a).',
            'partner_2_name.required' => 'Informe o nome do segundo noivo(a).',
            'wedding_date.date' => 'Informe uma data válida para o casamento.',
            'state.required' => 'Selecione o estado (UF) do casamento.',
            'state.in' => 'Selecione um estado (UF) válido.',
            'city.required' => 'Selecione a cidade do casamento.',
            'city.in' => 'Selecione uma cidade válida para o estado escolhido.',
            'estimated_budget.required' => 'Informe o orçamento pretendido.',
            'estimated_budget.numeric' => 'O orçamento deve ser um valor numérico.',
            'estimated_budget.min' => 'O orçamento não pode ser negativo.',
        ]);

        $payload = [
            'partner_1_name' => trim($validated['partner_1_name']),
            'partner_2_name' => trim($validated['partner_2_name']),
            'wedding_date' => filled($validated['wedding_date']) ? $validated['wedding_date'] : null,
            'city' => trim($validated['city']),
            'state' => Str::upper(trim($validated['state'])),
            'venue_name' => filled($validated['venue_name']) ? trim((string) $validated['venue_name']) : null,
            'estimated_budget' => $validated['estimated_budget'],
        ];

        $wedding = $this->wedding;

        if ($wedding !== null) {
            $wedding->update($payload);
            $message = 'Dados do casamento atualizados com sucesso.';
        } else {
            $wedding = Wedding::query()->create([
                'user_id' => $user->id,
                ...$payload,
            ]);
            $message = 'Casamento criado com sucesso! Agora você pode cadastrar seus fornecedores.';
        }

        $user->setRelation('wedding', $wedding->fresh());

        $this->dispatch('wedding-settings-saved');
        $this->dispatch('toast', message: $message);
        $this->dispatch('close-modal');
    }

    public function render(): View
    {
        return view('livewire.wedding.modals.wedding-settings-modal', [
            'states' => BrazilLocations::states(),
            'citiesForSelectedState' => BrazilLocations::citiesForState($this->state),
        ]);
    }

    private function authorizeCoupleAccess(): User
    {
        $user = Auth::user();
        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user;
    }
}

