<?php

namespace Tests\Feature\Database;

use App\Models\BannerCycle;
use App\Models\BannerSubmission;
use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\PinterestInspiration;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorBlockedDate;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Models\WalletWithdrawal;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingEvent;
use App\Models\WeddingVendor;
use Database\Seeders\CoupleSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\VendorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeedersTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_seeder_runs_standalone_and_is_idempotent(): void
    {
        $this->seed(VendorSeeder::class);

        $firstRunCounts = $this->vendorTableCounts();

        $this->seed(VendorSeeder::class);

        $this->assertSame($firstRunCounts, $this->vendorTableCounts());
        $this->assertSame(12, $firstRunCounts['vendor_profiles']);
        $this->assertSame(12, $firstRunCounts['vendor_users']);

        $profiles = VendorProfile::query()->get();
        $representedCategories = $profiles
            ->flatMap(fn (VendorProfile $profile): array => $profile->allCategories())
            ->unique()
            ->values()
            ->all();

        foreach (WeddingVendor::CATEGORIES as $category) {
            $this->assertContains($category, $representedCategories);
        }

        $cities = $profiles->pluck('city')->unique()->sort()->values()->all();
        $this->assertSame(['Campinas', 'Rio de Janeiro', 'São Paulo'], $cities);

        $this->assertTrue(
            $profiles->contains(fn (VendorProfile $profile): bool => $profile->hasActiveRegionalHighlight()),
        );
        $this->assertTrue(
            $profiles->contains(fn (VendorProfile $profile): bool => $profile->is_regional_highlight && ! $profile->hasActiveRegionalHighlight()),
        );
        $this->assertTrue(
            $profiles->contains(fn (VendorProfile $profile): bool => $profile->hasActivePaidPortfolio()),
        );
        $this->assertTrue(
            $profiles->contains(fn (VendorProfile $profile): bool => $profile->hasExpiredPaidPortfolio()),
        );

        $this->assertGreaterThan(0, VendorPortfolioItem::query()->where('is_visible', false)->count());

        $blockTypes = VendorBlockedDate::query()->pluck('block_type')->unique()->all();
        foreach (VendorBlockedDate::BLOCK_TYPES as $blockType) {
            $this->assertContains($blockType, $blockTypes);
        }

        $manualEntriesCount = WeddingVendor::query()
            ->whereNull('wedding_id')
            ->where('created_by_side', WeddingVendor::SIDE_VENDOR)
            ->count();
        $this->assertSame(3, $manualEntriesCount);

        $cycles = BannerCycle::query()->with('submissions')->get();
        $this->assertCount(2, $cycles);

        foreach ($cycles as $cycle) {
            $this->assertLessThanOrEqual(BannerCycle::HARD_MAX_SLOTS, $cycle->activeSlotsCount());
        }

        $submissionStatuses = BannerSubmission::query()->pluck('status')->unique()->all();
        foreach (BannerSubmission::STATUSES as $status) {
            $this->assertContains($status, $submissionStatuses);
        }
    }

    public function test_couple_seeder_runs_standalone_without_vendor_seeder_and_is_idempotent(): void
    {
        $this->seed(CoupleSeeder::class);

        $firstRunCounts = $this->coupleTableCounts();

        $this->seed(CoupleSeeder::class);

        $this->assertSame($firstRunCounts, $this->coupleTableCounts());
        $this->assertSame(4, $firstRunCounts['weddings']);
        $this->assertSame(4, $firstRunCounts['couple_users']);
        $this->assertGreaterThan(0, $firstRunCounts['wedding_checklist_items']);
        $this->assertGreaterThan(0, $firstRunCounts['wedding_events']);
        $this->assertGreaterThan(0, $firstRunCounts['pinterest_inspirations']);
        $this->assertGreaterThanOrEqual(
            2,
            PinterestInspiration::query()
                ->get()
                ->filter(fn (PinterestInspiration $item): bool => count($item->allCategories()) > 1)
                ->count(),
        );
        $this->assertGreaterThan(0, $firstRunCounts['gift_items']);
        $this->assertGreaterThan(0, $firstRunCounts['gift_purchases']);
        $this->assertGreaterThan(0, $firstRunCounts['wallet_withdrawals']);

        $this->assertSame(
            0,
            WeddingVendor::query()->whereNotNull('wedding_id')->whereNotNull('vendor_profile_id')->count(),
        );
    }

    public function test_database_seeder_links_couples_to_vendors_and_preserves_financial_invariants(): void
    {
        $this->seed(DatabaseSeeder::class);

        $firstRunCounts = [
            'platform_settings' => PlatformSetting::query()->count(),
            'users' => User::query()->count(),
            ...$this->vendorTableCounts(),
            ...$this->coupleTableCounts(),
        ];

        $this->seed(DatabaseSeeder::class);

        $secondRunCounts = [
            'platform_settings' => PlatformSetting::query()->count(),
            'users' => User::query()->count(),
            ...$this->vendorTableCounts(),
            ...$this->coupleTableCounts(),
        ];

        $this->assertSame($firstRunCounts, $secondRunCounts);
        $this->assertSame(1, $firstRunCounts['platform_settings']);
        $this->assertSame(17, $firstRunCounts['users']);

        foreach ([
            'admin@nossovoto.com.br' => User::ROLE_ADMIN,
            'noivos@nossovoto.com.br' => User::ROLE_COUPLE,
            'fornecedor@nossovoto.com.br' => User::ROLE_VENDOR,
        ] as $email => $role) {
            $user = User::query()->where('email', $email)->first();
            $this->assertNotNull($user);
            $this->assertSame($role, $user->role);
            $this->assertNotEmpty($user->api_token);
        }

        $terracotaProfile = VendorProfile::query()
            ->where('slug', 'atelie-terracota-eventos')
            ->firstOrFail();

        $linkedCoupleSlugs = WeddingVendor::query()
            ->where('vendor_profile_id', $terracotaProfile->id)
            ->whereNotNull('wedding_id')
            ->with('wedding')
            ->get()
            ->pluck('wedding.slug')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['ana-e-lucas', 'fernanda-e-thiago'], $linkedCoupleSlugs);

        $this->assertSame(
            2,
            WeddingVendor::query()
                ->where('vendor_profile_id', $terracotaProfile->id)
                ->whereNull('wedding_id')
                ->count(),
        );

        $carlaWedding = Wedding::query()->where('slug', 'carla-e-rafael')->firstOrFail();
        $this->assertTrue($carlaWedding->isOverBudget());

        $julianaWedding = Wedding::query()->where('slug', 'juliana-e-pedro')->firstOrFail();
        $this->assertFalse($julianaWedding->hasPixKeyConfigured());

        $weddings = Wedding::query()
            ->with(['giftItems', 'giftPurchases', 'walletWithdrawals'])
            ->get();

        foreach ($weddings as $wedding) {
            $expectedReceived = round(
                (float) $wedding->giftPurchases
                    ->where('status', GiftPurchase::STATUS_PAID)
                    ->sum('net_couple_amount'),
                2,
            );

            $expectedWithdrawn = round(
                (float) $wedding->walletWithdrawals
                    ->where('status', WalletWithdrawal::STATUS_APPROVED_PAID)
                    ->sum('amount'),
                2,
            );

            $pendingWithdrawals = round(
                (float) $wedding->walletWithdrawals
                    ->where('status', WalletWithdrawal::STATUS_REQUESTED)
                    ->sum('amount'),
                2,
            );

            $expectedAvailable = round($expectedReceived - $expectedWithdrawn - $pendingWithdrawals, 2);

            $this->assertSame($expectedReceived, round((float) $wedding->wallet_total_received, 2));
            $this->assertSame($expectedWithdrawn, round((float) $wedding->wallet_total_withdrawn, 2));
            $this->assertSame($expectedAvailable, round((float) $wedding->wallet_balance_available, 2));

            foreach ($wedding->giftItems as $giftItem) {
                $paidCount = $wedding->giftPurchases
                    ->where('gift_item_id', $giftItem->id)
                    ->where('status', GiftPurchase::STATUS_PAID)
                    ->count();

                $this->assertSame($paidCount, (int) $giftItem->quota_sold);
            }
        }
    }

    /**
     * @return array<string, int>
     */
    private function vendorTableCounts(): array
    {
        return [
            'vendor_users' => User::query()->where('role', User::ROLE_VENDOR)->count(),
            'vendor_profiles' => VendorProfile::query()->count(),
            'vendor_portfolio_items' => VendorPortfolioItem::query()->count(),
            'vendor_blocked_dates' => VendorBlockedDate::query()->count(),
            'manual_wedding_vendors' => WeddingVendor::query()->whereNull('wedding_id')->count(),
            'banner_cycles' => BannerCycle::query()->count(),
            'banner_submissions' => BannerSubmission::query()->count(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function coupleTableCounts(): array
    {
        return [
            'couple_users' => User::query()->where('role', User::ROLE_COUPLE)->count(),
            'weddings' => Wedding::query()->count(),
            'couple_wedding_vendors' => WeddingVendor::query()->whereNotNull('wedding_id')->count(),
            'wedding_checklist_items' => WeddingChecklistItem::query()->count(),
            'wedding_events' => WeddingEvent::query()->count(),
            'pinterest_inspirations' => PinterestInspiration::query()->count(),
            'gift_items' => GiftItem::query()->count(),
            'gift_purchases' => GiftPurchase::query()->count(),
            'wallet_withdrawals' => WalletWithdrawal::query()->count(),
        ];
    }
}
