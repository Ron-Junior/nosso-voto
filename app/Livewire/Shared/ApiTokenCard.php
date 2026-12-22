<?php

namespace App\Livewire\Shared;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ApiTokenCard extends Component
{
    #[Locked]
    public string $title = 'Código de Conexão';

    #[Locked]
    public string $description = 'Use este código exclusivo para conectar sua conta em aplicativos autorizados.';

    #[Locked]
    public bool $showCopyButton = false;

    public function regenerateToken(): void
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isVendor()), 403);

        $user->regenerateApiToken();

        $this->dispatch('toast', message: 'Novo código de conexão gerado com sucesso.');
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
