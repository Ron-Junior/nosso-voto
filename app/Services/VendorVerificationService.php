<?php

namespace App\Services;

use App\Exceptions\PaymentGatewayException;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Models\VendorVerificationOrder;
use App\Services\Payments\Data\PaymentResult;
use App\Services\Payments\MercadoPagoPaymentGateway;
use App\Services\Payments\SimulatedPaymentGateway;
use App\Services\Payments\VendorBillingGatewayInterface;
use App\Support\CpfValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class VendorVerificationService
{
    public const FORBIDDEN_CARD_KEYS = [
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

    public function monthlyPrice(): float
    {
        return round(max(0.0, (float) PlatformSetting::current()->portfolio_monthly_price), 2);
    }

    public function billingDriver(): string
    {
        $configured = strtolower(trim((string) config('services.payments.vendor_billing_driver', 'simulated')));

        return $configured === VendorVerificationOrder::PROVIDER_MERCADOPAGO
            ? VendorVerificationOrder::PROVIDER_MERCADOPAGO
            : VendorVerificationOrder::PROVIDER_SIMULATED;
    }

    public function isSimulated(): bool
    {
        return $this->billingDriver() === VendorVerificationOrder::PROVIDER_SIMULATED;
    }

    public function resolveGateway(): VendorBillingGatewayInterface
    {
        return $this->billingDriver() === VendorVerificationOrder::PROVIDER_MERCADOPAGO
            ? app(MercadoPagoPaymentGateway::class)
            : app(SimulatedPaymentGateway::class);
    }

    /**
     * @param  array<string, mixed>  $payerData
     */
    public function createPixOrder(VendorProfile $profile, User $user, array $payerData = []): VendorVerificationOrder
    {
        if ($profile->hasFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)) {
            throw new InvalidArgumentException('Este perfil possui isenção ativa do Perfil Verificado concedida pelo administrador e não precisa realizar pagamento.');
        }

        $amount = $this->monthlyPrice();
        $payerEmail = $this->resolvePayerEmail($payerData['payer_email'] ?? $user->email);

        if ($amount <= 0.0) {
            return $this->createAndConfirmFreeOrder(
                $profile,
                $user,
                VendorVerificationOrder::METHOD_PIX,
                $payerEmail,
            );
        }

        $gateway = $this->resolveGateway();

        $order = VendorVerificationOrder::query()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $user->id,
            'plan_days' => VendorVerificationOrder::DEFAULT_PLAN_DAYS,
            'amount' => $amount,
            'payment_method' => VendorVerificationOrder::METHOD_PIX,
            'status' => VendorVerificationOrder::STATUS_PENDING,
            'gateway_provider' => $gateway->provider(),
            'payer_email' => $payerEmail,
            'pix_expires_at' => now()->addMinutes(30),
        ]);

        try {
            $result = $gateway->createVendorVerificationPixPayment($order, [
                'payer_email' => $payerEmail,
                'payer_cpf' => $payerData['payer_cpf'] ?? null,
            ]);
        } catch (PaymentGatewayException|InvalidArgumentException $exception) {
            $order->forceFill([
                'status' => VendorVerificationOrder::STATUS_FAILED,
                'gateway_status' => 'error',
                'gateway_status_detail' => Str::limit($exception->getMessage(), 120, ''),
            ])->save();

            throw $exception;
        }

        return $this->applyPaymentResult($order, $result);
    }

    /**
     * @param  array<string, mixed>  $cardPayload
     */
    public function createCardOrder(VendorProfile $profile, User $user, array $cardPayload): VendorVerificationOrder
    {
        if ($profile->hasFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)) {
            throw new InvalidArgumentException('Este perfil possui isenção ativa do Perfil Verificado concedida pelo administrador e não precisa realizar pagamento.');
        }

        $this->assertPciSafePayload($cardPayload);

        $cardToken = trim((string) ($cardPayload['card_token'] ?? ''));

        if ($cardToken === '' || preg_match('/^\d{13,19}$/', $cardToken) === 1) {
            throw new InvalidArgumentException('Token de cartão inválido. Utilize a tokenização segura do navegador.');
        }

        $cpfDigits = CpfValidator::digits((string) ($cardPayload['payer_cpf'] ?? ''));

        if (! CpfValidator::isValid($cpfDigits)) {
            throw new InvalidArgumentException('Informe um CPF válido do titular ou pagador.');
        }

        $payerEmail = trim((string) ($cardPayload['payer_email'] ?? $user->email ?? ''));

        if ($payerEmail === '' || filter_var($payerEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Informe um e-mail válido para o pagamento no cartão.');
        }

        $amount = $this->monthlyPrice();

        if ($amount <= 0.0) {
            return $this->createAndConfirmFreeOrder(
                $profile,
                $user,
                VendorVerificationOrder::METHOD_CREDIT_CARD,
                $payerEmail,
            );
        }

        $brand = filled($cardPayload['card_brand'] ?? null)
            ? Str::substr(strtolower(trim((string) $cardPayload['card_brand'])), 0, 40)
            : (filled($cardPayload['payment_method_id'] ?? null)
                ? Str::substr(strtolower(trim((string) $cardPayload['payment_method_id'])), 0, 40)
                : null);

        $lastFourRaw = preg_replace('/\D/', '', (string) ($cardPayload['card_last_four'] ?? '')) ?? '';
        $lastFour = strlen($lastFourRaw) === 4 ? $lastFourRaw : null;

        $gateway = $this->resolveGateway();

        $order = VendorVerificationOrder::query()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $user->id,
            'plan_days' => VendorVerificationOrder::DEFAULT_PLAN_DAYS,
            'amount' => $amount,
            'payment_method' => VendorVerificationOrder::METHOD_CREDIT_CARD,
            'status' => VendorVerificationOrder::STATUS_PENDING,
            'gateway_provider' => $gateway->provider(),
            'card_brand' => $brand,
            'card_last_four' => $lastFour,
            'payer_email' => $payerEmail,
        ]);

        try {
            $result = $gateway->createVendorVerificationCardPayment($order, [
                'card_token' => $cardToken,
                'installments' => 1,
                'payment_method_id' => $cardPayload['payment_method_id'] ?? null,
                'issuer_id' => $cardPayload['issuer_id'] ?? null,
                'card_brand' => $brand,
                'card_last_four' => $lastFour,
                'payer_email' => $payerEmail,
                'payer_cpf' => $cpfDigits,
                'simulated_scenario' => $gateway->driver() === VendorVerificationOrder::PROVIDER_SIMULATED
                    ? ($cardPayload['simulated_scenario'] ?? 'approved')
                    : null,
            ]);
        } catch (PaymentGatewayException|InvalidArgumentException $exception) {
            $order->forceFill([
                'status' => VendorVerificationOrder::STATUS_FAILED,
                'gateway_status' => 'error',
                'gateway_status_detail' => Str::limit($exception->getMessage(), 120, ''),
            ])->save();

            throw $exception;
        }

        return $this->applyPaymentResult($order, $result);
    }

    public function refreshOrderStatus(VendorVerificationOrder $order): VendorVerificationOrder
    {
        $freshOrder = $order->fresh();

        if ($freshOrder === null || $freshOrder->isPaid() || blank($freshOrder->gateway_transaction_id)) {
            return $freshOrder ?? $order;
        }

        $gateway = $this->resolveGatewayForOrder($freshOrder);
        $result = $gateway->fetchPaymentStatus((string) $freshOrder->gateway_transaction_id);

        return $this->applyPaymentResult($freshOrder, $result);
    }

    public function applyPaymentResult(VendorVerificationOrder $order, PaymentResult $result): VendorVerificationOrder
    {
        $updates = [
            'gateway_provider' => filled($result->provider) ? $result->provider : $order->gateway_provider,
            'gateway_transaction_id' => filled($result->transactionId) ? $result->transactionId : $order->gateway_transaction_id,
            'gateway_status' => Str::limit(strtolower($result->status), 60, ''),
            'gateway_status_detail' => $result->statusDetail !== null
                ? Str::limit($result->statusDetail, 120, '')
                : $order->gateway_status_detail,
        ];

        if (filled($result->cardBrand)) {
            $updates['card_brand'] = Str::limit((string) $result->cardBrand, 40, '');
        }

        if (filled($result->cardLastFour)) {
            $updates['card_last_four'] = Str::limit((string) $result->cardLastFour, 4, '');
        }

        if (filled($result->pixQrCode)) {
            $updates['pix_qr_code'] = $result->pixQrCode;
        }

        if (filled($result->pixQrCodeBase64)) {
            $updates['pix_qr_code_base64'] = $result->pixQrCodeBase64;
        }

        $order->forceFill($updates)->save();

        if ($result->isApproved()) {
            return $this->confirmOrder($order);
        }

        if ($result->isRejected() && ! $order->isPaid()) {
            $order->forceFill([
                'status' => VendorVerificationOrder::STATUS_FAILED,
            ])->save();
        }

        return $order->fresh();
    }

    public function markOrderFailed(
        VendorVerificationOrder $order,
        ?string $gatewayStatus = 'rejected',
        ?string $gatewayStatusDetail = null,
    ): VendorVerificationOrder {
        return DB::transaction(function () use ($order, $gatewayStatus, $gatewayStatusDetail): VendorVerificationOrder {
            $lockedOrder = VendorVerificationOrder::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->isPaid()) {
                return $lockedOrder;
            }

            $lockedOrder->forceFill([
                'status' => VendorVerificationOrder::STATUS_FAILED,
                'gateway_status' => filled($gatewayStatus) ? Str::limit($gatewayStatus, 60, '') : $lockedOrder->gateway_status,
                'gateway_status_detail' => filled($gatewayStatusDetail)
                    ? Str::limit($gatewayStatusDetail, 120, '')
                    : $lockedOrder->gateway_status_detail,
            ])->save();

            return $lockedOrder->fresh();
        });
    }

    public function confirmOrder(VendorVerificationOrder $order): VendorVerificationOrder
    {
        return DB::transaction(function () use ($order): VendorVerificationOrder {
            $lockedOrder = VendorVerificationOrder::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->isPaid()) {
                return $lockedOrder;
            }

            $lockedProfile = VendorProfile::query()
                ->whereKey($lockedOrder->vendor_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now();
            $hasActivePaidCycle = $lockedProfile->has_paid_portfolio
                && $lockedProfile->portfolio_expires_at !== null
                && $lockedProfile->portfolio_expires_at->greaterThan($now);
            $periodStartsAt = $hasActivePaidCycle
                ? $lockedProfile->portfolio_expires_at->copy()
                : $now->copy();
            $planDays = max(1, (int) ($lockedOrder->plan_days ?: VendorVerificationOrder::DEFAULT_PLAN_DAYS));
            $periodEndsAt = $periodStartsAt->copy()->addDays($planDays);

            $lockedOrder->forceFill([
                'status' => VendorVerificationOrder::STATUS_PAID,
                'gateway_status' => filled($lockedOrder->gateway_status) ? $lockedOrder->gateway_status : 'approved',
                'period_starts_at' => $periodStartsAt,
                'period_ends_at' => $periodEndsAt,
                'paid_at' => $lockedOrder->paid_at ?? $now,
            ])->save();

            $lockedProfile->forceFill([
                'has_paid_portfolio' => true,
                'portfolio_expires_at' => $periodEndsAt,
            ])->save();

            return $lockedOrder->fresh();
        });
    }

    public static function parseExternalReference(?string $reference): ?int
    {
        if (! is_string($reference) || ! str_starts_with($reference, VendorVerificationOrder::EXTERNAL_REFERENCE_PREFIX)) {
            return null;
        }

        $rawId = substr($reference, strlen(VendorVerificationOrder::EXTERNAL_REFERENCE_PREFIX));

        return ctype_digit($rawId) && (int) $rawId > 0 ? (int) $rawId : null;
    }

    private function createAndConfirmFreeOrder(
        VendorProfile $profile,
        User $user,
        string $paymentMethod,
        ?string $payerEmail,
    ): VendorVerificationOrder {
        $order = VendorVerificationOrder::query()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $user->id,
            'plan_days' => VendorVerificationOrder::DEFAULT_PLAN_DAYS,
            'amount' => 0.00,
            'payment_method' => $paymentMethod,
            'status' => VendorVerificationOrder::STATUS_PENDING,
            'gateway_provider' => VendorVerificationOrder::PROVIDER_SIMULATED,
            'gateway_transaction_id' => 'free_verif_'.Str::lower(Str::random(20)),
            'gateway_status' => 'approved',
            'gateway_status_detail' => 'free_plan',
            'payer_email' => $payerEmail,
        ]);

        return $this->confirmOrder($order);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertPciSafePayload(array $payload): void
    {
        foreach (self::FORBIDDEN_CARD_KEYS as $forbiddenKey) {
            if (array_key_exists($forbiddenKey, $payload)) {
                throw new InvalidArgumentException('Por segurança, os dados do cartão devem ser tokenizados no navegador antes do envio.');
            }
        }
    }

    private function resolveGatewayForOrder(VendorVerificationOrder $order): VendorBillingGatewayInterface
    {
        if (
            $order->gateway_provider === VendorVerificationOrder::PROVIDER_MERCADOPAGO
            && filled(config('services.payments.mercadopago.access_token'))
        ) {
            return app(MercadoPagoPaymentGateway::class);
        }

        return app(SimulatedPaymentGateway::class);
    }

    private function resolvePayerEmail(mixed $email): ?string
    {
        $trimmed = trim((string) ($email ?? ''));

        return $trimmed !== '' && filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false
            ? $trimmed
            : null;
    }
}
