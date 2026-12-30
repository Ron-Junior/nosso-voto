<?php

namespace App\Livewire\Vendor\Modals;

use App\Exceptions\PaymentGatewayException;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Models\VendorSubscription;
use App\Services\VendorSubscriptionService;
use App\Support\CpfCnpjValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class VendorVerificationCheckoutModal extends Component
{
    public string $payerName = '';

    public string $payerEmail = '';

    public string $payerDocument = '';

    public string $mode = 'subscribe';

    #[Locked]
    public ?int $activeSubscriptionId = null;

    public string $failureMessage = '';

    public function mount(string $mode = 'subscribe'): void
    {
        $user = $this->authorizeVendorAccess();
        $this->mode = $mode === 'replace_card' ? 'replace_card' : 'subscribe';

        $profile = $this->vendorProfile;
        $this->payerName = trim((string) ($profile?->business_name ?: $user->name));
        $this->payerEmail = trim((string) ($user->email ?? ''));
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        return $this->authorizeVendorAccess()
            ->vendorProfile()
            ->with(['activeFeeExemptions', 'activeSubscription'])
            ->first();
    }

    #[Computed]
    public function verifiedPortfolioExemption(): ?VendorFeeExemption
    {
        return $this->vendorProfile?->activeFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO);
    }

    #[Computed]
    public function currentLiveSubscription(): ?VendorSubscription
    {
        return $this->vendorProfile?->activeSubscription;
    }

    #[Computed]
    public function pendingSubscription(): ?VendorSubscription
    {
        $profile = $this->vendorProfile;

        if ($profile === null || $this->activeSubscriptionId === null) {
            return null;
        }

        return $profile->subscriptions()->find($this->activeSubscriptionId);
    }

    #[Computed]
    public function monthlyPrice(): float
    {
        if ($this->isCardReplacement() && $this->currentLiveSubscription !== null) {
            return round((float) $this->currentLiveSubscription->amount, 2);
        }

        return app(VendorSubscriptionService::class)->monthlyPrice();
    }

    #[Computed]
    public function vendorBillingDriver(): string
    {
        return app(VendorSubscriptionService::class)->billingDriver();
    }

    #[Computed]
    public function isSimulatedGateway(): bool
    {
        return $this->vendorBillingDriver === VendorSubscription::PROVIDER_SIMULATED;
    }

    #[Computed]
    public function isCardReplacement(): bool
    {
        return $this->mode === 'replace_card';
    }

    #[Computed]
    public function nextBillingDatePreview(): ?string
    {
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return null;
        }

        if ($this->isCardReplacement() && $this->currentLiveSubscription?->current_period_ends_at !== null) {
            return $this->currentLiveSubscription->current_period_ends_at->format('d/m/Y');
        }

        if (
            $profile->has_paid_portfolio
            && $profile->portfolio_expires_at !== null
            && $profile->portfolio_expires_at->isFuture()
        ) {
            return $profile->portfolio_expires_at->format('d/m/Y');
        }

        return null;
    }

    public function startCheckout(VendorSubscriptionService $subscriptionService): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile === null) {
            $this->addError('subscription', 'Configure seu perfil profissional antes de assinar o Perfil Verificado.');

            return;
        }

        $this->failureMessage = '';

        $validated = $this->validate([
            'payerName' => ['required', 'string', 'max:120'],
            'payerEmail' => ['required', 'email', 'max:255'],
            'payerDocument' => [
                'required',
                'string',
                function (string $attribute, mixed $value, callable $fail): void {
                    if (! CpfCnpjValidator::isValid((string) $value)) {
                        $fail('Informe um CPF ou CNPJ válido.');
                    }
                },
            ],
        ], [
            'payerName.required' => 'Informe o nome completo ou razão social.',
            'payerEmail.required' => 'Informe seu e-mail.',
            'payerEmail.email' => 'Informe um e-mail válido.',
            'payerDocument.required' => 'Informe o CPF ou CNPJ do responsável pela assinatura.',
        ]);

        $payerData = [
            'name' => trim($validated['payerName']),
            'email' => trim($validated['payerEmail']),
            'document' => $validated['payerDocument'],
        ];

        try {
            $result = $this->isCardReplacement()
                ? $subscriptionService->startCardReplacementCheckout($profile, $user, $payerData)
                : $subscriptionService->startSubscriptionCheckout($profile, $user, $payerData);
        } catch (InvalidArgumentException $exception) {
            $this->addError('subscription', $exception->getMessage());

            return;
        } catch (PaymentGatewayException $exception) {
            Log::warning('Vendor subscription checkout failed', [
                'vendor_profile_id' => $profile->id,
                'mode' => $this->mode,
                'error' => $exception->getMessage(),
            ]);

            $this->addError('subscription', 'Não foi possível abrir a página segura de pagamento agora. Tente novamente em instantes.');

            return;
        }

        $checkoutUrl = $result['checkout_url'] ?? null;
        $subscription = $result['subscription'] ?? null;

        if ($checkoutUrl === null) {
            unset($this->vendorProfile);
            $this->dispatch('vendor-verification-updated');
            $this->dispatch('toast', message: 'Assinatura confirmada por 30 dias! Conecte seu Instagram para exibir o selo Verificado na Vitrine.');
            $this->dispatch('close-modal');

            return;
        }

        if ($this->isSimulatedGateway && $subscription !== null) {
            $this->activeSubscriptionId = $subscription->id;
            unset($this->pendingSubscription);

            return;
        }

        $this->redirect($checkoutUrl, navigate: false);
    }

    public function simulateApprovedSubscription(VendorSubscriptionService $subscriptionService): void
    {
        $this->authorizeVendorAccess();
        abort_unless($this->isSimulatedGateway, 403);

        $subscription = $this->pendingSubscription;
        abort_if($subscription === null, 404);

        $subscriptionService->simulateApproval($subscription);
        unset($this->vendorProfile, $this->pendingSubscription, $this->currentLiveSubscription);

        $freshProfile = $this->vendorProfile;
        $message = $this->isCardReplacement()
            ? 'Cartão atualizado com sucesso! A próxima cobrança seguirá no novo cartão.'
            : ($freshProfile !== null && $freshProfile->hasVerifiedInstagram()
                ? 'Assinatura confirmada! Seu selo Verificado e portfólio estão ativos na Vitrine.'
                : 'Assinatura mensal confirmada! Conecte sua conta oficial do Instagram para ativar o selo Verificado.');

        $this->dispatch('vendor-verification-updated');
        $this->dispatch('toast', message: $message);
        $this->dispatch('close-modal');
    }

    public function simulateFailedCard(VendorSubscriptionService $subscriptionService): void
    {
        $this->authorizeVendorAccess();
        abort_unless($this->isSimulatedGateway, 403);

        $subscription = $this->pendingSubscription;
        abort_if($subscription === null, 404);

        if ($this->isCardReplacement()) {
            $subscription->forceFill(['status' => VendorSubscription::STATUS_EXPIRED])->save();
            $this->activeSubscriptionId = null;
            $this->failureMessage = 'O novo cartão não foi autorizado. Seu cartão anterior continua ativo normalmente.';
            unset($this->pendingSubscription);

            return;
        }

        $subscriptionService->simulatePaymentFailure($subscription);
        unset($this->vendorProfile, $this->pendingSubscription, $this->currentLiveSubscription);

        $this->failureMessage = 'Não foi possível aprovar o cartão agora. Você tem 5 dias para regularizar o pagamento na aba Verificado & Portfólio.';
        $this->dispatch('vendor-verification-updated');
    }

    public function render(): View
    {
        return view('livewire.vendor.modals.vendor-verification-checkout-modal', [
            'vendorProfile' => $this->vendorProfile,
            'verifiedPortfolioExemption' => $this->verifiedPortfolioExemption,
            'currentLiveSubscription' => $this->currentLiveSubscription,
            'pendingSubscription' => $this->pendingSubscription,
            'monthlyPrice' => $this->monthlyPrice,
            'isSimulatedGateway' => $this->isSimulatedGateway,
            'isCardReplacement' => $this->isCardReplacement,
            'nextBillingDatePreview' => $this->nextBillingDatePreview,
        ]);
    }

    private function authorizeVendorAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && $user->isVendor(), 403);

        return $user;
    }
}
