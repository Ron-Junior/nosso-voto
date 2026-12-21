<?php

namespace Tests\Feature\Vendor;

use App\Jobs\ProcessMercadoPagoWebhookJob;
use App\Jobs\ReconcilePendingPaymentsJob;
use App\Livewire\Ui\ModalHost;
use App\Livewire\Vendor\Modals\VendorVerificationCheckoutModal;
use App\Livewire\Vendor\VendorPortfolioTab;
use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Models\VendorVerificationOrder;
use App\Models\Wedding;
use App\Services\GiftWalletService;
use App\Services\Payments\MercadoPagoPaymentGateway;
use App\Services\VendorVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class VendorVerificationCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_CPF = '52998224725';

    public function test_vendor_can_checkout_via_simulated_pix_and_renew_cumulatively(): void
    {
        PlatformSetting::current()->update(['portfolio_monthly_price' => 49.90]);

        $vendorUser = User::factory()->vendor()->create(['email' => 'fornecedor-pix@nossovoto.test']);
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
        ]);

        $this->actingAs($vendorUser);

        Livewire::test(VendorVerificationCheckoutModal::class)
            ->call('generatePix')
            ->assertHasNoErrors()
            ->assertSee('Copiar código Pix')
            ->assertSee('Já paguei, verificar status')
            ->assertSee('Simular Pagamento Aprovado')
            ->call('confirmSimulatedPayment')
            ->assertDispatched('vendor-verification-updated')
            ->assertDispatched('toast')
            ->assertDispatched('close-modal');

        $order = VendorVerificationOrder::query()->where('vendor_profile_id', $profile->id)->firstOrFail();
        $this->assertTrue($order->isPaid());
        $this->assertSame(VendorVerificationOrder::METHOD_PIX, $order->payment_method);
        $this->assertSame(VendorVerificationOrder::PROVIDER_SIMULATED, $order->gateway_provider);
        $this->assertSame('49.90', (string) $order->amount);
        $this->assertSame(30, $order->plan_days);
        $this->assertNotNull($order->period_starts_at);
        $this->assertNotNull($order->period_ends_at);
        $this->assertArrayNotHasKey('pix_qr_code_base64', $order->toArray());

        $profile->refresh();
        $this->assertTrue($profile->hasActivePaidSubscription());
        $firstExpiry = $profile->portfolio_expires_at->copy();

        // Confirming again must be idempotent
        app(VendorVerificationService::class)->confirmOrder($order);
        $this->assertSame($firstExpiry->toDateTimeString(), $profile->fresh()->portfolio_expires_at->toDateTimeString());

        // Second purchase adds 30 days on top of active expiry
        Livewire::test(VendorVerificationCheckoutModal::class)
            ->call('generatePix')
            ->call('confirmSimulatedPayment')
            ->assertDispatched('close-modal');

        $profile->refresh();
        $this->assertSame(
            $firstExpiry->copy()->addDays(30)->toDateTimeString(),
            $profile->portfolio_expires_at->toDateTimeString(),
        );
        $this->assertSame(2, $profile->verificationOrders()->count());
    }

    public function test_vendor_can_checkout_via_simulated_card_1x_with_scenarios_and_pci_safe_validation(): void
    {
        PlatformSetting::current()->update(['portfolio_monthly_price' => 39.90]);

        $vendorUser = User::factory()->vendor()->create(['email' => 'fornecedor-card@nossovoto.test']);
        $profile = VendorProfile::factory()->create(['user_id' => $vendorUser->id]);

        $this->actingAs($vendorUser);

        // Forbidden raw card keys rejected
        Livewire::test(VendorVerificationCheckoutModal::class)
            ->call('submitCardPayment', [
                'card_number' => '4111111111114242',
                'cvv' => '123',
                'card_token' => 'tok_sim_abc123',
                'payer_email' => 'fornecedor-card@nossovoto.test',
                'payer_cpf' => self::VALID_CPF,
            ])
            ->assertHasErrors('cardToken');

        // Raw PAN as token rejected
        Livewire::test(VendorVerificationCheckoutModal::class)
            ->call('submitCardPayment', [
                'card_token' => '4111111111114242',
                'payer_email' => 'fornecedor-card@nossovoto.test',
                'payer_cpf' => self::VALID_CPF,
            ])
            ->assertHasErrors('cardToken');

        // Invalid CPF and email rejected
        Livewire::test(VendorVerificationCheckoutModal::class)
            ->call('submitCardPayment', [
                'card_token' => 'tok_sim_valid_001',
                'payer_email' => 'email-invalido',
                'payer_cpf' => '111.111.111-11',
            ])
            ->assertHasErrors(['payerEmail', 'payerCpf']);

        // Domain service enforces PCI-safe checks directly
        try {
            app(VendorVerificationService::class)->createCardOrder($profile, $vendorUser, [
                'card_token' => '4111222233334444',
                'payer_email' => 'fornecedor-card@nossovoto.test',
                'payer_cpf' => self::VALID_CPF,
            ]);
            $this->fail('Expected InvalidArgumentException for raw PAN.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        // Rejected scenario marks order as failed
        Livewire::test(VendorVerificationCheckoutModal::class)
            ->call('submitCardPayment', [
                'card_token' => 'tok_sim_rej_001',
                'card_brand' => 'visa',
                'card_last_four' => '4242',
                'payer_email' => 'fornecedor-card@nossovoto.test',
                'payer_cpf' => self::VALID_CPF,
                'simulated_scenario' => 'rejected',
            ])
            ->assertSee('Saldo ou limite insuficiente');

        $this->assertDatabaseHas('vendor_verification_orders', [
            'vendor_profile_id' => $profile->id,
            'payment_method' => VendorVerificationOrder::METHOD_CREDIT_CARD,
            'status' => VendorVerificationOrder::STATUS_FAILED,
        ]);
        $this->assertFalse($profile->fresh()->hasActivePaidSubscription());

        // Approved scenario confirms immediately
        Livewire::test(VendorVerificationCheckoutModal::class)
            ->call('submitCardPayment', [
                'card_token' => 'tok_sim_ok_001',
                'card_brand' => 'master',
                'card_last_four' => '5555',
                'payer_email' => 'fornecedor-card@nossovoto.test',
                'payer_cpf' => self::VALID_CPF,
                'simulated_scenario' => 'approved',
            ])
            ->assertDispatched('vendor-verification-updated')
            ->assertDispatched('close-modal');

        $paidOrder = VendorVerificationOrder::query()
            ->where('vendor_profile_id', $profile->id)
            ->where('status', VendorVerificationOrder::STATUS_PAID)
            ->firstOrFail();

        $this->assertSame('master', $paidOrder->card_brand);
        $this->assertSame('5555', $paidOrder->card_last_four);
        $this->assertTrue($profile->fresh()->hasActivePaidSubscription());
    }

    public function test_mercadopago_driver_sends_external_reference_idempotency_key_and_1x_installment(): void
    {
        config([
            'services.payments.vendor_billing_driver' => 'mercadopago',
            'services.payments.mercadopago.access_token' => 'TEST-ACCESS-TOKEN-VERIF',
            'services.payments.mercadopago.public_key' => 'TEST-PUBLIC-KEY-VERIF',
            'services.payments.mercadopago.base_url' => 'https://api.mercadopago.com',
        ]);

        PlatformSetting::current()->update(['portfolio_monthly_price' => 59.90]);

        $vendorUser = User::factory()->vendor()->create(['email' => 'mp-verif@nossovoto.test']);
        $profile = VendorProfile::factory()->create(['user_id' => $vendorUser->id]);

        $callCount = 0;

        Http::fake([
            'https://api.mercadopago.com/v1/payments' => function ($request) use (&$callCount) {
                $callCount++;
                $body = $request->data();

                if ($callCount === 1) {
                    $this->assertSame('pix', $body['payment_method_id']);
                    $this->assertStringStartsWith('vendor_verification:', $body['external_reference']);
                    $this->assertStringStartsWith('nossovoto-vendor-verif-pix-', $request->header('X-Idempotency-Key')[0] ?? '');

                    return Http::response([
                        'id' => 987654321,
                        'status' => 'pending',
                        'status_detail' => 'pending_waiting_transfer',
                        'transaction_amount' => 59.90,
                        'external_reference' => $body['external_reference'],
                        'point_of_interaction' => [
                            'transaction_data' => [
                                'qr_code' => '000201mp-pix-real-code',
                                'qr_code_base64' => 'iVBORw0KGgoAAAANSUhEUg==',
                            ],
                        ],
                    ], 201);
                }

                $this->assertSame(1, $body['installments']);
                $this->assertStringStartsWith('vendor_verification:', $body['external_reference']);
                $this->assertStringStartsWith('nossovoto-vendor-verif-card-', $request->header('X-Idempotency-Key')[0] ?? '');

                return Http::response([
                    'id' => 987654322,
                    'status' => 'approved',
                    'status_detail' => 'accredited',
                    'transaction_amount' => 59.90,
                    'installments' => 1,
                    'payment_method_id' => 'visa',
                    'card' => ['last_four_digits' => '4242'],
                    'external_reference' => $body['external_reference'],
                ], 201);
            },
        ]);

        $service = app(VendorVerificationService::class);

        $pixOrder = $service->createPixOrder($profile, $vendorUser, [
            'payer_email' => 'mp-verif@nossovoto.test',
        ]);
        $this->assertTrue($pixOrder->isPending());
        $this->assertSame('987654321', $pixOrder->gateway_transaction_id);
        $this->assertSame('000201mp-pix-real-code', $pixOrder->pix_qr_code);
        $this->assertSame('iVBORw0KGgoAAAANSUhEUg==', $pixOrder->pix_qr_code_base64);
        $this->assertSame(VendorVerificationOrder::PROVIDER_MERCADOPAGO, $pixOrder->gateway_provider);

        $cardOrder = $service->createCardOrder($profile, $vendorUser, [
            'card_token' => 'mp_tok_1234567890',
            'payer_email' => 'mp-verif@nossovoto.test',
            'payer_cpf' => self::VALID_CPF,
            'payment_method_id' => 'visa',
        ]);
        $this->assertTrue($cardOrder->isPaid());
        $this->assertSame('987654322', $cardOrder->gateway_transaction_id);
        $this->assertSame('visa', $cardOrder->card_brand);
        $this->assertSame('4242', $cardOrder->card_last_four);
        $this->assertTrue($profile->fresh()->hasActivePaidSubscription());
    }

    public function test_unified_webhook_routes_vendor_verification_with_hmac_and_idempotency_without_affecting_gifts(): void
    {
        $secret = 'mp-webhook-secret-xyz';
        config([
            'services.payments.mercadopago.access_token' => 'TEST-ACCESS-TOKEN-WEBHOOK',
            'services.payments.mercadopago.webhook_secret' => $secret,
            'services.payments.mercadopago.base_url' => 'https://api.mercadopago.com',
        ]);

        $profile = VendorProfile::factory()->create([
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
        ]);

        $order = VendorVerificationOrder::factory()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $profile->user_id,
            'gateway_provider' => VendorVerificationOrder::PROVIDER_MERCADOPAGO,
            'gateway_transaction_id' => '555001',
            'status' => VendorVerificationOrder::STATUS_PENDING,
            'amount' => 39.90,
            'plan_days' => 30,
        ]);

        // Also seed a GiftPurchase to ensure gift webhook routing remains intact
        $wedding = Wedding::factory()->create();
        $giftItem = GiftItem::factory()->create(['wedding_id' => $wedding->id, 'base_price' => 200.00, 'quota_total' => 5]);
        $giftPurchase = GiftPurchase::factory()->create([
            'wedding_id' => $wedding->id,
            'gift_item_id' => $giftItem->id,
            'gross_amount' => 200.00,
            'platform_fee_amount' => 10.00,
            'net_couple_amount' => 190.00,
            'gateway_provider' => GiftPurchase::PROVIDER_MERCADOPAGO,
            'gateway_transaction_id' => '777001',
            'status' => GiftPurchase::STATUS_PENDING,
        ]);

        Http::fake([
            'https://api.mercadopago.com/v1/payments/555001' => Http::response([
                'id' => 555001,
                'status' => 'approved',
                'status_detail' => 'accredited',
                'transaction_amount' => 39.90,
                'external_reference' => $order->externalReference(),
            ], 200),
            'https://api.mercadopago.com/v1/payments/777001' => Http::response([
                'id' => 777001,
                'status' => 'approved',
                'status_detail' => 'accredited',
                'transaction_amount' => 200.00,
                'external_reference' => (string) $giftPurchase->id,
            ], 200),
        ]);

        // Invalid signature is rejected with 401
        $this->postJson(
            route('api.webhooks.payments', ['provider' => 'mercadopago']),
            ['data' => ['id' => '555001']],
            ['x-signature' => 'ts=1700000000,v1=invalidhash'],
        )->assertUnauthorized();

        // Valid HMAC signature queues job and returns 202 Accepted (under sync test queue, confirms order)
        $ts = '1700000001';
        $requestId = 'req-verif-1';
        $sig = hash_hmac('sha256', "id:555001;request-id:{$requestId};ts:{$ts};", $secret);

        $this->postJson(
            route('api.webhooks.payments', ['provider' => 'mercadopago']),
            ['data' => ['id' => '555001']],
            [
                'x-request-id' => $requestId,
                'x-signature' => "ts={$ts},v1={$sig}",
            ],
        )->assertStatus(202)
            ->assertJsonPath('data.payment_id', '555001')
            ->assertJsonPath('data.queued', true);

        $firstExpiry = $profile->fresh()->portfolio_expires_at->copy();
        $this->assertTrue($order->fresh()->isPaid());
        $this->assertTrue($profile->fresh()->hasActivePaidSubscription());
        $this->assertTrue($giftPurchase->fresh()->isPending());

        // Redelivering the same webhook is strictly idempotent (does NOT add another 30 days)
        $this->postJson(
            route('api.webhooks.payments', ['provider' => 'mercadopago']),
            ['data' => ['id' => '555001']],
            [
                'x-request-id' => $requestId,
                'x-signature' => "ts={$ts},v1={$sig}",
            ],
        )->assertStatus(202)
            ->assertJsonPath('data.queued', true);

        $this->assertSame($firstExpiry->toDateTimeString(), $profile->fresh()->portfolio_expires_at->toDateTimeString());

        // Gift webhook still works cleanly
        $giftRequestId = 'req-gift-1';
        $giftSig = hash_hmac('sha256', "id:777001;request-id:{$giftRequestId};ts:{$ts};", $secret);

        $this->postJson(
            route('api.webhooks.payments', ['provider' => 'mercadopago']),
            ['data' => ['id' => '777001']],
            [
                'x-request-id' => $giftRequestId,
                'x-signature' => "ts={$ts},v1={$giftSig}",
            ],
        )->assertStatus(202)
            ->assertJsonPath('data.payment_id', '777001')
            ->assertJsonPath('data.queued', true);

        $this->assertTrue($giftPurchase->fresh()->isPaid());
    }

    public function test_zero_price_approves_immediately_with_audited_order(): void
    {
        PlatformSetting::current()->update(['portfolio_monthly_price' => 0.00]);

        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
        ]);

        $order = app(VendorVerificationService::class)->createPixOrder($profile, $vendorUser, [
            'payer_email' => $vendorUser->email,
        ]);

        $this->assertTrue($order->isPaid());
        $this->assertSame('0.00', (string) $order->amount);
        $this->assertSame(VendorVerificationOrder::PROVIDER_SIMULATED, $order->gateway_provider);
        $this->assertSame('free_plan', $order->gateway_status_detail);
        $this->assertTrue($profile->fresh()->hasActivePaidSubscription());
    }

    public function test_checkout_modal_enforces_authorization_ignores_untrusted_params_and_causes_zero_parent_requeries(): void
    {
        $couple = User::factory()->couple()->create();
        $this->actingAs($couple);

        Livewire::test(VendorVerificationCheckoutModal::class)->assertForbidden();

        $vendorUserA = User::factory()->vendor()->create();
        $profileA = VendorProfile::factory()->create(['user_id' => $vendorUserA->id]);

        $vendorUserB = User::factory()->vendor()->create();
        $profileB = VendorProfile::factory()->create(['user_id' => $vendorUserB->id]);

        $this->actingAs($vendorUserA);

        // Parent tab mounted first
        $parent = Livewire::test(VendorPortfolioTab::class)->assertOk();

        // Untrusted vendorProfileId in $params must be ignored (always resolved from Auth::user())
        $modalHost = Livewire::test(ModalHost::class);

        $modalQueries = [];
        DB::listen(static function ($query) use (&$modalQueries): void {
            $modalQueries[] = strtolower($query->sql);
        });

        $modalHost
            ->dispatch('open-modal', modal: 'vendor.verification-checkout', title: 'Assinar Perfil Verificado', params: ['vendorProfileId' => $profileB->id])
            ->assertSee($profileA->business_name)
            ->assertDontSee($profileB->business_name)
            ->dispatch('close-modal')
            ->assertDontSee('Gerar Pix QR Code');

        $portfolioQueries = array_filter(
            $modalQueries,
            static fn (string $sql): bool => str_contains($sql, 'vendor_portfolio_items'),
        );
        $this->assertCount(0, $portfolioQueries);

        $parent->assertOk();
    }

    public function test_exempt_vendor_cannot_create_duplicate_paid_verification_order(): void
    {
        $admin = User::factory()->admin()->create();
        $vendorUser = User::factory()->vendor()->create(['email' => 'isento-checkout@nossovoto.test']);
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
        ]);

        VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)->permanent()->create([
            'vendor_profile_id' => $profile->id,
            'granted_by_user_id' => $admin->id,
        ]);

        $service = app(VendorVerificationService::class);

        try {
            $service->createPixOrder($profile, $vendorUser);
            $this->fail('Expected InvalidArgumentException when creating Pix order for exempt vendor.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('isenção ativa', $exception->getMessage());
        }

        try {
            $service->createCardOrder($profile, $vendorUser, [
                'card_token' => 'tok_sim_exempt_01',
                'payer_email' => 'isento-checkout@nossovoto.test',
                'payer_cpf' => self::VALID_CPF,
            ]);
            $this->fail('Expected InvalidArgumentException when creating Card order for exempt vendor.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('isenção ativa', $exception->getMessage());
        }

        $this->actingAs($vendorUser);

        Livewire::test(VendorVerificationCheckoutModal::class)
            ->assertSee('Isento de cobrança pelo administrador')
            ->assertDontSee('Gerar Pix QR Code')
            ->call('generatePix')
            ->assertHasErrors('checkout')
            ->call('submitCardPayment', [
                'card_token' => 'tok_sim_exempt_02',
                'payer_email' => 'isento-checkout@nossovoto.test',
                'payer_cpf' => self::VALID_CPF,
            ])
            ->assertSee('isenção ativa');

        $this->assertDatabaseCount('vendor_verification_orders', 0);
    }

    public function test_vendor_verification_webhook_queues_on_payments_and_reconcile_job_handles_pending_and_expired_pix(): void
    {
        $secret = 'mp-verif-async-secret';
        config([
            'services.payments.mercadopago.access_token' => 'TEST-token-verif-async',
            'services.payments.mercadopago.webhook_secret' => $secret,
            'services.payments.mercadopago.base_url' => 'https://api.mercadopago.com',
        ]);

        $profile = VendorProfile::factory()->create([
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
        ]);

        $pendingOrder = VendorVerificationOrder::factory()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $profile->user_id,
            'payment_method' => VendorVerificationOrder::METHOD_PIX,
            'gateway_provider' => VendorVerificationOrder::PROVIDER_MERCADOPAGO,
            'gateway_transaction_id' => 'mp_verif_rec_1',
            'status' => VendorVerificationOrder::STATUS_PENDING,
            'created_at' => now()->subMinutes(15),
            'pix_expires_at' => now()->addMinutes(15),
        ]);

        $expiredOrder = VendorVerificationOrder::factory()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $profile->user_id,
            'payment_method' => VendorVerificationOrder::METHOD_PIX,
            'gateway_provider' => VendorVerificationOrder::PROVIDER_SIMULATED,
            'gateway_transaction_id' => 'sim_verif_exp_1',
            'status' => VendorVerificationOrder::STATUS_PENDING,
            'created_at' => now()->subHours(2),
            'pix_expires_at' => now()->subMinute(),
        ]);

        Http::fake([
            'https://api.mercadopago.com/v1/payments/mp_verif_rec_1' => Http::response([
                'id' => 'mp_verif_rec_1',
                'status' => 'approved',
                'status_detail' => 'accredited',
                'transaction_amount' => 39.90,
                'external_reference' => $pendingOrder->externalReference(),
            ], 200),
        ]);
        Queue::fake();

        $ts = '1700001001';
        $requestId = 'req-verif-async-1';
        $sig = hash_hmac('sha256', "id:888001;request-id:{$requestId};ts:{$ts};", $secret);

        $this->postJson(
            route('api.webhooks.payments', ['provider' => 'mercadopago']),
            ['data' => ['id' => '888001']],
            [
                'x-request-id' => $requestId,
                'x-signature' => "ts={$ts},v1={$sig}",
            ],
        )->assertStatus(202)
            ->assertJsonPath('data.payment_id', '888001')
            ->assertJsonPath('data.queued', true);

        Http::assertNothingSent();
        Queue::assertPushedOn(
            'payments',
            ProcessMercadoPagoWebhookJob::class,
            fn (ProcessMercadoPagoWebhookJob $job): bool => $job->paymentId === '888001',
        );

        (new ReconcilePendingPaymentsJob)->handle(
            app(MercadoPagoPaymentGateway::class),
            app(GiftWalletService::class),
            app(VendorVerificationService::class),
        );

        $this->assertTrue($pendingOrder->fresh()->isPaid());
        $this->assertTrue($profile->fresh()->hasActivePaidSubscription());

        $expiredOrder->refresh();
        $this->assertTrue($expiredOrder->isFailed());
        $this->assertSame('expired', $expiredOrder->gateway_status);
        $this->assertSame('pix_expired', $expiredOrder->gateway_status_detail);
    }
}
