<?php

namespace Tests\Feature\Vendor;

use App\Exceptions\AccountDeletionBlockedException;
use App\Jobs\CancelVendorSubscriptionAtGatewayJob;
use App\Jobs\ProcessAsaasWebhookJob;
use App\Jobs\ReconcileVendorSubscriptionsJob;
use App\Livewire\Ui\ModalHost;
use App\Livewire\Vendor\Modals\VendorVerificationCheckoutModal;
use App\Livewire\Vendor\VendorPortfolioTab;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Models\VendorSubscription;
use App\Models\VendorVerificationOrder;
use App\Services\AccountDeletionService;
use App\Services\VendorFeeExemptionService;
use App\Services\VendorSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class VendorSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_CPF = '52998224725';

    private const VALID_CNPJ = '11222333000181';

    public function test_asaas_checkout_creation_sends_recurring_credit_card_payload_and_builds_safe_link(): void
    {
        config([
            'services.payments.vendor_billing_driver' => 'asaas',
            'services.payments.asaas.api_key' => '$aact_sandbox_key_123',
            'services.payments.asaas.base_url' => 'https://api-sandbox.asaas.com/v3',
            'services.payments.asaas.checkout_base_url' => 'https://sandbox.asaas.com',
        ]);

        PlatformSetting::current()->update(['portfolio_monthly_price' => 49.90]);

        $vendorUser = User::factory()->vendor()->create(['email' => 'asaas-sub@nossovoto.test']);
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'business_name' => 'Ateliê Luz & Arte',
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
        ]);

        $capturedBody = null;

        Http::fake([
            'https://api-sandbox.asaas.com/v3/checkouts' => function ($request) use (&$capturedBody) {
                $this->assertSame('$aact_sandbox_key_123', $request->header('access_token')[0] ?? '');
                $capturedBody = $request->data();

                return Http::response([
                    'id' => 'chk_asaas_001',
                    'status' => 'ACTIVE',
                ], 200);
            },
        ]);

        $result = app(VendorSubscriptionService::class)->startSubscriptionCheckout($profile, $vendorUser, [
            'name' => 'Ateliê Luz & Arte',
            'email' => 'asaas-sub@nossovoto.test',
            'document' => self::VALID_CNPJ,
        ]);

        $subscription = $result['subscription'];
        $this->assertInstanceOf(VendorSubscription::class, $subscription);
        $this->assertTrue($subscription->isPending());
        $this->assertSame('chk_asaas_001', $subscription->gateway_checkout_id);
        $this->assertSame('https://sandbox.asaas.com/c/chk_asaas_001', $result['checkout_url']);
        $this->assertSame('49.90', (string) $subscription->amount);

        $this->assertIsArray($capturedBody);
        $this->assertSame(['CREDIT_CARD'], $capturedBody['billingTypes']);
        $this->assertSame(['RECURRENT'], $capturedBody['chargeTypes']);
        $this->assertSame('MONTHLY', $capturedBody['subscription']['cycle']);
        $this->assertSame("vendor_subscription:{$subscription->id}", $capturedBody['externalReference']);
        $this->assertSame(self::VALID_CNPJ, $capturedBody['customerData']['cpfCnpj']);
        $this->assertArrayNotHasKey('customer', $capturedBody);
        $this->assertStringContainsString('/fornecedor/painel', $capturedBody['callback']['successUrl']);
        $this->assertStringContainsString('assinatura=sucesso', $capturedBody['callback']['successUrl']);

        // Ensure no sensitive card data exists anywhere in payload or stored model
        $this->assertArrayNotHasKey('creditCard', $capturedBody);
        $this->assertArrayNotHasKey('cardNumber', $subscription->toArray());
        $this->assertArrayNotHasKey('cvv', $subscription->toArray());
    }

    public function test_simulated_driver_covers_full_lifecycle_offline(): void
    {
        PlatformSetting::current()->update(['portfolio_monthly_price' => 39.90]);

        $vendorUser = User::factory()->vendor()->create(['email' => 'sim-sub@nossovoto.test']);
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
            'instagram_user_id' => 'ig_sim_sub_1',
            'instagram_verified_at' => now(),
            'instagram_verified_username' => 'ateliesimulado',
        ]);

        $this->actingAs($vendorUser);

        Livewire::test(VendorVerificationCheckoutModal::class)
            ->set('payerName', 'Ateliê Simulado')
            ->set('payerEmail', 'sim-sub@nossovoto.test')
            ->set('payerDocument', self::VALID_CPF)
            ->call('startCheckout')
            ->assertHasNoErrors()
            ->assertSee('Simular Assinatura Aprovada')
            ->assertSee('Simular Falha no Cartão')
            ->call('simulateApprovedSubscription')
            ->assertDispatched('vendor-verification-updated')
            ->assertDispatched('toast')
            ->assertDispatched('close-modal');

        $subscription = VendorSubscription::query()->where('vendor_profile_id', $profile->id)->firstOrFail();
        $this->assertTrue($subscription->isActive());
        $this->assertSame('visa', $subscription->card_brand);
        $this->assertSame('4242', $subscription->card_last_four);
        $this->assertTrue($profile->fresh()->isVerified());

        $firstPeriodEnd = $subscription->current_period_ends_at->copy();

        // Renewal adds 1 month
        Livewire::test(VendorPortfolioTab::class)
            ->assertSee('Ativa • Renovação automática')
            ->assertSee('Trocar cartão')
            ->assertSee('Cancelar renovação automática')
            ->call('simulateMonthlyRenewal')
            ->assertDispatched('toast');

        $subscription->refresh();
        $this->assertSame(
            $firstPeriodEnd->copy()->addMonthNoOverflow()->toDateString(),
            $subscription->current_period_ends_at->toDateString(),
        );

        // Failure enters 5-day grace period
        Livewire::test(VendorPortfolioTab::class)
            ->call('simulateMonthlyFailure')
            ->assertSee('Pagamento pendente')
            ->assertSee('Prazo de 5 dias para regularizar')
            ->assertSee('Regularizar pagamento agora');

        $subscription->refresh();
        $profile->refresh();
        $this->assertTrue($subscription->isPastDue());
        $this->assertNotNull($profile->portfolio_grace_until);
        $this->assertTrue($profile->isVerified());

        // Regularization clears grace period and returns to active
        Livewire::test(VendorPortfolioTab::class)
            ->call('simulatePastDueRegularization')
            ->assertSee('Ativa • Renovação automática');

        $subscription->refresh();
        $profile->refresh();
        $this->assertTrue($subscription->isActive());
        $this->assertNull($subscription->grace_period_ends_at);
        $this->assertNull($profile->portfolio_grace_until);

        // Cancel stops automatic renewal while preserving period end
        Livewire::test(VendorPortfolioTab::class)
            ->call('cancelAutomaticRenewal')
            ->assertSee('Reativar assinatura mensal');

        $this->assertTrue($subscription->fresh()->isCancelled());
        $this->assertTrue($profile->fresh()->hasActivePaidSubscription());
    }

    public function test_asaas_webhook_validates_token_returns_202_queues_job_and_handles_all_events_idempotently(): void
    {
        config([
            'services.payments.vendor_billing_driver' => 'asaas',
            'services.payments.asaas.webhook_token' => 'asaas-wh-secret-999',
            'services.payments.asaas.api_key' => '$aact_test',
            'services.payments.asaas.base_url' => 'https://api-sandbox.asaas.com/v3',
        ]);

        Http::fake([
            'https://api-sandbox.asaas.com/v3/subscriptions/*' => Http::response(['deleted' => true], 200),
        ]);

        $profile = VendorProfile::factory()->create([
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
            'instagram_user_id' => 'ig_wh_1',
            'instagram_verified_at' => now(),
            'instagram_verified_username' => 'whvendor',
        ]);

        $subscription = VendorSubscription::factory()->asaas()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $profile->user_id,
            'gateway_checkout_id' => 'chk_wh_1',
            'status' => VendorSubscription::STATUS_PENDING,
            'amount' => 39.90,
        ]);

        // Invalid token -> 401
        $this->postJson(
            route('api.webhooks.payments', ['provider' => 'asaas']),
            ['event' => 'CHECKOUT_PAID', 'checkout' => ['id' => 'chk_wh_1']],
            ['asaas-access-token' => 'invalid-token'],
        )->assertUnauthorized();

        // Verify Queue dispatch with Queue::fake()
        Queue::fake();
        $this->postJson(
            route('api.webhooks.payments', ['provider' => 'asaas']),
            [
                'id' => 'evt_001',
                'event' => 'CHECKOUT_PAID',
                'checkout' => [
                    'id' => 'chk_wh_1',
                    'externalReference' => $subscription->externalReference(),
                    'subscription' => 'sub_asaas_wh_1',
                    'customer' => 'cus_asaas_wh_1',
                ],
            ],
            ['asaas-access-token' => 'asaas-wh-secret-999'],
        )->assertStatus(202)
            ->assertJsonPath('data.queued', true);

        Queue::assertPushedOn(
            'payments',
            ProcessAsaasWebhookJob::class,
            fn (ProcessAsaasWebhookJob $job): bool => $job->uniqueId() === 'asaas-webhook:evt_001',
        );

        // Now run full event sequence directly through VendorSubscriptionService
        $service = app(VendorSubscriptionService::class);

        $service->handleAsaasEvent([
            'event' => 'SUBSCRIPTION_CREATED',
            'subscription' => [
                'id' => 'sub_asaas_wh_1',
                'customer' => 'cus_asaas_wh_1',
                'externalReference' => $subscription->externalReference(),
                'nextDueDate' => now()->addMonthNoOverflow()->toDateString(),
            ],
        ]);
        $this->assertSame('sub_asaas_wh_1', $subscription->fresh()->gateway_subscription_id);

        $service->handleAsaasEvent([
            'event' => 'PAYMENT_CREATED',
            'payment' => [
                'id' => 'pay_wh_1',
                'subscription' => 'sub_asaas_wh_1',
                'value' => 39.90,
                'invoiceUrl' => 'https://sandbox.asaas.com/i/pay_wh_1',
            ],
        ]);
        $this->assertDatabaseHas('vendor_verification_orders', [
            'vendor_subscription_id' => $subscription->id,
            'gateway_transaction_id' => 'pay_wh_1',
            'status' => VendorVerificationOrder::STATUS_PENDING,
            'cycle_number' => 1,
        ]);

        $confirmedPayload = [
            'event' => 'PAYMENT_CONFIRMED',
            'payment' => [
                'id' => 'pay_wh_1',
                'subscription' => 'sub_asaas_wh_1',
                'customer' => 'cus_asaas_wh_1',
                'value' => 39.90,
                'status' => 'CONFIRMED',
                'invoiceUrl' => 'https://sandbox.asaas.com/i/pay_wh_1',
                'creditCard' => [
                    'creditCardBrand' => 'MASTERCARD',
                    'creditCardNumber' => '1234',
                ],
            ],
        ];
        $service->handleAsaasEvent($confirmedPayload);
        $firstExpiry = $subscription->fresh()->current_period_ends_at->copy();

        // Duplicate PAYMENT_CONFIRMED / PAYMENT_RECEIVED must NOT extend twice
        $service->handleAsaasEvent($confirmedPayload);
        $service->handleAsaasEvent([...$confirmedPayload, 'event' => 'PAYMENT_RECEIVED']);

        $subscription->refresh();
        $this->assertTrue($subscription->isActive());
        $this->assertSame('mastercard', $subscription->card_brand);
        $this->assertSame('1234', $subscription->card_last_four);
        $this->assertSame($firstExpiry->toDateTimeString(), $subscription->current_period_ends_at->toDateTimeString());
        $this->assertTrue($profile->fresh()->isVerified());

        // PAYMENT_OVERDUE puts subscription into 5-day grace period
        $service->handleAsaasEvent([
            'event' => 'PAYMENT_OVERDUE',
            'payment' => [
                'id' => 'pay_wh_2',
                'subscription' => 'sub_asaas_wh_1',
                'value' => 39.90,
                'invoiceUrl' => 'https://sandbox.asaas.com/i/pay_wh_2',
            ],
        ]);
        $this->assertTrue($subscription->fresh()->isPastDue());
        $this->assertNotNull($profile->fresh()->portfolio_grace_until);
        $this->assertSame('https://sandbox.asaas.com/i/pay_wh_2', $subscription->fresh()->last_invoice_url);

        // PAYMENT_CREDIT_CARD_CAPTURE_REFUSED keeps past_due without shortening grace
        $graceBefore = $subscription->fresh()->grace_period_ends_at->copy();
        $service->handleAsaasEvent([
            'event' => 'PAYMENT_CREDIT_CARD_CAPTURE_REFUSED',
            'payment' => [
                'id' => 'pay_wh_2',
                'subscription' => 'sub_asaas_wh_1',
                'value' => 39.90,
            ],
        ]);
        $this->assertSame($graceBefore->toDateTimeString(), $subscription->fresh()->grace_period_ends_at->toDateTimeString());

        // PAYMENT_REFUNDED suspends immediately and cancels recurrence at Asaas
        $service->handleAsaasEvent([
            'event' => 'PAYMENT_REFUNDED',
            'payment' => [
                'id' => 'pay_wh_1',
                'subscription' => 'sub_asaas_wh_1',
            ],
        ]);

        $this->assertTrue($subscription->fresh()->isSuspended());
        $this->assertNull($profile->fresh()->portfolio_grace_until);
        $this->assertFalse($profile->fresh()->isVerified());
        $this->assertDatabaseHas('vendor_verification_orders', [
            'gateway_transaction_id' => 'pay_wh_1',
            'status' => VendorVerificationOrder::STATUS_CANCELLED,
            'gateway_status' => 'refunded',
        ]);
        Http::assertSent(fn ($req) => $req->method() === 'DELETE' && str_ends_with($req->url(), '/subscriptions/sub_asaas_wh_1'));

        // PAYMENT_CHARGEBACK_REQUESTED marks order failed and keeps suspended
        $service->handleAsaasEvent([
            'event' => 'PAYMENT_CHARGEBACK_REQUESTED',
            'payment' => [
                'id' => 'pay_wh_2',
                'subscription' => 'sub_asaas_wh_1',
            ],
        ]);
        $this->assertDatabaseHas('vendor_verification_orders', [
            'gateway_transaction_id' => 'pay_wh_2',
            'status' => VendorVerificationOrder::STATUS_FAILED,
            'gateway_status' => 'chargeback_requested',
        ]);

        // SUBSCRIPTION_DELETED on an active subscription transitions it to cancelled
        $otherSub = VendorSubscription::factory()->asaas()->active()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $profile->user_id,
            'gateway_subscription_id' => 'sub_asaas_del_2',
        ]);
        $service->handleAsaasEvent([
            'event' => 'SUBSCRIPTION_DELETED',
            'subscription' => ['id' => 'sub_asaas_del_2'],
        ]);
        $this->assertTrue($otherSub->fresh()->isCancelled());
        $this->assertTrue($otherSub->fresh()->cancel_at_period_end);

        // CHECKOUT_EXPIRED on a pending subscription marks it expired
        $expiredCheckoutSub = VendorSubscription::factory()->asaas()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $profile->user_id,
            'gateway_checkout_id' => 'chk_exp_9',
            'status' => VendorSubscription::STATUS_PENDING,
        ]);
        $service->handleAsaasEvent([
            'event' => 'CHECKOUT_EXPIRED',
            'checkout' => ['id' => 'chk_exp_9'],
        ]);
        $this->assertTrue($expiredCheckoutSub->fresh()->isExpired());
    }

    public function test_grace_period_keeps_verified_badge_visible_then_reconcile_job_suspends_preserving_instagram_data(): void
    {
        config([
            'services.payments.vendor_billing_driver' => 'asaas',
            'services.payments.asaas.api_key' => '$aact_test',
            'services.payments.asaas.base_url' => 'https://api-sandbox.asaas.com/v3',
        ]);

        Http::fake([
            'https://api-sandbox.asaas.com/v3/subscriptions/sub_grace_1/payments' => Http::response([
                'data' => [
                    ['id' => 'pay_overdue', 'status' => 'OVERDUE'],
                ],
            ], 200),
            'https://api-sandbox.asaas.com/v3/checkouts/chk_old_pending' => Http::response([
                'id' => 'chk_old_pending',
                'status' => 'EXPIRED',
            ], 200),
        ]);

        $profile = VendorProfile::factory()->create([
            'business_name' => 'Foto Carência Ativa',
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => now()->subHour(),
            'portfolio_grace_until' => now()->addDays(5),
            'instagram_user_id' => 'ig_grace_1',
            'instagram_verified_at' => now()->subMonth(),
            'instagram_verified_username' => 'fotocarencia',
        ]);
        VendorPortfolioItem::factory()->fromInstagram('ig_media_grace_1')->create([
            'vendor_profile_id' => $profile->id,
            'is_visible' => true,
        ]);

        $graceSub = VendorSubscription::factory()->asaas()->pastDue()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $profile->user_id,
            'gateway_subscription_id' => 'sub_grace_1',
            'grace_period_ends_at' => now()->addDays(5),
        ]);

        // During 5-day grace period, badge and portfolio remain visible in /vitrine
        $this->assertTrue($profile->isVerified());
        $this->assertTrue(VendorProfile::query()->verified()->whereKey($profile->id)->exists());
        $this->get(route('showcase.index'))
            ->assertOk()
            ->assertSee('@fotocarencia');

        // Also seed an old pending checkout and a cancelled expired subscription
        $oldPending = VendorSubscription::factory()->asaas()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $profile->user_id,
            'gateway_checkout_id' => 'chk_old_pending',
            'status' => VendorSubscription::STATUS_PENDING,
            'created_at' => now()->subMinutes(80),
        ]);

        $cancelledProfile = VendorProfile::factory()->create([
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => now()->subDay(),
        ]);
        $cancelledSub = VendorSubscription::factory()->cancelled()->create([
            'vendor_profile_id' => $cancelledProfile->id,
            'user_id' => $cancelledProfile->user_id,
            'current_period_ends_at' => now()->subDay(),
        ]);

        // Advance past grace period expiration
        $graceSub->forceFill(['grace_period_ends_at' => now()->subMinute()])->save();
        $profile->forceFill(['portfolio_grace_until' => now()->subMinute()])->save();

        (new ReconcileVendorSubscriptionsJob)->handle(app(VendorSubscriptionService::class));

        $this->assertTrue($oldPending->fresh()->isExpired());
        $this->assertTrue($cancelledSub->fresh()->isExpired());

        $graceSub->refresh();
        $profile->refresh();
        $this->assertTrue($graceSub->isSuspended());
        $this->assertNull($profile->portfolio_grace_until);
        $this->assertFalse($profile->isVerified());
        // Instagram identity and imported portfolio items are strictly preserved
        $this->assertTrue($profile->hasVerifiedInstagram());
        $this->assertSame(1, $profile->portfolioItems()->count());
    }

    public function test_vendor_cancellation_calls_asaas_delete_and_preserves_access_until_period_end(): void
    {
        config([
            'services.payments.vendor_billing_driver' => 'asaas',
            'services.payments.asaas.api_key' => '$aact_test',
            'services.payments.asaas.base_url' => 'https://api-sandbox.asaas.com/v3',
        ]);

        Http::fake([
            'https://api-sandbox.asaas.com/v3/subscriptions/sub_cancel_1' => Http::response([], 404), // idempotent 404
        ]);

        $periodEnd = now()->addDays(18);
        $profile = VendorProfile::factory()->create([
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => $periodEnd,
            'instagram_user_id' => 'ig_cancel_1',
            'instagram_verified_at' => now(),
            'instagram_verified_username' => 'cancelvendor',
        ]);
        $subscription = VendorSubscription::factory()->asaas()->active()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $profile->user_id,
            'gateway_subscription_id' => 'sub_cancel_1',
            'current_period_ends_at' => $periodEnd,
        ]);

        $cancelled = app(VendorSubscriptionService::class)->cancelSubscription($profile, 'vendor_self_service');

        $this->assertNotNull($cancelled);
        $this->assertTrue($cancelled->isCancelled());
        $this->assertTrue($cancelled->cancel_at_period_end);
        $this->assertTrue($profile->fresh()->isVerified());
        $this->assertSame($periodEnd->toDateTimeString(), $profile->fresh()->portfolio_expires_at->toDateTimeString());
        Http::assertSent(fn ($req) => $req->method() === 'DELETE' && str_ends_with($req->url(), '/subscriptions/sub_cancel_1'));
    }

    public function test_card_replacement_and_reactivation_within_paid_period_prevent_double_charge(): void
    {
        config([
            'services.payments.vendor_billing_driver' => 'asaas',
            'services.payments.asaas.api_key' => '$aact_test',
            'services.payments.asaas.base_url' => 'https://api-sandbox.asaas.com/v3',
            'services.payments.asaas.checkout_base_url' => 'https://sandbox.asaas.com',
        ]);

        $capturedNextDueDates = [];

        Http::fake([
            'https://api-sandbox.asaas.com/v3/checkouts' => function ($request) use (&$capturedNextDueDates) {
                $capturedNextDueDates[] = $request->data()['subscription']['nextDueDate'];

                return Http::response([
                    'id' => 'chk_rep_'.count($capturedNextDueDates),
                    'status' => 'ACTIVE',
                ], 200);
            },
            'https://api-sandbox.asaas.com/v3/subscriptions/sub_old_1' => Http::response(['deleted' => true], 200),
        ]);

        $periodEnd = now()->addDays(22)->startOfDay();
        $vendorUser = User::factory()->vendor()->create(['email' => 'replace@nossovoto.test']);
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => $periodEnd,
        ]);

        $oldSub = VendorSubscription::factory()->asaas()->active()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $vendorUser->id,
            'gateway_customer_id' => 'cus_rep_1',
            'gateway_subscription_id' => 'sub_old_1',
            'amount' => 39.90,
            'current_period_ends_at' => $periodEnd,
        ]);

        $service = app(VendorSubscriptionService::class);

        // 1. Card replacement schedules nextDueDate to current_period_ends_at
        $replacementResult = $service->startCardReplacementCheckout($profile, $vendorUser, [
            'name' => 'Vendor Replace',
            'email' => 'replace@nossovoto.test',
            'document' => self::VALID_CPF,
        ]);
        $newSub = $replacementResult['subscription'];
        $this->assertSame($oldSub->id, $newSub->replaces_subscription_id);
        $this->assertSame($periodEnd->toDateString(), $capturedNextDueDates[0]);

        // Confirming replacement cancels old subscription (respecting unique partial index) and keeps period end
        $service->handleAsaasEvent([
            'event' => 'CHECKOUT_PAID',
            'checkout' => [
                'id' => $newSub->gateway_checkout_id,
                'externalReference' => $newSub->externalReference(),
                'subscription' => 'sub_new_2',
                'customer' => 'cus_rep_1',
            ],
            'payment' => [
                'creditCard' => ['creditCardBrand' => 'ELO', 'creditCardNumber' => '9876'],
            ],
        ]);

        $this->assertTrue($oldSub->fresh()->isCancelled());
        $this->assertTrue($newSub->fresh()->isActive());
        $this->assertSame('elo', $newSub->fresh()->card_brand);
        $this->assertSame('9876', $newSub->fresh()->card_last_four);
        $this->assertSame($periodEnd->toDateString(), $profile->fresh()->portfolio_expires_at->toDateString());
        Http::assertSent(fn ($req) => $req->method() === 'DELETE' && str_ends_with($req->url(), '/subscriptions/sub_old_1'));

        // 2. Reactivation after cancellation still inside paid period reuses portfolio_expires_at as nextDueDate
        $newSub->forceFill(['status' => VendorSubscription::STATUS_CANCELLED, 'cancel_at_period_end' => true])->save();
        $reactivation = $service->startSubscriptionCheckout($profile, $vendorUser, [
            'name' => 'Vendor Replace',
            'email' => 'replace@nossovoto.test',
            'document' => self::VALID_CPF,
        ]);
        $this->assertNotNull($reactivation['subscription']);
        $this->assertSame($periodEnd->toDateString(), $capturedNextDueDates[1]);
    }

    public function test_zero_price_activates_without_gateway_and_admin_price_change_preserves_existing_subscription_amount(): void
    {
        config(['services.payments.vendor_billing_driver' => 'asaas']);
        Http::fake();

        PlatformSetting::current()->update(['portfolio_monthly_price' => 0.00]);

        $vendorUser = User::factory()->vendor()->create(['email' => 'free-sub@nossovoto.test']);
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
        ]);

        $result = app(VendorSubscriptionService::class)->startSubscriptionCheckout($profile, $vendorUser, [
            'name' => 'Free Vendor',
            'email' => 'free-sub@nossovoto.test',
            'document' => self::VALID_CPF,
        ]);

        Http::assertNothingSent();
        $this->assertNull($result['subscription']);
        $this->assertNull($result['checkout_url']);
        $this->assertTrue($profile->fresh()->hasActivePaidSubscription());
        $this->assertDatabaseHas('vendor_verification_orders', [
            'vendor_profile_id' => $profile->id,
            'amount' => '0.00',
            'status' => VendorVerificationOrder::STATUS_PAID,
            'gateway_status_detail' => 'free_plan',
        ]);

        // Existing subscription preserves contracted price even when admin raises global price
        $otherProfile = VendorProfile::factory()->create();
        $existingSub = VendorSubscription::factory()->active()->create([
            'vendor_profile_id' => $otherProfile->id,
            'user_id' => $otherProfile->user_id,
            'amount' => 39.90,
        ]);

        PlatformSetting::current()->update(['portfolio_monthly_price' => 79.90]);
        $this->assertSame('39.90', (string) $existingSub->fresh()->amount);
    }

    public function test_admin_fee_exemption_cancels_live_asaas_subscription_and_blocks_new_subscriptions(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();
        $vendorUser = User::factory()->vendor()->create(['email' => 'exempt-sub@nossovoto.test']);
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'portfolio_grace_until' => now()->addDays(4),
        ]);

        $subscription = VendorSubscription::factory()->asaas()->pastDue()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $vendorUser->id,
            'gateway_subscription_id' => 'sub_exempt_cancel_1',
        ]);

        app(VendorFeeExemptionService::class)->syncExemptions(
            $profile,
            [VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO],
            null,
            'Parceiro convidado',
            $admin,
        );

        $this->assertTrue($subscription->fresh()->isCancelled());
        $this->assertNull($profile->fresh()->portfolio_grace_until);
        Queue::assertPushedOn(
            'payments',
            CancelVendorSubscriptionAtGatewayJob::class,
            fn (CancelVendorSubscriptionAtGatewayJob $job): bool => $job->gatewaySubscriptionId === 'sub_exempt_cancel_1',
        );

        $this->expectException(InvalidArgumentException::class);
        app(VendorSubscriptionService::class)->startSubscriptionCheckout($profile->fresh(), $vendorUser, [
            'name' => 'Exempt Vendor',
            'email' => 'exempt-sub@nossovoto.test',
            'document' => self::VALID_CPF,
        ]);
    }

    public function test_account_deletion_cancels_active_asaas_subscription_and_blocks_when_gateway_fails(): void
    {
        config([
            'services.payments.vendor_billing_driver' => 'asaas',
            'services.payments.asaas.api_key' => '$aact_test',
            'services.payments.asaas.base_url' => 'https://api-sandbox.asaas.com/v3',
        ]);

        $vendorUserFail = User::factory()->vendor()->create();
        $profileFail = VendorProfile::factory()->create(['user_id' => $vendorUserFail->id]);
        VendorSubscription::factory()->asaas()->active()->create([
            'vendor_profile_id' => $profileFail->id,
            'user_id' => $vendorUserFail->id,
            'gateway_subscription_id' => 'sub_del_fail',
        ]);

        Http::fake([
            'https://api-sandbox.asaas.com/v3/subscriptions/sub_del_fail' => Http::response(['errors' => [['description' => 'Timeout']]], 500),
            'https://api-sandbox.asaas.com/v3/subscriptions/sub_del_ok' => Http::response(['deleted' => true], 200),
        ]);

        // When Asaas fails, deletion MUST be blocked with a friendly message
        try {
            app(AccountDeletionService::class)->deleteAccount($vendorUserFail);
            $this->fail('Expected AccountDeletionBlockedException when remote cancellation fails.');
        } catch (AccountDeletionBlockedException $exception) {
            $this->assertStringContainsString('Não foi possível encerrar sua assinatura automática', $exception->getMessage());
        }
        $this->assertDatabaseHas('users', ['id' => $vendorUserFail->id]);
        $this->assertDatabaseHas('vendor_profiles', ['id' => $profileFail->id]);

        // When Asaas succeeds, subscription is cancelled before profile/user deletion
        $vendorUserOk = User::factory()->vendor()->create();
        $profileOk = VendorProfile::factory()->create(['user_id' => $vendorUserOk->id]);
        VendorSubscription::factory()->asaas()->active()->create([
            'vendor_profile_id' => $profileOk->id,
            'user_id' => $vendorUserOk->id,
            'gateway_subscription_id' => 'sub_del_ok',
        ]);

        app(AccountDeletionService::class)->deleteAccount($vendorUserOk);

        Http::assertSent(fn ($req) => $req->method() === 'DELETE' && str_ends_with($req->url(), '/subscriptions/sub_del_ok'));
        $this->assertDatabaseMissing('users', ['id' => $vendorUserOk->id]);
        $this->assertDatabaseMissing('vendor_profiles', ['id' => $profileOk->id]);
    }

    public function test_showcase_executes_zero_subscription_queries_and_modal_causes_zero_parent_requeries(): void
    {
        $nonVerified = VendorProfile::factory()->create([
            'business_name' => 'Fornecedor Comum Vitrine',
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
        ]);

        $showcaseQueries = [];
        DB::listen(static function ($query) use (&$showcaseQueries): void {
            $showcaseQueries[] = strtolower($query->sql);
        });

        $this->get(route('showcase.index'))
            ->assertOk()
            ->assertSee($nonVerified->business_name);

        $this->assertCount(
            0,
            array_filter($showcaseQueries, static fn (string $sql): bool => str_contains($sql, 'vendor_subscriptions')),
            'Showcase must not query vendor_subscriptions.',
        );
        $this->assertCount(
            0,
            array_filter($showcaseQueries, static fn (string $sql): bool => str_contains($sql, 'vendor_portfolio_items')),
            'Showcase must not query vendor_portfolio_items for non-verified vendors.',
        );

        // ModalHost opening/closing causes zero vendor_portfolio_items queries
        $vendorUser = User::factory()->vendor()->create();
        VendorProfile::factory()->create(['user_id' => $vendorUser->id]);
        $this->actingAs($vendorUser);

        $parent = Livewire::test(VendorPortfolioTab::class)->assertOk();
        $modalHost = Livewire::test(ModalHost::class);

        $modalQueries = [];
        DB::listen(static function ($query) use (&$modalQueries): void {
            $modalQueries[] = strtolower($query->sql);
        });

        $modalHost
            ->dispatch('open-modal', modal: 'vendor.verification-checkout', title: 'Assinar Perfil Verificado', maxWidth: 'lg')
            ->assertSee('Continuar para página segura de pagamento')
            ->dispatch('close-modal')
            ->assertDontSee('Continuar para página segura de pagamento');

        $this->assertCount(
            0,
            array_filter($modalQueries, static fn (string $sql): bool => str_contains($sql, 'vendor_portfolio_items')),
        );
        $parent->assertOk();
    }
}
