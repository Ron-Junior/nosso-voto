<?php

namespace App\Livewire\Gifts;

use App\Exceptions\GiftQuotaExhaustedException;
use App\Exceptions\PaymentGatewayException;
use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\Wedding;
use App\Services\GiftWalletService;
use App\Services\Payments\Data\InstallmentOption;
use App\Services\Payments\InstallmentCalculator;
use App\Services\Payments\PaymentGatewayInterface;
use App\Services\Payments\PaymentStatusMessageTranslator;
use App\Support\CpfValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class GiftCheckoutModal extends Component
{
    private const FORBIDDEN_CARD_KEYS = [
        'card_number',
        'pan',
        'cvv',
        'card_cvv',
        'security_code',
        'expiration_month',
        'expiration_year',
        'card_expiry',
        'expiry',
    ];

    #[Locked]
    public string $weddingSlug = '';

    public bool $showCheckoutModal = false;

    public string $checkoutStep = 'form';

    public ?int $selectedGiftId = null;

    public ?int $activePurchaseId = null;

    public string $guest_name = '';

    public ?string $guest_email = null;

    public ?string $guest_message = null;

    public string $payment_method = GiftPurchase::METHOD_PIX;

    public string $payer_cpf = '';

    public int $selected_installments = 1;

    public string $simulated_scenario = 'approved';

    public string $failureMessage = '';

    public function mount(string $weddingSlug = ''): void
    {
        $this->weddingSlug = $weddingSlug;
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return Wedding::query()
            ->where('slug', $this->weddingSlug)
            ->firstOrFail();
    }

    #[Computed]
    public function selectedGift(): ?GiftItem
    {
        if (! $this->showCheckoutModal || $this->selectedGiftId === null) {
            return null;
        }

        return $this->wedding->giftItems()->find($this->selectedGiftId);
    }

    #[Computed]
    public function activePurchase(): ?GiftPurchase
    {
        if (! $this->showCheckoutModal || $this->activePurchaseId === null) {
            return null;
        }

        return $this->wedding->giftPurchases()->find($this->activePurchaseId);
    }

    #[Computed]
    public function pixCopyPaste(): string
    {
        $purchase = $this->activePurchase;

        if ($purchase === null) {
            return '';
        }

        return filled($purchase->pix_qr_code)
            ? (string) $purchase->pix_qr_code
            : app(GiftWalletService::class)->generatePixPayload($purchase);
    }

    #[Computed]
    public function pixQrCodeBase64(): ?string
    {
        return $this->activePurchase?->pix_qr_code_base64;
    }

    /**
     * @return array<int, InstallmentOption>
     */
    #[Computed]
    public function installmentOptions(): array
    {
        $selectedGift = $this->selectedGift;

        if ($selectedGift === null) {
            return [];
        }

        return app(PaymentGatewayInterface::class)->calculateInstallments((float) $selectedGift->base_price);
    }

    #[Computed]
    public function maxEligibleInstallments(): int
    {
        $options = $this->installmentOptions;

        if ($options === []) {
            return 1;
        }

        $lastOption = end($options);

        return $lastOption instanceof InstallmentOption ? $lastOption->installments : 1;
    }

    #[Computed]
    public function selectedInstallmentOption(): ?InstallmentOption
    {
        $options = $this->installmentOptions;

        if ($options === []) {
            return null;
        }

        return collect($options)
            ->first(fn (InstallmentOption $option): bool => $option->installments === $this->selected_installments)
            ?? $options[0];
    }

    #[On('open-gift-checkout')]
    public function openCheckout(int $giftItemId): void
    {
        $wedding = $this->wedding;
        $item = $wedding->giftItems()
            ->active()
            ->findOrFail($giftItemId);

        if ($item->isSoldOut()) {
            $this->dispatch('toast', message: 'Este presente já teve todas as suas cotas escolhidas por outros convidados.');

            return;
        }

        $this->selectedGiftId = $item->id;
        $this->activePurchaseId = null;
        $this->checkoutStep = 'form';
        $this->guest_name = '';
        $this->guest_email = null;
        $this->guest_message = null;
        $this->payment_method = GiftPurchase::METHOD_PIX;
        $this->payer_cpf = '';
        $this->selected_installments = 1;
        $this->simulated_scenario = 'approved';
        $this->failureMessage = '';
        $this->resetValidation();
        $this->showCheckoutModal = true;
        $this->invalidateSelectionCache();
    }

    public function closeCheckout(): void
    {
        $this->showCheckoutModal = false;
        $this->checkoutStep = 'form';
        $this->selectedGiftId = null;
        $this->activePurchaseId = null;
        $this->payer_cpf = '';
        $this->selected_installments = 1;
        $this->simulated_scenario = 'approved';
        $this->failureMessage = '';
        $this->resetValidation();
        $this->invalidateSelectionCache();
    }

    public function updatedSelectedInstallments(): void
    {
        $max = $this->maxEligibleInstallments;

        if ($this->selected_installments > $max || $this->selected_installments < 1) {
            $this->selected_installments = 1;
        }

        unset($this->selectedInstallmentOption);
    }

    public function startCheckout(
        GiftWalletService $giftWalletService,
        PaymentGatewayInterface $paymentGateway,
    ): void {
        $wedding = $this->wedding;

        abort_if($this->selectedGiftId === null, 404);

        $item = $wedding->giftItems()
            ->active()
            ->findOrFail($this->selectedGiftId);

        $validated = $this->validate([
            'guest_name' => ['required', 'string', 'max:120'],
            'guest_email' => [
                Rule::requiredIf($this->payment_method === GiftPurchase::METHOD_CREDIT_CARD),
                'nullable',
                'email',
                'max:255',
            ],
            'guest_message' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['required', Rule::in(GiftPurchase::PAYMENT_METHODS)],
        ], [
            'guest_name.required' => 'Informe seu nome para os noivos saberem quem enviou o presente.',
            'guest_email.required' => 'Informe seu e-mail para o pagamento no cartão de crédito.',
            'guest_email.email' => 'Informe um e-mail válido.',
            'payment_method.in' => 'Escolha uma forma de pagamento válida.',
        ]);

        if ($validated['payment_method'] === GiftPurchase::METHOD_CREDIT_CARD) {
            $this->activePurchaseId = null;
            $this->selected_installments = 1;
            $this->failureMessage = '';
            $this->checkoutStep = 'payment';
            unset($this->activePurchase, $this->pixCopyPaste, $this->pixQrCodeBase64, $this->selectedInstallmentOption);

            return;
        }

        $this->createPixCheckout($wedding, $item, $giftWalletService, $paymentGateway);
    }

    /**
     * Process a client-side tokenized credit card payment without ever accepting raw card data.
     *
     * @param  array<string, mixed>  $payload
     */
    public function submitCardPayment(
        array $payload,
        GiftWalletService $giftWalletService,
        PaymentGatewayInterface $paymentGateway,
    ): void {
        $wedding = $this->wedding;

        abort_if($this->selectedGiftId === null, 404);

        foreach (self::FORBIDDEN_CARD_KEYS as $forbiddenKey) {
            if (array_key_exists($forbiddenKey, $payload)) {
                $this->addError('card_token', 'Por segurança, os dados do cartão são protegidos automaticamente antes do envio.');

                return;
            }
        }

        $rawToken = trim((string) ($payload['card_token'] ?? ''));

        if ($rawToken !== '' && preg_match('/^\d{13,19}$/', $rawToken) === 1) {
            $this->addError('card_token', 'Não foi possível validar os dados do cartão. Tente novamente.');

            return;
        }

        $item = $wedding->giftItems()
            ->active()
            ->findOrFail($this->selectedGiftId);

        if ($item->isSoldOut()) {
            $this->addError('checkout', 'Este presente já teve todas as suas cotas adquiridas.');

            return;
        }

        $maxInstallments = InstallmentCalculator::maxEligibleInstallments((float) $item->base_price);

        $dataToValidate = [
            'guest_name' => $this->guest_name,
            'payer_email' => $payload['payer_email'] ?? $this->guest_email,
            'payer_cpf' => $payload['payer_cpf'] ?? $this->payer_cpf,
            'card_token' => $rawToken,
            'installments' => $payload['installments'] ?? $this->selected_installments,
            'payment_method_id' => $payload['payment_method_id'] ?? null,
            'issuer_id' => isset($payload['issuer_id']) ? (string) $payload['issuer_id'] : null,
            'card_brand' => $payload['card_brand'] ?? null,
            'card_last_four' => $payload['card_last_four'] ?? null,
            'simulated_scenario' => $payload['simulated_scenario'] ?? $this->simulated_scenario,
        ];

        $validator = Validator::make($dataToValidate, [
            'guest_name' => ['required', 'string', 'max:120'],
            'payer_email' => ['required', 'email', 'max:255'],
            'payer_cpf' => [
                'required',
                'string',
                function (string $attribute, mixed $value, callable $fail): void {
                    if (! CpfValidator::isValid((string) $value)) {
                        $fail('Informe um CPF válido para validação antifraude.');
                    }
                },
            ],
            'card_token' => ['required', 'string', 'min:6', 'max:255'],
            'installments' => ['required', 'integer', 'min:1', 'max:'.$maxInstallments],
            'payment_method_id' => ['nullable', 'string', 'max:64'],
            'issuer_id' => ['nullable', 'string', 'max:64'],
            'card_brand' => ['nullable', 'string', 'max:32'],
            'card_last_four' => ['nullable', 'regex:/^\d{4}$/'],
            'simulated_scenario' => ['nullable', Rule::in(['approved', 'in_process', 'rejected'])],
        ], [
            'guest_name.required' => 'Informe seu nome para os noivos saberem quem enviou o presente.',
            'payer_email.required' => 'Informe um e-mail válido para o pagamento no cartão.',
            'payer_email.email' => 'Informe um e-mail válido.',
            'payer_cpf.required' => 'Informe o CPF do titular ou comprador.',
            'card_token.required' => 'Não foi possível validar os dados do cartão. Tente novamente.',
            'installments.max' => "Este presente permite parcelamento em até {$maxInstallments}x.",
            'card_last_four.regex' => 'Os últimos dígitos do cartão são inválidos.',
        ]);

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());

            if ($validator->errors()->has('payer_email')) {
                $this->addError('guest_email', (string) $validator->errors()->first('payer_email'));
            }

            return;
        }

        $validated = $validator->validated();

        $this->guest_email = trim((string) $validated['payer_email']);
        $this->payer_cpf = (string) $validated['payer_cpf'];
        $this->selected_installments = (int) $validated['installments'];

        $option = InstallmentCalculator::forInstallmentCount((float) $item->base_price, $this->selected_installments);

        if ($option === null) {
            $this->addError('selected_installments', 'Quantidade de parcelas indisponível para este valor.');

            return;
        }

        try {
            $purchase = $giftWalletService->createPendingPurchase($wedding, $item, [
                'guest_name' => $this->guest_name,
                'guest_email' => $this->guest_email,
                'guest_message' => $this->guest_message,
                'payment_method' => GiftPurchase::METHOD_CREDIT_CARD,
                'installments' => $option->installments,
                'installment_amount' => $option->installmentAmount,
                'installment_interest_amount' => $option->interestAmount,
                'buyer_total_amount' => $option->totalAmount,
                'card_brand' => $validated['card_brand'] ?? $validated['payment_method_id'] ?? null,
                'card_last_four' => $validated['card_last_four'] ?? null,
                'gateway_provider' => $paymentGateway->provider(),
            ]);
        } catch (GiftQuotaExhaustedException|InvalidArgumentException $exception) {
            $this->addError('checkout', $exception->getMessage());

            return;
        }

        $this->activePurchaseId = $purchase->id;
        unset($this->activePurchase, $this->selectedInstallmentOption);

        try {
            $result = $paymentGateway->createCardPayment($purchase, [
                'card_token' => $validated['card_token'],
                'installments' => $option->installments,
                'payment_method_id' => $validated['payment_method_id'] ?? null,
                'issuer_id' => $validated['issuer_id'] ?? null,
                'payer_email' => $this->guest_email,
                'payer_cpf' => $this->payer_cpf,
                'card_brand' => $validated['card_brand'] ?? null,
                'card_last_four' => $validated['card_last_four'] ?? null,
                'simulated_scenario' => $paymentGateway->driver() === 'simulated'
                    ? ($validated['simulated_scenario'] ?? 'approved')
                    : null,
            ]);

            $updatedPurchase = $giftWalletService->applyPaymentResult($purchase, $result);
        } catch (PaymentGatewayException|InvalidArgumentException $exception) {
            Log::warning('Gift card payment failed', [
                'gift_purchase_id' => $purchase->id,
                'error' => $exception->getMessage(),
            ]);
            $giftWalletService->markPurchaseFailed($purchase, 'error', $exception->getMessage());
            $this->failureMessage = 'Não foi possível processar seu cartão no momento. Você pode tentar novamente ou concluir via Pix.';
            $this->checkoutStep = 'failed';

            return;
        } catch (GiftQuotaExhaustedException $exception) {
            $giftWalletService->markPurchaseFailed($purchase, 'quota_exhausted', $exception->getMessage());
            $this->addError('checkout', $exception->getMessage());

            return;
        }

        if ($updatedPurchase->isPaid()) {
            $this->checkoutStep = 'confirmed';
            $this->dispatch('gift-purchased');
            $this->dispatch('toast', message: 'Presente confirmado com sucesso! Os noivos receberam sua mensagem.');

            return;
        }

        if ($updatedPurchase->isPending()) {
            $this->checkoutStep = 'in_process';
            $this->dispatch('toast', message: 'Pagamento em análise pela operadora. Assim que aprovado, o presente será confirmado.');

            return;
        }

        $this->failureMessage = PaymentStatusMessageTranslator::translate(
            $updatedPurchase->gateway_status_detail,
            $updatedPurchase->gateway_status,
        );
        $this->checkoutStep = 'failed';
    }

    public function retryCardPayment(): void
    {
        $this->resetValidation();
        $this->payment_method = GiftPurchase::METHOD_CREDIT_CARD;
        $this->activePurchaseId = null;
        $this->failureMessage = '';
        $this->checkoutStep = 'payment';
        unset($this->activePurchase);
    }

    public function switchToPix(
        GiftWalletService $giftWalletService,
        PaymentGatewayInterface $paymentGateway,
    ): void {
        $wedding = $this->wedding;

        abort_if($this->selectedGiftId === null, 404);

        $item = $wedding->giftItems()
            ->active()
            ->findOrFail($this->selectedGiftId);

        $this->resetValidation();
        $this->payment_method = GiftPurchase::METHOD_PIX;
        $this->activePurchaseId = null;
        $this->failureMessage = '';
        unset($this->activePurchase);

        $this->createPixCheckout($wedding, $item, $giftWalletService, $paymentGateway);
    }

    public function confirmSimulatedPayment(GiftWalletService $giftWalletService): void
    {
        abort_unless(config('services.payments.driver') === 'simulated', 403);
        abort_if($this->activePurchaseId === null, 404);

        $wedding = $this->wedding;
        $purchase = $wedding->giftPurchases()->findOrFail($this->activePurchaseId);

        try {
            $giftWalletService->confirmPurchase($purchase);
        } catch (GiftQuotaExhaustedException $exception) {
            $this->addError('checkout', $exception->getMessage());

            return;
        }

        $this->checkoutStep = 'confirmed';
        unset($this->activePurchase);
        $this->dispatch('gift-purchased');
        $this->dispatch('toast', message: 'Presente confirmado com sucesso! Os noivos receberam sua mensagem.');
    }

    public function notifyPixCopied(): void
    {
        $this->dispatch('toast', message: 'Código Pix copiado para a área de transferência.');
    }

    public function render(PaymentGatewayInterface $paymentGateway): View
    {
        $driver = $paymentGateway->driver();

        return view('livewire.gifts.gift-checkout-modal', [
            'gatewayDriver' => $driver,
            'isSimulatedGateway' => $driver === 'simulated',
            'isMercadoPagoGateway' => $driver === 'mercadopago',
            'mercadoPagoPublicKey' => (string) config('services.payments.mercadopago.public_key', ''),
        ]);
    }

    private function createPixCheckout(
        Wedding $wedding,
        GiftItem $item,
        GiftWalletService $giftWalletService,
        PaymentGatewayInterface $paymentGateway,
    ): void {
        try {
            $purchase = $giftWalletService->createPendingPurchase($wedding, $item, [
                'guest_name' => $this->guest_name,
                'guest_email' => $this->guest_email,
                'guest_message' => $this->guest_message,
                'payment_method' => GiftPurchase::METHOD_PIX,
                'gateway_provider' => $paymentGateway->provider(),
            ]);

            $result = $paymentGateway->createPixPayment($purchase, [
                'payer_email' => $this->guest_email,
                'payer_cpf' => $this->payer_cpf,
            ]);

            $purchase = $giftWalletService->applyPaymentResult($purchase, $result);
        } catch (GiftQuotaExhaustedException|InvalidArgumentException $exception) {
            $this->addError('checkout', $exception->getMessage());

            return;
        } catch (PaymentGatewayException $exception) {
            Log::warning('Gift Pix creation failed', [
                'wedding_id' => $wedding->id,
                'gift_item_id' => $item->id,
                'error' => $exception->getMessage(),
            ]);
            $this->addError('checkout', 'Não foi possível gerar o código Pix agora. Tente novamente em instantes.');

            return;
        }

        $this->activePurchaseId = $purchase->id;
        $this->checkoutStep = 'payment';
        unset($this->activePurchase, $this->pixCopyPaste, $this->pixQrCodeBase64);
    }

    private function invalidateSelectionCache(): void
    {
        unset(
            $this->selectedGift,
            $this->activePurchase,
            $this->pixCopyPaste,
            $this->pixQrCodeBase64,
            $this->installmentOptions,
            $this->maxEligibleInstallments,
            $this->selectedInstallmentOption,
        );
    }
}
