<?php

namespace Tests\Feature\Vendor;

use App\Exceptions\BannerCycleFullException;
use App\Features\BetaShowcaseHighlights;
use App\Jobs\ExpireBannerCyclesJob;
use App\Livewire\Admin\BannerCyclesManager;
use App\Livewire\Admin\PlatformSettings;
use App\Livewire\Dashboard\UserPanel;
use App\Livewire\Vendor\VendorBannerCyclesSection;
use App\Livewire\Vendor\VendorProfileModal;
use App\Livewire\Vendor\VendorRegionalHighlightsSection;
use App\Models\BannerCycle;
use App\Models\BannerSubmission;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Services\BannerCycleService;
use App\Services\VendorHighlightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class BannerCyclesAndMonetizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_can_edit_multiple_categories_regions_and_activate_highlight_per_region(): void
    {
        BetaShowcaseHighlights::activate();

        $vendorUser = User::factory()->vendor()->create(['name' => 'Espaço & Sabor']);
        $profile = VendorProfile::factory()->withCategories(['buffet'])->create([
            'user_id' => $vendorUser->id,
            'business_name' => 'Espaço & Sabor Eventos',
            'state' => 'SP',
            'city' => 'Campinas',
            'serves_nationwide' => false,
            'is_regional_highlight' => false,
            'highlight_expires_at' => null,
        ]);

        $this->actingAs($vendorUser);

        // Cannot save empty categories
        Livewire::test(VendorProfileModal::class)
            ->call('openProfileModal')
            ->set('profile_categories', [])
            ->call('saveVendorProfile')
            ->assertHasErrors(['profile_categories']);

        // Cannot save empty service regions when serves_nationwide is false
        Livewire::test(VendorProfileModal::class)
            ->call('openProfileModal')
            ->set('service_regions', [])
            ->set('serves_nationwide', false)
            ->call('saveVendorProfile')
            ->assertHasErrors(['service_regions']);

        // Can update to multiple categories and multiple regions
        Livewire::test(VendorProfileModal::class)
            ->call('openProfileModal')
            ->set('profile_categories', ['buffet', 'espaco', 'decoracao'])
            ->set('profile_category', 'buffet')
            ->set('service_regions', ['campinas-e-regiao', 'sao-paulo-e-grande-sp'])
            ->set('serves_nationwide', false)
            ->call('saveVendorProfile')
            ->assertHasNoErrors()
            ->assertDispatched('vendor-profile-updated')
            ->assertDispatched('toast', message: 'Perfil profissional atualizado com sucesso.');

        Livewire::test(UserPanel::class)
            ->assertSee('Buffet & Gastronomia')
            ->assertSee('Espaço & Recepção')
            ->assertSee('Decoração')
            ->assertSee('Campinas e Região')
            ->assertSee('São Paulo e Grande SP')
            ->assertSeeLivewire(VendorRegionalHighlightsSection::class);

        $profile->refresh();
        $this->assertSame('buffet', $profile->category);
        $this->assertSame(['buffet', 'espaco', 'decoracao'], $profile->categories);
        $this->assertSame(['campinas-e-regiao', 'sao-paulo-e-grande-sp'], $profile->serviceRegionSlugs());

        // Cannot activate highlight for a region the vendor does NOT serve
        Livewire::test(VendorRegionalHighlightsSection::class)
            ->call('activateHighlightForRegion', 'curitiba-e-litoral-pr')
            ->assertHasErrors(['highlight']);

        $this->assertDatabaseMissing('vendor_regional_highlights', [
            'vendor_profile_id' => $profile->id,
            'region_slug' => 'curitiba-e-litoral-pr',
        ]);

        // Activate highlight strictly for Campinas e Região
        $expectedPrice = number_format((float) PlatformSetting::current()->regional_highlight_monthly_price, 2, '.', '');

        Livewire::test(VendorRegionalHighlightsSection::class)
            ->call('activateHighlightForRegion', 'campinas-e-regiao')
            ->assertHasNoErrors()
            ->assertDispatched('vendor-highlights-updated')
            ->assertDispatched('toast');

        $this->assertDatabaseHas('vendor_regional_highlights', [
            'vendor_profile_id' => $profile->id,
            'region_slug' => 'campinas-e-regiao',
            'price_paid' => $expectedPrice,
        ]);

        $this->assertTrue($profile->hasActiveRegionalHighlight('campinas-e-regiao'));
        $this->assertFalse($profile->hasActiveRegionalHighlight('sao-paulo-e-grande-sp'));

        // Renewing adds +30 days on top of existing expiration
        $firstExpiry = $profile->regionalHighlights()->where('region_slug', 'campinas-e-regiao')->firstOrFail()->expires_at;
        $renewed = app(VendorHighlightService::class)->activateForRegion($profile, 'campinas-e-regiao', 1);
        $this->assertEqualsWithDelta(30, $firstExpiry->diffInDays($renewed->expires_at), 1);

        // Enabling serves_nationwide allows saving with empty service_regions and highlighting any region
        Livewire::test(VendorProfileModal::class)
            ->call('openProfileModal')
            ->set('service_regions', [])
            ->set('serves_nationwide', true)
            ->call('saveVendorProfile')
            ->assertHasNoErrors();

        Livewire::test(VendorRegionalHighlightsSection::class)
            ->set('nationwideRegionSlug', 'curitiba-e-litoral-pr')
            ->call('activateNationwideHighlight')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $this->assertTrue($profile->fresh()->hasActiveRegionalHighlight('curitiba-e-litoral-pr'));

        // Invalid region slug rejected by service
        $this->expectException(InvalidArgumentException::class);
        app(VendorHighlightService::class)->activateForRegion($profile, 'regiao-inexistente');
    }

    public function test_vendors_serving_region_even_from_outside_city_can_submit_and_sixth_activation_is_blocked(): void
    {
        BetaShowcaseHighlights::activate();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        // Admin creates an active cycle for São Paulo e Grande SP with 5 slots
        Livewire::test(PlatformSettings::class)
            ->assertSeeLivewire(BannerCyclesManager::class);

        Livewire::test(BannerCyclesManager::class)
            ->set('cycle_title', 'Ciclo Bimestral Mai-Jun • São Paulo e Grande SP')
            ->set('cycle_region_slug', 'sao-paulo-e-grande-sp')
            ->set('cycle_duration_months', 2)
            ->set('cycle_max_slots', 5)
            ->set('cycle_price', '149.90')
            ->set('cycle_starts_at', now()->subDay()->toDateString())
            ->set('cycle_ends_at', now()->addMonths(2)->toDateString())
            ->call('createBannerCycle')
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Ciclo do banner criado com sucesso.')
            ->assertSee('Ciclo Bimestral Mai-Jun • São Paulo e Grande SP');

        $cycle = BannerCycle::query()->firstOrFail();
        $this->assertSame('sao-paulo-e-grande-sp', $cycle->region_slug);
        $this->assertSame(5, $cycle->max_slots);

        // Vendor from Curitiba who does NOT serve São Paulo cannot submit
        $outsideUser = User::factory()->vendor()->create();
        $outsideProfile = VendorProfile::factory()->create([
            'user_id' => $outsideUser->id,
            'state' => 'PR',
            'city' => 'Curitiba',
        ]);

        $this->actingAs($outsideUser);
        Livewire::test(UserPanel::class)
            ->assertSeeLivewire(VendorBannerCyclesSection::class);

        Livewire::test(VendorBannerCyclesSection::class)
            ->assertDontSee('Ciclo Bimestral Mai-Jun • São Paulo e Grande SP')
            ->set('selected_banner_cycle_id', $cycle->id)
            ->set('banner_headline', 'Tentativa de fora da região')
            ->call('submitToBannerCycle')
            ->assertHasErrors(['banner_submission']);

        $this->assertDatabaseMissing('banner_submissions', [
            'vendor_profile_id' => $outsideProfile->id,
        ]);

        // Vendor based in Curitiba/PR who ALSO serves São Paulo e Grande SP CAN see and submit to the SP cycle!
        $crossBorderUser = User::factory()->vendor()->create(['name' => 'Fornecedor Cross-State 1']);
        $crossBorderProfile = VendorProfile::factory()
            ->withCategories(['decoracao'])
            ->withRegions(['curitiba-e-litoral-pr', 'sao-paulo-e-grande-sp'])
            ->create([
                'user_id' => $crossBorderUser->id,
                'business_name' => 'Fornecedor Cross-State 1',
                'state' => 'PR',
                'city' => 'Curitiba',
            ]);

        $this->actingAs($crossBorderUser);
        Livewire::test(VendorBannerCyclesSection::class)
            ->assertSee('Ciclo Bimestral Mai-Jun • São Paulo e Grande SP')
            ->assertSee('5 de 5 vagas disponíveis')
            ->set('selected_banner_cycle_id', $cycle->id)
            ->set('banner_headline', 'Atendimento SP vindo de Curitiba')
            ->call('submitToBannerCycle')
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Candidatura ao Banner Principal enviada com sucesso! Aguarde a aprovação.');

        $this->assertDatabaseHas('banner_submissions', [
            'banner_cycle_id' => $cycle->id,
            'vendor_profile_id' => $crossBorderProfile->id,
        ]);

        // Plus 5 more regional vendors in São Paulo e Grande SP submit applications (total 6)
        foreach (range(2, 6) as $index) {
            $user = User::factory()->vendor()->create(['name' => "Fornecedor SP {$index}"]);
            VendorProfile::factory()->withCategories(['decoracao'])->create([
                'user_id' => $user->id,
                'business_name' => "Fornecedor SP {$index}",
                'state' => 'SP',
                'city' => 'São Paulo',
            ]);

            $this->actingAs($user);
            Livewire::test(VendorBannerCyclesSection::class)
                ->assertSee('5 de 5 vagas disponíveis')
                ->set('selected_banner_cycle_id', $cycle->id)
                ->set('banner_headline', "Destaque Exclusivo Fornecedor {$index}")
                ->set('banner_cta_link', "https://exemplo.com.br/fornecedor-{$index}")
                ->call('submitToBannerCycle')
                ->assertHasNoErrors()
                ->assertDispatched('toast', message: 'Candidatura ao Banner Principal enviada com sucesso! Aguarde a aprovação.');
        }

        $submissions = BannerSubmission::query()
            ->where('banner_cycle_id', $cycle->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(6, $submissions);

        // Admin approves the first 5 submissions (slots 1..5)
        $this->actingAs($admin);

        foreach ($submissions->take(5) as $idx => $submission) {
            $expectedSlot = $idx + 1;

            Livewire::test(BannerCyclesManager::class)
                ->call('approveBannerSubmission', $submission->id)
                ->assertHasNoErrors()
                ->assertDispatched(
                    'toast',
                    message: "Candidatura de {$submission->vendorProfile->business_name} aprovada na Vaga #{$expectedSlot}."
                );
        }

        $this->assertSame(5, $cycle->activeSubmissions()->count());

        // Vendor sees 0 of 5 slots remaining and a 7th vendor submitting enters waitlist automatically
        $seventhUser = User::factory()->vendor()->create(['name' => 'Fornecedor SP 7']);
        $seventhProfile = VendorProfile::factory()->withCategories(['fotografia'])->create([
            'user_id' => $seventhUser->id,
            'business_name' => 'Fornecedor SP 7',
            'state' => 'SP',
            'city' => 'São Paulo',
        ]);
        $this->actingAs($seventhUser);
        Livewire::test(VendorBannerCyclesSection::class)
            ->assertSee('0 de 5 vagas disponíveis')
            ->set('selected_banner_cycle_id', $cycle->id)
            ->set('banner_headline', 'Fornecedor 7 na Fila')
            ->call('submitToBannerCycle')
            ->assertHasNoErrors()
            ->assertDispatched(
                'toast',
                message: 'Candidatura registrada na Lista de Espera deste ciclo (as 5 vagas já estão preenchidas).'
            );

        $this->assertDatabaseHas('banner_submissions', [
            'banner_cycle_id' => $cycle->id,
            'vendor_profile_id' => $seventhProfile->id,
            'status' => BannerSubmission::STATUS_WAITLIST,
            'slot_number' => null,
        ]);

        // Attempt #1: Admin tries to activate the 6th vendor via BannerCyclesManager -> blocked and moved to waitlist
        $sixthSubmission = $submissions->last()->fresh();
        $this->actingAs($admin);

        Livewire::test(BannerCyclesManager::class)
            ->call('approveBannerSubmission', $sixthSubmission->id)
            ->assertHasErrors(['banner_slot_limit']);

        $sixthSubmission->refresh();
        $this->assertSame(BannerSubmission::STATUS_WAITLIST, $sixthSubmission->status);
        $this->assertNull($sixthSubmission->slot_number);
        $this->assertSame(5, $cycle->activeSubmissions()->count());

        // Attempt #2: Service layer throws BannerCycleFullException
        $service = app(BannerCycleService::class);
        $thrownByService = false;

        try {
            $service->activateSubmission($sixthSubmission);
        } catch (BannerCycleFullException) {
            $thrownByService = true;
        }

        $this->assertTrue($thrownByService, 'BannerCycleService must block activating a 6th slot.');
        $this->assertSame(5, $cycle->activeSubmissions()->count());

        // Attempt #3: Direct Eloquent model mutation throws BannerCycleFullException
        $thrownByModel = false;

        try {
            $sixthSubmission->update(['status' => BannerSubmission::STATUS_ACTIVE, 'slot_number' => 6]);
        } catch (BannerCycleFullException) {
            $thrownByModel = true;
        }

        $this->assertTrue($thrownByModel, 'BannerSubmission model guard must block activating a 6th slot.');
        $this->assertSame(5, $cycle->activeSubmissions()->count());

        // Freeing slot #3 allows the 6th vendor to be approved into slot #3 while keeping max 5 active
        $thirdSubmission = $submissions->get(2)->fresh();

        Livewire::test(BannerCyclesManager::class)
            ->call('waitlistBannerSubmission', $thirdSubmission->id)
            ->assertDispatched('toast', message: "{$thirdSubmission->vendorProfile->business_name} movido para a Lista de Espera.")
            ->call('approveBannerSubmission', $sixthSubmission->id)
            ->assertHasNoErrors()
            ->assertDispatched(
                'toast',
                message: "Candidatura de {$sixthSubmission->vendorProfile->business_name} aprovada na Vaga #3."
            );

        $this->assertSame(5, $cycle->activeSubmissions()->count());
        $this->assertSame(3, $sixthSubmission->fresh()->slot_number);
    }

    public function test_admin_banner_max_slots_setting_enforces_hard_limit_of_five(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(PlatformSettings::class)
            ->set('banner_max_slots', 6)
            ->call('save')
            ->assertHasErrors(['banner_max_slots']);

        Livewire::test(BannerCyclesManager::class)
            ->set('cycle_title', 'Ciclo Inválido 6 Vagas')
            ->set('cycle_region_slug', 'sao-paulo-e-grande-sp')
            ->set('cycle_duration_months', 2)
            ->set('cycle_max_slots', 6)
            ->set('cycle_price', '149.90')
            ->set('cycle_starts_at', now()->toDateString())
            ->set('cycle_ends_at', now()->addMonths(2)->toDateString())
            ->call('createBannerCycle')
            ->assertHasErrors(['cycle_max_slots']);
    }

    public function test_beta_flag_disabled_hides_vendor_monetization_sections_executes_zero_queries_and_returns_403(): void
    {
        $this->assertFalse(BetaShowcaseHighlights::isEnabled());

        $vendorUser = User::factory()->vendor()->create(['name' => 'Estúdio Beta']);
        VendorProfile::factory()
            ->withCategories(['fotografia'])
            ->withRegions(['campinas-e-regiao'])
            ->withRegionalHighlight('campinas-e-regiao', now()->addDays(20))
            ->create([
                'user_id' => $vendorUser->id,
                'business_name' => 'Estúdio Beta Foto',
                'state' => 'SP',
                'city' => 'Campinas',
            ]);

        $this->actingAs($vendorUser);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        Livewire::test(UserPanel::class)
            ->assertOk()
            ->assertSee('Agenda de Noivos')
            ->assertSee('Perfil Verificado & Portfólio')
            ->assertSee('Ver Vitrine')
            ->assertDontSee('Destaque por Praça')
            ->assertDontSee('Gerenciar Destaques')
            ->assertDontSee('Perfil Verificado & Banner')
            ->assertDontSee('Candidatar ao Banner')
            ->assertDontSeeLivewire(VendorRegionalHighlightsSection::class)
            ->assertDontSeeLivewire(VendorBannerCyclesSection::class);

        $forbiddenQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'banner_cycles')
                || str_contains($sql, 'banner_submissions')
                || str_contains($sql, 'vendor_regional_highlights'),
        );

        $this->assertCount(
            0,
            $forbiddenQueries,
            'Expected zero queries on highlight/banner tables in vendor panel when beta flag is disabled.',
        );

        // Direct Livewire mounts return 403 Forbidden
        Livewire::test(VendorRegionalHighlightsSection::class)->assertForbidden();
        Livewire::test(VendorBannerCyclesSection::class)->assertForbidden();

        // Activating the flag restores both sections on UserPanel
        BetaShowcaseHighlights::activate();

        Livewire::test(UserPanel::class)
            ->assertOk()
            ->assertSee('Destaque por Praça')
            ->assertSee('Perfil Verificado & Banner')
            ->assertSee('Candidatar ao Banner')
            ->assertSeeLivewire(VendorRegionalHighlightsSection::class)
            ->assertSeeLivewire(VendorBannerCyclesSection::class);

        // Server-side actions return 403 when flag is deactivated after mount
        $highlightsComponent = Livewire::test(VendorRegionalHighlightsSection::class)->assertOk();
        $bannerComponent = Livewire::test(VendorBannerCyclesSection::class)->assertOk();

        BetaShowcaseHighlights::deactivate();

        $highlightsComponent
            ->call('activateHighlightForRegion', 'campinas-e-regiao')
            ->assertForbidden();

        $bannerComponent
            ->call('submitToBannerCycle')
            ->assertForbidden();
    }

    public function test_regional_highlight_and_banner_cycle_exemptions_enforce_anti_abuse_slot_caps_and_beta_flag(): void
    {
        $admin = User::factory()->admin()->create();
        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'state' => 'SP',
            'city' => 'Campinas',
        ]);

        VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_REGIONAL_HIGHLIGHT)->expiringIn(12)->create([
            'vendor_profile_id' => $profile->id,
            'granted_by_user_id' => $admin->id,
        ]);
        VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_BANNER_CYCLE)->permanent()->create([
            'vendor_profile_id' => $profile->id,
            'granted_by_user_id' => $admin->id,
        ]);

        $this->actingAs($vendorUser);

        // Beta desligada continua bloqueando mesmo com isenção ativa
        BetaShowcaseHighlights::deactivate();
        Livewire::test(VendorRegionalHighlightsSection::class)->assertForbidden();
        Livewire::test(VendorBannerCyclesSection::class)->assertForbidden();

        // Ativa Beta
        BetaShowcaseHighlights::activate();

        $highlightService = app(VendorHighlightService::class);
        $highlight = $highlightService->activateForRegion($profile, 'campinas-e-regiao');

        $this->assertSame('0.00', (string) $highlight->price_paid);
        $exemptionExpiry = $profile->activeFeeExemption(VendorFeeExemption::TYPE_REGIONAL_HIGHLIGHT)->expires_at;
        $this->assertSame($exemptionExpiry->toDateTimeString(), $highlight->expires_at->toDateTimeString());

        // Tentar empilhar +30 dias novamente é recusado
        try {
            $highlightService->activateForRegion($profile, 'campinas-e-regiao');
            $this->fail('Expected InvalidArgumentException when trying to extend exempt highlight past cap.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('limite atual', $exception->getMessage());
        }

        // UI do fornecedor exibe R$ 0,00 (Isento)
        Livewire::test(VendorRegionalHighlightsSection::class)
            ->assertSee('R$ 0,00 (Isento)');

        // Banner Cycle: grava is_fee_exempt = true e mantém paid_at = null ao ativar
        $cycle = BannerCycle::factory()->forRegion('campinas-e-regiao')->create([
            'is_active' => true,
            'max_slots' => 5,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonths(2),
        ]);

        $bannerService = app(BannerCycleService::class);
        $submission = $bannerService->submitVendor($cycle, $profile, [
            'headline' => 'Banner Isento Campinas',
        ]);

        $this->assertTrue($submission->is_fee_exempt);
        $this->assertNull($submission->paid_at);

        $activated = $bannerService->activateSubmission($submission);
        $this->assertSame(BannerSubmission::STATUS_ACTIVE, $activated->status);
        $this->assertTrue($activated->is_fee_exempt);
        $this->assertNull($activated->paid_at);

        // Limite rígido de 5 vagas continua valendo para fornecedor isento
        $otherVendors = VendorProfile::factory()->count(4)->create([
            'state' => 'SP',
            'city' => 'Campinas',
        ]);
        foreach ($otherVendors as $otherVendor) {
            $otherSub = $bannerService->submitVendor($cycle, $otherVendor, ['headline' => 'Outro']);
            $bannerService->activateSubmission($otherSub);
        }

        $sixthVendor = VendorProfile::factory()->create(['state' => 'SP', 'city' => 'Campinas']);
        VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_BANNER_CYCLE)->permanent()->create([
            'vendor_profile_id' => $sixthVendor->id,
            'granted_by_user_id' => $admin->id,
        ]);

        $sixthSubmission = $bannerService->submitVendor($cycle, $sixthVendor, ['headline' => 'Sexto Isento']);
        $this->assertSame(BannerSubmission::STATUS_WAITLIST, $sixthSubmission->status);
        $this->assertTrue($sixthSubmission->is_fee_exempt);

        // Admin visualiza badge "Isento de taxa"
        $this->actingAs($admin);
        Livewire::test(BannerCyclesManager::class)
            ->assertSee('Banner Isento Campinas')
            ->assertSee('Isento de taxa');
    }

    public function test_expire_banner_cycles_job_deactivates_only_past_cycles(): void
    {
        $pastCycle = BannerCycle::factory()->create([
            'is_active' => true,
            'starts_at' => now()->subMonths(3),
            'ends_at' => now()->subMinute(),
        ]);

        $runningCycle = BannerCycle::factory()->create([
            'is_active' => true,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(25),
        ]);

        $futureCycle = BannerCycle::factory()->create([
            'is_active' => true,
            'starts_at' => now()->addDays(10),
            'ends_at' => now()->addDays(70),
        ]);

        $alreadyInactive = BannerCycle::factory()->create([
            'is_active' => false,
            'starts_at' => now()->subMonths(4),
            'ends_at' => now()->subMonths(2),
        ]);

        (new ExpireBannerCyclesJob)->handle();

        $this->assertFalse($pastCycle->fresh()->is_active);
        $this->assertTrue($runningCycle->fresh()->is_active);
        $this->assertTrue($futureCycle->fresh()->is_active);
        $this->assertFalse($alreadyInactive->fresh()->is_active);
    }
}
