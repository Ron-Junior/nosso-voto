<?php

namespace Tests\Feature\Account;

use App\Jobs\SyncVendorInstagramPortfolioJob;
use App\Livewire\Account\DeleteAccountData;
use App\Models\GiftItem;
use App\Models\PinterestInspiration;
use App\Models\User;
use App\Models\VendorBlockedDate;
use App\Models\VendorFeeExemption;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Models\VendorServiceRegion;
use App\Models\VendorVerificationOrder;
use App\Models\WalletWithdrawal;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingEvent;
use App\Models\WeddingVendor;
use App\Services\AccountDeletionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_from_data_deletion_page(): void
    {
        $this->get(route('account.data-deletion'))
            ->assertRedirect(route('login'));
    }

    public function test_admin_is_blocked_with_403_and_does_not_see_deletion_link(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('account.data-deletion'))
            ->assertForbidden();

        Livewire::actingAs($admin)
            ->test(DeleteAccountData::class)
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertDontSee('Excluir meus dados')
            ->assertDontSee(route('account.data-deletion'), false);

        $this->expectException(AuthorizationException::class);
        app(AccountDeletionService::class)->deleteAccount($admin);
    }

    public function test_couple_and_vendor_see_deletion_link_and_legal_page_links_to_self_service_route(): void
    {
        $couple = User::factory()->couple()->create();
        $vendor = User::factory()->vendor()->create();
        VendorProfile::factory()->create(['user_id' => $vendor->id]);

        $this->actingAs($couple)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Excluir meus dados')
            ->assertSee(route('account.data-deletion'), false);

        $this->actingAs($vendor)
            ->get(route('vendor.dashboard'))
            ->assertOk()
            ->assertSee('Excluir meus dados')
            ->assertSee(route('account.data-deletion'), false);

        $this->get(route('legal.data-deletion'))
            ->assertOk()
            ->assertSee(route('account.data-deletion'), false)
            ->assertSee('Acessar exclusão de dados na minha conta');
    }

    public function test_couple_can_permanently_delete_account_and_all_wedding_data(): void
    {
        $couple = User::factory()->couple()->create([
            'password' => Hash::make('senha-segura-123'),
        ]);
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'wallet_balance_available' => 0,
        ]);
        $weddingVendor = WeddingVendor::factory()->create(['wedding_id' => $wedding->id]);
        $inspiration = PinterestInspiration::factory()->create(['wedding_id' => $wedding->id]);
        $checklistItem = WeddingChecklistItem::factory()->create(['wedding_id' => $wedding->id]);
        $event = WeddingEvent::factory()->create(['wedding_id' => $wedding->id]);
        $giftItem = GiftItem::factory()->create(['wedding_id' => $wedding->id]);

        Livewire::actingAs($couple)
            ->test(DeleteAccountData::class)
            ->set('confirmDeletion', true)
            ->set('password', 'senha-segura-123')
            ->call('deleteAccount')
            ->assertHasNoErrors()
            ->assertRedirect(route('home'))
            ->assertSessionHas('status', 'Sua conta e seus dados foram excluídos com sucesso.');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $couple->id]);
        $this->assertDatabaseMissing('weddings', ['id' => $wedding->id]);
        $this->assertDatabaseMissing('wedding_vendors', ['id' => $weddingVendor->id]);
        $this->assertDatabaseMissing('pinterest_inspirations', ['id' => $inspiration->id]);
        $this->assertDatabaseMissing('wedding_checklist_items', ['id' => $checklistItem->id]);
        $this->assertDatabaseMissing('wedding_events', ['id' => $event->id]);
        $this->assertDatabaseMissing('gift_items', ['id' => $giftItem->id]);

        $this->withSession(['status' => 'Sua conta e seus dados foram excluídos com sucesso.'])
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-toast', false)
            ->assertSee('Sua conta e seus dados foram excluídos com sucesso.');
    }

    public function test_couple_without_wedding_record_can_delete_account_without_creating_one(): void
    {
        $couple = User::factory()->couple()->create([
            'password' => Hash::make('senha-segura-123'),
        ]);

        Livewire::actingAs($couple)
            ->test(DeleteAccountData::class)
            ->set('confirmDeletion', true)
            ->set('password', 'senha-segura-123')
            ->call('deleteAccount')
            ->assertHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $couple->id]);
        $this->assertDatabaseCount('weddings', 0);
    }

    public function test_couple_with_available_wallet_balance_is_blocked_from_deleting_account(): void
    {
        $couple = User::factory()->couple()->create([
            'password' => Hash::make('senha-segura-123'),
        ]);
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'wallet_balance_available' => 250.50,
        ]);

        Livewire::actingAs($couple)
            ->test(DeleteAccountData::class)
            ->assertSee('R$ 250,50')
            ->assertSee(route('gifts.index'), false)
            ->set('confirmDeletion', true)
            ->set('password', 'senha-segura-123')
            ->call('deleteAccount')
            ->assertHasErrors(['deletion']);

        $this->assertAuthenticatedAs($couple);
        $this->assertDatabaseHas('users', ['id' => $couple->id]);
        $this->assertDatabaseHas('weddings', ['id' => $wedding->id]);
    }

    public function test_couple_with_pending_pix_withdrawal_is_blocked_from_deleting_account(): void
    {
        $couple = User::factory()->couple()->create([
            'password' => Hash::make('senha-segura-123'),
        ]);
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'wallet_balance_available' => 0,
        ]);
        $withdrawal = WalletWithdrawal::factory()->create([
            'wedding_id' => $wedding->id,
            'amount' => 300.00,
            'status' => WalletWithdrawal::STATUS_REQUESTED,
        ]);

        Livewire::actingAs($couple)
            ->test(DeleteAccountData::class)
            ->assertSee('resgate via Pix em andamento')
            ->assertSee(route('gifts.index'), false)
            ->set('confirmDeletion', true)
            ->set('password', 'senha-segura-123')
            ->call('deleteAccount')
            ->assertHasErrors(['deletion']);

        $this->assertAuthenticatedAs($couple);
        $this->assertDatabaseHas('users', ['id' => $couple->id]);
        $this->assertDatabaseHas('weddings', ['id' => $wedding->id]);
        $this->assertDatabaseHas('wallet_withdrawals', ['id' => $withdrawal->id]);
    }

    public function test_couple_with_zero_balance_and_only_paid_withdrawal_can_delete_account(): void
    {
        $couple = User::factory()->couple()->create([
            'password' => Hash::make('senha-segura-123'),
        ]);
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'wallet_balance_available' => 0,
        ]);
        $paidWithdrawal = WalletWithdrawal::factory()->approvedPaid()->create([
            'wedding_id' => $wedding->id,
            'amount' => 420.00,
        ]);

        Livewire::actingAs($couple)
            ->test(DeleteAccountData::class)
            ->set('confirmDeletion', true)
            ->set('password', 'senha-segura-123')
            ->call('deleteAccount')
            ->assertHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $couple->id]);
        $this->assertDatabaseMissing('weddings', ['id' => $wedding->id]);
        $this->assertDatabaseMissing('wallet_withdrawals', ['id' => $paidWithdrawal->id]);
    }

    public function test_vendor_full_deletion_removes_profile_and_preserves_couple_budget_records(): void
    {
        $vendorUser = User::factory()->vendor()->create([
            'password' => Hash::make('senha-fornecedor-123'),
        ]);
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'business_name' => 'Atelier Excluído Ltda',
            'slug' => 'atelier-excluido-ltda',
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => now()->addDays(20),
            'instagram_user_id' => 'ig_delete_unique_999',
            'instagram_client_business_id' => 'biz_delete_999',
            'instagram_access_token' => 'secret-token-value',
            'instagram_token_expires_at' => now()->addDays(30),
            'instagram_verified_at' => now()->subDays(5),
            'instagram_verified_username' => '@atelierexcluido',
        ]);
        $portfolioItem = VendorPortfolioItem::factory()->create([
            'vendor_profile_id' => $profile->id,
        ]);
        $blockedDate = VendorBlockedDate::factory()->create([
            'vendor_profile_id' => $profile->id,
        ]);
        $exemption = VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)->create([
            'vendor_profile_id' => $profile->id,
        ]);
        $order = VendorVerificationOrder::factory()->paid()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $vendorUser->id,
        ]);
        $manualEntry = WeddingVendor::factory()->create([
            'wedding_id' => null,
            'vendor_profile_id' => $profile->id,
            'created_by_side' => WeddingVendor::SIDE_VENDOR,
            'couple_names' => 'Agenda Manual Excluída',
        ]);

        // Couple with linked vendor record must stay intact
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);
        $coupleVendorRecord = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_profile_id' => $profile->id,
            'vendor_name' => 'Atelier Excluído Ltda',
            'contracted_amount' => 4500.00,
        ]);

        $pendingKey = SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id);
        Cache::put($pendingKey, ['started_at' => now()->toIso8601String()], 120);

        Livewire::actingAs($vendorUser)
            ->test(DeleteAccountData::class)
            ->set('confirmDeletion', true)
            ->set('password', 'senha-fornecedor-123')
            ->call('deleteAccount')
            ->assertHasNoErrors()
            ->assertRedirect(route('home'))
            ->assertSessionHas('status', 'Sua conta e seus dados foram excluídos com sucesso.');

        $this->assertGuest();
        $this->assertFalse(Cache::has($pendingKey));
        $this->assertDatabaseMissing('users', ['id' => $vendorUser->id]);
        $this->assertDatabaseMissing('vendor_profiles', ['id' => $profile->id]);
        $this->assertDatabaseMissing('vendor_portfolio_items', ['id' => $portfolioItem->id]);
        $this->assertDatabaseMissing('vendor_blocked_dates', ['id' => $blockedDate->id]);
        $this->assertDatabaseMissing('vendor_fee_exemptions', ['id' => $exemption->id]);
        $this->assertDatabaseMissing('vendor_verification_orders', ['id' => $order->id]);
        $this->assertDatabaseMissing('wedding_vendors', ['id' => $manualEntry->id]);
        $this->assertSame(0, VendorServiceRegion::query()->where('vendor_profile_id', $profile->id)->count());

        // Couple's budget record is preserved with vendor_profile_id set to null
        $this->assertDatabaseHas('wedding_vendors', [
            'id' => $coupleVendorRecord->id,
            'wedding_id' => $wedding->id,
            'vendor_profile_id' => null,
            'vendor_name' => 'Atelier Excluído Ltda',
        ]);

        // Profile no longer appears in the public showcase
        $this->get(route('showcase.index'))
            ->assertOk()
            ->assertDontSee('Atelier Excluído Ltda');
        $this->get(route('showcase.show', 'atelier-excluido-ltda'))
            ->assertNotFound();

        // Released instagram_user_id can be linked to a new profile without unique collision
        $replacementProfile = VendorProfile::factory()->create([
            'instagram_user_id' => 'ig_delete_unique_999',
        ]);
        $this->assertSame('ig_delete_unique_999', $replacementProfile->instagram_user_id);
    }

    public function test_vendor_can_remove_only_instagram_data_preserving_account_and_subscription(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $expiresAt = now()->addDays(25)->startOfSecond();
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => $expiresAt,
            'instagram_user_id' => 'ig_partial_remove_123',
            'instagram_client_business_id' => 'biz_partial_123',
            'instagram_access_token' => 'partial-secret-token',
            'instagram_token_expires_at' => now()->addDays(30),
            'instagram_verified_at' => now()->subDays(10),
            'instagram_verified_username' => '@atelierparcial',
            'instagram_last_synced_at' => now()->subHour(),
        ]);
        $item1 = VendorPortfolioItem::factory()->create(['vendor_profile_id' => $profile->id]);
        $item2 = VendorPortfolioItem::factory()->create(['vendor_profile_id' => $profile->id]);
        $exemption = VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)->permanent()->create([
            'vendor_profile_id' => $profile->id,
        ]);

        $pendingKey = SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id);
        Cache::put($pendingKey, ['started_at' => now()->toIso8601String()], 120);

        Livewire::actingAs($vendorUser)
            ->test(DeleteAccountData::class)
            ->assertSee('Remover apenas dados do Instagram')
            ->assertSee('@atelierparcial')
            ->call('removeInstagramData')
            ->assertDispatched('toast', message: 'Sua conexão e as fotos importadas do Instagram foram removidas com sucesso.');

        $freshProfile = $profile->fresh();

        $this->assertNotNull($freshProfile);
        $this->assertNull($freshProfile->instagram_user_id);
        $this->assertNull($freshProfile->instagram_client_business_id);
        $this->assertNull($freshProfile->instagram_access_token);
        $this->assertNull($freshProfile->instagram_token_expires_at);
        $this->assertNull($freshProfile->instagram_verified_at);
        $this->assertNull($freshProfile->instagram_verified_username);
        $this->assertNull($freshProfile->instagram_last_synced_at);

        $this->assertTrue($freshProfile->has_paid_portfolio);
        $this->assertSame($expiresAt->toDateTimeString(), $freshProfile->portfolio_expires_at?->toDateTimeString());
        $this->assertDatabaseHas('users', ['id' => $vendorUser->id]);
        $this->assertDatabaseHas('vendor_fee_exemptions', ['id' => $exemption->id]);
        $this->assertDatabaseMissing('vendor_portfolio_items', ['id' => $item1->id]);
        $this->assertDatabaseMissing('vendor_portfolio_items', ['id' => $item2->id]);
        $this->assertFalse(Cache::has($pendingKey));
    }

    public function test_couple_cannot_trigger_vendor_instagram_data_removal(): void
    {
        $couple = User::factory()->couple()->create();

        Livewire::actingAs($couple)
            ->test(DeleteAccountData::class)
            ->call('removeInstagramData')
            ->assertForbidden();
    }

    public function test_deletion_requires_valid_password_and_confirmation_checkbox(): void
    {
        $couple = User::factory()->couple()->create([
            'password' => Hash::make('senha-correta'),
        ]);
        Wedding::factory()->create([
            'user_id' => $couple->id,
            'wallet_balance_available' => 0,
        ]);

        Livewire::actingAs($couple)
            ->test(DeleteAccountData::class)
            ->set('confirmDeletion', false)
            ->set('password', 'senha-correta')
            ->call('deleteAccount')
            ->assertHasErrors(['confirmDeletion']);

        $this->assertAuthenticatedAs($couple);
        $this->assertDatabaseHas('users', ['id' => $couple->id]);

        Livewire::actingAs($couple)
            ->test(DeleteAccountData::class)
            ->set('confirmDeletion', true)
            ->set('password', 'senha-incorreta')
            ->call('deleteAccount')
            ->assertHasErrors(['password']);

        $this->assertAuthenticatedAs($couple);
        $this->assertDatabaseHas('users', ['id' => $couple->id]);
    }
}
