<?php

namespace Tests\Feature\Vendor;

use App\Jobs\RefreshInstagramTokensJob;
use App\Jobs\SyncVendorInstagramPortfolioJob;
use App\Jobs\SyncVendorInstagramPortfoliosJob;
use App\Livewire\Dashboard\UserPanel;
use App\Livewire\Vendor\VendorPortfolioTab;
use App\Livewire\Vendor\VendorProfileModal;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Services\InstagramSyncService;
use App\Services\VendorVerificationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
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
            ->assertSee('Verificado & Portfólio')
            ->assertSee('Perfil Verificado')
            ->assertSee('R$ 49,90 / 30 dias')
            ->assertSee('Não assinada')
            ->assertDontSee('Adicionar Foto Manual')
            ->assertDontSee('Upload de Foto')
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades');

        // Activate subscription via checkout service (simulated Pix + confirm)
        $verificationService = app(VendorVerificationService::class);
        $firstOrder = $verificationService->createPixOrder($profile, $vendorUser, [
            'payer_email' => $vendorUser->email,
        ]);
        $verificationService->confirmOrder($firstOrder);

        $profile->refresh();
        $this->assertTrue($profile->has_paid_portfolio);
        $this->assertTrue($profile->hasActivePaidSubscription());
        $this->assertFalse($profile->isVerified());
        $this->assertNotNull($profile->portfolio_expires_at);
        $firstExpiry = $profile->portfolio_expires_at->copy();

        Livewire::test(VendorPortfolioTab::class)
            ->assertSee('Falta 1 passo para ativar o selo')
            ->assertSee('Renovar Perfil Verificado')
            ->assertSee('Conectar Instagram');

        // Renew cumulatively (+30 days on top of existing expiration)
        $renewalOrder = $verificationService->createPixOrder($profile, $vendorUser, [
            'payer_email' => $vendorUser->email,
        ]);
        $verificationService->confirmOrder($renewalOrder);

        $profile->refresh();
        $this->assertTrue($profile->portfolio_expires_at->greaterThan($firstExpiry));
        $this->assertSame(
            $firstExpiry->copy()->addDays(30)->toDateTimeString(),
            $profile->portfolio_expires_at->toDateTimeString(),
        );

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
            ->assertDispatched('toast', message: 'Sincronização do Instagram iniciada em segundo plano. Suas fotos aparecerão em instantes.')
            ->call('syncInstagramFeed')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('vendor_portfolio_items', 4);
        $this->assertFalse($firstItem->fresh()->is_visible);
        $this->assertSame(3, $fourthItem->fresh()->display_order);

        // Disconnecting clears credentials + verification metadata while preserving imported items and paid subscription
        $expiryBeforeDisconnect = $profile->portfolio_expires_at?->copy();
        Livewire::test(VendorPortfolioTab::class)
            ->call('disconnectInstagram')
            ->assertDispatched('vendor-verification-updated')
            ->assertDispatched('toast', message: 'Conta do Instagram desconectada. Seu selo Verificado e portfólio foram ocultados da Vitrine até reconectar; as fotos já importadas e sua assinatura foram preservadas.');

        $profile->refresh();
        $this->assertFalse($profile->hasConnectedInstagram());
        $this->assertFalse($profile->hasVerifiedInstagram());
        $this->assertFalse($profile->isVerified());
        $this->assertTrue($profile->hasActivePaidSubscription());
        $this->assertSame($expiryBeforeDisconnect?->toDateTimeString(), $profile->portfolio_expires_at?->toDateTimeString());
        $this->assertNull($profile->instagram_user_id);
        $this->assertNull($profile->instagram_access_token);
        $this->assertNull($profile->instagram_verified_at);
        $this->assertNull($profile->instagram_verified_username);
        $this->assertDatabaseCount('vendor_portfolio_items', 4);
    }

    public function test_expired_instagram_token_keeps_verified_status_until_subscription_ends_but_blocks_sync(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()
            ->verified(now()->addDays(20), '17841499990001', '@atelieoficial')
            ->create([
                'user_id' => $vendorUser->id,
                'instagram_token_expires_at' => now()->subDay(),
            ]);

        $this->assertTrue($profile->hasActivePaidSubscription());
        $this->assertTrue($profile->hasVerifiedInstagram());
        $this->assertFalse($profile->hasConnectedInstagram());
        $this->assertTrue($profile->hasExpiredInstagramToken());
        $this->assertTrue($profile->isVerified());
        $this->assertSame('@atelieoficial', $profile->officialInstagramHandle());

        $this->actingAs($vendorUser);

        Livewire::test(VendorPortfolioTab::class)
            ->assertSee('Token expirado')
            ->assertSee('Reconectar Instagram')
            ->assertSee('Verificado')
            ->call('syncInstagramFeed')
            ->assertHasErrors('instagram_sync');

        $this->expectException(RuntimeException::class);
        app(InstagramSyncService::class)->syncProfile($profile);
    }

    public function test_duplicate_instagram_user_id_is_blocked_and_manual_instagram_edit_does_not_spoof_verified_handle(): void
    {
        $firstVendor = VendorProfile::factory()
            ->verified(now()->addDays(20), '9988776655', '@conta_real')
            ->create(['instagram' => '@conta_real']);

        $secondUser = User::factory()->vendor()->create();
        $secondVendor = VendorProfile::factory()
            ->paidPortfolio(now()->addDays(20))
            ->create([
                'user_id' => $secondUser->id,
                'instagram' => '@outro',
            ]);

        // Manual edit via VendorProfileModal must NEVER alter instagram_verified_username or instagram_verified_at
        $originalVerifiedAt = $firstVendor->instagram_verified_at?->copy();
        $this->actingAs($firstVendor->user);

        Livewire::test(VendorProfileModal::class)
            ->call('openProfileModal')
            ->set('instagram', '@perfil_falso_editado')
            ->call('saveVendorProfile')
            ->assertHasNoErrors();

        $firstVendor->refresh();
        $this->assertSame('@perfil_falso_editado', $firstVendor->instagram);
        $this->assertSame('@conta_real', $firstVendor->instagram_verified_username);
        $this->assertSame('@conta_real', $firstVendor->officialInstagramHandle());
        $this->assertSame($originalVerifiedAt?->toDateTimeString(), $firstVendor->instagram_verified_at?->toDateTimeString());

        // Second vendor editing manual instagram cannot self-verify
        $this->actingAs($secondUser);
        Livewire::test(VendorProfileModal::class)
            ->call('openProfileModal')
            ->set('instagram', '@conta_real')
            ->call('saveVendorProfile')
            ->assertHasNoErrors();

        $secondVendor->refresh();
        $this->assertFalse($secondVendor->hasVerifiedInstagram());
        $this->assertNull($secondVendor->instagram_verified_username);
        $this->assertNull($secondVendor->instagram_verified_at);

        // Database partial unique index enforces uniqueness at DB layer (run in savepoint to keep PG transaction healthy)
        try {
            DB::transaction(function () use ($secondVendor): void {
                DB::table('vendor_profiles')
                    ->where('id', $secondVendor->id)
                    ->update(['instagram_user_id' => '9988776655']);
            });
            $this->fail('Expected unique index violation for duplicate instagram_user_id.');
        } catch (UniqueConstraintViolationException) {
            $this->assertTrue(true);
        }

        // OAuth Meta driver blocks duplicate instagram_user_id cleanly in domain service
        config([
            'services.instagram.driver' => 'meta',
            'services.instagram.client_id' => 'meta-client-123',
            'services.instagram.client_secret' => 'meta-secret-456',
            'services.instagram.api_base_url' => 'https://api.instagram.com',
            'services.instagram.graph_base_url' => 'https://graph.instagram.com',
            'services.instagram.graph_version' => 'v21.0',
        ]);

        Http::fake([
            'https://api.instagram.com/oauth/access_token' => Http::response([
                'access_token' => 'short-token',
                'user_id' => '9988776655',
            ], 200),
            'https://graph.instagram.com/access_token*' => Http::response([
                'access_token' => 'long-token',
                'expires_in' => 5184000,
            ], 200),
            'https://graph.instagram.com/v21.0/me*' => Http::response([
                'id' => '9988776655',
                'username' => 'conta_real',
            ], 200),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Esta conta do Instagram já está verificada em outro perfil profissional.');
        app(InstagramSyncService::class)->connectAccountFromCode($secondVendor->fresh(), 'oauth-dup-code');
    }

    public function test_expiring_subscription_hides_verification_without_deleting_oauth_and_renewal_restores_immediately(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()
            ->verified(now()->addDays(10), '17841400001234', '@restaurar_verificado')
            ->create(['user_id' => $vendorUser->id]);

        VendorPortfolioItem::factory()->create([
            'vendor_profile_id' => $profile->id,
            'is_visible' => true,
        ]);

        $profile->update(['portfolio_expires_at' => now()->subMinute()]);
        $profile->refresh();

        $this->assertFalse($profile->isVerified());
        $this->assertTrue($profile->hasVerifiedInstagram());
        $this->assertSame('17841400001234', $profile->instagram_user_id);
        $this->assertSame('@restaurar_verificado', $profile->instagram_verified_username);
        $this->assertSame(1, $profile->portfolioItems()->count());

        $service = app(VendorVerificationService::class);
        $order = $service->createPixOrder($profile, $vendorUser, ['payer_email' => $vendorUser->email]);
        $service->confirmOrder($order);

        $profile->refresh();
        $this->assertTrue($profile->isVerified());
        $this->assertTrue($profile->hasVerifiedInstagram());
        $this->assertSame(1, $profile->portfolioItems()->count());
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

        (new SyncVendorInstagramPortfoliosJob)->handle();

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

    public function test_instagram_fan_out_dispatches_individual_jobs_and_handles_failure_cleanly(): void
    {
        $activeA = VendorProfile::factory()
            ->paidPortfolio(now()->addDays(20))
            ->withInstagramConnected('ig_fan_1', 'tok_fan_1')
            ->create();

        $activeB = VendorProfile::factory()
            ->paidPortfolio(now()->addDays(20))
            ->withInstagramConnected('ig_fan_2', 'tok_fan_2')
            ->create();

        $expired = VendorProfile::factory()
            ->expiredPortfolio(now()->subDay())
            ->withInstagramConnected('ig_fan_exp', 'tok_fan_exp')
            ->create();

        $free = VendorProfile::factory()
            ->withInstagramConnected('ig_fan_free', 'tok_fan_free')
            ->create([
                'has_paid_portfolio' => false,
                'portfolio_expires_at' => null,
            ]);

        Queue::fake();

        (new SyncVendorInstagramPortfoliosJob)->handle();

        Queue::assertPushedOn('integrations', SyncVendorInstagramPortfolioJob::class, fn (SyncVendorInstagramPortfolioJob $job): bool => $job->vendorProfileId === $activeA->id);
        Queue::assertPushedOn('integrations', SyncVendorInstagramPortfolioJob::class, fn (SyncVendorInstagramPortfolioJob $job): bool => $job->vendorProfileId === $activeB->id);
        Queue::assertNotPushed(SyncVendorInstagramPortfolioJob::class, fn (SyncVendorInstagramPortfolioJob $job): bool => $job->vendorProfileId === $expired->id);
        Queue::assertNotPushed(SyncVendorInstagramPortfolioJob::class, fn (SyncVendorInstagramPortfolioJob $job): bool => $job->vendorProfileId === $free->id);

        // Single job execution is idempotent, ignores ineligible profile, and clears pending marker on success and failure
        $pendingKey = SyncVendorInstagramPortfolioJob::pendingCacheKey($activeA->id);
        Cache::put($pendingKey, ['started_at' => now()->toIso8601String()], 120);

        $job = new SyncVendorInstagramPortfolioJob($activeA->id);
        $job->handle(app(InstagramSyncService::class));

        $this->assertFalse(Cache::has($pendingKey));
        $this->assertSame(4, $activeA->portfolioItems()->count());

        // Second run stays idempotent
        (new SyncVendorInstagramPortfolioJob($activeA->id))->handle(app(InstagramSyncService::class));
        $this->assertSame(4, $activeA->portfolioItems()->count());

        // Ineligible profile finishes quietly and clears marker
        $expiredPendingKey = SyncVendorInstagramPortfolioJob::pendingCacheKey($expired->id);
        Cache::put($expiredPendingKey, ['started_at' => now()->toIso8601String()], 120);
        (new SyncVendorInstagramPortfolioJob($expired->id))->handle(app(InstagramSyncService::class));
        $this->assertFalse(Cache::has($expiredPendingKey));
        $this->assertNull($expired->fresh()->instagram_last_synced_at);

        // failed() logs warning and clears marker without leaking token
        Cache::put($pendingKey, ['started_at' => now()->toIso8601String()], 120);
        Log::spy();
        $job->failed(new RuntimeException('Meta API timeout'));
        $this->assertFalse(Cache::has($pendingKey));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_oauth_callback_connects_synchronously_and_queues_portfolio_sync_without_media_http_call(): void
    {
        config([
            'services.instagram.driver' => 'meta',
            'services.instagram.client_id' => 'meta-client-id',
            'services.instagram.client_secret' => 'meta-client-secret',
            'services.instagram.redirect_uri' => 'https://nossovoto.test/vendor/instagram/callback',
            'services.instagram.api_base_url' => 'https://api.instagram.com',
            'services.instagram.graph_base_url' => 'https://graph.instagram.com',
            'services.instagram.graph_version' => 'v21.0',
        ]);

        Http::fake([
            'https://api.instagram.com/oauth/access_token' => Http::response([
                'access_token' => 'short-token-cb',
                'user_id' => '8877665544',
            ], 200),
            'https://graph.instagram.com/access_token*' => Http::response([
                'access_token' => 'long-token-cb',
                'expires_in' => 5184000,
            ], 200),
            'https://graph.instagram.com/v21.0/me*' => Http::response([
                'id' => '8877665544',
                'username' => 'atelier_oauth_async',
            ], 200),
        ]);

        Queue::fake();

        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()->paidPortfolio()->create([
            'user_id' => $vendorUser->id,
        ]);

        $this->actingAs($vendorUser)
            ->withSession(['instagram_oauth_state' => 'state-ok-123'])
            ->get(route('vendor.instagram.callback', [
                'code' => 'oauth-code-xyz',
                'state' => 'state-ok-123',
            ]))
            ->assertRedirect(route('vendor.dashboard', ['aba' => 'portfolio']))
            ->assertSessionHas('status', 'Instagram conectado com sucesso! Seu portfólio está sendo sincronizado em segundo plano.');

        $profile->refresh();
        $this->assertTrue($profile->hasVerifiedInstagram());
        $this->assertSame('@atelier_oauth_async', $profile->instagram_verified_username);
        $this->assertTrue(Cache::has(SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id)));

        Queue::assertPushedOn(
            'integrations',
            SyncVendorInstagramPortfolioJob::class,
            fn (SyncVendorInstagramPortfolioJob $job): bool => $job->vendorProfileId === $profile->id,
        );

        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/me/media'));
    }

    public function test_manual_sync_button_queues_job_prevents_double_click_and_polls_only_while_pending(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()
            ->verified(now()->addDays(20), '17841455550001', '@atelier_poll')
            ->create([
                'user_id' => $vendorUser->id,
                'instagram_last_synced_at' => now()->subHour(),
            ]);

        $this->actingAs($vendorUser);
        Cache::forget(SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id));

        // Idle state: zero polling attribute and zero cache marker
        $component = Livewire::test(VendorPortfolioTab::class)
            ->assertSet('instagramSyncPending', false)
            ->assertDontSeeHtml('wire:poll');

        Queue::fake();

        $component
            ->call('syncInstagramFeed')
            ->assertHasNoErrors()
            ->assertSet('instagramSyncPending', true)
            ->assertSeeHtml('wire:poll.3s="checkInstagramSyncStatus"')
            ->assertSee('Sincronizando em segundo plano...')
            ->assertDispatched('toast', message: 'Sincronização do Instagram iniciada em segundo plano. Suas fotos aparecerão em instantes.');

        // Double click while pending must NOT enqueue duplicate job
        $component
            ->call('syncInstagramFeed')
            ->assertDispatched('toast', message: 'Uma sincronização do Instagram já está em andamento. Aguarde alguns instantes.');

        Queue::assertPushed(SyncVendorInstagramPortfolioJob::class, 1);

        // Once job clears cache marker, polling check completes and disables polling
        Cache::forget(SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id));
        $profile->forceFill(['instagram_last_synced_at' => now()])->save();

        $component
            ->call('checkInstagramSyncStatus')
            ->assertSet('instagramSyncPending', false)
            ->assertDontSeeHtml('wire:poll')
            ->assertDispatched('portfolio-items-updated')
            ->assertDispatched('toast', message: 'Feed do Instagram atualizado com sucesso!');

        // Re-render when idle does not emit wire:poll or extra portfolio queries
        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        Livewire::test(VendorPortfolioTab::class)
            ->assertSet('instagramSyncPending', false)
            ->assertDontSeeHtml('wire:poll');

        $unrelatedQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'banner_cycles')
                || str_contains($sql, 'banner_submissions')
                || str_contains($sql, 'wedding_vendors'),
        );
        $this->assertCount(0, $unrelatedQueries);
    }

    public function test_refresh_instagram_tokens_job_renews_only_expiring_active_profiles_and_isolates_failures(): void
    {
        $expiringActive = VendorProfile::factory()
            ->verified(now()->addDays(25), 'ig_ref_1', '@expirando')
            ->create([
                'instagram_access_token' => 'old_token_1',
                'instagram_token_expires_at' => now()->addDays(5),
            ]);

        $failingActive = VendorProfile::factory()
            ->verified(now()->addDays(25), 'ig_ref_fail', '@falha_refresh')
            ->create([
                'instagram_access_token' => 'failing_token',
                'instagram_token_expires_at' => now()->addDays(3),
            ]);

        $healthyActive = VendorProfile::factory()
            ->verified(now()->addDays(25), 'ig_ref_ok', '@saudavel')
            ->create([
                'instagram_access_token' => 'healthy_token',
                'instagram_token_expires_at' => now()->addDays(30),
            ]);

        $alreadyExpired = VendorProfile::factory()
            ->verified(now()->addDays(25), 'ig_ref_dead', '@expirado')
            ->create([
                'instagram_access_token' => 'dead_token',
                'instagram_token_expires_at' => now()->subDay(),
            ]);

        $expiredSub = VendorProfile::factory()
            ->expiredPortfolio(now()->subDay())
            ->withInstagramConnected('ig_ref_sub', 'sub_expired_token')
            ->create([
                'instagram_token_expires_at' => now()->addDays(4),
            ]);

        config([
            'services.instagram.driver' => 'meta',
            'services.instagram.graph_base_url' => 'https://graph.instagram.com',
        ]);

        Http::fake([
            'https://graph.instagram.com/refresh_access_token*' => function ($request) {
                $token = (string) ($request->data()['access_token'] ?? '');

                if ($token === 'failing_token') {
                    return Http::response(['error' => 'Invalid token'], 400);
                }

                return Http::response([
                    'access_token' => 'new_refreshed_token_1',
                    'token_type' => 'bearer',
                    'expires_in' => 5184000,
                ], 200);
            },
        ]);

        Log::spy();

        (new RefreshInstagramTokensJob)->handle(app(InstagramSyncService::class));

        $this->assertSame('new_refreshed_token_1', $expiringActive->fresh()->instagram_access_token);
        $this->assertTrue($expiringActive->fresh()->instagram_token_expires_at->greaterThan(now()->addDays(50)));

        // Failed profile keeps verified badge and old token without halting the batch
        $this->assertSame('failing_token', $failingActive->fresh()->instagram_access_token);
        $this->assertTrue($failingActive->fresh()->isVerified());
        Log::shouldHaveReceived('warning')->once();

        // Untouched profiles
        $this->assertSame('healthy_token', $healthyActive->fresh()->instagram_access_token);
        $this->assertSame('dead_token', $alreadyExpired->fresh()->instagram_access_token);
        $this->assertSame('sub_expired_token', $expiredSub->fresh()->instagram_access_token);

        Http::assertSentCount(2);

        // Simulated mode extends expiry by +60 days without HTTP
        config(['services.instagram.driver' => 'simulated']);
        $simProfile = VendorProfile::factory()
            ->verified(now()->addDays(25), 'ig_ref_sim', '@sim_refresh')
            ->create([
                'instagram_access_token' => 'sim_token_initial',
                'instagram_token_expires_at' => now()->addDays(2),
            ]);

        (new RefreshInstagramTokensJob)->handle(app(InstagramSyncService::class));
        $this->assertTrue($simProfile->fresh()->instagram_token_expires_at->greaterThan(now()->addDays(55)));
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

    public function test_verified_portfolio_exemption_unlocks_instagram_oauth_and_sync_without_paid_subscription(): void
    {
        $admin = User::factory()->admin()->create();
        $vendorUser = User::factory()->vendor()->create(['name' => 'Atelier Isento']);
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'business_name' => 'Atelier Isento',
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
            'instagram_user_id' => null,
            'instagram_verified_at' => null,
        ]);

        VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)->permanent()->create([
            'vendor_profile_id' => $profile->id,
            'granted_by_user_id' => $admin->id,
        ]);

        $this->actingAs($vendorUser);

        // Sem OAuth ainda não exibe selo Verificado, mas Passo 1 aparece como isento sem erro de portfolio_expires_at nulo
        $this->assertTrue($profile->fresh()->hasActivePaidSubscription());
        $this->assertFalse($profile->fresh()->isVerified());

        Livewire::test(VendorPortfolioTab::class)
            ->assertOk()
            ->assertSee('Isento de cobrança pelo administrador')
            ->assertSee('Permanente')
            ->assertSee('Conectar Instagram')
            ->assertDontSee('Assinar Perfil Verificado');

        // Fluxo OAuth simulado liberado pela isenção
        $redirectResponse = $this->get(route('vendor.instagram.connect'));
        $redirectResponse->assertRedirect();
        parse_str((string) parse_url($redirectResponse->headers->get('Location'), PHP_URL_QUERY), $query);

        $this->get(route('vendor.instagram.callback', [
            'state' => $query['state'],
            'code' => $query['code'],
        ]))->assertRedirect(route('vendor.dashboard', ['aba' => 'portfolio']));

        $profile->refresh();
        $this->assertTrue($profile->isVerified());
        $this->assertGreaterThan(0, $profile->portfolioItems()->count());

        // Job agendado reconhece fornecedor isento via scopeEligibleForInstagramAutoSync
        $this->assertTrue(
            VendorProfile::query()->eligibleForInstagramAutoSync()->whereKey($profile->id)->exists(),
        );
        SyncVendorInstagramPortfoliosJob::dispatchSync($profile->id);

        // Revogar isenção sem assinatura paga própria oculta selo/portfólio mantendo fotos e vínculo OAuth
        VendorFeeExemption::query()->where('vendor_profile_id', $profile->id)->update([
            'revoked_at' => now(),
            'revoked_by_user_id' => $admin->id,
        ]);

        $profile->refresh();
        $this->assertFalse($profile->isVerified());
        $this->assertTrue($profile->hasVerifiedInstagram());
        $this->assertGreaterThan(0, $profile->portfolioItems()->count());

        // Com assinatura paga própria vigente, revogar/expirar a isenção mantém perfil verificado
        $profile->forceFill([
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => now()->addDays(20),
        ])->save();

        $this->assertTrue($profile->fresh()->isVerified());
    }
}
