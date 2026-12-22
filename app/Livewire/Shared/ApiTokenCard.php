<?php

namespace App\Livewire\Shared;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ApiTokenCard extends Component
{
    #[Locked]
    public string $title = 'Token de Integração (Extensão Chrome & API)';

    #[Locked]
    public string $description = 'Utilize este token exclusivo para autenticar a extensão do Chrome e integrações externas.';

    #[Locked]
    public bool $showCopyButton = false;

    public function regenerateToken(): void
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isVendor()), 403);

        $user->regenerateApiToken();

        $this->dispatch('toast', message: 'Novo token de integração gerado com sucesso.');
    }

    public function render(): View
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isVendor()), 403);

        return view('livewire.shared.api-token-card', [
            'apiToken' => $user->api_token,
        ]);
    }
}
