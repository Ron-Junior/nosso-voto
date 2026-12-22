<?php

namespace App\Livewire\Wedding;

use App\Models\Wedding;
use App\Support\BrazilRegions;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts::public')]
class PublicCoupleProfile extends Component
{
    #[Locked]
    public string $slug = '';

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->wedding;
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return Wedding::query()
            ->where('slug', $this->slug)
            ->where('public_profile_enabled', true)
            ->firstOrFail();
    }

    public function render(): View
    {
        $wedding = $this->wedding;
        $regionSlug = BrazilRegions::resolveRegion($wedding->city, $wedding->state);
        $regionName = BrazilRegions::name($regionSlug);

        return view('livewire.wedding.public-couple-profile', [
            'wedding' => $wedding,
            'daysUntilWedding' => $wedding->daysUntilWedding(),
            'regionName' => $regionName,
            'styleLabel' => $wedding->styleLabel(),
        ])->layoutData([
            'title' => "{$wedding->coupleTitle()} — Perfil do Casamento | Nosso Voto",
            'noindex' => true,
            'footerText' => 'Nosso Voto — Briefing do casamento para atendimento personalizado',
            'footerCtaLabel' => 'É fornecedor? Cadastre-se no Nosso Voto',
            'footerCtaUrl' => route('register'),
        ]);
    }
}
