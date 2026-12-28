<?php

namespace Tests\Feature\Showcase;

use App\Features\BetaShowcaseHighlights;
use App\Livewire\Auth\Register;
use App\Livewire\Vendor\VendorDetailModal;
use App\Livewire\Vendor\VendorShowcase;
use App\Models\BannerCycle;
use App\Models\BannerSubmission;
use App\Models\User;
use App\Models\VendorContactClick;
use App\Models\VendorFeeExemption;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class VendorShowcaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_multi_category_vendor_appears_in_all_selected_categories_on_showcase(): void
    {
        Livewire::test(Register::class)
            ->call('selectRole', User::ROLE_VENDOR)
            ->set('name', 'Studio Beleza Completa')
            ->set('state', 'SP')
            ->set('city', 'São Paulo')
            ->set('email', 'beleza@exemplo.com.br')
            ->set('vendor_categories', ['maquiagem', 'penteado'])
            ->set('password', 'segredo123')
            ->set('password_confirmation', 'segredo123')
            ->call('register')
            ->assertHasNoErrors();

        $registeredProfile = VendorProfile::query()
            ->where('business_name', 'Studio Beleza Completa')
            ->firstOrFail();

        $this->assertSame('SP', $registeredProfile->state);
        $this->assertSame('São Paulo', $registeredProfile->city);
        $this->assertSame('maquiagem', $registeredProfile->category);
        $this->assertSame(['maquiagem', 'penteado'], $registeredProfile->categories);
        $this->assertSame(['sao-paulo-e-grande-sp'], $registeredProfile->serviceRegionSlugs());

        $buffetVendor = VendorProfile::factory()->withCategories(['buffet'])->create([
            'business_name' => 'Buffet Sabor Paulista',
            'state' => 'SP',
            'city' => 'São Paulo',
        ]);

        $curitibaBeautyVendor = VendorProfile::factory()->withCategories(['maquiagem', 'penteado'])->create([
            'business_name' => 'Studio Beleza Sul',
            'state' => 'PR',
            'city' => 'Curitiba',
        ]);

        Livewire::test(VendorShowcase::class)
            ->call('selectRegion', 'sao-paulo-e-grande-sp')
            ->set('categoryFilter', 'maquiagem')
            ->assertSee('Studio Beleza Completa')
            ->assertDontSee($buffetVendor->business_name)
            ->assertDontSee($curitibaBeautyVendor->business_name)
            ->set('categoryFilter', 'penteado')
            ->assertSee('Studio Beleza Completa')
            ->assertDontSee($buffetVendor->business_name)
            ->set('categoryFilter', 'buffet')
            ->assertSee($buffetVendor->business_name)
            ->assertDontSee('Studio Beleza Completa');
    }

    public function test_multi_region_coverage_matches_selected_regions_and_mapped_cities(): void
    {
        $multiRegionVendor = VendorProfile::factory()
            ->withCategories(['fotografia'])
            ->withRegions(['sao-paulo-e-grande-sp', 'campinas-e-regiao', 'litoral-norte-sp'])
            ->create([
                'business_name' => 'Lentes Multi-Região',
                'state' => 'SP',
                'city' => 'São Paulo',
            ]);

        $this->assertSame(
            ['campinas-e-regiao', 'litoral-norte-sp', 'sao-paulo-e-grande-sp'],
            $multiRegionVendor->serviceRegionSlugs(),
        );

        // Appears in Campinas by mapped city (Valinhos) and shows headquarters city
        Livewire::test(VendorShowcase::class)
            ->call('selectRegion', 'campinas-e-regiao', 'Valinhos')
            ->assertSee('Lentes Multi-Região')
            ->assertSee('Sede: São Paulo - SP')
            ->assertSee('Valinhos');

        // Appears in Litoral Norte SP
        Livewire::test(VendorShowcase::class)
            ->call('selectRegion', 'litoral-norte-sp', 'Maresias')
            ->assertSee('Lentes Multi-Região');

        // Does NOT appear in Curitiba (not served and not nationwide)
        Livewire::test(VendorShowcase::class)
            ->call('selectRegion', 'curitiba-e-litoral-pr')
            ->assertDontSee('Lentes Multi-Região');
    }

    public function test_three_layer_ordering_highlight_isolation_and_random_shuffle(): void
    {
        BetaShowcaseHighlights::activate();

        // Layer 1: Paid highlights specifically in Campinas e Região (3 vendors)
        $campinasHighlights = collect();
        foreach (range(1, 3) as $index) {
            $campinasHighlights->push(
                VendorProfile::factory()
                    ->withCategories(['decoracao'])
                    ->withRegions(['campinas-e-regiao'])
                    ->withRegionalHighlight('campinas-e-regiao', now()->addDays(20))
                    ->create([
                        'business_name' => "Destaque Campinas {$index}",
                        'state' => 'SP',
                        'city' => 'Campinas',
                    ])
            );
        }

        // Layer 2: Vendor with PAID highlight in São Paulo, serving Campinas organically (NO badge in Campinas!)
        $spHighlightServingCampinas = VendorProfile::factory()
            ->withCategories(['decoracao'])
            ->withRegions(['sao-paulo-e-grande-sp', 'campinas-e-regiao'])
            ->withRegionalHighlight('sao-paulo-e-grande-sp', now()->addDays(20))
            ->create([
                'business_name' => 'Destaque SP Orgânico em Campinas',
                'state' => 'SP',
                'city' => 'São Paulo',
            ]);

        // Layer 2: Expired highlight in Campinas (treated as organic)
        $expiredCampinas = VendorProfile::factory()
            ->withCategories(['decoracao'])
            ->withRegions(['campinas-e-regiao'])
            ->withRegionalHighlight('campinas-e-regiao', now()->subDay())
            ->create([
                'business_name' => 'Destaque Campinas Expirado',
                'state' => 'SP',
                'city' => 'Campinas',
            ]);

        // Layer 2: Organic Campinas vendor
        $organicCampinas = VendorProfile::factory()
            ->withCategories(['decoracao'])
            ->withRegions(['campinas-e-regiao'])
            ->create([
                'business_name' => 'Orgânico Campinas',
                'state' => 'SP',
                'city' => 'Vinhedo',
            ]);

        // Layer 3: Nationwide vendor without explicit Campinas region
        $nationwideVendor = VendorProfile::factory()
            ->withCategories(['decoracao'])
            ->withRegions(['curitiba-e-litoral-pr'])
            ->nationwide()
            ->create([
                'business_name' => 'Destination Wedding Brasil',
                'state' => 'PR',
                'city' => 'Curitiba',
            ]);

        $layer1Ids = $campinasHighlights->pluck('id')->all();
        $layer2Ids = [$spHighlightServingCampinas->id, $expiredCampinas->id, $organicCampinas->id];
        $layer3Ids = [$nationwideVendor->id];
        $observedTopOrders = [];

        for ($attempt = 0; $attempt < 15; $attempt++) {
            $html = Livewire::test(VendorShowcase::class)
                ->call('selectRegion', 'campinas-e-regiao')
                ->set('categoryFilter', 'decoracao')
                ->html();

            preg_match_all('/data-vendor-id="(\d+)"/', $html, $matches);
            $renderedIds = array_map('intval', $matches[1] ?? []);

            $this->assertCount(7, $renderedIds);

            $topThree = array_slice($renderedIds, 0, 3);
            $middleThree = array_slice($renderedIds, 3, 3);
            $bottomOne = array_slice($renderedIds, 6, 1);

            $this->assertEqualsCanonicalizing($layer1Ids, $topThree);
            $this->assertEqualsCanonicalizing($layer2Ids, $middleThree);
            $this->assertSame($layer3Ids, $bottomOne);

            if ($attempt === 0) {
                // Verify contextual highlight badge isolation
                $this->assertStringContainsString('Destaque em Campinas e Região', $html);
                $this->assertStringContainsString('Atende todo o Brasil', $html);
                $this->assertMatchesRegularExpression(
                    '/data-vendor-id="'.$spHighlightServingCampinas->id.'"\s+data-highlight="false"/',
                    $html,
                );
            }

            $observedTopOrders[] = implode(',', $topThree);
        }

        $this->assertGreaterThan(
            1,
            count(array_unique($observedTopOrders)),
            'Highlighted vendors should shuffle randomly across requests.'
        );

        // And when filtering São Paulo, the SP-highlighted vendor IS in Layer 1 with highlight badge!
        $spHtml = Livewire::test(VendorShowcase::class)
            ->call('selectRegion', 'sao-paulo-e-grande-sp')
            ->set('categoryFilter', 'decoracao')
            ->html();

        $this->assertStringContainsString('Destaque em São Paulo e Grande SP', $spHtml);
        $this->assertMatchesRegularExpression(
            '/data-vendor-id="'.$spHighlightServingCampinas->id.'"\s+data-highlight="true"/',
            $spHtml,
        );
    }

    public function test_showcase_supports_legacy_uf_city_urls_and_displays_up_to_five_banner_slots(): void
    {
        BetaShowcaseHighlights::activate();

        $cycle = BannerCycle::factory()->forRegion('sao-paulo-e-grande-sp')->create([
            'title' => 'Ciclo Bimestral • São Paulo e Grande SP',
            'max_slots' => 5,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonths(2),
            'is_active' => true,
        ]);

        foreach (range(1, 5) as $slot) {
            $vendor = VendorProfile::factory()->withCategories(['fotografia'])->create([
                'business_name' => "Banner Fotografia {$slot}",
                'state' => 'SP',
                'city' => 'São Paulo',
            ]);

            BannerSubmission::factory()->active($slot)->create([
                'banner_cycle_id' => $cycle->id,
                'vendor_profile_id' => $vendor->id,
                'headline' => "Oferta Banner Slot {$slot}",
            ]);
        }

        $waitlistVendor = VendorProfile::factory()->withCategories(['fotografia'])->create([
            'business_name' => 'Fornecedor Fila Espera',
            'state' => 'SP',
            'city' => 'São Paulo',
        ]);
        BannerSubmission::factory()->waitlist()->create([
            'banner_cycle_id' => $cycle->id,
            'vendor_profile_id' => $waitlistVendor->id,
            'headline' => 'Chamada Waitlist Não Exibida',
        ]);

        // Legacy URL ?uf=SP&cidade=São Paulo resolves automatically to sao-paulo-e-grande-sp
        $this->get(route('showcase.index', ['uf' => 'SP', 'cidade' => 'São Paulo']))
            ->assertOk()
            ->assertSee('Banner Principal')
            ->assertSee('5 de 5 vagas em destaque')
            ->assertSee('Oferta Banner Slot 1')
            ->assertSee('Oferta Banner Slot 5')
            ->assertSee('São Paulo e Grande SP')
            ->assertDontSee('Chamada Waitlist Não Exibida')
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades');

        $targetVendor = VendorProfile::query()->where('business_name', 'Banner Fotografia 2')->firstOrFail();

        $this->get(route('showcase.show', $targetVendor->slug))
            ->assertOk()
            ->assertSee('Banner Fotografia 2')
            ->assertSee('Áreas de Atuação')
            ->assertSee('Regiões de Atendimento');

        $this->get('/vitrine/fornecedor-inexistente-999')
            ->assertNotFound();
    }

    public function test_authenticated_couple_can_link_showcase_vendor_to_wedding_budget_in_one_click(): void
    {
        $vendorUser = User::factory()->vendor()->create([
            'name' => 'Camila Makeup & Hair',
            'email' => 'camila@makeup.com.br',
        ]);
        $vendorProfile = VendorProfile::factory()->withCategories(['maquiagem', 'penteado'])->create([
            'user_id' => $vendorUser->id,
            'business_name' => 'Ateliê Camila Beauty',
            'state' => 'SP',
            'city' => 'Campinas',
            'whatsapp' => '(19) 99111-2222',
        ]);

        $coupleUser = User::factory()->couple()->create(['name' => 'Mariana & João']);
        $wedding = Wedding::factory()->create([
            'user_id' => $coupleUser->id,
            'partner_1_name' => 'Mariana',
            'partner_2_name' => 'João',
            'state' => 'SP',
            'city' => 'Campinas',
        ]);

        // Vendor cannot link showcase vendor to a wedding
        $this->actingAs($vendorUser);
        Livewire::test(VendorShowcase::class)
            ->call('linkVendorToWedding', $vendorProfile->id)
            ->assertForbidden();

        // Couple filters by their region & category and links vendor in 1 click
        $this->actingAs($coupleUser);

        $this->get(route('showcase.index'))
            ->assertOk()
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades');

        Livewire::test(VendorShowcase::class)
            ->call('applyCoupleRegion')
            ->assertSet('regionFilter', 'campinas-e-regiao')
            ->assertSet('cityContext', 'Campinas')
            ->set('categoryFilter', 'penteado')
            ->assertSee('Ateliê Camila Beauty')
            ->call('linkVendorToWedding', $vendorProfile->id)
            ->assertDispatched('toast', message: 'Ateliê Camila Beauty vinculado ao orçamento do seu casamento!')
            ->assertSee('Em orçamento • Ver no Painel')
            // Clicking again does not create duplicate
            ->call('linkVendorToWedding', $vendorProfile->id)
            ->assertDispatched('toast', message: 'Ateliê Camila Beauty já está vinculado ao seu casamento.');

        $this->assertDatabaseCount('wedding_vendors', 1);

        $linked = WeddingVendor::query()->where('wedding_id', $wedding->id)->first();
        $this->assertNotNull($linked);
        $this->assertSame($vendorProfile->id, $linked->vendor_profile_id);
        $this->assertSame('Ateliê Camila Beauty', $linked->vendor_name);
        $this->assertSame('penteado', $linked->category);
        $this->assertSame(WeddingVendor::STATUS_QUOTING, $linked->status);
        $this->assertSame('0.00', (string) $linked->estimated_amount);
        $this->assertSame('camila@makeup.com.br', $linked->contact_email);
        $this->assertSame('(19) 99111-2222', $linked->contact_phone);

        // Appears inside couple's budget dashboard
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ateliê Camila Beauty')
            ->assertSee('Explorar Vitrine');

        // Couple without wedding record yet gets one auto-provisioned on 1-click link
        $freshCouple = User::factory()->couple()->create(['name' => 'Bianca & Tiago']);
        $this->actingAs($freshCouple);

        Livewire::test(VendorShowcase::class)
            ->call('linkVendorToWedding', $vendorProfile->id)
            ->assertDispatched('toast', message: 'Ateliê Camila Beauty vinculado ao orçamento do seu casamento!');

        $this->assertNotNull($freshCouple->fresh()->wedding);
        $this->assertDatabaseHas('wedding_vendors', [
            'wedding_id' => $freshCouple->fresh()->wedding->id,
            'vendor_profile_id' => $vendorProfile->id,
        ]);
    }

    public function test_showcase_gates_portfolio_gallery_and_verified_badge_strictly_by_subscription_and_oauth(): void
    {
        // 1. Free vendor (no subscription, no OAuth)
        $freeVendor = VendorProfile::factory()->withCategories(['fotografia'])->create([
            'business_name' => 'Foto Gratuita Básica',
            'state' => 'SP',
            'city' => 'São Paulo',
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
            'instagram' => '@foto_manual_falsa',
        ]);

        VendorPortfolioItem::factory()->create([
            'vendor_profile_id' => $freeVendor->id,
            'caption' => 'Foto oculta por plano gratuito',
            'display_order' => 1,
            'is_visible' => true,
        ]);

        // 2. Paid vendor WITHOUT OAuth (no badge, no portfolio)
        $paidWithoutOAuth = VendorProfile::factory()
            ->paidPortfolio(now()->addDays(20))
            ->withCategories(['fotografia'])
            ->create([
                'business_name' => 'Pago Sem OAuth',
                'state' => 'SP',
                'city' => 'São Paulo',
                'instagram' => '@nao_verificado',
            ]);

        VendorPortfolioItem::factory()->create([
            'vendor_profile_id' => $paidWithoutOAuth->id,
            'caption' => 'Foto oculta sem OAuth',
            'is_visible' => true,
        ]);

        // 3. Connected OAuth vendor WITHOUT active payment (no badge, no portfolio)
        $oauthWithoutPayment = VendorProfile::factory()
            ->expiredPortfolio(now()->subDay())
            ->withInstagramConnected('17841488880001', 'token_exp_sub', now()->addDays(30), null, now()->subDays(10), '@sem_assinatura')
            ->withCategories(['fotografia'])
            ->create([
                'business_name' => 'OAuth Sem Pagamento',
                'state' => 'SP',
                'city' => 'São Paulo',
            ]);

        VendorPortfolioItem::factory()->create([
            'vendor_profile_id' => $oauthWithoutPayment->id,
            'caption' => 'Foto oculta sem pagamento',
            'is_visible' => true,
        ]);

        $this->get(route('showcase.index', ['regiao' => 'sao-paulo-e-grande-sp', 'categoria' => 'fotografia']))
            ->assertOk()
            ->assertSee('Foto Gratuita Básica')
            ->assertSee('Pago Sem OAuth')
            ->assertSee('OAuth Sem Pagamento')
            ->assertDontSeeHtml('data-verified-badge="true"')
            ->assertDontSee('Foto oculta por plano gratuito')
            ->assertDontSee('Foto oculta sem OAuth')
            ->assertDontSee('Foto oculta sem pagamento')
            ->assertDontSee('Portfólio •');

        $this->get(route('showcase.show', $freeVendor->slug))
            ->assertOk()
            ->assertSee('Foto Gratuita Básica')
            ->assertDontSeeHtml('data-verified-badge="true"')
            ->assertDontSeeHtml('data-portfolio-gallery')
            ->assertDontSee('Foto oculta por plano gratuito');

        // 4. Fully verified vendor (active paid subscription + Instagram OAuth)
        $verifiedVendor = VendorProfile::factory()
            ->verified(now()->addDays(15), '17841488880002', '@decoradora_oficial')
            ->withCategories(['decoracao'])
            ->create([
                'business_name' => 'Decoradora Galeria Ativa',
                'state' => 'SP',
                'city' => 'São Paulo',
                'instagram' => '@apelido_manual',
            ]);

        $secondOrdered = VendorPortfolioItem::factory()->fromInstagram('ig_pub_2')->create([
            'vendor_profile_id' => $verifiedVendor->id,
            'caption' => 'Segundo trabalho em ordem',
            'permalink' => 'https://www.instagram.com/p/segundo/',
            'display_order' => 2,
            'is_visible' => true,
        ]);

        $firstOrdered = VendorPortfolioItem::factory()->fromInstagram('ig_pub_1')->create([
            'vendor_profile_id' => $verifiedVendor->id,
            'caption' => 'Primeiro trabalho em ordem',
            'permalink' => 'https://www.instagram.com/p/primeiro/',
            'display_order' => 1,
            'is_visible' => true,
        ]);

        VendorPortfolioItem::factory()->hidden()->create([
            'vendor_profile_id' => $verifiedVendor->id,
            'caption' => 'Item ocultado pelo fornecedor',
            'display_order' => 3,
        ]);

        $this->get(route('showcase.index', ['regiao' => 'sao-paulo-e-grande-sp', 'categoria' => 'decoracao']))
            ->assertOk()
            ->assertSee('Decoradora Galeria Ativa')
            ->assertSeeHtml('data-verified-badge="true"')
            ->assertSee('@decoradora_oficial')
            ->assertSee('Portfólio • 2 fotos')
            ->assertSee('Ver Perfil e Portfólio');

        $this->get(route('showcase.show', $verifiedVendor->slug))
            ->assertOk()
            ->assertSeeHtml('data-verified-badge="true"')
            ->assertSee('@decoradora_oficial')
            ->assertSee('https://www.instagram.com/decoradora_oficial/')
            ->assertSeeHtml('data-portfolio-gallery')
            ->assertSeeInOrder([
                $firstOrdered->caption,
                $secondOrdered->caption,
            ])
            ->assertSee('https://www.instagram.com/p/primeiro/')
            ->assertSee('https://www.instagram.com/p/segundo/')
            ->assertDontSee('Item ocultado pelo fornecedor');

        // Expired IG token during active paid period KEEPS badge, official handle, and portfolio visible
        $verifiedVendor->update(['instagram_token_expires_at' => now()->subDays(2)]);

        $this->get(route('showcase.show', $verifiedVendor->slug))
            ->assertOk()
            ->assertSeeHtml('data-verified-badge="true"')
            ->assertSee('@decoradora_oficial')
            ->assertSeeHtml('data-portfolio-gallery')
            ->assertSee($firstOrdered->caption);

        // Expiring the paid subscription hides badge and gallery publicly without deleting saved items
        $verifiedVendor->update(['portfolio_expires_at' => now()->subMinute()]);

        $this->get(route('showcase.index', ['regiao' => 'sao-paulo-e-grande-sp', 'categoria' => 'decoracao']))
            ->assertOk()
            ->assertSee('Decoradora Galeria Ativa')
            ->assertDontSeeHtml('data-verified-badge="true"')
            ->assertDontSee('Portfólio •')
            ->assertDontSee('Ver Perfil e Portfólio');

        $this->get(route('showcase.show', $verifiedVendor->slug))
            ->assertOk()
            ->assertSee('Decoradora Galeria Ativa')
            ->assertDontSeeHtml('data-verified-badge="true"')
            ->assertDontSeeHtml('data-portfolio-gallery')
            ->assertDontSee('Primeiro trabalho em ordem')
            ->assertDontSee('Segundo trabalho em ordem');

        $this->assertDatabaseCount('vendor_portfolio_items', 6);
    }

    public function test_showcase_and_modal_execute_zero_portfolio_queries_for_unverified_vendors(): void
    {
        $freeVendor = VendorProfile::factory()->create([
            'state' => 'SP',
            'city' => 'São Paulo',
            'has_paid_portfolio' => false,
        ]);
        $paidWithoutOAuth = VendorProfile::factory()->paidPortfolio(now()->addDays(20))->create([
            'state' => 'SP',
            'city' => 'São Paulo',
        ]);
        $expiredWithOAuth = VendorProfile::factory()
            ->expiredPortfolio(now()->subDay())
            ->withInstagramConnected()
            ->create([
                'state' => 'SP',
                'city' => 'São Paulo',
            ]);

        foreach ([$freeVendor, $paidWithoutOAuth, $expiredWithOAuth] as $vendor) {
            VendorPortfolioItem::factory()->create([
                'vendor_profile_id' => $vendor->id,
                'is_visible' => true,
            ]);
        }

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        Livewire::test(VendorShowcase::class)
            ->call('selectRegion', 'sao-paulo-e-grande-sp')
            ->assertDontSeeHtml('data-verified-badge="true"');

        Livewire::test(VendorDetailModal::class)
            ->dispatch('open-vendor-details', vendorProfileId: $paidWithoutOAuth->id)
            ->assertDontSeeHtml('data-portfolio-gallery');

        $portfolioQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'vendor_portfolio_items'),
        );

        $this->assertCount(0, $portfolioQueries, 'Expected zero queries on vendor_portfolio_items for unverified vendors.');
    }

    public function test_showcase_paginates_deterministically_without_duplicates_or_n_plus_one_queries(): void
    {
        foreach (range(1, 15) as $index) {
            $free = VendorProfile::factory()->create([
                'business_name' => sprintf('Fornecedor Paginado %02d', $index),
                'state' => 'SP',
                'city' => 'São Paulo',
                'has_paid_portfolio' => false,
            ]);

            VendorPortfolioItem::factory()->create([
                'vendor_profile_id' => $free->id,
                'is_visible' => true,
            ]);
        }

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $component = Livewire::test(VendorShowcase::class)
            ->call('selectRegion', 'sao-paulo-e-grande-sp');

        $directPortfolioQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'from "vendor_portfolio_items"')
                && ! str_contains($sql, 'from "vendor_profiles"'),
        );
        $this->assertCount(0, $directPortfolioQueries);

        $regionQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_starts_with(strtolower($sql), 'select')
                && str_contains($sql, 'from "vendor_service_regions"')
                && ! str_contains($sql, 'from "vendor_profiles"'),
        );
        $this->assertLessThanOrEqual(2, count($regionQueries), 'Service regions must be eager-loaded without N+1 queries.');

        $perCardHighlightQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_starts_with(strtolower($sql), 'select')
                && str_contains($sql, 'from "vendor_regional_highlights"')
                && ! str_contains($sql, 'from "vendor_profiles"'),
        );
        $this->assertCount(0, $perCardHighlightQueries, 'Highlight badge must come from subquery flag, not per-card queries.');

        preg_match_all('/data-vendor-id="(\d+)"/', $component->html(), $pageOneMatches);
        $pageOneIds = array_map('intval', $pageOneMatches[1] ?? []);
        $this->assertCount(12, $pageOneIds);

        $component->call('setPage', 2);
        preg_match_all('/data-vendor-id="(\d+)"/', $component->html(), $pageTwoMatches);
        $pageTwoIds = array_map('intval', $pageTwoMatches[1] ?? []);
        $this->assertCount(3, $pageTwoIds);

        $this->assertEmpty(array_intersect($pageOneIds, $pageTwoIds));
        $this->assertCount(15, array_unique([...$pageOneIds, ...$pageTwoIds]));
    }

    public function test_vendor_detail_modal_opens_and_links_in_isolation_without_querying_showcase(): void
    {
        $couple = User::factory()->couple()->create();
        Wedding::factory()->create(['user_id' => $couple->id]);

        $paidVendor = VendorProfile::factory()
            ->verified(now()->addDays(10))
            ->withCategories(['fotografia'])
            ->nationwide()
            ->create(['business_name' => 'Estúdio Modal Isolado']);

        VendorPortfolioItem::factory()->count(2)->create([
            'vendor_profile_id' => $paidVendor->id,
            'is_visible' => true,
        ]);

        $this->actingAs($couple);

        $openQueries = [];
        DB::listen(static function ($query) use (&$openQueries): void {
            $openQueries[] = $query->sql;
        });

        $modal = Livewire::test(VendorDetailModal::class)
            ->dispatch('open-vendor-details', vendorProfileId: $paidVendor->id, preferredCategory: 'fotografia')
            ->assertSet('vendorId', $paidVendor->id)
            ->assertSee('Estúdio Modal Isolado')
            ->assertSee('Regiões de Atendimento')
            ->assertSee('Atende todo o Brasil (Destination Wedding)')
            ->assertSeeHtml('data-portfolio-gallery');

        $openVendorProfileSelects = array_filter(
            $openQueries,
            static fn (string $sql): bool => str_contains($sql, 'from "vendor_profiles"'),
        );

        // open() must not duplicate selectedVendor()'s query
        $this->assertCount(1, $openVendorProfileSelects);

        $linkQueries = [];
        DB::listen(static function ($query) use (&$linkQueries): void {
            $linkQueries[] = $query->sql;
        });

        $modal->call('linkVendorToWedding')
            ->assertDispatched('vendor-linked-to-wedding')
            ->assertDispatched('toast');

        $showcaseQueries = array_filter(
            [...$openQueries, ...$linkQueries],
            static fn (string $sql): bool => str_contains($sql, 'banner_submissions') || str_contains($sql, 'banner_cycles'),
        );

        $this->assertCount(0, $showcaseQueries);
    }

    public function test_beta_flag_disabled_hides_banners_and_highlights_with_zero_queries_on_showcase_modal_and_landing(): void
    {
        $this->assertFalse(BetaShowcaseHighlights::isEnabled());

        $cycle = BannerCycle::factory()->forRegion('campinas-e-regiao')->create([
            'title' => 'Ciclo Oculto Campinas',
            'max_slots' => 5,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonths(2),
            'is_active' => true,
        ]);

        $highlightedVendor = VendorProfile::factory()
            ->withCategories(['decoracao'])
            ->withRegions(['campinas-e-regiao'])
            ->withRegionalHighlight('campinas-e-regiao', now()->addDays(20))
            ->verified(now()->addDays(15))
            ->create([
                'business_name' => 'Decoradora Beta Oculta',
                'state' => 'SP',
                'city' => 'Campinas',
            ]);

        VendorPortfolioItem::factory()->create([
            'vendor_profile_id' => $highlightedVendor->id,
            'caption' => 'Trabalho Portfólio Ativo',
            'is_visible' => true,
        ]);

        BannerSubmission::factory()->active(1)->create([
            'banner_cycle_id' => $cycle->id,
            'vendor_profile_id' => $highlightedVendor->id,
            'headline' => 'Banner Não Deve Aparecer',
        ]);

        $highlightOnlyVendor = VendorProfile::factory()
            ->withCategories(['decoracao'])
            ->withRegions(['sao-paulo-e-grande-sp'])
            ->withRegionalHighlight('campinas-e-regiao', now()->addDays(20))
            ->create([
                'business_name' => 'Fornecedor Apenas Destaque Campinas',
                'state' => 'SP',
                'city' => 'São Paulo',
            ]);

        $organicVendor = VendorProfile::factory()
            ->withCategories(['decoracao'])
            ->withRegions(['campinas-e-regiao'])
            ->create([
                'business_name' => 'Decoradora Orgânica Campinas',
                'state' => 'SP',
                'city' => 'Valinhos',
            ]);

        $nationwideVendor = VendorProfile::factory()
            ->withCategories(['decoracao'])
            ->withRegions(['curitiba-e-litoral-pr'])
            ->nationwide()
            ->create([
                'business_name' => 'Decoradora Nacional',
                'state' => 'PR',
                'city' => 'Curitiba',
            ]);

        $couple = User::factory()->couple()->create();
        Wedding::factory()->create(['user_id' => $couple->id, 'state' => 'SP', 'city' => 'Campinas']);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        // Landing page hides highlight/banner copy and shows free showcase bullet
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Vitrine Regional Gratuita')
            ->assertDontSee('Destaque Regional Justo')
            ->assertDontSee('Banner Principal por Ciclo');

        // Public showcase route renders without banner or highlight badges/copy
        $this->get(route('showcase.index', ['regiao' => 'campinas-e-regiao']))
            ->assertOk()
            ->assertSee('Decoradora Beta Oculta')
            ->assertSee('Portfólio • 1 foto')
            ->assertSee('Decoradora Orgânica Campinas')
            ->assertSee('Decoradora Nacional')
            ->assertDontSee($highlightOnlyVendor->business_name)
            ->assertDontSee('Banner Principal')
            ->assertDontSee('Banner Não Deve Aparecer')
            ->assertDontSee('Ciclo Oculto Campinas')
            ->assertDontSee('Destaque em Campinas e Região')
            ->assertDontSee('Destaque Regional')
            ->assertDontSee('destaque na praça escolhida');

        // Two-layer organic ordering (regional vendors before nationwide), data-highlight="false", filters & 1-click link work
        $this->actingAs($couple);
        $showcase = Livewire::test(VendorShowcase::class)
            ->call('selectRegion', 'campinas-e-regiao')
            ->set('categoryFilter', 'decoracao')
            ->set('search', 'Decoradora')
            ->assertSee('Decoradora Beta Oculta')
            ->assertSee('Decoradora Orgânica Campinas')
            ->assertSee('Decoradora Nacional');

        $html = $showcase->html();
        preg_match_all('/data-vendor-id="(\d+)"/', $html, $matches);
        $renderedIds = array_map('intval', $matches[1] ?? []);

        $this->assertCount(3, $renderedIds);
        $this->assertEqualsCanonicalizing(
            [$highlightedVendor->id, $organicVendor->id],
            array_slice($renderedIds, 0, 2),
        );
        $this->assertSame([$nationwideVendor->id], array_slice($renderedIds, 2, 1));
        $this->assertMatchesRegularExpression(
            '/data-vendor-id="'.$highlightedVendor->id.'"\s+data-highlight="false"/',
            $html,
        );

        // 1-click link still works without touching banner tables
        $showcase
            ->call('linkVendorToWedding', $highlightedVendor->id)
            ->assertDispatched('toast', message: 'Decoradora Beta Oculta vinculado ao orçamento do seu casamento!');

        // Detail modal keeps portfolio gallery and hides highlight badge
        Livewire::test(VendorDetailModal::class)
            ->dispatch('open-vendor-details', vendorProfileId: $highlightedVendor->id, activeRegionSlug: 'campinas-e-regiao')
            ->assertSee('Decoradora Beta Oculta')
            ->assertSeeHtml('data-portfolio-gallery')
            ->assertSee('Trabalho Portfólio Ativo')
            ->assertDontSee('Destaque em Campinas e Região')
            ->assertDontSee('Destaque Regional');

        $forbiddenQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'banner_cycles')
                || str_contains($sql, 'banner_submissions')
                || str_contains($sql, 'vendor_regional_highlights'),
        );

        $this->assertCount(
            0,
            $forbiddenQueries,
            'Expected zero queries on banner_cycles, banner_submissions, and vendor_regional_highlights when beta flag is disabled.',
        );
    }

    public function test_exempt_vendor_requires_instagram_oauth_hides_exemption_reason_and_avoids_n_plus_one(): void
    {
        $admin = User::factory()->admin()->create();

        $exemptWithoutOAuth = VendorProfile::factory()->create([
            'business_name' => 'Isento Sem OAuth',
            'slug' => 'perfil-sem-oauth-teste',
            'state' => 'SP',
            'city' => 'São Paulo',
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
            'instagram_user_id' => null,
            'instagram_verified_at' => null,
        ]);
        VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)->permanent()->create([
            'vendor_profile_id' => $exemptWithoutOAuth->id,
            'granted_by_user_id' => $admin->id,
            'reason' => 'SEGREDO_INTERNO_PERMUTA_123',
        ]);
        VendorPortfolioItem::factory()->create([
            'vendor_profile_id' => $exemptWithoutOAuth->id,
            'is_visible' => true,
        ]);

        // Sem OAuth: 0 queries em vendor_portfolio_items e sem selo
        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        Livewire::test(VendorShowcase::class)
            ->call('selectRegion', 'sao-paulo-e-grande-sp')
            ->assertSee('Isento Sem OAuth')
            ->assertDontSeeHtml('data-verified-badge="true"')
            ->assertDontSee('SEGREDO_INTERNO_PERMUTA_123')
            ->assertDontSee('Isento de cobrança');

        $portfolioQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'vendor_portfolio_items'),
        );
        $this->assertCount(0, $portfolioQueries);

        // Com OAuth: exibe selo e portfólio sem vazar texto de isenção ou motivo interno
        $exemptWithOAuth = VendorProfile::factory()->create([
            'business_name' => 'Estúdio Aurora',
            'state' => 'SP',
            'city' => 'São Paulo',
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
            'instagram_user_id' => 'ig_exempt_ok_99',
            'instagram_verified_at' => now(),
            'instagram_verified_username' => '@estudio_aurora_oficial',
        ]);
        VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)->permanent()->create([
            'vendor_profile_id' => $exemptWithOAuth->id,
            'granted_by_user_id' => $admin->id,
            'reason' => 'MOTIVO_PRIVADO_PARCEIRO_XYZ',
        ]);
        VendorPortfolioItem::factory()->create([
            'vendor_profile_id' => $exemptWithOAuth->id,
            'is_visible' => true,
            'caption' => 'Ensaio Editorial Exclusivo',
        ]);

        $queries = [];
        Livewire::test(VendorShowcase::class)
            ->call('selectRegion', 'sao-paulo-e-grande-sp')
            ->assertSee('Estúdio Aurora')
            ->assertSeeHtml('data-verified-badge="true"')
            ->assertSee('@estudio_aurora_oficial')
            ->assertDontSee('MOTIVO_PRIVADO_PARCEIRO_XYZ')
            ->assertDontSee('isento');

        $exemptionQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_starts_with($sql, 'select')
                && str_contains($sql, 'from "vendor_fee_exemptions"'),
        );
        $this->assertLessThanOrEqual(2, count($exemptionQueries), 'Fee exemptions must be eager-loaded without N+1 queries on showcase.');

        // Modal público também não vaza status de isenção nem reason
        Livewire::test(VendorDetailModal::class)
            ->dispatch('open-vendor-details', vendorProfileId: $exemptWithOAuth->id)
            ->assertSee('Estúdio Aurora')
            ->assertSeeHtml('data-portfolio-gallery')
            ->assertDontSee('MOTIVO_PRIVADO_PARCEIRO_XYZ')
            ->assertDontSee('isento');
    }

    public function test_showcase_renders_direct_contact_channels_without_prices_and_respects_preferred_channel(): void
    {
        BetaShowcaseHighlights::activate();

        $cycle = BannerCycle::factory()->forRegion('campinas-e-regiao')->create([
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonths(2),
            'is_active' => true,
        ]);

        $whatsappOnly = VendorProfile::factory()->whatsappOnly('(19) 99100-0001')->create([
            'business_name' => 'Somente WhatsApp Studio',
            'state' => 'SP',
            'city' => 'Campinas',
        ]);

        $instagramOnly = VendorProfile::factory()->instagramOnly('@somente_insta')->create([
            'business_name' => 'Somente Instagram Ateliê',
            'state' => 'SP',
            'city' => 'Campinas',
        ]);

        $bothPreferIg = VendorProfile::factory()->preferringChannel(VendorContactClick::CHANNEL_INSTAGRAM)->create([
            'business_name' => 'Ambos Prefere IG',
            'state' => 'SP',
            'city' => 'Campinas',
            'whatsapp' => '(19) 99100-0002',
            'instagram' => '@ambos_pref_ig',
        ]);

        BannerSubmission::factory()->active(1)->create([
            'banner_cycle_id' => $cycle->id,
            'vendor_profile_id' => $bothPreferIg->id,
            'headline' => 'Chamada Sem Preço',
        ]);

        $html = $this->get(route('showcase.index', ['regiao' => 'campinas-e-regiao']))
            ->assertOk()
            ->assertDontSee('A partir de')
            ->assertDontSee('Pacotes a partir de')
            ->assertSee('Conversar no WhatsApp')
            ->assertSee('Conversar no Instagram')
            ->getContent();

        $this->assertStringContainsString('/vitrine/'.$whatsappOnly->slug.'/conversar/whatsapp', $html);
        $this->assertStringNotContainsString('/vitrine/'.$whatsappOnly->slug.'/conversar/instagram', $html);

        $this->assertStringContainsString('/vitrine/'.$instagramOnly->slug.'/conversar/instagram', $html);
        $this->assertStringNotContainsString('/vitrine/'.$instagramOnly->slug.'/conversar/whatsapp', $html);

        // Preferred channel (instagram) appears first with primary priority for $bothPreferIg
        $this->assertMatchesRegularExpression(
            '/href="[^"]*\/vitrine\/'.preg_quote($bothPreferIg->slug, '/').'\/conversar\/instagram[^"]*"[^>]*data-contact-channel="instagram"[^>]*data-contact-priority="primary"/s',
            $html,
        );

        // Detail modal also hides prices and exposes direct contact CTAs
        Livewire::test(VendorDetailModal::class)
            ->dispatch('open-vendor-details', vendorProfileId: $bothPreferIg->id)
            ->assertSee('Conversar no Instagram')
            ->assertSee('Conversar no WhatsApp')
            ->assertDontSee('A partir de')
            ->assertDontSee('Pacotes a partir de');
    }

    public function test_contact_redirect_builds_safe_urls_includes_couple_profile_link_and_deduplicates_clicks(): void
    {
        $vendorOwner = User::factory()->vendor()->create();
        $vendor = VendorProfile::factory()->create([
            'user_id' => $vendorOwner->id,
            'business_name' => 'Ateliê Solar',
            'category' => 'decoracao',
            'categories' => ['decoracao', 'espaco'],
            'state' => 'SP',
            'city' => 'Campinas',
            'whatsapp' => '(19) 98765-4321',
            'instagram' => '@atelie_solar',
        ]);

        $noChannelVendor = VendorProfile::factory()->create([
            'whatsapp' => null,
            'instagram' => null,
            'preferred_contact_channel' => null,
        ]);

        // 1. Guest visitor redirect (no login required) with regional context
        $guestResponse = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])
            ->get(route('showcase.contact', [
                'slug' => $vendor->slug,
                'channel' => 'whatsapp',
                'categoria' => 'espaco',
                'regiao' => 'campinas-e-regiao',
                'origem' => 'card',
            ]));

        $guestResponse->assertRedirect();
        $guestLocation = (string) $guestResponse->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/5519987654321?text=', $guestLocation);
        $decodedGuestMessage = rawurldecode(explode('?text=', $guestLocation, 2)[1]);
        $this->assertStringContainsString('Espaço & Recepção', $decodedGuestMessage);
        $this->assertStringContainsString('Campinas e Região', $decodedGuestMessage);
        $this->assertStringNotContainsString('/noivos/', $decodedGuestMessage);

        $this->assertDatabaseCount('vendor_contact_clicks', 1);
        $savedClick = VendorContactClick::query()->firstOrFail();
        $this->assertSame('whatsapp', $savedClick->channel);
        $this->assertSame('card', $savedClick->source);
        $this->assertSame('espaco', $savedClick->category_context);
        $this->assertSame('campinas-e-regiao', $savedClick->region_context);
        $this->assertNotSame('203.0.113.42', $savedClick->visitor_hash);
        $this->assertStringNotContainsString('203.0.113.42', json_encode($savedClick->toArray()));

        $sessionCookieName = (string) config('session.cookie');
        $guestSessionCookie = $guestResponse->getCookie($sessionCookieName, false)?->getValue();
        $this->assertNotNull($guestSessionCookie, 'Expected guest redirect to preserve session cookie for deduplication.');

        // Deduplicated within 10 minutes
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])
            ->withUnencryptedCookie($sessionCookieName, $guestSessionCookie)
            ->get(route('showcase.contact', ['slug' => $vendor->slug, 'channel' => 'whatsapp']))
            ->assertRedirect();
        $this->assertDatabaseCount('vendor_contact_clicks', 1);

        // Recorded again after 10 minutes
        $this->travel(11)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])
            ->withUnencryptedCookie($sessionCookieName, $guestSessionCookie)
            ->get(route('showcase.contact', ['slug' => $vendor->slug, 'channel' => 'whatsapp']))
            ->assertRedirect();
        $this->assertDatabaseCount('vendor_contact_clicks', 2);

        // 2. Vendor owner self-click redirects (302) but is NOT recorded
        $this->actingAs($vendorOwner)
            ->get(route('showcase.contact', ['slug' => $vendor->slug, 'channel' => 'instagram']))
            ->assertRedirect('https://ig.me/m/atelie_solar');
        $this->assertDatabaseCount('vendor_contact_clicks', 2);

        // 3. Authenticated couple with public_profile_enabled = true gets /noivos/{slug} link
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'partner_1_name' => 'Bianca',
            'partner_2_name' => 'Mateus',
            'state' => 'SP',
            'city' => 'Campinas',
            'public_profile_enabled' => true,
        ]);

        $coupleResponse = $this->actingAs($couple)
            ->get(route('showcase.contact', [
                'slug' => $vendor->slug,
                'channel' => 'whatsapp',
                'origem' => 'detail',
            ]));

        $coupleResponse->assertRedirect();
        $coupleLocation = (string) $coupleResponse->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/5519987654321?text=', $coupleLocation);
        $decodedCoupleMessage = rawurldecode(explode('?text=', $coupleLocation, 2)[1]);
        $this->assertStringContainsString('Bianca & Mateus', $decodedCoupleMessage);
        $this->assertStringContainsString(route('couple.public-profile', ['slug' => $wedding->slug]), $decodedCoupleMessage);
        $this->assertDatabaseCount('vendor_contact_clicks', 3);

        // 4. Couple with public_profile_enabled = false omits /noivos/{slug} link
        $wedding->update(['public_profile_enabled' => false]);
        $this->travel(11)->minutes();

        $privateCoupleResponse = $this->actingAs($couple)
            ->get(route('showcase.contact', ['slug' => $vendor->slug, 'channel' => 'whatsapp']));

        $privateLocation = (string) $privateCoupleResponse->headers->get('Location');
        $decodedPrivateMessage = rawurldecode(explode('?text=', $privateLocation, 2)[1]);
        $this->assertStringContainsString('Bianca & Mateus', $decodedPrivateMessage);
        $this->assertStringNotContainsString('/noivos/', $decodedPrivateMessage);
        $this->assertDatabaseCount('vendor_contact_clicks', 4);

        // 5. Missing/unconfigured channel returns 404 and invalid channel returns 404
        $this->get(route('showcase.contact', ['slug' => $noChannelVendor->slug, 'channel' => 'whatsapp']))
            ->assertNotFound();
        $this->get('/vitrine/'.$vendor->slug.'/conversar/telegram')
            ->assertNotFound();

        // 6. Anti-open-redirect: external redirect query param is ignored
        $safeRedirect = $this->get('/vitrine/'.$vendor->slug.'/conversar/instagram?redirect=https://evil.example')
            ->assertRedirect('https://ig.me/m/atelie_solar');
        $this->assertSame('https://ig.me/m/atelie_solar', $safeRedirect->headers->get('Location'));
    }

    public function test_authenticated_couple_showcase_rendering_avoids_n_plus_one_for_contact_messages(): void
    {
        $couple = User::factory()->couple()->create();
        Wedding::factory()->create([
            'user_id' => $couple->id,
            'state' => 'SP',
            'city' => 'São Paulo',
            'public_profile_enabled' => true,
        ]);

        VendorProfile::factory()->count(8)->create([
            'state' => 'SP',
            'city' => 'São Paulo',
            'instagram' => '@fornecedor_teste',
        ]);

        $this->actingAs($couple);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        Livewire::test(VendorShowcase::class)
            ->call('selectRegion', 'sao-paulo-e-grande-sp')
            ->assertSee('Conversar no WhatsApp')
            ->assertSee('Conversar no Instagram');

        $weddingQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'from "weddings"'),
        );

        $this->assertLessThanOrEqual(2, count($weddingQueries), 'Couple wedding must be resolved once per showcase render, not per card.');
    }

    public function test_hidden_from_directory_vendor_is_excluded_from_showcase_and_banners_but_accessible_by_direct_slug(): void
    {
        BetaShowcaseHighlights::activate();

        $visibleVendor = VendorProfile::factory()
            ->withCategories(['decoracao'])
            ->create([
                'business_name' => 'Decor Visível Oficial',
                'state' => 'SP',
                'city' => 'São Paulo',
            ]);

        $hiddenVendor = VendorProfile::factory()
            ->hiddenFromDirectory()
            ->verified(now()->addMonth(), '17841400009999', '@review_oculto')
            ->withCategories(['decoracao'])
            ->nationwide()
            ->create([
                'business_name' => 'Estúdio Revisão Oculto',
                'slug' => 'estudio-revisao-oculto',
                'state' => 'SP',
                'city' => 'São Paulo',
            ]);

        VendorPortfolioItem::factory()->create([
            'vendor_profile_id' => $hiddenVendor->id,
            'caption' => 'Foto exclusiva do perfil de revisão',
            'is_visible' => true,
        ]);

        $cycle = BannerCycle::factory()->create([
            'region_slug' => 'sao-paulo-e-grande-sp',
            'state' => 'SP',
            'city' => 'São Paulo',
        ]);

        BannerSubmission::factory()->active(1)->create([
            'banner_cycle_id' => $cycle->id,
            'vendor_profile_id' => $hiddenVendor->id,
            'headline' => 'Banner Oculto Não Deve Aparecer',
        ]);

        // Listagem pública sem filtros, com região/categoria e com busca por nome
        Livewire::test(VendorShowcase::class)
            ->assertSee($visibleVendor->business_name)
            ->assertDontSee($hiddenVendor->business_name)
            ->assertDontSee('Banner Oculto Não Deve Aparecer')
            ->call('selectRegion', 'sao-paulo-e-grande-sp')
            ->set('categoryFilter', 'decoracao')
            ->assertSee($visibleVendor->business_name)
            ->assertDontSee($hiddenVendor->business_name)
            ->assertDontSee('Banner Oculto Não Deve Aparecer')
            ->set('search', 'Estúdio Revisão Oculto')
            ->assertDontSee($hiddenVendor->business_name);

        // Link direto /vitrine/{slug} e modal de detalhes continuam funcionando normalmente
        $this->get(route('showcase.show', $hiddenVendor->slug))
            ->assertOk()
            ->assertSee($visibleVendor->business_name);

        Livewire::test(VendorDetailModal::class, ['initialVendorId' => $hiddenVendor->id])
            ->assertOk()
            ->assertSee($hiddenVendor->business_name)
            ->assertSee('@review_oculto')
            ->assertSee('Foto exclusiva do perfil de revisão');
    }
}
