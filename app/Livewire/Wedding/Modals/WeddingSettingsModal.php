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

    public ?string $estimated_guests = null;

    public ?string $wedding_style = null;

    public ?string $couple_brief = null;

    public bool $public_profile_enabled = true;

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
            $this->estimated_guests = $wedding->estimated_guests !== null ? (string) $wedding->estimated_guests : null;
            $this->wedding_style = $wedding->wedding_style;
            $this->couple_brief = $wedding->couple_brief;
            $this->public_profile_enabled = (bool) $wedding->public_profile_enabled;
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
        $this->estimated_guests = filled($this->estimated_guests) ? trim((string) $this->estimated_guests) : null;
        $this->wedding_style = filled($this->wedding_style) ? trim((string) $this->wedding_style) : null;
        $this->couple_brief = filled($this->couple_brief) ? trim((string) $this->couple_brief) : null;

        $validated = $this->validate([
            'partner_1_name' => ['required', 'string', 'max:120'],
            'partner_2_name' => ['required', 'string', 'max:120'],
            'wedding_date' => ['nullable', 'date'],
            'state' => ['required', 'string', Rule::in(BrazilLocations::stateCodes())],
            'city' => ['required', 'string', Rule::in(BrazilLocations::citiesForState($this->state))],
            'venue_name' => ['nullable', 'string', 'max:255'],
            'estimated_guests' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'wedding_style' => ['nullable', 'string', Rule::in(Wedding::STYLES)],
            'couple_brief' => ['nullable', 'string', 'max:1000'],
            'public_profile_enabled' => ['boolean'],
            'estimated_budget' => ['required', 'numeric', 'min:0'],
        ], [
            'partner_1_name.required' => 'Informe o nome do primeiro noivo(a).',
            'partner_2_name.required' => 'Informe o nome do segundo noivo(a).',
            'wedding_date.date' => 'Informe uma data válida para o casamento.',
            'state.required' => 'Selecione o estado (UF) do casamento.',
            'state.in' => 'Selecione um estado (UF) válido.',
            'city.required' => 'Selecione a cidade do casamento.',
            'city.in' => 'Selecione uma cidade válida para o estado escolhido.',
            'estimated_guests.integer' => 'Informe um número inteiro de convidados.',
            'estimated_guests.min' => 'Informe pelo menos 1 convidado.',
            'estimated_guests.max' => 'A estimativa máxima é de 5.000 convidados.',
            'wedding_style.in' => 'Selecione um estilo de casamento válido.',
            'couple_brief.max' => 'A apresentação deve ter no máximo 1.000 caracteres.',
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
            'estimated_guests' => filled($validated['estimated_guests']) ? (int) $validated['estimated_guests'] : null,
            'wedding_style' => filled($validated['wedding_style']) ? $validated['wedding_style'] : null,
            'couple_brief' => filled($validated['couple_brief']) ? trim((string) $validated['couple_brief']) : null,
            'public_profile_enabled' => (bool) ($validated['public_profile_enabled'] ?? false),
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
            'styleLabels' => Wedding::styleLabels(),
            'currentWedding' => $this->wedding,
        ]);
    }

    private function authorizeCoupleAccess(): User
    {
        $user = Auth::user();
        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user;
    }
}
