<?php

namespace Tests\Feature\Vendor;

use App\Jobs\SyncVendorInstagramPortfoliosJob;
use App\Livewire\Dashboard\UserPanel;
use App\Livewire\Vendor\VendorPortfolioTab;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Services\InstagramSyncService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class VendorPortfolioTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_can_activate_and_renew_paid_portfolio_and_manage_instagram_items_with_isolation(): void
    {
        PlatformSetting::current()->update(['portfolio_monthly_price' => 49.90]);

        $couple = User::factory()->couple()->create();
        $this->actingAs($couple)
            ->get(route('vendor.instagram.connect'))
            ->assertForbidden();
        $this->actingAs($couple)
            ->get(route('vendor.instagram.callback'))
            ->assertForbidden();

        $vendorUser = User::factory()->vendor()->create(['name' => 'Ateliê Terracota']);
        $profile = VendorProfile::factory()->withCategories(['decoracao'])->create([
            'user_id' => $vendorUser->id,
            'business_name' => 'Ateliê Terracota',
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
        ]);

        $this->actingAs($vendorUser);

        $this->get(route('vendor.dashboard', ['aba' => 'portfolio']))
            ->assertOk()
            ->assertSee('Portfólio na Vitrine')
            ->assertSee('R$ 49,90/mês')
            ->assertSee('Não Ativado')
            ->assertDontSee('Adicionar Foto Manual')
            ->assertDontSee('Upload de Foto')
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades');

        // Activate paid portfolio
        Livewire::test(VendorPortfolioTab::class)
            ->call('activatePaidPortfolio')
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Portfólio Pago ativado por 30 dias! Conecte sua conta do Instagram abaixo para sincronizar seu feed.')
            ->assertSee('Portfólio Ativo');

        $profile->refresh();
        $this->assertTrue($profile->has_paid_portfolio);
        $this->assertTrue($profile->hasActivePaidPortfolio());
        $this->assertNotNull($profile->portfolio_expires_at);
        $firstExpiry = $profile->portfolio_expires_at->copy();

        // Renew paid portfolio (+1 month on top of existing expiration)
        Livewire::test(VendorPortfolioTab::class)
            ->call('activatePaidPortfolio')
            ->assertDispatched('toast', message: 'Portfólio Pago renovado por mais 30 dias! Sua galeria continua ativa na Vitrine.');

        $profile->refresh();
        $this->assertTrue($profile->portfolio_expires_at->greaterThan($firstExpiry));

        // Manage Instagram portfolio items (visibility, reordering, deletion)
        $firstItem = VendorPortfolioItem::factory()->fromInstagram('ig_manage_1')->create([
            'vendor_profile_id' => $profile->id,
            'caption' => 'Altar com flores secas ao entardecer',
            'display_order' => 1,
            'is_visible' => true,
        ]);

        $secondItem = VendorPortfolioItem::factory()->fromInstagram('ig_manage_2')->create([
            'vendor_profile_id' => $profile->id,
            'caption' => 'Mesa posta minimalista em linho areia',
            'display_order' => 2,
            'is_visible' => true,
        ]);

        // Toggle visibility & reorder items
        Livewire::test(VendorPortfolioTab::class)
            ->assertSee('Altar com flores secas ao entardecer')
            ->call('togglePortfolioItemVisibility', $firstItem->id)
            ->assertDispatched('toast', message: 'Item ocultado da Vitrine pública.')
            ->assertSee('Oculto')
            ->call('movePortfolioItemUp', $secondItem->id)
            ->assertDispatched('toast', message: 'Ordem do portfólio atualizada.');

        $this->assertFalse($firstItem->fresh()->is_visible);
        $this->assertSame(1, $secondItem->fresh()->display_order);
        $this->assertSame(2, $firstItem->fresh()->display_order);

        // Cross-vendor isolation: Vendor B cannot mutate or delete Vendor A's portfolio items
        $otherVendor = User::factory()->vendor()->create();
        VendorProfile::factory()->paidPortfolio()->create(['user_id' => $otherVendor->id]);
        $this->actingAs($otherVendor);

        Livewire::test(VendorPortfolioTab::class)
            ->call('togglePortfolioItemVisibility', $firstItem->id)
            ->assertNotFound();

        Livewire::test(VendorPortfolioTab::class)
            ->call('movePortfolioItemUp', $secondItem->id)
            ->assertNotFound();

        Livewire::test(VendorPortfolioTab::class)
            ->call('deletePortfolioItem', $firstItem->id)
            ->assertNotFound();

        // Owner deletes item
        $this->actingAs($vendorUser);
        Livewire::test(VendorPortfolioTab::class)
            ->call('deletePortfolioItem', $firstItem->id)
            ->assertDispatched('toast', message: 'Item removido do portfólio.');

        $this->assertDatabaseMissing('vendor_portfolio_items', ['id' => $firstItem->id]);
    }

    public function test_vendor_can_connect_instagram_oauth_sync_idempotently_and_store_encrypted_token(): void
    {
        $vendorUser = User::factory()->vendor()->create(['name' => 'Studio Luz & Voto']);
        $profile = VendorProfile::factory()->paidPortfolio()->create([
            'user_id' => $vendorUser->id,
            'business_name' => 'Studio Luz & Voto',
            'instagram' => null,
        ]);

        $this->actingAs($vendorUser);

        // Invalid OAuth state is rejected safely
        $this->get(route('vendor.instagram.callback', ['code' => 'abc', 'state' => 'invalid-state']))
            ->assertRedirect(route('vendor.dashboard', ['aba' => 'portfolio']));

        $this->assertFalse($profile->fresh()->hasConnectedInstagram());

        // Simulated OAuth redirect -> callback -> initial sync
        $connectResponse = $this->get(route('vendor.instagram.connect'));
        $connectResponse->assertRedirect();

        $redirectTarget = $connectResponse->headers->get('Location');
        $this->assertNotNull($redirectTarget);
        $this->assertStringContainsString('code=simulated_oauth_code', $redirectTarget);

        $callbackResponse = $this->get($redirectTarget);
        $callbackResponse->assertRedirect(route('vendor.dashboard', ['aba' => 'portfolio']));
        $callbackResponse->assertSessionHas('status');

        $profile->refresh();
        $this->assertTrue($profile->hasConnectedInstagram());
        $this->assertSame("ig_sim_{$profile->id}", $profile->instagram_user_id);
        $this->assertNotNull($profile->instagram_last_synced_at);
        $this->assertNotNull($profile->instagram_access_token);
        $this->assertStringStartsWith("ig_sim_token_{$profile->id}_", $profile->instagram_access_token);

        // Verify PostgreSQL stores encrypted ciphertext and Eloquent hides token from array serialization
        $rawDatabaseToken = DB::table('vendor_profiles')
            ->where('id', $profile->id)
            ->value('instagram_access_token');

        $this->assertIsString($rawDatabaseToken);
        $this->assertNotSame($profile->instagram_access_token, $rawDatabaseToken);
        $this->assertSame($profile->instagram_access_token, Crypt::decryptString($rawDatabaseToken));
        $this->assertArrayNotHasKey('instagram_access_token', $profile->toArray());

        $this->assertDatabaseCount('vendor_portfolio_items', 4);

        // Vendor hides first item and moves fourth item up; resync must stay idempotent and preserve preferences
        $items = $profile->portfolioItems()->get();
        $firstItem = $items->first();
        $fourthItem = $items->last();

        Livewire::test(VendorPortfolioTab::class)
            ->call('togglePortfolioItemVisibility', $firstItem->id)
            ->call('movePortfolioItemUp', $fourthItem->id)
            ->call('syncInstagramFeed')
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Feed do Instagram sincronizado! 4 mídias processadas (0 novas, 4 atualizadas).')
            ->call('syncInstagramFeed')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('vendor_portfolio_items', 4);
        $this->assertFalse($firstItem->fresh()->is_visible);
        $this->assertSame(3, $fourthItem->fresh()->display_order);

        // Disconnecting clears credentials while preserving imported items
        Livewire::test(VendorPortfolioTab::class)
            ->call('disconnectInstagram')
            ->assertDispatched('toast', message: 'Conta do Instagram desconectada. Os itens já importados foram preservados no seu portfólio.');

        $profile->refresh();
        $this->assertFalse($profile->hasConnectedInstagram());
        $this->assertNull($profile->instagram_user_id);
        $this->assertNull($profile->instagram_access_token);
        $this->assertDatabaseCount('vendor_portfolio_items', 4);
    }

    public function test_instagram_sync_service_supports_meta_graph_api_driver_with_http_fake(): void
    {
        config([
            'services.instagram.driver' => 'meta',
            'services.instagram.client_id' => 'meta-client-123',
            'services.instagram.client_secret' => 'meta-secret-456',
            'services.instagram.redirect_uri' => 'https://nossovoto.test/fornecedor/instagram/callback',
            'services.instagram.oauth_base_url' => 'https://www.instagram.com',
            'services.instagram.api_base_url' => 'https://api.instagram.com',
            'services.instagram.graph_base_url' => 'https://graph.instagram.com',
            'services.instagram.graph_version' => 'v21.0',
        ]);

        $service = app(InstagramSyncService::class);
        $this->assertSame(InstagramSyncService::DRIVER_META, $service->driver());
        $this->assertFalse($service->isSimulated());

        $authUrl = $service->getAuthorizationUrl('csrf-state-xyz');
        $this->assertStringStartsWith('https://www.instagram.com/oauth/authorize?', $authUrl);
        $this->assertStringContainsString('client_id=meta-client-123', $authUrl);
        $this->assertStringContainsString('state=csrf-state-xyz', $authUrl);

        $captionVersion = 1;

        Http::fake([
            'https://api.instagram.com/oauth/access_token' => Http::response([
                'access_token' => 'short-lived-token-abc',
                'user_id' => '9988776655',
            ], 200),
            'https://graph.instagram.com/access_token*' => Http::response([
                'access_token' => 'long-lived-token-secret',
                'token_type' => 'bearer',
                'expires_in' => 5184000,
            ], 200),
            'https://graph.instagram.com/v21.0/me/media*' => function () use (&$captionVersion) {
                $caption = $captionVersion === 1
                    ? 'Ensaio pré-wedding original'
                    : 'Ensaio pré-wedding legenda atualizada';

                return Http::response([
                    'data' => [
                        [
                            'id' => '179900000001',
                            'media_type' => 'IMAGE',
                            'media_url' => 'https://cdn.instagram.com/meta-photo-1.jpg',
                            'permalink' => 'https://www.instagram.com/p/meta1/',
                            'caption' => $caption,
                            'timestamp' => '2026-11-10T15:30:00+0000',
                        ],
                        [
                            'id' => '179900000002',
                            'media_type' => 'VIDEO',
                            'media_url' => 'https://cdn.instagram.com/meta-video-2.mp4',
                            'thumbnail_url' => 'https://cdn.instagram.com/meta-video-thumb-2.jpg',
                            'permalink' => 'https://www.instagram.com/reel/meta2/',
                            'caption' => 'Teaser da cerimônia',
                            'timestamp' => '2026-11-12T18:00:00+0000',
                        ],
                    ],
                ], 200);
            },
            'https://graph.instagram.com/v21.0/me*' => Http::response([
                'id' => '9988776655',
                'username' => 'atelier_meta_oficial',
            ], 200),
        ]);

        $profile = VendorProfile::factory()->paidPortfolio()->create([
            'instagram' => null,
        ]);

        $connectedProfile = $service->connectAccountFromCode($profile, 'oauth-code-123');
        $this->assertSame('9988776655', $connectedProfile->instagram_user_id);
        $this->assertSame('long-lived-token-secret', $connectedProfile->instagram_access_token);
        $this->assertSame('@atelier_meta_oficial', $connectedProfile->instagram);

        $firstSync = $service->syncProfile($connectedProfile);
        $this->assertSame(2, $firstSync['synced']);
        $this->assertSame(2, $firstSync['created']);
        $this->assertSame(0, $firstSync['updated']);
        $this->assertDatabaseCount('vendor_portfolio_items', 2);

        $captionVersion = 2;
        $secondSync = $service->syncProfile($connectedProfile->fresh());
        $this->assertSame(2, $secondSync['synced']);
        $this->assertSame(0, $secondSync['created']);
        $this->assertSame(2, $secondSync['updated']);
        $this->assertDatabaseCount('vendor_portfolio_items', 2);

        $updatedItem = VendorPortfolioItem::query()
            ->where('vendor_profile_id', $profile->id)
            ->where('instagram_media_id', '179900000001')
            ->firstOrFail();
        $this->assertSame('Ensaio pré-wedding legenda atualizada', $updatedItem->caption);
    }

    public function test_scheduled_job_syncs_only_eligible_active_paid_portfolios_without_deleting_expired_data(): void
    {
        $activeProfile = VendorProfile::factory()
            ->paidPortfolio(now()->addDays(20))
            ->withInstagramConnected('ig_active_1', 'token_active_1')
            ->create(['business_name' => 'Fornecedor Ativo Sync']);

        $expiredProfile = VendorProfile::factory()
            ->expiredPortfolio(now()->subDays(2))
            ->withInstagramConnected('ig_expired_2', 'token_expired_2')
            ->create(['business_name' => 'Fornecedor Expirado Sync']);

        $existingExpiredItem = VendorPortfolioItem::factory()
            ->fromInstagram('ig_expired_keep_1')
            ->create([
                'vendor_profile_id' => $expiredProfile->id,
                'caption' => 'Item preservado mesmo expirado',
            ]);

        $freeProfile = VendorProfile::factory()
            ->withInstagramConnected('ig_free_3', 'token_free_3')
            ->create([
                'business_name' => 'Fornecedor Gratuito Sync',
                'has_paid_portfolio' => false,
                'portfolio_expires_at' => null,
            ]);

        (new SyncVendorInstagramPortfoliosJob)->handle(app(InstagramSyncService::class));

        $this->assertNotNull($activeProfile->fresh()->instagram_last_synced_at);
        $this->assertSame(4, $activeProfile->portfolioItems()->count());

        $this->assertNull($expiredProfile->fresh()->instagram_last_synced_at);
        $this->assertDatabaseHas('vendor_portfolio_items', ['id' => $existingExpiredItem->id]);
        $this->assertSame(1, $expiredProfile->portfolioItems()->count());

        $this->assertNull($freeProfile->fresh()->instagram_last_synced_at);
        $this->assertSame(0, $freeProfile->portfolioItems()->count());

        // Verify recurring sync job is registered in Laravel Scheduler
        $events = collect(app(Schedule::class)->events());
        $this->assertTrue(
            $events->contains(fn ($event): bool => str_contains((string) ($event->description ?? ''), 'vendor-instagram-portfolio-sync'))
        );
    }

    public function test_user_panel_overview_counts_portfolio_only_and_portfolio_tab_skips_overview_queries(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()->paidPortfolio()->create(['user_id' => $vendorUser->id]);
        VendorPortfolioItem::factory()->count(2)->create(['vendor_profile_id' => $profile->id]);

        $this->actingAs($vendorUser);

        $overviewQueries = [];
        DB::listen(static function ($query) use (&$overviewQueries): void {
            $overviewQueries[] = $query->sql;
        });

        Livewire::test(UserPanel::class)->assertOk();

        $portfolioRowSelects = array_filter(
            $overviewQueries,
            static fn (string $sql): bool => str_contains($sql, 'vendor_portfolio_items') && ! str_contains(strtolower($sql), 'count('),
        );
        $this->assertCount(0, $portfolioRowSelects);

        $tabQueries = [];
        DB::listen(static function ($query) use (&$tabQueries): void {
            $tabQueries[] = $query->sql;
        });

        Livewire::test(VendorPortfolioTab::class)->assertOk();

        $unrelatedQueries = array_filter(
            $tabQueries,
            static fn (string $sql): bool => str_contains($sql, 'banner_cycles')
                || str_contains($sql, 'banner_submissions')
                || str_contains($sql, 'wedding_vendors'),
        );
        $this->assertCount(0, $unrelatedQueries);
    }

    public function test_moving_portfolio_item_executes_constant_update_queries_regardless_of_item_count(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()->paidPortfolio()->create(['user_id' => $vendorUser->id]);

        $items = [];
        foreach (range(1, 8) as $order) {
            $items[] = VendorPortfolioItem::factory()->create([
                'vendor_profile_id' => $profile->id,
                'display_order' => $order,
            ]);
        }

        $this->actingAs($vendorUser);
        $component = Livewire::test(VendorPortfolioTab::class);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $component->call('movePortfolioItemUp', $items[4]->id)
            ->assertDispatched('toast', message: 'Ordem do portfólio atualizada.');

        $updateQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_starts_with(strtolower(ltrim($sql)), 'update '),
        );

        $this->assertCount(2, $updateQueries);
        $this->assertSame(4, $items[4]->fresh()->display_order);
        $this->assertSame(5, $items[3]->fresh()->display_order);
    }
}
