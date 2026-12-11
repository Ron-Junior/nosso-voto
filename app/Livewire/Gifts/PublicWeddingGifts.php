<?php

namespace App\Livewire\Gifts;

use App\Exceptions\GiftQuotaExhaustedException;
use App\Exceptions\PaymentGatewayException;
use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\Wedding;
use App\Services\GiftWalletService;
use App\Services\Payments\InstallmentCalculator;
use App\Services\Payments\PaymentGatewayInterface;
use App\Services\Payments\PaymentStatusMessageTranslator;
use App\Support\CpfValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::public')]
#[Title('Lista de Presentes — Nosso Voto')]
class PublicWeddingGifts extends Component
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

    public string $slug = '';

    public string $categoryFilter = 'all';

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

    public string $pixCopyPaste = '';

    public ?string $pixQrCodeBase64 = null;

    public string $failureMessage = '';

    public string $statusMessage = '';

    private ?Wedding $cachedWedding = null;

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->resolveWedding();
    }

    public function selectCategory(string $category): void
    {
        $this->statusMessage = '';
        $this->categoryFilter = $category === 'all' || in_array($category, GiftItem::CATEGORIES, true)
            ? $category
            : 'all';
    }

    public function openCheckout(int $giftItemId): void
    {
        $wedding = $this->resolveWedding();
        $item = $wedding->giftItems()
            ->active()
            ->findOrFail($giftItemId);

        if ($item->isSoldOut()) {
            $this->notify('Este presente já teve todas as suas cotas escolhidas por outros convidados.');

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
        $this->pixCopyPaste = '';
        $this->pixQrCodeBase64 = null;
        $this->failureMessage = '';
        $this->statusMessage = '';
        $this->resetValidation();
        $this->showCheckoutModal = true;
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
        $this->pixCopyPaste = '';
        $this->pixQrCodeBase64 = null;
        $this->failureMessage = '';
        $this->resetValidation();
    }

    public function startCheckout(
        GiftWalletService $giftWalletService,
        PaymentGatewayInterface $paymentGateway,
    ): void {
        $wedding = $this->resolveWedding();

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
            $this->pixCopyPaste = '';
            $this->pixQrCodeBase64 = null;
            $this->checkoutStep = 'payment';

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
        $wedding = $this->resolveWedding();

        abort_if($this->selectedGiftId === null, 404);

        foreach (self::FORBIDDEN_CARD_KEYS as $forbiddenKey) {
            if (array_key_exists($forbiddenKey, $payload)) {
                $this->addError('card_token', 'Por segurança, os dados do cartão devem ser tokenizados no navegador antes do envio.');

                return;
            }
        }

        $rawToken = trim((string) ($payload['card_token'] ?? ''));

        if ($rawToken !== '' && preg_match('/^\d{13,19}$/', $rawToken) === 1) {
            $this->addError('card_token', 'Token de cartão inválido. Utilize a tokenização segura do navegador.');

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
            'card_token.required' => 'Não foi possível validar o token do cartão. Tente novamente.',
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
            $this->notify('Presente confirmado com sucesso! Os noivos receberam sua mensagem.');

            return;
        }

        if ($updatedPurchase->isPending()) {
            $this->checkoutStep = 'in_process';
            $this->notify('Pagamento em análise pela operadora. Assim que aprovado, o presente será confirmado.');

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
    }

    public function switchToPix(
        GiftWalletService $giftWalletService,
        PaymentGatewayInterface $paymentGateway,
    ): void {
        $wedding = $this->resolveWedding();

        abort_if($this->selectedGiftId === null, 404);

        $item = $wedding->giftItems()
            ->active()
            ->findOrFail($this->selectedGiftId);

        $this->resetValidation();
        $this->payment_method = GiftPurchase::METHOD_PIX;
        $this->activePurchaseId = null;
        $this->failureMessage = '';

        $this->createPixCheckout($wedding, $item, $giftWalletService, $paymentGateway);
    }

    public function confirmSimulatedPayment(GiftWalletService $giftWalletService): void
    {
        abort_unless(config('services.payments.driver') === 'simulated', 403);
        abort_if($this->activePurchaseId === null, 404);

        $wedding = $this->resolveWedding();
        $purchase = $wedding->giftPurchases()->findOrFail($this->activePurchaseId);

        try {
            $giftWalletService->confirmPurchase($purchase);
        } catch (GiftQuotaExhaustedException $exception) {
            $this->addError('checkout', $exception->getMessage());

            return;
        }

        $this->checkoutStep = 'confirmed';
        $this->notify('Presente confirmado com sucesso! Os noivos receberam sua mensagem.');
    }

    public function notifyPixCopied(): void
    {
        $this->notify('Código Pix copiado para a área de transferência.');
    }

    public function render(PaymentGatewayInterface $paymentGateway): View
    {
        $wedding = $this->resolveWedding();

        $allActiveItems = $wedding->giftItems()
            ->active()
            ->orderByRaw('CASE WHEN quota_sold >= quota_total THEN 1 ELSE 0 END')
            ->orderBy('base_price')
            ->orderBy('id')
            ->get();

        $availableCategories = $allActiveItems
            ->pluck('category')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $giftItems = $this->categoryFilter === 'all'
            ? $allActiveItems
            : $allActiveItems->where('category', $this->categoryFilter)->values();

        $selectedGift = $this->selectedGiftId !== null
            ? ($allActiveItems->firstWhere('id', $this->selectedGiftId) ?? $wedding->giftItems()->find($this->selectedGiftId))
            : null;

        $activePurchase = $this->activePurchaseId !== null
            ? $wedding->giftPurchases()->find($this->activePurchaseId)
            : null;

        $installmentOptions = $selectedGift !== null
            ? $paymentGateway->calculateInstallments((float) $selectedGift->base_price)
            : [];

        $maxEligibleInstallments = $installmentOptions !== []
            ? end($installmentOptions)->installments
            : 1;

        if ($this->selected_installments > $maxEligibleInstallments || $this->selected_installments < 1) {
            $this->selected_installments = 1;
        }

        $selectedInstallmentOption = collect($installmentOptions)
            ->first(fn ($option): bool => $option->installments === $this->selected_installments)
            ?? ($installmentOptions[0] ?? null);

        $driver = $paymentGateway->driver();

        return view('livewire.gifts.public-wedding-gifts', [
            'wedding' => $wedding,
            'giftItems' => $giftItems,
            'availableCategories' => $availableCategories,
            'categoryLabels' => GiftItem::categoryLabels(),
            'selectedGift' => $selectedGift,
            'activePurchase' => $activePurchase,
            'installmentOptions' => $installmentOptions,
            'selectedInstallmentOption' => $selectedInstallmentOption,
            'maxEligibleInstallments' => $maxEligibleInstallments,
            'daysUntilWedding' => $wedding->daysUntilWedding(),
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
        } catch (PaymentGatewayException) {
            $this->addError('checkout', 'Não foi possível gerar o código Pix agora. Tente novamente em instantes.');

            return;
        }

        $this->activePurchaseId = $purchase->id;
        $this->pixCopyPaste = filled($purchase->pix_qr_code)
            ? (string) $purchase->pix_qr_code
            : $giftWalletService->generatePixPayload($purchase);
        $this->pixQrCodeBase64 = $purchase->pix_qr_code_base64;
        $this->checkoutStep = 'payment';
    }

    private function resolveWedding(): Wedding
    {
        if ($this->cachedWedding !== null) {
            return $this->cachedWedding;
        }

        return $this->cachedWedding = Wedding::query()
            ->where('slug', $this->slug)
            ->firstOrFail();
    }

    private function notify(string $message): void
    {
        $this->statusMessage = $message;
        $this->dispatch('toast', message: $message);
    }
}
