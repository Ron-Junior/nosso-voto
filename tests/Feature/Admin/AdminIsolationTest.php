<?php

namespace Tests\Feature\Admin;

use App\Features\BetaShowcaseHighlights;
use App\Livewire\Dashboard\UserPanel;
use App\Livewire\Gifts\CoupleGiftsWallet;
use App\Livewire\Gifts\Modals\GiftItemModal;
use App\Livewire\Shared\ApiTokenCard;
use App\Livewire\Vendor\Modals\BlockDatesModal;
use App\Livewire\Vendor\Modals\ScheduleEntryModal;
use App\Livewire\Vendor\Modals\VendorVerificationCheckoutModal;
use App\Livewire\Vendor\VendorBannerCyclesSection;
use App\Livewire\Vendor\VendorDetailModal;
use App\Livewire\Vendor\VendorPortfolioTab;
use App\Livewire\Vendor\VendorProfileModal;
use App\Livewire\Vendor\VendorRegionalHighlightsSection;
use App\Livewire\Vendor\VendorSchedule;
use App\Livewire\Vendor\VendorShowcase;
use App\Livewire\Wedding\CoupleCalendar;
use App\Livewire\Wedding\CoupleChecklist;
use App\Livewire\Wedding\CoupleDashboard;
use App\Livewire\Wedding\Modals\CalendarEventModal;
use App\Livewire\Wedding\Modals\ChecklistItemModal;
use App\Livewire\Wedding\Modals\ChecklistPaymentModal;
use App\Livewire\Wedding\Modals\InspirationFormModal;
use App\Livewire\Wedding\Modals\VendorFormModal;
use App\Livewire\Wedding\Modals\WeddingSettingsModal;
use App\Livewire\Wedding\PinterestBoard;
use App\Livewire\Wedding\PwaShareTarget;
use App\Models\PinterestInspiration;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\Wedding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AdminIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_navigation_displays_only_three_allowed_items_on_desktop_and_mobile(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['/admin/configuracoes', '/admin/fornecedores'] as $adminRoute) {
            $response = $this->actingAs($admin)
                ->get($adminRoute)
                ->assertOk()
                ->assertSee('grid grid-cols-3 gap-1 px-2 py-1.5', false)
                ->assertDontSee('grid grid-cols-5', false)
                ->assertSeeHtml('<span>Configurações Globais</span>')
                ->assertSeeHtml('<span>Configurações</span>')
                ->assertSeeHtml('<span>Fornecedores &amp; Isenções</span>')
                ->assertSeeHtml('<span>Fornecedores</span>')
                ->assertSeeHtml('<span>Vitrine Regional</span>')
                ->assertSeeHtml('<span>Vitrine</span>')
                ->assertDontSeeHtml('<span>Início</span>')
                ->assertDontSee('Painel dos Noivos')
                ->assertDontSee('Checklist do Grande Dia')
                ->assertDontSeeHtml('<span>Calendário</span>')
                ->assertDontSee('Lista de Presentes &amp; Pix', false)
                ->assertDontSee('Inspirações Pinterest')
                ->assertDontSee('Área do Fornecedor')
                ->assertDontSee('Agenda de Noivos');

            $html = $response->getContent();
            $this->assertMatchesRegularExpression('/aria-label="Menu principal"[\s\S]*?<\/nav>/', $html);
            $this->assertMatchesRegularExpression('/aria-label="Navegação móvel"[\s\S]*?<\/nav>/', $html);
        }
    }

    public function test_admin_receives_403_on_all_couple_vendor_and_api_token_web_routes(): void
    {
        $admin = User::factory()->admin()->create();

        $forbiddenGetRoutes = [
            '/painel',
            '/calendario',
            '/checklist',
            '/presentes',
            '/inspiracoes',
            '/compartilhar-pin',
            '/fornecedor/painel',
            '/fornecedor/agenda',
            '/fornecedor/instagram/conectar',
            '/fornecedor/instagram/callback',
        ];

        $this->actingAs($admin);

        foreach ($forbiddenGetRoutes as $route) {
            $this->get($route)->assertForbidden();
        }

        $this->post(route('api-token.regenerate'))->assertForbidden();
    }

    public function test_admin_is_blocked_from_clip_and_chrome_extension_apis(): void
    {
        $admin = User::factory()->admin()->create();
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);
        $inspiration = PinterestInspiration::factory()->create(['wedding_id' => $wedding->id]);

        $this->postJson('/api/v1/inspirations/clip', [
            'categories' => [PinterestInspiration::CATEGORY_DECORACAO],
            'pinterest_url' => 'https://br.pinterest.com/pin/admin-blocked-1/',
            'title' => 'Tentativa Admin',
        ], [
            'Authorization' => 'Bearer '.$admin->api_token,
        ])->assertForbidden();

        $this->actingAs($admin);

        $this->getJson('/api/extension/session')
            ->assertOk()
            ->assertJsonPath('can_use_extension', false)
            ->assertJsonPath('items', []);

        $this->postJson('/api/extension/inspirations', [
            'categories' => [PinterestInspiration::CATEGORY_DECORACAO],
            'pinterest_url' => 'https://br.pinterest.com/pin/admin-blocked-2/',
            'title' => 'Tentativa Admin Extensão',
        ])->assertForbidden();

        $this->patchJson("/api/extension/inspirations/{$inspiration->id}", [
            'categories' => [PinterestInspiration::CATEGORY_FOTOGRAFIA],
        ])->assertForbidden();

        $this->deleteJson("/api/extension/inspirations/{$inspiration->id}")
            ->assertForbidden();
    }

    public function test_admin_receives_403_directly_on_couple_vendor_and_shared_token_livewire_components(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        // Couple pages
        Livewire::test(CoupleDashboard::class)->assertForbidden();
        Livewire::test(CoupleChecklist::class)->assertForbidden();
        Livewire::test(CoupleCalendar::class)->assertForbidden();
        Livewire::test(PinterestBoard::class)->assertForbidden();
        Livewire::test(PwaShareTarget::class)->assertForbidden();
        Livewire::test(CoupleGiftsWallet::class)->assertForbidden();

        // Couple modals
        Livewire::test(GiftItemModal::class)->assertForbidden();
        Livewire::test(CalendarEventModal::class)->assertForbidden();
        Livewire::test(ChecklistItemModal::class)->assertForbidden();
        Livewire::test(ChecklistPaymentModal::class, ['itemId' => 1])->assertForbidden();
        Livewire::test(InspirationFormModal::class)->assertForbidden();
        Livewire::test(VendorFormModal::class)->assertForbidden();
        Livewire::test(WeddingSettingsModal::class)->assertForbidden();

        // Vendor pages & sections
        Livewire::test(UserPanel::class)->assertForbidden();
        Livewire::test(VendorSchedule::class)->assertForbidden();
        Livewire::test(VendorPortfolioTab::class)->assertForbidden();

        BetaShowcaseHighlights::activate();
        Livewire::test(VendorBannerCyclesSection::class)->assertForbidden();
        Livewire::test(VendorRegionalHighlightsSection::class)->assertForbidden();

        // Vendor modals
        Livewire::test(VendorProfileModal::class)->assertForbidden();
        Livewire::test(BlockDatesModal::class)->assertForbidden();
        Livewire::test(ScheduleEntryModal::class)->assertForbidden();
        Livewire::test(VendorVerificationCheckoutModal::class)->assertForbidden();

        // Shared API token card
        Livewire::test(ApiTokenCard::class)->assertForbidden();
    }

    public function test_admin_views_showcase_in_read_only_mode_with_zero_wedding_or_own_vendor_queries(): void
    {
        $admin = User::factory()->admin()->create();
        $vendorProfile = VendorProfile::factory()->create([
            'business_name' => 'Atelier Aura Fotografia',
            'slug' => 'atelier-aura-fotografia',
            'whatsapp' => '(11) 98888-7777',
            'instagram' => '@atelier.aura',
        ]);

        $this->actingAs($admin);

        foreach (['/vitrine', "/vitrine/{$vendorProfile->slug}"] as $url) {
            $queries = [];
            DB::listen(static function ($query) use (&$queries): void {
                $queries[] = strtolower($query->sql);
            });

            $this->get($url)
                ->assertOk()
                ->assertSee('Atelier Aura Fotografia')
                ->assertDontSee('Salvar em Em orçamento')
                ->assertDontSee('Em orçamento • Ver no Painel')
                ->assertDontSee('Adicionar ao meu planejamento')
                ->assertDontSee('No meu planejamento');

            $weddingQueries = array_filter(
                $queries,
                static fn (string $sql): bool => preg_match('/\b(weddings|wedding_vendors)\b/', $sql) === 1,
            );
            $ownVendorProfileQueries = array_filter(
                $queries,
                static fn (string $sql): bool => str_contains($sql, 'vendor_profiles') && str_contains($sql, 'user_id'),
            );

            $this->assertCount(0, $weddingQueries, "Expected zero queries on weddings/wedding_vendors for admin on {$url}.");
            $this->assertCount(0, $ownVendorProfileQueries, "Expected zero queries on admin-owned vendor_profiles on {$url}.");
        }

        // Contact redirect treats admin as visitor (zero queries on weddings)
        $contactQueries = [];
        DB::listen(static function ($query) use (&$contactQueries): void {
            $contactQueries[] = strtolower($query->sql);
        });

        $this->get(route('showcase.contact', [
            'slug' => $vendorProfile->slug,
            'channel' => 'whatsapp',
        ]))->assertRedirect();

        $contactWeddingQueries = array_filter(
            $contactQueries,
            static fn (string $sql): bool => preg_match('/\b(weddings|wedding_vendors)\b/', $sql) === 1,
        );
        $this->assertCount(0, $contactWeddingQueries);

        // Linking actions return 403 for admin
        Livewire::test(VendorShowcase::class)
            ->call('linkVendorToWedding', $vendorProfile->id)
            ->assertForbidden();

        Livewire::test(VendorDetailModal::class, ['initialVendorId' => $vendorProfile->id])
            ->call('linkVendorToWedding')
            ->assertForbidden();
    }

    public function test_cross_role_access_remains_strictly_isolated_for_couple_and_vendor(): void
    {
        $couple = User::factory()->couple()->create();
        Wedding::factory()->create(['user_id' => $couple->id]);

        $this->actingAs($couple);
        foreach (['/painel', '/checklist', '/calendario', '/presentes', '/inspiracoes'] as $route) {
            $this->get($route)->assertOk();
        }
        foreach (['/fornecedor/painel', '/fornecedor/agenda', '/admin/configuracoes', '/admin/fornecedores'] as $route) {
            $this->get($route)->assertForbidden();
        }

        $vendor = User::factory()->vendor()->create();
        VendorProfile::factory()->create(['user_id' => $vendor->id]);

        $this->actingAs($vendor);
        foreach (['/fornecedor/painel', '/fornecedor/agenda'] as $route) {
            $this->get($route)->assertOk();
        }
        foreach (['/painel', '/checklist', '/calendario', '/presentes', '/inspiracoes', '/admin/configuracoes', '/admin/fornecedores'] as $route) {
            $this->get($route)->assertForbidden();
        }
    }
}
