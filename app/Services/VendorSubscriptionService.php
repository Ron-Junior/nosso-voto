<?php

namespace App\Services;

use App\Exceptions\PaymentGatewayException;
use App\Jobs\CancelVendorSubscriptionAtGatewayJob;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Models\VendorSubscription;
use App\Models\VendorVerificationOrder;
use App\Services\Payments\AsaasSubscriptionGateway;
use App\Services\Payments\SimulatedSubscriptionGateway;
use App\Services\Payments\VendorSubscriptionGatewayInterface;
use App\Support\CpfCnpjValidator;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class VendorSubscriptionService
{
    public function monthlyPrice(): float
    {
        return round(max(0.0, (float) PlatformSetting::current()->portfolio_monthly_price), 2);
    }

    public function billingDriver(): string
    {
        $configured = strtolower(trim((string) config('services.payments.vendor_billing_driver', 'simulated')));

        return $configured === VendorSubscription::PROVIDER_ASAAS
            ? VendorSubscription::PROVIDER_ASAAS
            : VendorSubscription::PROVIDER_SIMULATED;
    }

    public function isSimulated(): bool
    {
        return $this->billingDriver() === VendorSubscription::PROVIDER_SIMULATED;
    }

    public function resolveGateway(?string $provider = null): VendorSubscriptionGatewayInterface
    {
        $target = $provider !== null ? strtolower(trim($provider)) : $this->billingDriver();

        return $target === VendorSubscription::PROVIDER_ASAAS
            ? app(AsaasSubscriptionGateway::class)
            : app(SimulatedSubscriptionGateway::class);
    }

    /**
     * @param  array<string, mixed>  $payerData
     * @return array{subscription: ?VendorSubscription, order?: VendorVerificationOrder, checkout_url: ?string}
     */
    public function startSubscriptionCheckout(VendorProfile $profile, User $user, array $payerData): array
    {
        if ($profile->hasFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)) {
            throw new InvalidArgumentException('Este perfil possui isenção ativa do Perfil Verificado concedida pelo administrador e não precisa realizar assinatura.');
        }

        $liveSubscription = $profile->activeSubscription()->first();

        if ($liveSubscription !== null) {
            if ($liveSubscription->isPastDue()) {
                throw new InvalidArgumentException('Você possui uma mensalidade em atraso. Regularize o pagamento pelo botão de regularização para manter seu selo ativo.');
            }

            throw new InvalidArgumentException('Você já possui uma assinatura mensal ativa. Use a opção "Trocar cartão" se desejar alterar o meio de pagamento.');
        }

        $validatedPayer = $this->validatePayerData($payerData, $profile, $user);
        $amount = $this->monthlyPrice();

        if ($amount <= 0.0) {
            $order = $this->createAndConfirmFreeOrder($profile, $user, $validatedPayer['email']);

            return [
                'subscription' => null,
                'order' => $order,
                'checkout_url' => null,
            ];
        }

        $gateway = $this->resolveGateway();
        $now = now();

        $nextDueDate = (
            $profile->has_paid_portfolio
            && $profile->portfolio_expires_at !== null
            && $profile->portfolio_expires_at->greaterThan($now)
        )
            ? $profile->portfolio_expires_at->copy()->toDateString()
            : $now->toDateString();

        $existingCustomerId = null;

        if ($gateway->provider() === VendorSubscription::PROVIDER_ASAAS) {
            $existingCustomerId = VendorSubscription::query()
                ->where('vendor_profile_id', $profile->id)
                ->where('gateway_provider', VendorSubscription::PROVIDER_ASAAS)
                ->whereNotNull('gateway_customer_id')
                ->where('gateway_customer_id', '<>', '')
                ->latest('id')
                ->value('gateway_customer_id');
        }

        $subscription = VendorSubscription::query()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $user->id,
            'status' => VendorSubscription::STATUS_PENDING,
            'gateway_provider' => $gateway->provider(),
            'gateway_customer_id' => filled($existingCustomerId) ? (string) $existingCustomerId : null,
            'amount' => $amount,
            'billing_cycle' => VendorSubscription::CYCLE_MONTHLY,
            'payer_email' => $validatedPayer['email'],
            'next_billing_date' => $nextDueDate,
        ]);

        try {
            $result = $gateway->createRecurringCardCheckout(
                $subscription,
                [
                    'name' => $validatedPayer['name'],
                    'email' => $validatedPayer['email'],
                    'cpfCnpj' => $validatedPayer['document'],
                ],
                $this->callbackUrls(),
            );
        } catch (PaymentGatewayException|InvalidArgumentException $exception) {
            $subscription->forceFill([
                'status' => VendorSubscription::STATUS_EXPIRED,
            ])->save();

            throw $exception;
        }

        $subscription->forceFill([
            'gateway_provider' => $result->provider,
            'gateway_checkout_id' => $result->checkoutId,
        ])->save();

        return [
            'subscription' => $subscription->fresh(),
            'checkout_url' => $result->checkoutUrl,
        ];
    }

    /**
     * @param  array<string, mixed>  $payerData
     * @return array{subscription: VendorSubscription, checkout_url: string}
     */
    public function startCardReplacementCheckout(VendorProfile $profile, User $user, array $payerData): array
    {
        if ($profile->hasFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)) {
            throw new InvalidArgumentException('Este perfil possui isenção ativa do Perfil Verificado concedida pelo administrador.');
        }

        $current = $profile->activeSubscription()->first();

        if ($current === null || ! $current->isActive()) {
            throw new InvalidArgumentException('Você precisa ter uma assinatura mensal ativa para trocar o cartão.');
        }

        $validatedPayer = $this->validatePayerData($payerData, $profile, $user);
        $gateway = $this->resolveGateway();

        $nextDueDate = (
            $current->current_period_ends_at !== null
            && $current->current_period_ends_at->greaterThan(now())
        )
            ? $current->current_period_ends_at->copy()->toDateString()
            : ($profile->portfolio_expires_at !== null && $profile->portfolio_expires_at->greaterThan(now())
                ? $profile->portfolio_expires_at->copy()->toDateString()
                : now()->addMonthNoOverflow()->toDateString());

        $subscription = VendorSubscription::query()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $user->id,
            'status' => VendorSubscription::STATUS_PENDING,
            'gateway_provider' => $gateway->provider(),
            'gateway_customer_id' => $gateway->provider() === $current->gateway_provider
                ? $current->gateway_customer_id
                : null,
            'amount' => $current->amount,
            'billing_cycle' => VendorSubscription::CYCLE_MONTHLY,
            'payer_email' => $validatedPayer['email'],
            'next_billing_date' => $nextDueDate,
            'replaces_subscription_id' => $current->id,
        ]);

        try {
            $result = $gateway->createRecurringCardCheckout(
                $subscription,
                [
                    'name' => $validatedPayer['name'],
                    'email' => $validatedPayer['email'],
                    'cpfCnpj' => $validatedPayer['document'],
                ],
                $this->callbackUrls(),
            );
        } catch (PaymentGatewayException|InvalidArgumentException $exception) {
            $subscription->forceFill([
                'status' => VendorSubscription::STATUS_EXPIRED,
            ])->save();

            throw $exception;
        }

        $subscription->forceFill([
            'gateway_provider' => $result->provider,
            'gateway_checkout_id' => $result->checkoutId,
        ])->save();

        return [
            'subscription' => $subscription->fresh(),
            'checkout_url' => $result->checkoutUrl,
        ];
    }

    public function cancelSubscription(
        VendorProfile $profile,
        ?string $reason = null,
        bool $dispatchRemoteCancel = false,
    ): ?VendorSubscription {
        $liveSubscription = $profile->activeSubscription()->first();

        if ($liveSubscription === null) {
            return null;
        }

        $remoteId = trim((string) ($liveSubscription->gateway_subscription_id ?? ''));
        $isAsaasRemote = $liveSubscription->gateway_provider === VendorSubscription::PROVIDER_ASAAS && $remoteId !== '';

        if ($isAsaasRemote && ! $dispatchRemoteCancel) {
            $this->resolveGateway(VendorSubscription::PROVIDER_ASAAS)->cancelSubscription($remoteId);
        }

        $cancelled = DB::transaction(function () use ($profile, $liveSubscription, $reason): VendorSubscription {
            $lockedProfile = VendorProfile::query()
                ->whereKey($profile->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedSubscription = VendorSubscription::query()
                ->whereKey($liveSubscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now();

            $lockedSubscription->forceFill([
                'status' => VendorSubscription::STATUS_CANCELLED,
                'cancel_at_period_end' => true,
                'cancelled_at' => $lockedSubscription->cancelled_at ?? $now,
                'grace_period_ends_at' => null,
            ])->save();

            $lockedProfile->forceFill([
                'portfolio_grace_until' => null,
            ])->save();

            if ($reason !== null) {
                Log::info('Assinatura do Perfil Verificado cancelada.', [
                    'vendor_profile_id' => $lockedProfile->id,
                    'vendor_subscription_id' => $lockedSubscription->id,
                    'reason' => $reason,
                ]);
            }

            return $lockedSubscription->fresh();
        });

        if ($isAsaasRemote && $dispatchRemoteCancel) {
            CancelVendorSubscriptionAtGatewayJob::dispatch($remoteId)->afterCommit();
        }

        $profile->unsetRelation('activeSubscription');
        $profile->unsetRelation('latestSubscription');

        return $cancelled;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleAsaasEvent(array $payload): void
    {
        $event = strtoupper(trim((string) ($payload['event'] ?? '')));

        if ($event === '') {
            return;
        }

        $subscription = $this->resolveSubscriptionFromPayload($payload);

        if ($subscription === null) {
            Log::warning('Webhook Asaas recebido sem assinatura correspondente.', [
                'event' => $event,
                'event_id' => $payload['id'] ?? null,
                'checkout_id' => data_get($payload, 'checkout.id'),
                'subscription_id' => data_get($payload, 'subscription.id') ?? data_get($payload, 'payment.subscription'),
                'payment_id' => data_get($payload, 'payment.id'),
            ]);

            return;
        }

        match ($event) {
            'CHECKOUT_PAID' => $this->handleCheckoutPaid($subscription, $payload),
            'CHECKOUT_EXPIRED' => $this->handleCheckoutTerminated($subscription, VendorSubscription::STATUS_EXPIRED),
            'CHECKOUT_CANCELED', 'CHECKOUT_CANCELLED' => $this->handleCheckoutTerminated($subscription, VendorSubscription::STATUS_CANCELLED),
            'SUBSCRIPTION_CREATED' => $this->handleSubscriptionCreated($subscription, $payload),
            'PAYMENT_CREATED' => $this->handlePaymentCreated($subscription, $payload),
            'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED' => $this->handlePaymentConfirmed($subscription, $payload),
            'PAYMENT_OVERDUE', 'PAYMENT_CREDIT_CARD_CAPTURE_REFUSED' => $this->handlePaymentFailed($subscription, $payload, $event),
            'PAYMENT_REFUNDED' => $this->handlePaymentRefundOrChargeback($subscription, $payload, 'refunded'),
            'PAYMENT_CHARGEBACK_REQUESTED' => $this->handlePaymentRefundOrChargeback($subscription, $payload, 'chargeback_requested'),
            'SUBSCRIPTION_DELETED', 'SUBSCRIPTION_INACTIVATED' => $this->handleSubscriptionDeleted($subscription),
            default => null,
        };
    }

    public function reconcileSubscription(VendorSubscription $subscription): VendorSubscription
    {
        $fresh = $subscription->fresh();

        if ($fresh === null) {
            return $subscription;
        }

        $now = now();

        // 1. Checkout pendente antigo
        if ($fresh->isPending()) {
            if ($fresh->gateway_provider === VendorSubscription::PROVIDER_ASAAS && filled($fresh->gateway_checkout_id)) {
                $checkoutData = $this->resolveGateway(VendorSubscription::PROVIDER_ASAAS)
                    ->fetchCheckout((string) $fresh->gateway_checkout_id);

                $remoteStatus = strtoupper(trim((string) ($checkoutData['status'] ?? '')));

                if (in_array($remoteStatus, ['PAID', 'COMPLETED', 'CONFIRMED'], true)) {
                    $this->handleCheckoutPaid($fresh, ['checkout' => $checkoutData]);

                    return $fresh->fresh();
                }

                if (in_array($remoteStatus, ['CANCELED', 'CANCELLED'], true)) {
                    $this->handleCheckoutTerminated($fresh, VendorSubscription::STATUS_CANCELLED);

                    return $fresh->fresh();
                }
            }

            if ($fresh->created_at !== null && $fresh->created_at->lessThanOrEqualTo($now->copy()->subMinutes(65))) {
                $this->handleCheckoutTerminated($fresh, VendorSubscription::STATUS_EXPIRED);
            }

            return $fresh->fresh();
        }

        // 2. Assinatura em carência (past_due) vencida
        if ($fresh->isPastDue() && $fresh->grace_period_ends_at !== null && $fresh->grace_period_ends_at->lessThanOrEqualTo($now)) {
            if ($fresh->gateway_provider === VendorSubscription::PROVIDER_ASAAS && filled($fresh->gateway_subscription_id)) {
                $paymentsResponse = $this->resolveGateway(VendorSubscription::PROVIDER_ASAAS)
                    ->fetchSubscriptionPayments((string) $fresh->gateway_subscription_id);

                $items = $paymentsResponse['data'] ?? [];

                if (is_array($items)) {
                    foreach ($items as $item) {
                        if (! is_array($item)) {
                            continue;
                        }

                        $status = strtoupper(trim((string) ($item['status'] ?? '')));

                        if (in_array($status, ['CONFIRMED', 'RECEIVED'], true)) {
                            $this->handlePaymentConfirmed($fresh, ['payment' => $item]);
                        }
                    }

                    $fresh = $fresh->fresh();

                    if ($fresh !== null && $fresh->isActive()) {
                        return $fresh;
                    }
                }
            }

            return DB::transaction(function () use ($fresh): VendorSubscription {
                $lockedSubscription = VendorSubscription::query()
                    ->whereKey($fresh->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedSubscription->isPastDue()) {
                    return $lockedSubscription;
                }

                $lockedProfile = VendorProfile::query()
                    ->whereKey($lockedSubscription->vendor_profile_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedSubscription->forceFill([
                    'status' => VendorSubscription::STATUS_SUSPENDED,
                    'grace_period_ends_at' => null,
                ])->save();

                $lockedProfile->forceFill([
                    'portfolio_grace_until' => null,
                ])->save();

                return $lockedSubscription->fresh();
            });
        }

        // 3. Assinatura cancelada cujo período já pago encerrou
        if (
            $fresh->isCancelled()
            && $fresh->current_period_ends_at !== null
            && $fresh->current_period_ends_at->lessThanOrEqualTo($now)
        ) {
            return DB::transaction(function () use ($fresh): VendorSubscription {
                $lockedSubscription = VendorSubscription::query()
                    ->whereKey($fresh->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedSubscription->isCancelled()) {
                    return $lockedSubscription;
                }

                $lockedProfile = VendorProfile::query()
                    ->whereKey($lockedSubscription->vendor_profile_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedSubscription->forceFill([
                    'status' => VendorSubscription::STATUS_EXPIRED,
                    'grace_period_ends_at' => null,
                ])->save();

                $lockedProfile->forceFill([
                    'portfolio_grace_until' => null,
                ])->save();

                return $lockedSubscription->fresh();
            });
        }

        return $fresh;
    }

    public function simulateApproval(VendorSubscription $subscription, string $brand = 'visa', string $lastFour = '4242'): VendorSubscription
    {
        $this->assertSimulatedMode();

        $gatewaySubscriptionId = $subscription->gateway_subscription_id ?: 'sub_sim_'.Str::lower(Str::random(14));
        $customerId = $subscription->gateway_customer_id ?: 'cus_sim_'.Str::lower(Str::random(10));

        if ($subscription->replaces_subscription_id !== null) {
            $this->handleAsaasEvent([
                'event' => 'CHECKOUT_PAID',
                'checkout' => [
                    'id' => $subscription->gateway_checkout_id,
                    'externalReference' => $subscription->externalReference(),
                    'subscription' => $gatewaySubscriptionId,
                    'customer' => $customerId,
                ],
                'subscription' => [
                    'id' => $gatewaySubscriptionId,
                    'customer' => $customerId,
                    'nextDueDate' => $subscription->next_billing_date?->toDateString(),
                ],
                'payment' => [
                    'creditCard' => [
                        'creditCardBrand' => $brand,
                        'creditCardNumber' => $lastFour,
                    ],
                ],
            ]);

            return $subscription->fresh();
        }

        $paymentId = 'pay_sim_'.Str::lower(Str::random(14));

        $this->handleAsaasEvent([
            'event' => 'PAYMENT_CONFIRMED',
            'subscription' => [
                'id' => $gatewaySubscriptionId,
                'customer' => $customerId,
            ],
            'payment' => [
                'id' => $paymentId,
                'subscription' => $gatewaySubscriptionId,
                'customer' => $customerId,
                'externalReference' => $subscription->externalReference(),
                'value' => (float) $subscription->amount,
                'status' => 'CONFIRMED',
                'invoiceUrl' => "https://sandbox.asaas.com/i/{$paymentId}",
                'creditCard' => [
                    'creditCardBrand' => $brand,
                    'creditCardNumber' => $lastFour,
                ],
            ],
        ]);

        return $subscription->fresh();
    }

    public function simulateRenewal(VendorSubscription $subscription): VendorSubscription
    {
        $this->assertSimulatedMode();

        $paymentId = 'pay_sim_ren_'.Str::lower(Str::random(12));

        $this->handleAsaasEvent([
            'event' => 'PAYMENT_CONFIRMED',
            'payment' => [
                'id' => $paymentId,
                'subscription' => $subscription->gateway_subscription_id,
                'customer' => $subscription->gateway_customer_id,
                'externalReference' => $subscription->externalReference(),
                'value' => (float) $subscription->amount,
                'status' => 'CONFIRMED',
                'invoiceUrl' => "https://sandbox.asaas.com/i/{$paymentId}",
                'creditCard' => [
                    'creditCardBrand' => $subscription->card_brand ?? 'visa',
                    'creditCardNumber' => $subscription->card_last_four ?? '4242',
                ],
            ],
        ]);

        return $subscription->fresh();
    }

    public function simulatePaymentFailure(VendorSubscription $subscription): VendorSubscription
    {
        $this->assertSimulatedMode();

        $paymentId = 'pay_sim_fail_'.Str::lower(Str::random(12));

        $this->handleAsaasEvent([
            'event' => 'PAYMENT_CREDIT_CARD_CAPTURE_REFUSED',
            'payment' => [
                'id' => $paymentId,
                'subscription' => $subscription->gateway_subscription_id,
                'customer' => $subscription->gateway_customer_id,
                'externalReference' => $subscription->externalReference(),
                'value' => (float) $subscription->amount,
                'status' => 'OVERDUE',
                'invoiceUrl' => "https://sandbox.asaas.com/i/{$paymentId}",
            ],
        ]);

        return $subscription->fresh();
    }

    public function simulateRegularization(VendorSubscription $subscription): VendorSubscription
    {
        $this->assertSimulatedMode();

        return $this->simulateRenewal($subscription);
    }

    public static function parseExternalReference(?string $reference): ?int
    {
        if (! is_string($reference) || ! str_starts_with($reference, VendorSubscription::EXTERNAL_REFERENCE_PREFIX)) {
            return null;
        }

        $rawId = substr($reference, strlen(VendorSubscription::EXTERNAL_REFERENCE_PREFIX));

        return ctype_digit($rawId) && (int) $rawId > 0 ? (int) $rawId : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handleCheckoutPaid(VendorSubscription $subscription, array $payload): void
    {
        $checkoutSubscriptionId = trim((string) (
            data_get($payload, 'checkout.subscription')
            ?? data_get($payload, 'subscription.id')
            ?? data_get($payload, 'payment.subscription')
            ?? ''
        ));
        $customerId = trim((string) (
            data_get($payload, 'checkout.customer')
            ?? data_get($payload, 'subscription.customer')
            ?? data_get($payload, 'payment.customer')
            ?? ''
        ));
        $nextDueDate = $this->parseDate(data_get($payload, 'subscription.nextDueDate'));
        $cardBrand = $this->extractCardBrand($payload);
        $cardLastFour = $this->extractCardLastFour($payload);

        $oldGatewaySubscriptionIdToCancel = null;

        DB::transaction(function () use (
            $subscription,
            $checkoutSubscriptionId,
            $customerId,
            $nextDueDate,
            $cardBrand,
            $cardLastFour,
            &$oldGatewaySubscriptionIdToCancel,
        ): void {
            $lockedSubscription = VendorSubscription::query()
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedProfile = VendorProfile::query()
                ->whereKey($lockedSubscription->vendor_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            $updates = [];

            if ($checkoutSubscriptionId !== '') {
                $updates['gateway_subscription_id'] = $checkoutSubscriptionId;
            }

            if ($customerId !== '') {
                $updates['gateway_customer_id'] = $customerId;
            }

            if ($nextDueDate !== null) {
                $updates['next_billing_date'] = $nextDueDate->toDateString();
            }

            if ($cardBrand !== null) {
                $updates['card_brand'] = $cardBrand;
            }

            if ($cardLastFour !== null) {
                $updates['card_last_four'] = $cardLastFour;
            }

            if ($lockedSubscription->replaces_subscription_id !== null) {
                $oldSubscription = VendorSubscription::query()
                    ->whereKey($lockedSubscription->replaces_subscription_id)
                    ->lockForUpdate()
                    ->first();

                $preservedPeriodEnd = $oldSubscription?->current_period_ends_at
                    ?? $lockedProfile->portfolio_expires_at
                    ?? now()->addMonthNoOverflow();

                $preservedPeriodStart = $oldSubscription?->current_period_starts_at ?? now();

                if ($oldSubscription !== null && in_array($oldSubscription->status, VendorSubscription::LIVE_STATUSES, true)) {
                    if (
                        $oldSubscription->gateway_provider === VendorSubscription::PROVIDER_ASAAS
                        && filled($oldSubscription->gateway_subscription_id)
                        && $oldSubscription->gateway_subscription_id !== $checkoutSubscriptionId
                    ) {
                        $oldGatewaySubscriptionIdToCancel = (string) $oldSubscription->gateway_subscription_id;
                    }

                    $oldSubscription->forceFill([
                        'status' => VendorSubscription::STATUS_CANCELLED,
                        'cancel_at_period_end' => true,
                        'cancelled_at' => $oldSubscription->cancelled_at ?? now(),
                        'grace_period_ends_at' => null,
                    ])->save();
                }

                $updates['status'] = VendorSubscription::STATUS_ACTIVE;
                $updates['started_at'] = $lockedSubscription->started_at ?? now();
                $updates['current_period_starts_at'] = $lockedSubscription->current_period_starts_at ?? $preservedPeriodStart;
                $updates['current_period_ends_at'] = $lockedSubscription->current_period_ends_at ?? $preservedPeriodEnd;
                $updates['next_billing_date'] = ($lockedSubscription->current_period_ends_at ?? $preservedPeriodEnd)->toDateString();
                $updates['grace_period_ends_at'] = null;
                $updates['last_payment_failed_at'] = null;

                $lockedProfile->forceFill([
                    'has_paid_portfolio' => true,
                    'portfolio_expires_at' => $lockedSubscription->current_period_ends_at ?? $preservedPeriodEnd,
                    'portfolio_grace_until' => null,
                ])->save();
            }

            if ($updates !== []) {
                $lockedSubscription->forceFill($updates)->save();
            }
        });

        $this->cancelOldGatewaySubscriptionSafely($oldGatewaySubscriptionIdToCancel);
    }

    private function handleCheckoutTerminated(VendorSubscription $subscription, string $targetStatus): void
    {
        DB::transaction(function () use ($subscription, $targetStatus): void {
            $lockedSubscription = VendorSubscription::query()
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedSubscription->isPending()) {
                return;
            }

            $updates = [
                'status' => $targetStatus,
            ];

            if ($targetStatus === VendorSubscription::STATUS_CANCELLED) {
                $updates['cancelled_at'] = now();
            }

            $lockedSubscription->forceFill($updates)->save();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handleSubscriptionCreated(VendorSubscription $subscription, array $payload): void
    {
        $gatewaySubscriptionId = trim((string) (
            data_get($payload, 'subscription.id')
            ?? data_get($payload, 'checkout.subscription')
            ?? ''
        ));
        $customerId = trim((string) (
            data_get($payload, 'subscription.customer')
            ?? data_get($payload, 'checkout.customer')
            ?? ''
        ));
        $nextDueDate = $this->parseDate(data_get($payload, 'subscription.nextDueDate'));

        if ($subscription->replaces_subscription_id !== null && $subscription->isPending()) {
            $this->handleCheckoutPaid($subscription, $payload);

            return;
        }

        DB::transaction(function () use ($subscription, $gatewaySubscriptionId, $customerId, $nextDueDate): void {
            $lockedSubscription = VendorSubscription::query()
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            $updates = [];

            if ($gatewaySubscriptionId !== '') {
                $updates['gateway_subscription_id'] = $gatewaySubscriptionId;
            }

            if ($customerId !== '') {
                $updates['gateway_customer_id'] = $customerId;
            }

            if ($nextDueDate !== null) {
                $updates['next_billing_date'] = $nextDueDate->toDateString();
            }

            if ($updates !== []) {
                $lockedSubscription->forceFill($updates)->save();
            }
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handlePaymentCreated(VendorSubscription $subscription, array $payload): void
    {
        $paymentId = trim((string) (data_get($payload, 'payment.id') ?? ''));

        if ($paymentId === '') {
            return;
        }

        $invoiceUrl = $this->extractInvoiceUrl($payload);
        $amount = is_numeric(data_get($payload, 'payment.value'))
            ? round((float) data_get($payload, 'payment.value'), 2)
            : (float) $subscription->amount;

        DB::transaction(function () use ($subscription, $paymentId, $invoiceUrl, $amount): void {
            $lockedSubscription = VendorSubscription::query()
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingOrder = VendorVerificationOrder::query()
                ->where('gateway_transaction_id', $paymentId)
                ->lockForUpdate()
                ->first();

            if ($existingOrder !== null) {
                if (! $existingOrder->isPaid() && $invoiceUrl !== null && blank($existingOrder->gateway_invoice_url)) {
                    $existingOrder->forceFill([
                        'gateway_invoice_url' => $invoiceUrl,
                    ])->save();
                }

                return;
            }

            $nextCycle = ((int) VendorVerificationOrder::query()
                ->where('vendor_subscription_id', $lockedSubscription->id)
                ->max('cycle_number')) + 1;

            VendorVerificationOrder::query()->create([
                'vendor_profile_id' => $lockedSubscription->vendor_profile_id,
                'user_id' => $lockedSubscription->user_id,
                'vendor_subscription_id' => $lockedSubscription->id,
                'plan_days' => VendorVerificationOrder::DEFAULT_PLAN_DAYS,
                'cycle_number' => $nextCycle,
                'amount' => $amount,
                'payment_method' => VendorVerificationOrder::METHOD_CREDIT_CARD,
                'status' => VendorVerificationOrder::STATUS_PENDING,
                'gateway_provider' => $lockedSubscription->gateway_provider,
                'gateway_transaction_id' => $paymentId,
                'gateway_status' => 'pending',
                'gateway_invoice_url' => $invoiceUrl,
                'card_brand' => $lockedSubscription->card_brand,
                'card_last_four' => $lockedSubscription->card_last_four,
                'payer_email' => $lockedSubscription->payer_email,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handlePaymentConfirmed(VendorSubscription $subscription, array $payload): void
    {
        $paymentId = trim((string) (data_get($payload, 'payment.id') ?? ''));
        $gatewaySubscriptionId = trim((string) (
            data_get($payload, 'payment.subscription')
            ?? data_get($payload, 'subscription.id')
            ?? ''
        ));
        $customerId = trim((string) (
            data_get($payload, 'payment.customer')
            ?? data_get($payload, 'subscription.customer')
            ?? ''
        ));
        $invoiceUrl = $this->extractInvoiceUrl($payload);
        $cardBrand = $this->extractCardBrand($payload);
        $cardLastFour = $this->extractCardLastFour($payload);
        $amount = is_numeric(data_get($payload, 'payment.value'))
            ? round((float) data_get($payload, 'payment.value'), 2)
            : (float) $subscription->amount;
        $gatewayStatus = strtolower((string) (data_get($payload, 'payment.status') ?? 'confirmed'));
        $nextDueDate = $this->parseDate(data_get($payload, 'subscription.nextDueDate'));
        $oldGatewaySubscriptionIdToCancel = null;

        DB::transaction(function () use (
            $subscription,
            $paymentId,
            $gatewaySubscriptionId,
            $customerId,
            $invoiceUrl,
            $cardBrand,
            $cardLastFour,
            $amount,
            $gatewayStatus,
            $nextDueDate,
            &$oldGatewaySubscriptionIdToCancel,
        ): void {
            $lockedSubscription = VendorSubscription::query()
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedProfile = VendorProfile::query()
                ->whereKey($lockedSubscription->vendor_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            $order = null;

            if ($paymentId !== '') {
                $order = VendorVerificationOrder::query()
                    ->where('gateway_transaction_id', $paymentId)
                    ->lockForUpdate()
                    ->first();
            }

            if ($order !== null && $order->isPaid()) {
                return;
            }

            // If this payment belongs to a pending card-replacement subscription, cancel old one first.
            if ($lockedSubscription->replaces_subscription_id !== null) {
                $oldSubscription = VendorSubscription::query()
                    ->whereKey($lockedSubscription->replaces_subscription_id)
                    ->lockForUpdate()
                    ->first();

                if ($oldSubscription !== null && in_array($oldSubscription->status, VendorSubscription::LIVE_STATUSES, true)) {
                    if (
                        $oldSubscription->gateway_provider === VendorSubscription::PROVIDER_ASAAS
                        && filled($oldSubscription->gateway_subscription_id)
                        && $oldSubscription->gateway_subscription_id !== $gatewaySubscriptionId
                    ) {
                        $oldGatewaySubscriptionIdToCancel = (string) $oldSubscription->gateway_subscription_id;
                    }

                    $oldSubscription->forceFill([
                        'status' => VendorSubscription::STATUS_CANCELLED,
                        'cancel_at_period_end' => true,
                        'cancelled_at' => $oldSubscription->cancelled_at ?? now(),
                        'grace_period_ends_at' => null,
                    ])->save();
                }
            }

            $now = now();
            $currentPeriodEnd = $lockedSubscription->current_period_ends_at;
            $base = ($currentPeriodEnd !== null && $currentPeriodEnd->greaterThan($now))
                ? $currentPeriodEnd->copy()
                : $now->copy();

            $periodStartsAt = $base->copy();
            $periodEndsAt = $base->copy()->addMonthNoOverflow();

            if ($order === null) {
                $nextCycle = ((int) VendorVerificationOrder::query()
                    ->where('vendor_subscription_id', $lockedSubscription->id)
                    ->max('cycle_number')) + 1;

                $order = VendorVerificationOrder::query()->create([
                    'vendor_profile_id' => $lockedSubscription->vendor_profile_id,
                    'user_id' => $lockedSubscription->user_id,
                    'vendor_subscription_id' => $lockedSubscription->id,
                    'plan_days' => max(1, (int) $periodStartsAt->diffInDays($periodEndsAt)),
                    'cycle_number' => $nextCycle,
                    'amount' => $amount,
                    'payment_method' => VendorVerificationOrder::METHOD_CREDIT_CARD,
                    'status' => VendorVerificationOrder::STATUS_PAID,
                    'gateway_provider' => $lockedSubscription->gateway_provider,
                    'gateway_transaction_id' => $paymentId !== '' ? $paymentId : 'pay_'.Str::lower(Str::random(16)),
                    'gateway_status' => $gatewayStatus,
                    'gateway_invoice_url' => $invoiceUrl,
                    'card_brand' => $cardBrand ?? $lockedSubscription->card_brand,
                    'card_last_four' => $cardLastFour ?? $lockedSubscription->card_last_four,
                    'payer_email' => $lockedSubscription->payer_email,
                    'period_starts_at' => $periodStartsAt,
                    'period_ends_at' => $periodEndsAt,
                    'paid_at' => $now,
                ]);
            } else {
                $order->forceFill([
                    'vendor_subscription_id' => $lockedSubscription->id,
                    'status' => VendorVerificationOrder::STATUS_PAID,
                    'gateway_status' => $gatewayStatus,
                    'gateway_invoice_url' => $invoiceUrl ?? $order->gateway_invoice_url,
                    'card_brand' => $cardBrand ?? $order->card_brand ?? $lockedSubscription->card_brand,
                    'card_last_four' => $cardLastFour ?? $order->card_last_four ?? $lockedSubscription->card_last_four,
                    'period_starts_at' => $periodStartsAt,
                    'period_ends_at' => $periodEndsAt,
                    'paid_at' => $order->paid_at ?? $now,
                ])->save();
            }

            $subscriptionUpdates = [
                'status' => VendorSubscription::STATUS_ACTIVE,
                'started_at' => $lockedSubscription->started_at ?? $now,
                'current_period_starts_at' => $periodStartsAt,
                'current_period_ends_at' => $periodEndsAt,
                'next_billing_date' => ($nextDueDate ?? $periodEndsAt)->toDateString(),
                'grace_period_ends_at' => null,
                'last_payment_failed_at' => null,
                'cancel_at_period_end' => false,
                'cancelled_at' => null,
            ];

            if ($gatewaySubscriptionId !== '') {
                $subscriptionUpdates['gateway_subscription_id'] = $gatewaySubscriptionId;
            }

            if ($customerId !== '') {
                $subscriptionUpdates['gateway_customer_id'] = $customerId;
            }

            if ($cardBrand !== null) {
                $subscriptionUpdates['card_brand'] = $cardBrand;
            }

            if ($cardLastFour !== null) {
                $subscriptionUpdates['card_last_four'] = $cardLastFour;
            }

            if ($invoiceUrl !== null) {
                $subscriptionUpdates['last_invoice_url'] = $invoiceUrl;
            }

            $lockedSubscription->forceFill($subscriptionUpdates)->save();

            $profileExpiry = ($lockedProfile->portfolio_expires_at !== null && $lockedProfile->portfolio_expires_at->greaterThan($periodEndsAt))
                ? $lockedProfile->portfolio_expires_at
                : $periodEndsAt;

            $lockedProfile->forceFill([
                'has_paid_portfolio' => true,
                'portfolio_expires_at' => $profileExpiry,
                'portfolio_grace_until' => null,
            ])->save();
        });

        $this->cancelOldGatewaySubscriptionSafely($oldGatewaySubscriptionIdToCancel);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handlePaymentFailed(VendorSubscription $subscription, array $payload, string $event): void
    {
        $paymentId = trim((string) (data_get($payload, 'payment.id') ?? ''));
        $invoiceUrl = $this->extractInvoiceUrl($payload);
        $amount = is_numeric(data_get($payload, 'payment.value'))
            ? round((float) data_get($payload, 'payment.value'), 2)
            : (float) $subscription->amount;

        DB::transaction(function () use ($subscription, $paymentId, $invoiceUrl, $amount, $event): void {
            $lockedSubscription = VendorSubscription::query()
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedSubscription->status, [
                VendorSubscription::STATUS_CANCELLED,
                VendorSubscription::STATUS_SUSPENDED,
                VendorSubscription::STATUS_EXPIRED,
            ], true)) {
                return;
            }

            $lockedProfile = VendorProfile::query()
                ->whereKey($lockedSubscription->vendor_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now();
            $baseGraceDate = $lockedSubscription->current_period_ends_at !== null
                ? $lockedSubscription->current_period_ends_at->copy()->addDays(VendorSubscription::GRACE_PERIOD_DAYS)
                : $now->copy()->addDays(VendorSubscription::GRACE_PERIOD_DAYS);

            if ($baseGraceDate->lessThanOrEqualTo($now)) {
                $baseGraceDate = $now->copy()->addDays(VendorSubscription::GRACE_PERIOD_DAYS);
            }

            // Do not shorten an already-active grace period on repeated failure webhooks.
            $graceEndsAt = (
                $lockedSubscription->isPastDue()
                && $lockedSubscription->grace_period_ends_at !== null
                && $lockedSubscription->grace_period_ends_at->greaterThan($now)
            )
                ? $lockedSubscription->grace_period_ends_at
                : $baseGraceDate;

            if ($paymentId !== '') {
                $order = VendorVerificationOrder::query()
                    ->where('gateway_transaction_id', $paymentId)
                    ->lockForUpdate()
                    ->first();

                if ($order !== null && ! $order->isPaid()) {
                    $order->forceFill([
                        'status' => VendorVerificationOrder::STATUS_FAILED,
                        'gateway_status' => 'overdue',
                        'gateway_status_detail' => strtolower($event),
                        'gateway_invoice_url' => $invoiceUrl ?? $order->gateway_invoice_url,
                    ])->save();
                } elseif ($order === null) {
                    $nextCycle = ((int) VendorVerificationOrder::query()
                        ->where('vendor_subscription_id', $lockedSubscription->id)
                        ->max('cycle_number')) + 1;

                    VendorVerificationOrder::query()->create([
                        'vendor_profile_id' => $lockedSubscription->vendor_profile_id,
                        'user_id' => $lockedSubscription->user_id,
                        'vendor_subscription_id' => $lockedSubscription->id,
                        'plan_days' => VendorVerificationOrder::DEFAULT_PLAN_DAYS,
                        'cycle_number' => $nextCycle,
                        'amount' => $amount,
                        'payment_method' => VendorVerificationOrder::METHOD_CREDIT_CARD,
                        'status' => VendorVerificationOrder::STATUS_FAILED,
                        'gateway_provider' => $lockedSubscription->gateway_provider,
                        'gateway_transaction_id' => $paymentId,
                        'gateway_status' => 'overdue',
                        'gateway_status_detail' => strtolower($event),
                        'gateway_invoice_url' => $invoiceUrl,
                        'card_brand' => $lockedSubscription->card_brand,
                        'card_last_four' => $lockedSubscription->card_last_four,
                        'payer_email' => $lockedSubscription->payer_email,
                    ]);
                }
            }

            $lockedSubscription->forceFill([
                'status' => VendorSubscription::STATUS_PAST_DUE,
                'grace_period_ends_at' => $graceEndsAt,
                'last_payment_failed_at' => $now,
                'last_invoice_url' => $invoiceUrl ?? $lockedSubscription->last_invoice_url,
            ])->save();

            $lockedProfile->forceFill([
                'has_paid_portfolio' => true,
                'portfolio_grace_until' => $graceEndsAt,
            ])->save();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handlePaymentRefundOrChargeback(
        VendorSubscription $subscription,
        array $payload,
        string $reason,
    ): void {
        $paymentId = trim((string) (data_get($payload, 'payment.id') ?? ''));
        $gatewaySubscriptionIdToCancel = null;

        DB::transaction(function () use (
            $subscription,
            $paymentId,
            $reason,
            &$gatewaySubscriptionIdToCancel,
        ): void {
            $lockedSubscription = VendorSubscription::query()
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedProfile = VendorProfile::query()
                ->whereKey($lockedSubscription->vendor_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($paymentId !== '') {
                $order = VendorVerificationOrder::query()
                    ->where('gateway_transaction_id', $paymentId)
                    ->lockForUpdate()
                    ->first();

                if ($order !== null) {
                    $order->forceFill([
                        'status' => $reason === 'refunded'
                            ? VendorVerificationOrder::STATUS_CANCELLED
                            : VendorVerificationOrder::STATUS_FAILED,
                        'gateway_status' => $reason,
                        'gateway_status_detail' => $reason,
                    ])->save();
                }
            }

            if (
                $lockedSubscription->gateway_provider === VendorSubscription::PROVIDER_ASAAS
                && filled($lockedSubscription->gateway_subscription_id)
            ) {
                $gatewaySubscriptionIdToCancel = (string) $lockedSubscription->gateway_subscription_id;
            }

            $now = now();

            $lockedSubscription->forceFill([
                'status' => VendorSubscription::STATUS_SUSPENDED,
                'grace_period_ends_at' => null,
                'cancelled_at' => $lockedSubscription->cancelled_at ?? $now,
            ])->save();

            $lockedProfile->forceFill([
                'portfolio_expires_at' => $now,
                'portfolio_grace_until' => null,
            ])->save();
        });

        $this->cancelOldGatewaySubscriptionSafely($gatewaySubscriptionIdToCancel);
    }

    private function handleSubscriptionDeleted(VendorSubscription $subscription): void
    {
        DB::transaction(function () use ($subscription): void {
            $lockedSubscription = VendorSubscription::query()
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedSubscription->status, [
                VendorSubscription::STATUS_CANCELLED,
                VendorSubscription::STATUS_SUSPENDED,
                VendorSubscription::STATUS_EXPIRED,
            ], true)) {
                return;
            }

            $lockedProfile = VendorProfile::query()
                ->whereKey($lockedSubscription->vendor_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            $wasPastDue = $lockedSubscription->isPastDue();

            $lockedSubscription->forceFill([
                'status' => VendorSubscription::STATUS_CANCELLED,
                'cancel_at_period_end' => true,
                'cancelled_at' => $lockedSubscription->cancelled_at ?? now(),
                'grace_period_ends_at' => null,
            ])->save();

            if ($wasPastDue) {
                $lockedProfile->forceFill([
                    'portfolio_grace_until' => null,
                ])->save();
            }
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveSubscriptionFromPayload(array $payload): ?VendorSubscription
    {
        $referenceCandidates = [
            data_get($payload, 'checkout.externalReference'),
            data_get($payload, 'subscription.externalReference'),
            data_get($payload, 'payment.externalReference'),
            data_get($payload, 'externalReference'),
        ];

        foreach ($referenceCandidates as $reference) {
            $subscriptionId = self::parseExternalReference(is_string($reference) ? $reference : null);

            if ($subscriptionId !== null) {
                $found = VendorSubscription::query()->find($subscriptionId);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        $checkoutId = trim((string) (data_get($payload, 'checkout.id') ?? ''));

        if ($checkoutId !== '') {
            $found = VendorSubscription::query()
                ->where('gateway_checkout_id', $checkoutId)
                ->first();

            if ($found !== null) {
                return $found;
            }
        }

        $subscriptionIdCandidates = array_values(array_filter([
            data_get($payload, 'subscription.id'),
            data_get($payload, 'checkout.subscription'),
            data_get($payload, 'payment.subscription'),
        ], static fn (mixed $value): bool => is_string($value) && trim($value) !== ''));

        foreach ($subscriptionIdCandidates as $gatewaySubscriptionId) {
            $found = VendorSubscription::query()
                ->where('gateway_subscription_id', trim($gatewaySubscriptionId))
                ->first();

            if ($found !== null) {
                return $found;
            }
        }

        $paymentId = trim((string) (data_get($payload, 'payment.id') ?? ''));

        if ($paymentId !== '') {
            $orderSubscriptionId = VendorVerificationOrder::query()
                ->where('gateway_transaction_id', $paymentId)
                ->whereNotNull('vendor_subscription_id')
                ->value('vendor_subscription_id');

            if ($orderSubscriptionId !== null) {
                return VendorSubscription::query()->find((int) $orderSubscriptionId);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payerData
     * @return array{name: string, email: string, document: string}
     */
    private function validatePayerData(array $payerData, VendorProfile $profile, User $user): array
    {
        $name = trim((string) ($payerData['name'] ?? $profile->business_name ?? $user->name ?? ''));
        $email = trim((string) ($payerData['email'] ?? $user->email ?? ''));
        $document = CpfCnpjValidator::digits((string) ($payerData['document'] ?? ''));

        if ($name === '') {
            throw new InvalidArgumentException('Informe o nome completo ou razão social do pagador.');
        }

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Informe um e-mail válido.');
        }

        if (! CpfCnpjValidator::isValid($document)) {
            throw new InvalidArgumentException('Informe um CPF ou CNPJ válido.');
        }

        return [
            'name' => Str::substr($name, 0, 120),
            'email' => $email,
            'document' => $document,
        ];
    }

    /**
     * @return array{success_url: string, cancel_url: string, expired_url: string}
     */
    private function callbackUrls(): array
    {
        return [
            'success_url' => route('vendor.dashboard', ['aba' => 'portfolio', 'assinatura' => 'sucesso']),
            'cancel_url' => route('vendor.dashboard', ['aba' => 'portfolio', 'assinatura' => 'cancelada']),
            'expired_url' => route('vendor.dashboard', ['aba' => 'portfolio', 'assinatura' => 'expirada']),
        ];
    }

    private function createAndConfirmFreeOrder(VendorProfile $profile, User $user, string $payerEmail): VendorVerificationOrder
    {
        return DB::transaction(function () use ($profile, $user, $payerEmail): VendorVerificationOrder {
            $lockedProfile = VendorProfile::query()
                ->whereKey($profile->id)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now();
            $hasActivePaidCycle = $lockedProfile->has_paid_portfolio
                && $lockedProfile->portfolio_expires_at !== null
                && $lockedProfile->portfolio_expires_at->greaterThan($now);
            $periodStartsAt = $hasActivePaidCycle
                ? $lockedProfile->portfolio_expires_at->copy()
                : $now->copy();
            $periodEndsAt = $periodStartsAt->copy()->addDays(VendorVerificationOrder::DEFAULT_PLAN_DAYS);

            $order = VendorVerificationOrder::query()->create([
                'vendor_profile_id' => $lockedProfile->id,
                'user_id' => $user->id,
                'plan_days' => VendorVerificationOrder::DEFAULT_PLAN_DAYS,
                'amount' => 0.00,
                'payment_method' => VendorVerificationOrder::METHOD_CREDIT_CARD,
                'status' => VendorVerificationOrder::STATUS_PAID,
                'gateway_provider' => VendorVerificationOrder::PROVIDER_SIMULATED,
                'gateway_transaction_id' => 'free_verif_'.Str::lower(Str::random(20)),
                'gateway_status' => 'approved',
                'gateway_status_detail' => 'free_plan',
                'payer_email' => $payerEmail,
                'period_starts_at' => $periodStartsAt,
                'period_ends_at' => $periodEndsAt,
                'paid_at' => $now,
            ]);

            $lockedProfile->forceFill([
                'has_paid_portfolio' => true,
                'portfolio_expires_at' => $periodEndsAt,
                'portfolio_grace_until' => null,
            ])->save();

            return $order;
        });
    }

    private function cancelOldGatewaySubscriptionSafely(?string $gatewaySubscriptionId): void
    {
        if (! filled($gatewaySubscriptionId)) {
            return;
        }

        try {
            $this->resolveGateway(VendorSubscription::PROVIDER_ASAAS)->cancelSubscription($gatewaySubscriptionId);
        } catch (Throwable $exception) {
            Log::warning('Cancelamento imediato da assinatura anterior no Asaas falhou; reenfileirando.', [
                'gateway_subscription_id' => $gatewaySubscriptionId,
                'error' => $exception->getMessage(),
            ]);

            CancelVendorSubscriptionAtGatewayJob::dispatch($gatewaySubscriptionId);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractInvoiceUrl(array $payload): ?string
    {
        $candidate = trim((string) (
            data_get($payload, 'payment.invoiceUrl')
            ?? data_get($payload, 'payment.bankSlipUrl')
            ?? ''
        ));

        return $candidate !== '' ? $candidate : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractCardBrand(array $payload): ?string
    {
        $raw = trim((string) (
            data_get($payload, 'payment.creditCard.creditCardBrand')
            ?? data_get($payload, 'creditCard.creditCardBrand')
            ?? ''
        ));

        return $raw !== '' ? Str::substr(strtolower($raw), 0, 40) : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractCardLastFour(array $payload): ?string
    {
        $raw = preg_replace('/\D/', '', (string) (
            data_get($payload, 'payment.creditCard.creditCardNumber')
            ?? data_get($payload, 'creditCard.creditCardNumber')
            ?? ''
        )) ?? '';

        return strlen($raw) >= 4 ? substr($raw, -4) : null;
    }

    private function parseDate(mixed $value): ?CarbonInterface
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function assertSimulatedMode(): void
    {
        if (! $this->isSimulated()) {
            throw new InvalidArgumentException('Ações de simulação estão disponíveis apenas no ambiente de testes.');
        }
    }
}
