<?php

namespace App\Livewire\Admin;

use App\Features\BetaShowcaseHighlights;
use App\Models\BannerCycle;
use App\Models\PlatformSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Configurações Globais — Admin Nosso Voto')]
class PlatformSettings extends Component
{
    public bool $paywall_pinterest_inspirations_enabled = false;

    public bool $beta_showcase_highlights_enabled = false;

    public string $platform_gift_fee_percent = '4.99';

    public int $gift_card_max_installments = 12;

    public string $gift_card_min_installment_amount = '20.00';

    public string $gift_card_simulated_monthly_interest_percent = '2.99';

    public string $regional_highlight_monthly_price = '69.90';

    public string $portfolio_monthly_price = '39.90';

    public int $banner_cycle_months = 2;

    public int $banner_max_slots = 5;

    public string $banner_cycle_price = '149.90';

    public function mount(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $settings = PlatformSetting::current();

        $this->paywall_pinterest_inspirations_enabled = (bool) $settings->paywall_pinterest_inspirations_enabled;
        $this->beta_showcase_highlights_enabled = BetaShowcaseHighlights::isEnabled();
        $this->platform_gift_fee_percent = (string) $settings->platform_gift_fee_percent;
        $this->gift_card_max_installments = max(1, min(12, (int) $settings->gift_card_max_installments));
        $this->gift_card_min_installment_amount = (string) $settings->gift_card_min_installment_amount;
        $this->gift_card_simulated_monthly_interest_percent = (string) $settings->gift_card_simulated_monthly_interest_percent;
        $this->regional_highlight_monthly_price = (string) $settings->regional_highlight_monthly_price;
        $this->portfolio_monthly_price = (string) $settings->portfolio_monthly_price;
        $this->banner_cycle_months = (int) $settings->banner_cycle_months;
        $this->banner_max_slots = min((int) $settings->banner_max_slots, BannerCycle::HARD_MAX_SLOTS);
        $this->banner_cycle_price = (string) $settings->banner_cycle_price;
    }

    public function togglePinterestPaywall(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $this->paywall_pinterest_inspirations_enabled = ! $this->paywall_pinterest_inspirations_enabled;

        PlatformSetting::current()->update([
            'paywall_pinterest_inspirations_enabled' => $this->paywall_pinterest_inspirations_enabled,
        ]);

        $message = $this->paywall_pinterest_inspirations_enabled
            ? 'Paywall de inspirações do Pinterest ativado.'
            : 'Paywall de inspirações do Pinterest desativado (acesso livre no MVP).';

        $this->dispatch('toast', message: $message);
    }

    public function toggleBetaShowcaseHighlights(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        if (BetaShowcaseHighlights::isEnabled()) {
            BetaShowcaseHighlights::deactivate();
            $this->beta_showcase_highlights_enabled = false;
            $message = 'Banner Principal e Destaque Regional ocultados (modo Beta).';
        } else {
            BetaShowcaseHighlights::activate();
            $this->beta_showcase_highlights_enabled = true;
            $message = 'Banner Principal e Destaque Regional liberados na Vitrine!';
        }

        $this->dispatch('beta-showcase-highlights-toggled');
        $this->dispatch('toast', message: $message);
    }

    public function save(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $validated = $this->validate([
            'paywall_pinterest_inspirations_enabled' => ['boolean'],
            'platform_gift_fee_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'gift_card_max_installments' => ['required', 'integer', 'min:1', 'max:12'],
            'gift_card_min_installment_amount' => ['required', 'numeric', 'min:1', 'max:10000'],
            'gift_card_simulated_monthly_interest_percent' => ['required', 'numeric', 'min:0', 'max:25'],
            'regional_highlight_monthly_price' => ['required', 'numeric', 'min:0'],
            'portfolio_monthly_price' => ['required', 'numeric', 'min:0'],
            'banner_cycle_months' => ['required', 'integer', 'min:1', 'max:24'],
            'banner_max_slots' => ['required', 'integer', 'min:1', 'max:'.BannerCycle::HARD_MAX_SLOTS],
            'banner_cycle_price' => ['required', 'numeric', 'min:0'],
        ], [
            'gift_card_max_installments.max' => 'O parcelamento máximo permitido no cartão é de 12x.',
            'banner_max_slots.max' => 'O Banner Principal permite no máximo '.BannerCycle::HARD_MAX_SLOTS.' vagas por ciclo.',
        ]);

        PlatformSetting::current()->update($validated);

        $this->dispatch('toast', message: 'Configurações globais da plataforma atualizadas com sucesso.');
    }

    public function render(): View
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        return view('livewire.admin.platform-settings');
    }
}
