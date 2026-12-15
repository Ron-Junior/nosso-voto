<?php

namespace Tests\Feature\Showcase;

use App\Livewire\Auth\Register;
use App\Livewire\Vendor\VendorDetailModal;
use App\Livewire\Vendor\VendorShowcase;
use App\Models\BannerCycle;
use App\Models\BannerSubmission;
use App\Models\User;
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
            ->set('stateFilter', 'SP')
            ->set('cityFilter', 'São Paulo')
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

    public function test_regional_highlights_appear_above_free_vendors_and_shuffle_randomly_between_requests(): void
    {
        $highlights = collect();

        foreach (range(1, 5) as $index) {
            $highlights->push(
                VendorProfile::factory()
                    ->regionalHighlight(now()->addDays(20))
                    ->withCategories(['decoracao'])
                    ->create([
                        'business_name' => "Destaque Regional {$index}",
                        'state' => 'SP',
                        'city' => 'São Paulo',
                    ])
            );
        }

        $expiredHighlight = VendorProfile::factory()
            ->regionalHighlight(now()->subDay())
            ->withCategories(['decoracao'])
            ->create([
                'business_name' => 'Destaque Expirado',
                'state' => 'SP',
                'city' => 'São Paulo',
            ]);

        $freeVendors = collect();
        foreach (range(1, 3) as $index) {
            $freeVendors->push(
                VendorProfile::factory()
                    ->withCategories(['decoracao'])
                    ->create([
                        'business_name' => "Fornecedor Gratuito {$index}",
                        'state' => 'SP',
                        'city' => 'São Paulo',
                        'is_regional_highlight' => false,
                    ])
            );
        }

        $highlightIds = $highlights->pluck('id')->all();
        $nonHighlightIds = collect([$expiredHighlight, ...$freeVendors])->pluck('id')->all();
        $observedOrders = [];

        for ($attempt = 0; $attempt < 15; $attempt++) {
            $html = Livewire::test(VendorShowcase::class)
                ->set('stateFilter', 'SP')
                ->set('cityFilter', 'São Paulo')
                ->set('categoryFilter', 'decoracao')
                ->html();

            preg_match_all('/data-vendor-id="(\d+)"/', $html, $matches);
            $renderedIds = array_map('intval', $matches[1] ?? []);

            $this->assertCount(9, $renderedIds);

            $topFive = array_slice($renderedIds, 0, 5);
            $bottomFour = array_slice($renderedIds, 5);

            $this->assertEqualsCanonicalizing($highlightIds, $topFive);
            $this->assertEqualsCanonicalizing($nonHighlightIds, $bottomFour);

            $observedOrders[] = implode(',', $topFive);
        }

        $this->assertGreaterThan(
            1,
            count(array_unique($observedOrders)),
            'Highlighted vendors should shuffle randomly across requests.'
        );
    }

    public function test_showcase_displays_up_to_five_active_banner_slots_and_supports_slug_route(): void
    {
        $cycle = BannerCycle::factory()->create([
            'title' => 'Ciclo Bimestral • São Paulo/SP',
            'state' => 'SP',
            'city' => 'São Paulo',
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

        $this->get(route('showcase.index', ['uf' => 'SP', 'cidade' => 'São Paulo']))
            ->assertOk()
            ->assertSee('Banner Principal')
            ->assertSee('5 de 5 vagas em destaque')
            ->assertSee('Oferta Banner Slot 1')
            ->assertSee('Oferta Banner Slot 5')
            ->assertDontSee('Chamada Waitlist Não Exibida')
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades');

        $targetVendor = VendorProfile::query()->where('business_name', 'Banner Fotografia 2')->firstOrFail();

        $this->get(route('showcase.show', $targetVendor->slug))
            ->assertOk()
            ->assertSee('Banner Fotografia 2')
            ->assertSee('Áreas de Atuação');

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
            'price_from' => 2800.00,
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
            ->assertSet('stateFilter', 'SP')
            ->assertSet('cityFilter', 'Campinas')
            ->set('categoryFilter', 'penteado')
            ->assertSee('Ateliê Camila Beauty')
            ->call('linkVendorToWedding', $vendorProfile->id)
            ->assertDispatched('toast', message: 'Ateliê Camila Beauty vinculado ao orçamento do seu casamento!')
            ->assertSee('Vinculado ao Casamento')
            // Clicking again does not create duplicate
            ->call('linkVendorToWedding', $vendorProfile->id)
            ->assertDispatched('toast', message: 'Ateliê Camila Beauty já está vinculado ao seu casamento.');

        $this->assertDatabaseCount('wedding_vendors', 1);

        $linked = WeddingVendor::query()->where('wedding_id', $wedding->id)->first();
        $this->assertNotNull($linked);
        $this->assertSame($vendorProfile->id, $linked->vendor_profile_id);
        $this->assertSame('Ateliê Camila Beauty', $linked->vendor_name);
        $this->assertSame('penteado', $linked->category);
        $this->assertSame('2800.00', (string) $linked->estimated_amount);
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

    public function test_showcase_gates_portfolio_gallery_by_active_paid_subscription_and_preserves_expired_data(): void
    {
        $freeVendor = VendorProfile::factory()->withCategories(['fotografia'])->create([
            'business_name' => 'Foto Gratuita Básica',
            'state' => 'SP',
            'city' => 'São Paulo',
            'has_paid_portfolio' => false,
            'portfolio_expires_at' => null,
        ]);

        VendorPortfolioItem::factory()->create([
            'vendor_profile_id' => $freeVendor->id,
            'caption' => 'Foto oculta por plano gratuito',
            'display_order' => 1,
            'is_visible' => true,
        ]);

        $this->get(route('showcase.index', ['uf' => 'SP', 'cidade' => 'São Paulo']))
            ->assertOk()
            ->assertSee('Foto Gratuita Básica')
            ->assertDontSee('Foto oculta por plano gratuito')
            ->assertDontSee('Portfólio •');

        $this->get(route('showcase.show', $freeVendor->slug))
            ->assertOk()
            ->assertSee('Foto Gratuita Básica')
            ->assertDontSeeHtml('data-portfolio-gallery')
            ->assertDontSee('Foto oculta por plano gratuito');

        $paidVendor = VendorProfile::factory()
            ->paidPortfolio(now()->addDays(15))
            ->withCategories(['decoracao'])
            ->create([
                'business_name' => 'Decoradora Galeria Ativa',
                'state' => 'SP',
                'city' => 'São Paulo',
            ]);

        $secondOrdered = VendorPortfolioItem::factory()->fromInstagram('ig_pub_2')->create([
            'vendor_profile_id' => $paidVendor->id,
            'caption' => 'Segundo trabalho em ordem',
            'permalink' => 'https://www.instagram.com/p/segundo/',
            'display_order' => 2,
            'is_visible' => true,
        ]);

        $firstOrdered = VendorPortfolioItem::factory()->fromInstagram('ig_pub_1')->create([
            'vendor_profile_id' => $paidVendor->id,
            'caption' => 'Primeiro trabalho em ordem',
            'permalink' => 'https://www.instagram.com/p/primeiro/',
            'display_order' => 1,
            'is_visible' => true,
        ]);

        VendorPortfolioItem::factory()->hidden()->create([
            'vendor_profile_id' => $paidVendor->id,
            'caption' => 'Item ocultado pelo fornecedor',
            'display_order' => 3,
        ]);

        $this->get(route('showcase.index', ['uf' => 'SP', 'cidade' => 'São Paulo', 'categoria' => 'decoracao']))
            ->assertOk()
            ->assertSee('Decoradora Galeria Ativa')
            ->assertSee('Portfólio • 2 fotos')
            ->assertSee('Ver Perfil e Portfólio');

        $this->get(route('showcase.show', $paidVendor->slug))
            ->assertOk()
            ->assertSeeHtml('data-portfolio-gallery')
            ->assertSeeInOrder([
                $firstOrdered->caption,
                $secondOrdered->caption,
            ])
            ->assertSee('https://www.instagram.com/p/primeiro/')
            ->assertSee('https://www.instagram.com/p/segundo/')
            ->assertDontSee('Item ocultado pelo fornecedor');

        // Expiring the paid portfolio hides the gallery publicly without deleting saved items
        $paidVendor->update(['portfolio_expires_at' => now()->subMinute()]);

        $this->get(route('showcase.index', ['uf' => 'SP', 'cidade' => 'São Paulo', 'categoria' => 'decoracao']))
            ->assertOk()
            ->assertSee('Decoradora Galeria Ativa')
            ->assertDontSee('Portfólio •')
            ->assertDontSee('Ver Perfil e Portfólio');

        $this->get(route('showcase.show', $paidVendor->slug))
            ->assertOk()
            ->assertSee('Decoradora Galeria Ativa')
            ->assertDontSeeHtml('data-portfolio-gallery')
            ->assertDontSee('Primeiro trabalho em ordem')
            ->assertDontSee('Segundo trabalho em ordem');

        $this->assertDatabaseCount('vendor_portfolio_items', 4);
    }

    public function test_showcase_paginates_deterministically_per_visit_without_duplicates_and_avoids_loading_free_portfolios(): void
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
            ->set('stateFilter', 'SP')
            ->set('cityFilter', 'São Paulo');

        $directPortfolioQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'from "vendor_portfolio_items"')
                && ! str_contains($sql, 'from "vendor_profiles"'),
        );
        $this->assertCount(0, $directPortfolioQueries);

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
            ->paidPortfolio(now()->addDays(10))
            ->withCategories(['fotografia'])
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
}
