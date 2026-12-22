<?php

namespace App\Livewire\Vendor\Modals;

use App\Exceptions\PaymentGatewayException;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Models\VendorVerificationOrder;
use App\Services\Payments\PaymentStatusMessageTranslator;
use App\Services\VendorVerificationService;
use App\Support\CpfValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Component;

class VendorVerificationCheckoutModal extends Component
{
    public ?int $activeOrderId = null;

    public string $paymentMethod = VendorVerificationOrder::METHOD_PIX;

    public string $payerEmail = '';

    public string $payerCpf = '';

    public string $cardToken = '';

    public ?string $paymentMethodId = null;

    public ?string $issuerId = null;

    public ?string $cardBrand = null;

    public ?string $cardLastFour = null;

    public string $simulatedScenario = 'approved';

    public string $failureMessage = '';

    public function mount(): void
    {
        $user = $this->authorizeVendorAccess();
        $this->payerEmail = (string) ($user->email ?? '');
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        return $this->authorizeVendorAccess()
            ->vendorProfile()
            ->with('activeFeeExemptions')
            ->first();
    }

    #[Computed]
    public function verifiedPortfolioExemption(): ?VendorFeeExemption
    {
        return $this->vendorProfile?->activeFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO);
    }

    #[Computed]
    public function activeOrder(): ?VendorVerificationOrder
    {
        $profile = $this->vendorProfile;

        if ($profile === null || $this->activeOrderId === null) {
            return null;
        }

        return $profile->verificationOrders()->find($this->activeOrderId);
    }

    #[Computed]
    public function monthlyPrice(): float
    {
        return app(VendorVerificationService::class)->monthlyPrice();
    }

    #[Computed]
    public function vendorBillingDriver(): string
    {
        return app(VendorVerificationService::class)->billingDriver();
    }

    #[Computed]
    public function isSimulatedGateway(): bool
    {
        return $this->vendorBillingDriver === VendorVerificationOrder::PROVIDER_SIMULATED;
    }

    #[Computed]
    public function isMercadoPagoGateway(): bool
    {
        return $this->vendorBillingDriver === VendorVerificationOrder::PROVIDER_MERCADOPAGO;
    }

    #[Computed]
    public function mercadoPagoPublicKey(): string
    {
        return (string) config('services.payments.mercadopago.public_key', '');
    }

    public function generatePix(VendorVerificationService $verificationService): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile === null) {
            $this->addError('checkout', 'Configure seu perfil profissional antes de assinar o Perfil Verificado.');

            return;
        }

        $validated = $this->validate([
            'payerEmail' => ['nullable', 'email', 'max:255'],
            'payerCpf' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, callable $fail): void {
                    $digits = CpfValidator::digits((string) $value);

                    if ($digits !== '' && ! CpfValidator::isValid($digits)) {
                        $fail('Informe um CPF válido.');
                    }
                },
            ],
        ], [
            'payerEmail.email' => 'Informe um e-mail válido.',
        ]);

        $this->paymentMethod = VendorVerificationOrder::METHOD_PIX;
        $this->failureMessage = '';

        try {
            $order = $verificationService->createPixOrder($profile, $user, [
                'payer_email' => $validated['payerEmail'] ?? $user->email,
                'payer_cpf' => $validated['payerCpf'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            $this->addError('checkout', $exception->getMessage() ?: 'Não foi possível gerar o Pix agora. Tente novamente.');

            return;
        } catch (PaymentGatewayException $exception) {
            Log::warning('Vendor verification Pix creation failed', [
                'vendor_profile_id' => $profile->id,
                'error' => $exception->getMessage(),
            ]);
            $this->addError('checkout', 'Não foi possível gerar o Pix agora. Tente novamente.');

            return;
        }

        $this->activeOrderId = $order->id;
        unset($this->activeOrder, $this->vendorProfile);

        if ($order->isPaid()) {
            $this->handlePaidOrder($profile);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function submitCardPayment(array $payload = [], ?VendorVerificationService $verificationService = null): void
    {
        $service = $verificationService ?? app(VendorVerificationService::class);
        $user = $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile === null) {
            $this->addError('checkout', 'Configure seu perfil profissional antes de assinar o Perfil Verificado.');

            return;
        }

        foreach (VendorVerificationService::FORBIDDEN_CARD_KEYS as $forbiddenKey) {
            if (array_key_exists($forbiddenKey, $payload)) {
                $this->addError('cardToken', 'Por segurança, os dados do cartão são protegidos automaticamente antes do envio.');

                return;
            }
        }

        $this->paymentMethod = VendorVerificationOrder::METHOD_CREDIT_CARD;
        $this->failureMessage = '';

        $rawToken = trim((string) ($payload['card_token'] ?? $this->cardToken));

        if ($rawToken !== '' && preg_match('/^\d{13,19}$/', $rawToken) === 1) {
            $this->addError('cardToken', 'Não foi possível validar os dados do cartão. Tente novamente.');

            return;
        }

        $dataToValidate = [
            'payerEmail' => $payload['payer_email'] ?? $this->payerEmail,
            'payerCpf' => $payload['payer_cpf'] ?? $this->payerCpf,
            'cardToken' => $rawToken,
            'paymentMethodId' => $payload['payment_method_id'] ?? $this->paymentMethodId,
            'issuerId' => isset($payload['issuer_id']) ? (string) $payload['issuer_id'] : $this->issuerId,
            'cardBrand' => $payload['card_brand'] ?? $this->cardBrand,
            'cardLastFour' => $payload['card_last_four'] ?? $this->cardLastFour,
            'simulatedScenario' => $payload['simulated_scenario'] ?? $this->simulatedScenario,
        ];

        $validator = Validator::make($dataToValidate, [
            'payerEmail' => ['required', 'email', 'max:255'],
            'payerCpf' => [
                'required',
                'string',
                function (string $attribute, mixed $value, callable $fail): void {
                    if (! CpfValidator::isValid((string) $value)) {
                        $fail('Informe um CPF válido para validação antifraude.');
                    }
                },
            ],
            'cardToken' => ['required', 'string', 'min:6', 'max:255'],
            'paymentMethodId' => ['nullable', 'string', 'max:64'],
            'issuerId' => ['nullable', 'string', 'max:64'],
            'cardBrand' => ['nullable', 'string', 'max:40'],
            'cardLastFour' => ['nullable', 'regex:/^\d{4}$/'],
            'simulatedScenario' => ['nullable', Rule::in(['approved', 'in_process', 'rejected'])],
        ], [
            'payerEmail.required' => 'Informe um e-mail válido para o pagamento no cartão.',
            'payerEmail.email' => 'Informe um e-mail válido.',
            'payerCpf.required' => 'Informe o CPF do titular ou pagador.',
            'cardToken.required' => 'Não foi possível validar os dados do cartão. Tente novamente.',
            'cardLastFour.regex' => 'Os últimos dígitos do cartão são inválidos.',
        ]);

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());

            return;
        }

        $validated = $validator->validated();
        $this->payerEmail = trim((string) $validated['payerEmail']);
        $this->payerCpf = (string) $validated['payerCpf'];
        $this->cardToken = (string) $validated['cardToken'];
        $this->paymentMethodId = $validated['paymentMethodId'] ?? null;
        $this->issuerId = $validated['issuerId'] ?? null;
        $this->cardBrand = $validated['cardBrand'] ?? $validated['paymentMethodId'] ?? null;
        $this->cardLastFour = $validated['cardLastFour'] ?? null;

        try {
            $order = $service->createCardOrder($profile, $user, [
                'card_token' => $this->cardToken,
                'payment_method_id' => $this->paymentMethodId,
                'issuer_id' => $this->issuerId,
                'card_brand' => $this->cardBrand,
                'card_last_four' => $this->cardLastFour,
                'payer_email' => $this->payerEmail,
                'payer_cpf' => $this->payerCpf,
                'simulated_scenario' => $this->isSimulatedGateway
                    ? ($validated['simulatedScenario'] ?? 'approved')
                    : null,
            ]);
        } catch (InvalidArgumentException $exception) {
            $this->failureMessage = $exception->getMessage();

            return;
        } catch (PaymentGatewayException $exception) {
            Log::warning('Vendor verification card payment failed', [
                'vendor_profile_id' => $profile->id,
                'error' => $exception->getMessage(),
            ]);
            $this->failureMessage = 'Não foi possível processar seu cartão no momento. Tente novamente ou pague via Pix.';

            return;
        }

        $this->cardToken = '';
        $this->activeOrderId = $order->id;
        unset($this->activeOrder, $this->vendorProfile);

        if ($order->isPaid()) {
            $this->handlePaidOrder($profile);

            return;
        }

        if ($order->isPending()) {
            $this->dispatch('vendor-verification-updated');
            $this->dispatch('toast', message: 'Pagamento em análise pela operadora. Sua assinatura será ativada assim que aprovado.');

            return;
        }

        $this->failureMessage = PaymentStatusMessageTranslator::translateForVendorVerification(
            $order->gateway_status_detail,
            $order->gateway_status,
        );
    }

    public function refreshOrderStatus(VendorVerificationService $verificationService): void
    {
        $this->authorizeVendorAccess();
        $order = $this->activeOrder;

        if ($order === null) {
            return;
        }

        try {
            $updated = $verificationService->refreshOrderStatus($order);
        } catch (PaymentGatewayException $exception) {
            Log::warning('Vendor verification status refresh failed', [
                'vendor_verification_order_id' => $order->id,
                'error' => $exception->getMessage(),
            ]);
            $this->addError('checkout', 'Não foi possível consultar o status agora. Tente novamente em instantes.');

            return;
        }

        unset($this->activeOrder, $this->vendorProfile);

        if ($updated->isPaid()) {
            $profile = $this->vendorProfile;
            if ($profile !== null) {
                $this->handlePaidOrder($profile);
            }

            return;
        }

        if ($updated->isFailed()) {
            $this->failureMessage = PaymentStatusMessageTranslator::translateForVendorVerification(
                $updated->gateway_status_detail,
                $updated->gateway_status,
            );
            $this->dispatch('toast', message: 'Pagamento recusado pela operadora.');

            return;
        }

        $this->dispatch('toast', message: 'Pagamento ainda aguardando confirmação. Tente novamente em instantes.');
    }

    public function confirmSimulatedPayment(VendorVerificationService $verificationService): void
    {
        $this->authorizeVendorAccess();
        abort_unless($this->isSimulatedGateway, 403);

        $order = $this->activeOrder;
        abort_if($order === null, 404);

        $confirmed = $verificationService->confirmOrder($order);
        unset($this->activeOrder, $this->vendorProfile);

        $profile = $this->vendorProfile;
        if ($profile !== null && $confirmed->isPaid()) {
            $this->handlePaidOrder($profile);
        }
    }

    public function render(): View
    {
        return view('livewire.vendor.modals.vendor-verification-checkout-modal', [
            'vendorProfile' => $this->vendorProfile,
            'verifiedPortfolioExemption' => $this->verifiedPortfolioExemption,
            'activeOrder' => $this->activeOrder,
            'monthlyPrice' => $this->monthlyPrice,
            'isSimulatedGateway' => $this->isSimulatedGateway,
            'isMercadoPagoGateway' => $this->isMercadoPagoGateway,
            'mercadoPagoPublicKey' => $this->mercadoPagoPublicKey,
        ]);
    }

    private function handlePaidOrder(VendorProfile $profile): void
    {
        $freshProfile = $profile->fresh();
        $message = $freshProfile !== null && $freshProfile->hasVerifiedInstagram()
            ? 'Assinatura confirmada! Seu selo Verificado e portfólio estão ativos na Vitrine.'
            : 'Assinatura confirmada por 30 dias! Agora faça a conexão oficial com o Instagram para ativar o selo Verificado.';

        $this->dispatch('vendor-verification-updated');
        $this->dispatch('toast', message: $message);
        $this->dispatch('close-modal');
    }

    private function authorizeVendorAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && $user->isVendor(), 403);

        return $user;
    }
}
