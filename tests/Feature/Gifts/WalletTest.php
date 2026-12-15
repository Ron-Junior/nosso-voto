<?php

namespace Tests\Feature\Gifts;

use App\Livewire\Admin\WithdrawalsQueue;
use App\Livewire\Gifts\CoupleGiftsWallet;
use App\Livewire\Gifts\Modals\GiftItemModal;
use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\WalletWithdrawal;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_gifts_wallet_route_is_accessible_only_by_couple_and_admin(): void
    {
        $this->get('/presentes')->assertRedirect('/login');

        $vendor = User::factory()->vendor()->create();
        $this->actingAs($vendor)->get('/presentes')->assertForbidden();

        $couple = User::factory()->couple()->create(['name' => 'Clara & Diego']);
        $this->actingAs($couple)
            ->get('/presentes')
            ->assertOk()
            ->assertSee('Lista de Presentes & Carteira Pix')
            ->assertSee('Transparência sobre a Taxa Automática')
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades');

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/presentes')->assertOk();
    }

    public function test_couple_must_acknowledge_automatic_fee_and_sees_live_net_simulation(): void
    {
        PlatformSetting::current()->update(['platform_gift_fee_percent' => '4.99']);

        $couple = User::factory()->couple()->create(['name' => 'Julia & Caio']);
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'partner_1_name' => 'Julia',
            'partner_2_name' => 'Caio',
            'gift_fee_acknowledged_at' => null,
        ]);

        $this->actingAs($couple);

        // Trying to save a gift before acknowledging fee fails validation
        Livewire::test(CoupleGiftsWallet::class)
            ->assertSee('4,99%')
            ->assertSee('nunca é exibida nem cobrada do convidado');

        Livewire::test(GiftItemModal::class)
            ->set('title', 'Jantar em Paris')
            ->set('base_price', '200.00')
            ->set('quota_total', 3)
            ->assertSee('200,00')
            ->assertSee('9,98')
            ->assertSee('190,02')
            ->call('save')
            ->assertHasErrors(['feeAcknowledgedCheckbox']);

        $this->assertDatabaseCount('gift_items', 0);

        // Explicit acknowledgment via card form unlocks gift creation
        Livewire::test(CoupleGiftsWallet::class)
            ->set('feeAcknowledgedCheckbox', true)
            ->call('acknowledgeGiftFee')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $this->assertNotNull($wedding->fresh()->gift_fee_acknowledged_at);
        $this->assertSame(Wedding::GIFT_FEE_MODE_ABSORB, $wedding->fresh()->gift_fee_mode);

        // Now creating the gift succeeds
        Livewire::test(GiftItemModal::class)
            ->set('title', 'Jantar em Paris')
            ->set('category', GiftItem::CATEGORY_LUA_DE_MEL)
            ->set('description', 'Um brinde especial.')
            ->set('base_price', '200.00')
            ->set('quota_total', 3)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('gifts-updated')
            ->assertDispatched('toast')
            ->assertDispatched('close-modal');

        $this->assertDatabaseHas('gift_items', [
            'wedding_id' => $wedding->id,
            'title' => 'Jantar em Paris',
            'base_price' => '200.00',
            'quota_total' => 3,
            'quota_sold' => 0,
            'is_active' => true,
        ]);
    }

    public function test_couple_can_crud_gift_items_and_cannot_delete_item_with_confirmed_purchases(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'gift_fee_acknowledged_at' => now(),
        ]);

        $unsoldItem = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Jogo de Taças',
            'base_price' => 150.00,
            'quota_total' => 2,
            'quota_sold' => 0,
        ]);

        $soldItem = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Diária Lua de Mel',
            'base_price' => 500.00,
            'quota_total' => 3,
            'quota_sold' => 1,
        ]);

        GiftPurchase::factory()->paid()->create([
            'wedding_id' => $wedding->id,
            'gift_item_id' => $soldItem->id,
            'gross_amount' => 500.00,
            'platform_fee_amount' => 24.95,
            'net_couple_amount' => 475.05,
        ]);

        $this->actingAs($couple);

        // Edit unsold item and pause it
        Livewire::test(GiftItemModal::class, ['giftId' => $unsoldItem->id])
            ->set('title', 'Jogo de Taças de Cristal')
            ->set('base_price', '180.00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('gifts-updated');

        Livewire::test(CoupleGiftsWallet::class)
            ->call('toggleGiftItemActive', $unsoldItem->id)
            ->call('deleteGiftItem', $unsoldItem->id)
            ->assertDispatched('toast');

        $this->assertDatabaseMissing('gift_items', ['id' => $unsoldItem->id]);

        // Cannot lower quota_total below quota_sold nor delete sold item
        Livewire::test(GiftItemModal::class, ['giftId' => $soldItem->id])
            ->set('quota_total', 0)
            ->call('save')
            ->assertHasErrors(['quota_total']);

        Livewire::test(CoupleGiftsWallet::class)
            ->call('deleteGiftItem', $soldItem->id)
            ->assertDispatched('toast');

        $this->assertDatabaseHas('gift_items', ['id' => $soldItem->id]);
    }

    public function test_couple_configures_pix_key_requests_withdrawal_within_balance_and_admin_approves(): void
    {
        $couple = User::factory()->couple()->create(['name' => 'Ana & Lucas']);
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'partner_1_name' => 'Ana',
            'partner_2_name' => 'Lucas',
            'gift_fee_acknowledged_at' => now(),
            'wallet_balance_available' => 475.05,
            'wallet_total_received' => 475.05,
            'wallet_total_withdrawn' => 0.00,
        ]);

        $this->actingAs($couple);

        // Cannot withdraw before saving Pix key
        Livewire::test(CoupleGiftsWallet::class)
            ->set('withdrawal_amount', '100.00')
            ->call('requestWithdrawal')
            ->assertHasErrors(['withdrawal_amount']);

        // Save Pix key with invalid format fails, valid succeeds
        Livewire::test(CoupleGiftsWallet::class)
            ->set('pix_key_type', Wedding::PIX_KEY_EMAIL)
            ->set('pix_key', 'chave-invalida')
            ->call('savePixSettings')
            ->assertHasErrors(['pix_key']);

        Livewire::test(CoupleGiftsWallet::class)
            ->set('pix_key_type', Wedding::PIX_KEY_EMAIL)
            ->set('pix_key', 'pix@anaelucas.com.br')
            ->call('savePixSettings')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        // Withdrawal above wallet_balance_available must be rejected
        Livewire::test(CoupleGiftsWallet::class)
            ->set('withdrawal_amount', '500.00')
            ->call('requestWithdrawal')
            ->assertHasErrors(['withdrawal_amount']);

        $this->assertDatabaseCount('wallet_withdrawals', 0);

        // Valid withdrawal decrements wallet_balance_available and creates withdrawal record
        Livewire::test(CoupleGiftsWallet::class)
            ->set('withdrawal_amount', '300.00')
            ->call('requestWithdrawal')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $wedding->refresh();
        $this->assertSame('175.05', (string) $wedding->wallet_balance_available);
        $this->assertSame('0.00', (string) $wedding->wallet_total_withdrawn);

        $withdrawal = WalletWithdrawal::query()->where('wedding_id', $wedding->id)->firstOrFail();
        $this->assertSame(WalletWithdrawal::STATUS_REQUESTED, $withdrawal->status);
        $this->assertSame('300.00', (string) $withdrawal->amount);
        $this->assertSame('pix@anaelucas.com.br', $withdrawal->pix_key);

        // Admin approves Pix withdrawal in WithdrawalsQueue
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(WithdrawalsQueue::class)
            ->assertSee('Ana & Lucas')
            ->assertSee('pix@anaelucas.com.br')
            ->call('approveWalletWithdrawal', $withdrawal->id)
            ->assertDispatched('toast');

        $withdrawal->refresh();
        $wedding->refresh();

        $this->assertSame(WalletWithdrawal::STATUS_APPROVED_PAID, $withdrawal->status);
        $this->assertNotNull($withdrawal->processed_at);
        $this->assertSame('300.00', (string) $wedding->wallet_total_withdrawn);
    }

    public function test_cerimonialista_access_never_exposes_pix_wallet_data(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'pix_key_type' => Wedding::PIX_KEY_EMAIL,
            'pix_key' => 'segredo@casal.com.br',
            'wallet_balance_available' => 1250.00,
        ]);

        $cerimonialista = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'category' => 'cerimonialista',
        ]);

        $this->get(route('vendor.wedding.access', $cerimonialista->invite_token))
            ->assertOk()
            ->assertDontSee('segredo@casal.com.br')
            ->assertDontSee('Carteira de Presentes')
            ->assertDontSee('Chave Pix');
    }

    public function test_saving_pix_settings_does_not_requery_gift_items_purchases_or_withdrawals(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'gift_fee_acknowledged_at' => now(),
        ]);
        GiftItem::factory()->create(['wedding_id' => $wedding->id]);

        $this->actingAs($couple);
        $component = Livewire::test(CoupleGiftsWallet::class);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $component
            ->set('pix_key_type', Wedding::PIX_KEY_EMAIL)
            ->set('pix_key', 'pix@casal.com.br')
            ->call('savePixSettings')
            ->assertHasNoErrors();

        $unrelatedQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'gift_items')
                || str_contains($sql, 'gift_purchases')
                || str_contains($sql, 'wallet_withdrawals'),
        );

        $this->assertCount(0, $unrelatedQueries);
    }
}
