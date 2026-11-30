<?php

namespace Tests\Feature\Gifts;

use App\Livewire\Gifts\CoupleGiftsWallet;
use App\Livewire\Gifts\PublicWeddingGifts;
use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\Wedding;
use App\Services\GiftWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PublicGiftCheckoutTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_simulated_checkout_credits_net_amount_increments_quota_and_shows_message_on_couple_wall(): void
    {
        PlatformSetting::current()->update(['platform_gift_fee_percent' => '4.99']);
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
            'quota_total' => 2,
            'quota_sold' => 0,
        ]);

        Livewire::test(PublicWeddingGifts::class, ['slug' => $wedding->slug])
            ->call('openCheckout', $gift->id)
            ->set('guest_name', 'Padrinho Marcos')
            ->set('guest_email', 'marcos@exemplo.com')
            ->set('guest_message', 'Aproveitem muito cada momento juntos!')
            ->set('payment_method', GiftPurchase::METHOD_CREDIT_CARD)
            ->call('startCheckout')
            ->assertSet('checkoutStep', 'payment')
            ->call('confirmSimulatedPayment')
            ->assertSet('checkoutStep', 'confirmed')
            ->assertDontSee('taxa', false)
            ->assertDontSee('9,98')
            ->assertDontSee('190,02');

        $gift->refresh();
        $wedding->refresh();

        $this->assertSame(1, $gift->quota_sold);
        $this->assertSame('190.02', (string) $wedding->wallet_balance_available);
        $this->assertSame('190.02', (string) $wedding->wallet_total_received);

        $purchase = GiftPurchase::query()->where('gift_item_id', $gift->id)->firstOrFail();
        $this->assertSame(GiftPurchase::STATUS_PAID, $purchase->status);
        $this->assertSame('200.00', (string) $purchase->gross_amount);
        $this->assertSame('9.98', (string) $purchase->platform_fee_amount);
        $this->assertSame('190.02', (string) $purchase->net_couple_amount);
        $this->assertSame(Wedding::GIFT_FEE_MODE_ABSORB, $purchase->fee_mode_snapshot);
        $this->assertSame('4.99', (string) $purchase->fee_percent_snapshot);

        // Couple sees guest message and received value on /presentes, without payment method or installments
        $this->actingAs($couple);

        Livewire::test(CoupleGiftsWallet::class)
            ->assertSee('Padrinho Marcos')
            ->assertSee('Aproveitem muito cada momento juntos!')
            ->assertSee('200,00')
            ->assertSee('9,98')
            ->assertSee('190,02')
            ->assertDontSee('Cartão de Crédito');
    }

    public function test_payment_webhooks_confirm_asaas_and_mercadopago_idempotently_and_validate_secrets(): void
    {
        config([
            'services.payments.asaas.webhook_token' => 'asaas_secret_123',
            'services.payments.mercadopago.webhook_secret' => 'mp_secret_456',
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
}
