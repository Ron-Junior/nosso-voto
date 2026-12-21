<?php

namespace Tests\Feature\Gifts;

use App\Exceptions\PaymentGatewayException;
use App\Jobs\ProcessMercadoPagoWebhookJob;
use App\Jobs\ReconcilePendingPaymentsJob;
use App\Livewire\Gifts\CoupleGiftsWallet;
use App\Livewire\Gifts\GiftCheckoutModal;
use App\Livewire\Gifts\PublicWeddingGifts;
use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\Wedding;
use App\Services\GiftWalletService;
use App\Services\Payments\InstallmentCalculator;
use App\Services\Payments\MercadoPagoPaymentGateway;
use App\Services\VendorVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class PublicGiftCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_TEST_CPF = '52998224725';

    public function test_welcome_page_and_public_gifts_never_expose_fee_or_pass_to_guest_copy(): void
    {
        PlatformSetting::current()->update(['platform_gift_fee_percent' => '4.99']);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('escolha quem paga a taxa')
            ->assertDontSee('repassar ou absorver a taxa');

        $wedding = Wedding::factory()->create([
            'slug' => 'beatriz-e-rafael',
            'partner_1_name' => 'Beatriz',
            'partner_2_name' => 'Rafael',
        ]);

        $gift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Passeio de Balão',
            'base_price' => 350.00,
            'quota_total' => 2,
            'quota_sold' => 0,
            'is_active' => true,
        ]);

        GiftItem::factory()->inactive()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Presente Pausado Oculto',
            'base_price' => 999.00,
        ]);

        // Public page must resolve at /casamento/{slug}, show exact gift price and never any fee terminology
        $this->assertSame(url('/casamento/beatriz-e-rafael'), $wedding->publicGiftsUrl());
        $this->get('/c/beatriz-e-rafael')->assertNotFound();

        $this->get(route('gifts.public', ['slug' => $wedding->slug]))
            ->assertOk()
            ->assertSee('Beatriz & Rafael')
            ->assertSee('Passeio de Balão')
            ->assertSee('350,00')
            ->assertDontSee('Presente Pausado Oculto')
            ->assertDontSee('taxa', false)
            ->assertDontSee('tarifa', false)
            ->assertDontSee('4,99%')
            ->assertDontSee('4.99%')
            ->assertDontSee('pass_to_guest');

        // Checkout modal and payment step also never show any fee
        Livewire::test(PublicWeddingGifts::class, ['slug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->assertDispatched('open-gift-checkout', giftItemId: $gift->id);

        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->assertDontSee('taxa', false)
            ->assertDontSee('4,99%')
            ->set('guest_name', 'Tia Helena')
            ->set('guest_email', 'helena@exemplo.com')
            ->set('guest_message', 'Sejam muito felizes!')
            ->set('payment_method', GiftPurchase::METHOD_PIX)
            ->call('startCheckout')
            ->assertHasNoErrors()
            ->assertSet('checkoutStep', 'payment')
            ->assertSee('350,00')
            ->assertDontSee('taxa', false)
            ->assertDontSee('tarifa', false)
            ->assertDontSee('4,99%');
    }

    public function test_automatic_fee_calculation_uses_platform_setting_without_charging_guest_extra(): void
    {
        $service = app(GiftWalletService::class);

        $breakdownDefault = $service->calculateBreakdown(200.00, 4.99);
        $this->assertSame(200.0, $breakdownDefault['gross_amount']);
        $this->assertSame(9.98, $breakdownDefault['platform_fee_amount']);
        $this->assertSame(190.02, $breakdownDefault['net_couple_amount']);
        $this->assertSame(Wedding::GIFT_FEE_MODE_ABSORB, $breakdownDefault['fee_mode']);

        $breakdownCustom = $service->calculateBreakdown(1000.00, 3.50);
        $this->assertSame(1000.0, $breakdownCustom['gross_amount']);
        $this->assertSame(35.0, $breakdownCustom['platform_fee_amount']);
        $this->assertSame(965.0, $breakdownCustom['net_couple_amount']);

        $breakdownZero = $service->calculateBreakdown(150.00, 0.00);
        $this->assertSame(150.0, $breakdownZero['gross_amount']);
        $this->assertSame(0.0, $breakdownZero['platform_fee_amount']);
        $this->assertSame(150.0, $breakdownZero['net_couple_amount']);
    }

    public function test_simulated_pix_and_1x_card_charge_exact_base_price_with_zero_interest(): void
    {
        PlatformSetting::current()->update([
            'platform_gift_fee_percent' => '4.99',
            'gift_card_max_installments' => 12,
            'gift_card_min_installment_amount' => '20.00',
            'gift_card_simulated_monthly_interest_percent' => '2.99',
        ]);
        config(['services.payments.driver' => 'simulated']);

        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'slug' => 'laura-e-thiago',
            'partner_1_name' => 'Laura',
            'partner_2_name' => 'Thiago',
            'gift_fee_acknowledged_at' => now(),
            'wallet_balance_available' => 0,
            'wallet_total_received' => 0,
        ]);

        $gift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Jantar Especial',
            'base_price' => 200.00,
            'quota_total' => 4,
            'quota_sold' => 0,
        ]);

        // 1) Pix checkout
        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->set('guest_name', 'Tio Paulo')
            ->set('guest_email', 'paulo@exemplo.com')
            ->set('guest_message', 'Felicidades ao casal!')
            ->set('payment_method', GiftPurchase::METHOD_PIX)
            ->call('startCheckout')
            ->assertSet('checkoutStep', 'payment')
            ->assertDontSee('taxa', false)
            ->call('confirmSimulatedPayment')
            ->assertSet('checkoutStep', 'confirmed')
            ->assertDispatched('gift-purchased')
            ->assertDontSee('9,98')
            ->assertDontSee('190,02');

        $pixPurchase = GiftPurchase::query()->where('guest_name', 'Tio Paulo')->firstOrFail();
        $this->assertSame(GiftPurchase::STATUS_PAID, $pixPurchase->status);
        $this->assertSame(1, $pixPurchase->installments);
        $this->assertSame('0.00', (string) $pixPurchase->installment_interest_amount);
        $this->assertSame('200.00', (string) $pixPurchase->buyer_total_amount);
        $this->assertNotNull($pixPurchase->pix_qr_code);

        // 2) 1x Credit Card checkout (zero interest)
        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->set('guest_name', 'Padrinho Marcos')
            ->set('guest_email', 'marcos@exemplo.com')
            ->set('guest_message', 'Aproveitem muito cada momento juntos!')
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->call('startCheckout')
            ->assertSet('checkoutStep', 'payment')
            ->call('submitCardPayment', [
                'card_token' => 'tok_sim_1x_valid',
                'installments' => 1,
                'payment_method_id' => 'visa',
                'card_brand' => 'visa',
                'card_last_four' => '4242',
                'payer_email' => 'marcos@exemplo.com',
                'payer_cpf' => self::VALID_TEST_CPF,
                'simulated_scenario' => 'approved',
            ])
            ->assertHasNoErrors()
            ->assertSet('checkoutStep', 'confirmed')
            ->assertSee('1x de R$ 200,00 sem juros')
            ->assertDontSee('taxa', false)
            ->assertDontSee('9,98')
            ->assertDontSee('190,02');

        $gift->refresh();
        $wedding->refresh();

        $this->assertSame(2, $gift->quota_sold);
        $this->assertSame('380.04', (string) $wedding->wallet_balance_available);
        $this->assertSame('380.04', (string) $wedding->wallet_total_received);

        $cardPurchase = GiftPurchase::query()->where('guest_name', 'Padrinho Marcos')->firstOrFail();
        $this->assertSame(GiftPurchase::STATUS_PAID, $cardPurchase->status);
        $this->assertSame(1, $cardPurchase->installments);
        $this->assertSame('0.00', (string) $cardPurchase->installment_interest_amount);
        $this->assertSame('200.00', (string) $cardPurchase->buyer_total_amount);
        $this->assertSame('200.00', (string) $cardPurchase->gross_amount);
        $this->assertSame('9.98', (string) $cardPurchase->platform_fee_amount);
        $this->assertSame('190.02', (string) $cardPurchase->net_couple_amount);
        $this->assertSame('visa', $cardPurchase->card_brand);
        $this->assertSame('4242', $cardPurchase->card_last_four);
    }

    public function test_installments_respect_limits_pass_interest_to_buyer_and_preserve_couple_net_on_base_price(): void
    {
        $settings = PlatformSetting::current();
        $settings->update([
            'platform_gift_fee_percent' => '5.00',
            'gift_card_max_installments' => 6,
            'gift_card_min_installment_amount' => '20.00',
            'gift_card_simulated_monthly_interest_percent' => '2.99',
        ]);
        config(['services.payments.driver' => 'simulated']);

        // Gift of R$ 50.00 with min installment R$ 20.00 allows up to 2x (50 / 3 < 20)
        $smallOptions = InstallmentCalculator::calculate(50.00, $settings->fresh());
        $this->assertCount(2, $smallOptions);
        $this->assertSame(2, InstallmentCalculator::maxEligibleInstallments(50.00, $settings->fresh()));

        $wedding = Wedding::factory()->create([
            'slug' => 'camila-e-pedro',
            'wallet_balance_available' => 0,
            'wallet_total_received' => 0,
        ]);

        $smallGift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Brinde Especial',
            'base_price' => 50.00,
            'quota_total' => 3,
            'quota_sold' => 0,
        ]);

        $largeGift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Lua de Mel Completa',
            'base_price' => 600.00,
            'quota_total' => 3,
            'quota_sold' => 0,
        ]);

        // Trying 3x on R$ 50.00 must be rejected
        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $smallGift->id)
            ->set('guest_name', 'Convidado Teste')
            ->set('guest_email', 'teste@exemplo.com')
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->call('startCheckout')
            ->call('submitCardPayment', [
                'card_token' => 'tok_sim_small_invalid',
                'installments' => 3,
                'payer_email' => 'teste@exemplo.com',
                'payer_cpf' => self::VALID_TEST_CPF,
            ])
            ->assertHasErrors(['installments']);

        // 6x on R$ 600.00 applies buyer interest while keeping platform fee and couple net strictly over R$ 600.00
        $expected6x = InstallmentCalculator::forInstallmentCount(600.00, 6, $settings->fresh());
        $this->assertNotNull($expected6x);
        $this->assertGreaterThan(600.00, $expected6x->totalAmount);
        $this->assertGreaterThan(0.0, $expected6x->interestAmount);

        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $largeGift->id)
            ->set('guest_name', 'Tia Clara')
            ->set('guest_email', 'clara@exemplo.com')
            ->set('guest_message', 'Aproveitem cada instante!')
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->call('startCheckout')
            ->call('submitCardPayment', [
                'card_token' => 'tok_sim_6x_valid',
                'installments' => 6,
                'payment_method_id' => 'master',
                'card_brand' => 'master',
                'card_last_four' => '8899',
                'payer_email' => 'clara@exemplo.com',
                'payer_cpf' => self::VALID_TEST_CPF,
                'simulated_scenario' => 'approved',
            ])
            ->assertHasNoErrors()
            ->assertSet('checkoutStep', 'confirmed')
            ->assertSee('6x de R$');

        $purchase = GiftPurchase::query()->where('gift_item_id', $largeGift->id)->firstOrFail();
        $this->assertSame(6, $purchase->installments);
        $this->assertSame(number_format($expected6x->installmentAmount, 2, '.', ''), (string) $purchase->installment_amount);
        $this->assertSame(number_format($expected6x->interestAmount, 2, '.', ''), (string) $purchase->installment_interest_amount);
        $this->assertSame(number_format($expected6x->totalAmount, 2, '.', ''), (string) $purchase->buyer_total_amount);

        // Couple net and platform fee remain exclusively calculated on base_price = 600.00 (5% = 30.00 -> net 570.00)
        $this->assertSame('600.00', (string) $purchase->gross_amount);
        $this->assertSame('30.00', (string) $purchase->platform_fee_amount);
        $this->assertSame('570.00', (string) $purchase->net_couple_amount);
        $this->assertSame('570.00', (string) $wedding->fresh()->wallet_balance_available);
    }

    public function test_pci_dss_rejects_raw_card_fields_and_never_binds_wire_model_to_card_inputs(): void
    {
        $wedding = Wedding::factory()->create(['slug' => 'pci-teste']);
        $gift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'base_price' => 250.00,
        ]);

        // Blade views must never use wire:model for card PAN, CVV, or expiry
        foreach ([
            resource_path('views/livewire/gifts/public-wedding-gifts.blade.php'),
            resource_path('views/livewire/gifts/gift-checkout-modal.blade.php'),
        ] as $viewPath) {
            $bladeContent = file_get_contents($viewPath);
            $this->assertIsString($bladeContent);
            $this->assertStringNotContainsString('wire:model="card_number"', $bladeContent);
            $this->assertStringNotContainsString('wire:model="cvv"', $bladeContent);
            $this->assertStringNotContainsString('wire:model="card_cvv"', $bladeContent);
            $this->assertStringNotContainsString('wire:model="card_expiry"', $bladeContent);
        }

        // Submitting forbidden raw PAN/CVV keys is rejected and persists zero rows
        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->set('guest_name', 'Convidado PCI')
            ->set('guest_email', 'pci@exemplo.com')
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->call('startCheckout')
            ->call('submitCardPayment', [
                'card_number' => '4111111111114242',
                'cvv' => '123',
                'card_token' => 'tok_sim_should_block',
                'installments' => 1,
                'payer_email' => 'pci@exemplo.com',
                'payer_cpf' => self::VALID_TEST_CPF,
            ])
            ->assertHasErrors(['card_token']);

        // Submitting raw 16-digit PAN inside card_token is also rejected
        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->set('guest_name', 'Convidado PCI')
            ->set('guest_email', 'pci@exemplo.com')
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->call('startCheckout')
            ->call('submitCardPayment', [
                'card_token' => '4111111111114242',
                'installments' => 1,
                'payer_email' => 'pci@exemplo.com',
                'payer_cpf' => self::VALID_TEST_CPF,
            ])
            ->assertHasErrors(['card_token']);

        $this->assertDatabaseCount('gift_purchases', 0);
    }

    public function test_simulated_in_process_and_rejected_scenarios_preserve_guest_details_and_allow_retry_or_pix(): void
    {
        config(['services.payments.driver' => 'simulated']);

        $wedding = Wedding::factory()->create([
            'slug' => 'julia-e-andre',
            'wallet_balance_available' => 0,
        ]);

        $gift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Passeio de Veleiro',
            'base_price' => 300.00,
            'quota_total' => 2,
            'quota_sold' => 0,
        ]);

        // 1) In-process keeps purchase pending without crediting wallet or consuming quota
        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->set('guest_name', 'Madrinha Sofia')
            ->set('guest_email', 'sofia@exemplo.com')
            ->set('guest_message', 'Um brinde ao amor!')
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->call('startCheckout')
            ->call('submitCardPayment', [
                'card_token' => 'tok_sim_in_process',
                'installments' => 2,
                'card_brand' => 'visa',
                'card_last_four' => '1111',
                'payer_email' => 'sofia@exemplo.com',
                'payer_cpf' => self::VALID_TEST_CPF,
                'simulated_scenario' => 'in_process',
            ])
            ->assertSet('checkoutStep', 'in_process')
            ->assertSee('Pagamento em análise pela operadora');

        $pendingPurchase = GiftPurchase::query()->where('guest_name', 'Madrinha Sofia')->firstOrFail();
        $this->assertSame(GiftPurchase::STATUS_PENDING, $pendingPurchase->status);
        $this->assertSame('in_process', $pendingPurchase->gateway_status);
        $this->assertSame(0, $gift->fresh()->quota_sold);
        $this->assertSame('0.00', (string) $wedding->fresh()->wallet_balance_available);

        // 2) Rejected marks failed without consuming quota and allows switching to Pix preserving name & message
        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->set('guest_name', 'Primo Lucas')
            ->set('guest_email', 'lucas@exemplo.com')
            ->set('guest_message', 'Muita felicidade para vocês dois!')
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->call('startCheckout')
            ->call('submitCardPayment', [
                'card_token' => 'tok_sim_rejected',
                'installments' => 3,
                'card_brand' => 'elo',
                'card_last_four' => '9999',
                'payer_email' => 'lucas@exemplo.com',
                'payer_cpf' => self::VALID_TEST_CPF,
                'simulated_scenario' => 'rejected',
            ])
            ->assertSet('checkoutStep', 'failed')
            ->assertSee('Saldo ou limite insuficiente no cartão')
            ->assertSet('guest_name', 'Primo Lucas')
            ->assertSet('guest_message', 'Muita felicidade para vocês dois!')
            ->call('retryCardPayment')
            ->assertSet('checkoutStep', 'payment')
            ->assertSet('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->assertSet('guest_name', 'Primo Lucas')
            ->assertSet('guest_message', 'Muita felicidade para vocês dois!')
            ->call('switchToPix')
            ->assertSet('checkoutStep', 'payment')
            ->assertSet('payment_method', GiftPurchase::METHOD_PIX)
            ->assertSet('guest_name', 'Primo Lucas')
            ->assertSet('guest_message', 'Muita felicidade para vocês dois!')
            ->call('confirmSimulatedPayment')
            ->assertSet('checkoutStep', 'confirmed');

        $failedAttempt = GiftPurchase::query()
            ->where('guest_name', 'Primo Lucas')
            ->where('status', GiftPurchase::STATUS_FAILED)
            ->firstOrFail();

        $this->assertSame('rejected', $failedAttempt->gateway_status);
        $this->assertSame('cc_rejected_insufficient_amount', $failedAttempt->gateway_status_detail);

        $paidPix = GiftPurchase::query()
            ->where('guest_name', 'Primo Lucas')
            ->where('status', GiftPurchase::STATUS_PAID)
            ->firstOrFail();

        $this->assertSame(GiftPurchase::METHOD_PIX, $paidPix->payment_method);
        $this->assertSame('Muita felicidade para vocês dois!', $paidPix->guest_message);
        $this->assertSame(1, $gift->fresh()->quota_sold);
    }

    public function test_mercadopago_gateway_handles_approved_in_process_webhook_rejected_and_pix_with_http_fake(): void
    {
        PlatformSetting::current()->update([
            'platform_gift_fee_percent' => '5.00',
            'gift_card_max_installments' => 12,
            'gift_card_min_installment_amount' => '20.00',
        ]);

        config([
            'services.payments.driver' => 'mercadopago',
            'services.payments.mercadopago.public_key' => 'TEST-public-key',
            'services.payments.mercadopago.access_token' => 'TEST-access-token',
            'services.payments.mercadopago.webhook_secret' => 'mp_hmac_secret',
            'services.payments.mercadopago.base_url' => 'https://api.mercadopago.com',
        ]);

        $wedding = Wedding::factory()->create([
            'slug' => 'mp-casamento',
            'wallet_balance_available' => 0,
            'wallet_total_received' => 0,
        ]);

        $gift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Fundo Lua de Mel',
            'base_price' => 300.00,
            'quota_total' => 5,
            'quota_sold' => 0,
        ]);

        Http::fake([
            'https://api.mercadopago.com/v1/payments/99887702' => Http::response([
                'id' => 99887702,
                'status' => 'approved',
                'status_detail' => 'accredited',
                'transaction_amount' => 300.00,
                'installments' => 2,
                'payment_method_id' => 'master',
                'card' => ['last_four_digits' => '1234'],
                'transaction_details' => [
                    'installment_amount' => 157.50,
                    'total_paid_amount' => 315.00,
                ],
            ], 200),
            'https://api.mercadopago.com/v1/payments' => function (HttpClientRequest $request) {
                $payload = $request->data();

                if (($payload['payment_method_id'] ?? null) === 'pix') {
                    return Http::response([
                        'id' => 99887704,
                        'status' => 'pending',
                        'status_detail' => 'pending_waiting_transfer',
                        'transaction_amount' => 300.00,
                        'payment_method_id' => 'pix',
                        'point_of_interaction' => [
                            'transaction_data' => [
                                'qr_code' => '00020101021226870014br.gov.bcb.pixMPQR123',
                                'qr_code_base64' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
                            ],
                        ],
                    ], 201);
                }

                return match ($payload['token'] ?? null) {
                    'mp_tok_in_process_123' => Http::response([
                        'id' => 99887702,
                        'status' => 'in_process',
                        'status_detail' => 'pending_contingency',
                        'transaction_amount' => 300.00,
                        'installments' => 2,
                        'payment_method_id' => 'master',
                        'card' => ['last_four_digits' => '1234'],
                        'transaction_details' => [
                            'installment_amount' => 157.50,
                            'total_paid_amount' => 315.00,
                        ],
                    ], 201),
                    'mp_tok_rejected_123' => Http::response([
                        'id' => 99887703,
                        'status' => 'rejected',
                        'status_detail' => 'cc_rejected_insufficient_amount',
                        'transaction_amount' => 300.00,
                        'installments' => 1,
                        'payment_method_id' => 'visa',
                        'card' => ['last_four_digits' => '0000'],
                    ], 201),
                    default => Http::response([
                        'id' => 99887701,
                        'status' => 'approved',
                        'status_detail' => 'accredited',
                        'transaction_amount' => 300.00,
                        'installments' => 3,
                        'payment_method_id' => 'visa',
                        'card' => ['last_four_digits' => '5544'],
                        'transaction_details' => [
                            'installment_amount' => 108.50,
                            'total_paid_amount' => 325.50,
                        ],
                    ], 201),
                };
            },
        ]);

        // A) Immediate approval in 3x with buyer interest
        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->set('guest_name', 'Convidada MP Aprovado')
            ->set('guest_email', 'aprovado@exemplo.com')
            ->set('guest_message', 'Parabéns!')
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->call('startCheckout')
            ->call('submitCardPayment', [
                'card_token' => 'mp_tok_approved_123',
                'installments' => 3,
                'payment_method_id' => 'visa',
                'issuer_id' => '1',
                'payer_email' => 'aprovado@exemplo.com',
                'payer_cpf' => self::VALID_TEST_CPF,
            ])
            ->assertHasNoErrors()
            ->assertSet('checkoutStep', 'confirmed')
            ->assertSee('3x de R$ 108,50')
            ->assertSee('325,50')
            ->assertSee('5544');

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'https://api.mercadopago.com/v1/payments'
                && $request->hasHeader('X-Idempotency-Key')
                && (float) $request['transaction_amount'] === 300.0
                && (int) $request['installments'] === 3
                && $request['token'] === 'mp_tok_approved_123';
        });

        $approvedPurchase = GiftPurchase::query()->where('gateway_transaction_id', '99887701')->firstOrFail();
        $this->assertSame(GiftPurchase::STATUS_PAID, $approvedPurchase->status);
        $this->assertSame('300.00', (string) $approvedPurchase->gross_amount);
        $this->assertSame('15.00', (string) $approvedPurchase->platform_fee_amount);
        $this->assertSame('285.00', (string) $approvedPurchase->net_couple_amount);
        $this->assertSame('25.50', (string) $approvedPurchase->installment_interest_amount);
        $this->assertSame('325.50', (string) $approvedPurchase->buyer_total_amount);
        $this->assertSame(1, $gift->fresh()->quota_sold);
        $this->assertSame('285.00', (string) $wedding->fresh()->wallet_balance_available);

        // B) Async analysis: in_process -> official webhook GET /v1/payments/{id} approved
        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->set('guest_name', 'Convidada MP Analise')
            ->set('guest_email', 'analise@exemplo.com')
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->call('startCheckout')
            ->call('submitCardPayment', [
                'card_token' => 'mp_tok_in_process_123',
                'installments' => 2,
                'payment_method_id' => 'master',
                'payer_email' => 'analise@exemplo.com',
                'payer_cpf' => self::VALID_TEST_CPF,
            ])
            ->assertSet('checkoutStep', 'in_process');

        $inProcessPurchase = GiftPurchase::query()->where('gateway_transaction_id', '99887702')->firstOrFail();
        $this->assertSame(GiftPurchase::STATUS_PENDING, $inProcessPurchase->status);
        $this->assertSame(1, $gift->fresh()->quota_sold);

        $ts = '1733930000';
        $requestId = 'req-mp-001';
        $validHmac = hash_hmac('sha256', "id:99887702;request-id:{$requestId};ts:{$ts};", 'mp_hmac_secret');

        // Invalid x-signature returns 401
        $this->postJson('/api/v1/webhooks/payments/mercadopago?data.id=99887702', [
            'action' => 'payment.updated',
            'data' => ['id' => '99887702'],
        ], [
            'x-request-id' => $requestId,
            'x-signature' => "ts={$ts},v1=deadbeef",
        ])->assertUnauthorized();

        // Valid x-signature queues job and returns 202 Accepted (under sync test queue, job executes idempotently)
        $this->postJson('/api/v1/webhooks/payments/mercadopago?data.id=99887702', [
            'action' => 'payment.updated',
            'data' => ['id' => '99887702'],
        ], [
            'x-request-id' => $requestId,
            'x-signature' => "ts={$ts},v1={$validHmac}",
        ])
            ->assertStatus(202)
            ->assertJsonPath('data.payment_id', '99887702')
            ->assertJsonPath('data.queued', true);

        // Idempotent replay does not double-credit
        $this->postJson('/api/v1/webhooks/payments/mercadopago?data.id=99887702', [
            'action' => 'payment.updated',
            'data' => ['id' => '99887702'],
        ], [
            'x-request-id' => $requestId,
            'x-signature' => "ts={$ts},v1={$validHmac}",
        ])->assertStatus(202);

        $this->assertSame(2, $gift->fresh()->quota_sold);
        $this->assertSame('570.00', (string) $wedding->fresh()->wallet_balance_available);

        // C) Rejected card marks failed without consuming quota
        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->set('guest_name', 'Convidado Recusado')
            ->set('guest_email', 'recusado@exemplo.com')
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->call('startCheckout')
            ->call('submitCardPayment', [
                'card_token' => 'mp_tok_rejected_123',
                'installments' => 1,
                'payment_method_id' => 'visa',
                'payer_email' => 'recusado@exemplo.com',
                'payer_cpf' => self::VALID_TEST_CPF,
            ])
            ->assertSet('checkoutStep', 'failed')
            ->assertSee('Saldo ou limite insuficiente no cartão');

        $rejectedPurchase = GiftPurchase::query()->where('gateway_transaction_id', '99887703')->firstOrFail();
        $this->assertSame(GiftPurchase::STATUS_FAILED, $rejectedPurchase->status);
        $this->assertSame('cc_rejected_insufficient_amount', $rejectedPurchase->gateway_status_detail);
        $this->assertSame(2, $gift->fresh()->quota_sold);

        // D) Pix with QR Code & Copia e Cola
        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->set('guest_name', 'Convidada Pix MP')
            ->set('guest_email', 'pixmp@exemplo.com')
            ->set('payment_method', GiftPurchase::METHOD_PIX)
            ->call('startCheckout')
            ->assertSet('checkoutStep', 'payment')
            ->assertSee('00020101021226870014br.gov.bcb.pixMPQR123')
            ->assertSee('data:image/png;base64,iVBORw0KGgoAAAANSUhEUg');

        $pixMpPurchase = GiftPurchase::query()->where('gateway_transaction_id', '99887704')->firstOrFail();
        $this->assertSame('00020101021226870014br.gov.bcb.pixMPQR123', $pixMpPurchase->pix_qr_code);
        $this->assertNotNull($pixMpPurchase->pix_qr_code_base64);
    }

    public function test_couple_wallet_wall_never_exposes_payment_method_installments_card_details_or_failed_attempts(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'gift_fee_acknowledged_at' => now(),
            'wallet_balance_available' => 570.00,
            'wallet_total_received' => 570.00,
        ]);

        $gift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Jantar em Veneza',
            'base_price' => 600.00,
            'quota_total' => 2,
            'quota_sold' => 1,
        ]);

        GiftPurchase::factory()->paid()->create([
            'wedding_id' => $wedding->id,
            'gift_item_id' => $gift->id,
            'guest_name' => 'Tia Beatriz',
            'guest_message' => 'Curtam muito Veneza!',
            'payment_method' => GiftPurchase::METHOD_CREDIT_CARD,
            'installments' => 6,
            'installment_amount' => 110.75,
            'installment_interest_amount' => 64.50,
            'buyer_total_amount' => 664.50,
            'card_brand' => 'visa',
            'card_last_four' => '4242',
            'gross_amount' => 600.00,
            'platform_fee_amount' => 30.00,
            'net_couple_amount' => 570.00,
            'fee_percent_snapshot' => 5.00,
        ]);

        GiftPurchase::factory()->failed()->create([
            'wedding_id' => $wedding->id,
            'gift_item_id' => $gift->id,
            'guest_name' => 'Tentativa Recusada Oculta',
            'guest_message' => 'Nao deve aparecer',
        ]);

        $this->actingAs($couple);

        Livewire::test(CoupleGiftsWallet::class)
            ->assertSee('Tia Beatriz')
            ->assertSee('Curtam muito Veneza!')
            ->assertSee('600,00')
            ->assertSee('30,00')
            ->assertSee('570,00')
            ->assertDontSee('Cartão de Crédito')
            ->assertDontSee('6x')
            ->assertDontSee('parcelas', false)
            ->assertDontSee('664,50')
            ->assertDontSee('visa', false)
            ->assertDontSee('4242')
            ->assertDontSee('Tentativa Recusada Oculta');
    }

    public function test_payment_webhooks_confirm_asaas_and_mercadopago_idempotently_and_validate_secrets(): void
    {
        config([
            'services.payments.asaas.webhook_token' => 'asaas_secret_123',
            'services.payments.mercadopago.webhook_secret' => 'mp_secret_456',
            'services.payments.mercadopago.access_token' => null,
        ]);

        $wedding = Wedding::factory()->create([
            'wallet_balance_available' => 0,
            'wallet_total_received' => 0,
        ]);

        $gift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'base_price' => 400.00,
            'quota_total' => 5,
            'quota_sold' => 0,
        ]);

        $service = app(GiftWalletService::class);
        PlatformSetting::current()->update(['platform_gift_fee_percent' => '5.00']);

        $asaasPurchase = $service->createPendingPurchase($wedding, $gift, [
            'guest_name' => 'Convidada Ana',
            'payment_method' => GiftPurchase::METHOD_PIX,
            'gateway_provider' => GiftPurchase::PROVIDER_ASAAS,
            'gateway_transaction_id' => 'asaas_pay_001',
        ]);

        // Wrong secret rejected with 401
        $this->postJson('/api/v1/webhooks/payments/asaas', [
            'event' => 'PAYMENT_RECEIVED',
            'payment' => ['id' => 'asaas_pay_001'],
        ], ['asaas-access-token' => 'wrong'])
            ->assertUnauthorized();

        // Valid Asaas webhook confirms and credits net R$ 380.00 (400 - 5%)
        $this->postJson('/api/v1/webhooks/payments/asaas', [
            'event' => 'PAYMENT_RECEIVED',
            'payment' => ['id' => 'asaas_pay_001', 'status' => 'RECEIVED'],
        ], ['asaas-access-token' => 'asaas_secret_123'])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.quota_sold', 1);

        // Idempotent replay does not double-credit
        $this->postJson('/api/v1/webhooks/payments/asaas', [
            'event' => 'PAYMENT_CONFIRMED',
            'payment' => ['id' => 'asaas_pay_001', 'status' => 'CONFIRMED'],
        ], ['asaas-access-token' => 'asaas_secret_123'])
            ->assertOk();

        $gift->refresh();
        $wedding->refresh();
        $this->assertSame(1, $gift->quota_sold);
        $this->assertSame('380.00', (string) $wedding->wallet_balance_available);
        $this->assertSame('380.00', (string) $wedding->wallet_total_received);

        // Mercado Pago pending event returns 202 without confirming, approved confirms
        $mpPurchase = $service->createPendingPurchase($wedding, $gift, [
            'guest_name' => 'Convidado Bruno',
            'payment_method' => GiftPurchase::METHOD_CREDIT_CARD,
            'gateway_provider' => GiftPurchase::PROVIDER_MERCADOPAGO,
            'gateway_transaction_id' => 'mp_pay_002',
        ]);

        $this->postJson('/api/v1/webhooks/payments/mercadopago', [
            'action' => 'payment.created',
            'data' => ['id' => 'mp_pay_002', 'status' => 'pending'],
        ], ['x-webhook-secret' => 'mp_secret_456'])
            ->assertStatus(202);

        $this->assertSame(GiftPurchase::STATUS_PENDING, $mpPurchase->fresh()->status);

        $this->postJson('/api/v1/webhooks/payments/mercadopago', [
            'action' => 'payment.updated',
            'data' => ['id' => 'mp_pay_002', 'status' => 'approved'],
        ], ['x-webhook-secret' => 'mp_secret_456'])
            ->assertOk()
            ->assertJsonPath('data.quota_sold', 2);

        $this->assertSame('760.00', (string) $wedding->fresh()->wallet_balance_available);
    }

    public function test_sold_out_gift_cannot_be_purchased_or_confirmed(): void
    {
        $wedding = Wedding::factory()->create();
        $soldOutGift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Presente Última Cota',
            'base_price' => 100.00,
            'quota_total' => 1,
            'quota_sold' => 1,
            'is_active' => true,
        ]);

        // Public UI blocks opening checkout on sold-out gift
        Livewire::test(PublicWeddingGifts::class, ['slug' => $wedding->slug])
            ->assertSee('Presente Esgotado')
            ->call('openCheckout', $soldOutGift->id)
            ->assertNotDispatched('open-gift-checkout')
            ->assertDispatched('toast');

        Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $soldOutGift->id)
            ->assertSet('showCheckoutModal', false)
            ->assertDispatched('toast');

        // Race condition: a pending purchase created before quota ran out cannot be confirmed once sold out
        $orphanPending = GiftPurchase::factory()->create([
            'wedding_id' => $wedding->id,
            'gift_item_id' => $soldOutGift->id,
            'gateway_provider' => GiftPurchase::PROVIDER_ASAAS,
            'gateway_transaction_id' => 'pay_race_sold_out',
            'status' => GiftPurchase::STATUS_PENDING,
        ]);

        config(['services.payments.asaas.webhook_token' => null]);

        $this->postJson('/api/v1/webhooks/payments/asaas', [
            'event' => 'PAYMENT_RECEIVED',
            'payment' => ['id' => 'pay_race_sold_out'],
        ])->assertStatus(409);

        $this->assertSame(GiftPurchase::STATUS_PENDING, $orphanPending->fresh()->status);
        $this->assertSame(1, $soldOutGift->fresh()->quota_sold);
        $this->assertSame('0.00', (string) $wedding->fresh()->wallet_balance_available);
    }

    public function test_gift_checkout_modal_toggles_payment_and_installments_without_full_catalog_queries(): void
    {
        config(['services.payments.driver' => 'simulated']);

        $wedding = Wedding::factory()->create(['slug' => 'reg-checkout-modal']);
        $targetGift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Passeio Especial',
            'base_price' => 400.00,
            'quota_total' => 3,
            'quota_sold' => 0,
            'is_active' => true,
        ]);
        GiftItem::factory()->count(4)->create([
            'wedding_id' => $wedding->id,
            'is_active' => true,
        ]);

        $modal = Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
            ->call('openCheckout', $targetGift->id);

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $modal
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->set('guest_name', 'Convidada Clara')
            ->set('guest_email', 'clara@exemplo.com')
            ->call('startCheckout')
            ->set('selected_installments', 3);

        $fullCatalogQueries = array_filter(
            $queries,
            fn (string $sql): bool => str_contains($sql, 'from "gift_items"')
                && ! str_contains($sql, '"gift_items"."id" = ?')
        );

        $this->assertCount(0, $fullCatalogQueries);
    }

    public function test_official_mercadopago_webhook_enqueues_job_and_handles_gateway_errors_and_quota_exhaustion(): void
    {
        config([
            'services.payments.mercadopago.access_token' => 'TEST-token-async',
            'services.payments.mercadopago.webhook_secret' => 'mp_async_secret',
            'services.payments.mercadopago.base_url' => 'https://api.mercadopago.com',
        ]);

        Http::fake([
            'https://api.mercadopago.com/v1/payments/500999' => Http::response(['message' => 'Internal error'], 500),
            'https://api.mercadopago.com/v1/payments/600999' => Http::response([
                'id' => 600999,
                'status' => 'approved',
                'status_detail' => 'accredited',
                'transaction_amount' => 100.00,
                'external_reference' => '99999999',
            ], 200),
        ]);
        Queue::fake();

        $ts = '1733930500';
        $requestId = 'req-async-mp-1';
        $hmac = hash_hmac('sha256', "id:445566;request-id:{$requestId};ts:{$ts};", 'mp_async_secret');

        $this->postJson('/api/v1/webhooks/payments/mercadopago?data.id=445566', [
            'data' => ['id' => '445566'],
        ], [
            'x-request-id' => $requestId,
            'x-signature' => "ts={$ts},v1={$hmac}",
        ])
            ->assertStatus(202)
            ->assertJsonPath('data.payment_id', '445566')
            ->assertJsonPath('data.queued', true);

        Http::assertNothingSent();
        Queue::assertPushedOn(
            'payments',
            ProcessMercadoPagoWebhookJob::class,
            fn (ProcessMercadoPagoWebhookJob $job): bool => $job->paymentId === '445566',
        );

        // Transient gateway 500 error MUST propagate so queue worker retries with backoff
        $thrown = false;
        try {
            (new ProcessMercadoPagoWebhookJob('500999'))->handle(
                app(MercadoPagoPaymentGateway::class),
                app(GiftWalletService::class),
                app(VendorVerificationService::class),
            );
        } catch (PaymentGatewayException) {
            $thrown = true;
        }
        $this->assertTrue($thrown, 'PaymentGatewayException must bubble up for job retry.');

        // Exhausted quota is a domain-final conflict: logged as warning and NOT rethrown
        $wedding = Wedding::factory()->create(['wallet_balance_available' => 0]);
        $soldOutGift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'base_price' => 100.00,
            'quota_total' => 1,
            'quota_sold' => 1,
        ]);
        GiftPurchase::factory()->create([
            'wedding_id' => $wedding->id,
            'gift_item_id' => $soldOutGift->id,
            'gateway_provider' => GiftPurchase::PROVIDER_MERCADOPAGO,
            'gateway_transaction_id' => '600999',
            'status' => GiftPurchase::STATUS_PENDING,
        ]);

        Log::spy();

        (new ProcessMercadoPagoWebhookJob('600999'))->handle(
            app(MercadoPagoPaymentGateway::class),
            app(GiftWalletService::class),
            app(VendorVerificationService::class),
        );

        Log::shouldHaveReceived('warning')->once();
        $this->assertSame('0.00', (string) $wedding->fresh()->wallet_balance_available);
    }

    public function test_reconcile_pending_payments_job_reconciles_gift_purchases_and_expires_old_pix(): void
    {
        config([
            'services.payments.mercadopago.access_token' => 'TEST-token-rec-gift',
            'services.payments.mercadopago.base_url' => 'https://api.mercadopago.com',
        ]);

        $wedding = Wedding::factory()->create(['wallet_balance_available' => 0, 'wallet_total_received' => 0]);
        $gift = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'base_price' => 200.00,
            'quota_total' => 5,
            'quota_sold' => 0,
        ]);

        $pendingApproved = GiftPurchase::factory()->create([
            'wedding_id' => $wedding->id,
            'gift_item_id' => $gift->id,
            'payment_method' => GiftPurchase::METHOD_CREDIT_CARD,
            'gateway_provider' => GiftPurchase::PROVIDER_MERCADOPAGO,
            'gateway_transaction_id' => 'mp_rec_gift_ok',
            'gross_amount' => 200.00,
            'platform_fee_amount' => 10.00,
            'net_couple_amount' => 190.00,
            'status' => GiftPurchase::STATUS_PENDING,
            'created_at' => now()->subMinutes(20),
        ]);

        $expiredPix = GiftPurchase::factory()->create([
            'wedding_id' => $wedding->id,
            'gift_item_id' => $gift->id,
            'payment_method' => GiftPurchase::METHOD_PIX,
            'gateway_provider' => GiftPurchase::PROVIDER_SIMULATED,
            'gateway_transaction_id' => 'sim_pix_old',
            'status' => GiftPurchase::STATUS_PENDING,
            'created_at' => now()->subHours(26),
        ]);

        Http::fake([
            'https://api.mercadopago.com/v1/payments/mp_rec_gift_ok' => Http::response([
                'id' => 'mp_rec_gift_ok',
                'status' => 'approved',
                'status_detail' => 'accredited',
                'transaction_amount' => 200.00,
                'external_reference' => (string) $pendingApproved->id,
            ], 200),
        ]);

        (new ReconcilePendingPaymentsJob)->handle(
            app(MercadoPagoPaymentGateway::class),
            app(GiftWalletService::class),
            app(VendorVerificationService::class),
        );

        $this->assertTrue($pendingApproved->fresh()->isPaid());
        $this->assertSame('190.00', (string) $wedding->fresh()->wallet_balance_available);
        $this->assertSame(1, $gift->fresh()->quota_sold);

        $expiredPix->refresh();
        $this->assertTrue($expiredPix->isFailed());
        $this->assertSame('expired', $expiredPix->gateway_status);
        $this->assertSame('pix_expired', $expiredPix->gateway_status_detail);
    }
}
