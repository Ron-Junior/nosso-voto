<?php

namespace Tests\Feature\Dashboard;

use App\Livewire\Dashboard\UserPanel;
use App\Livewire\Shared\ApiTokenCard;
use App\Livewire\Wedding\CoupleDashboard;
use App\Models\User;
use App\Models\VendorContactClick;
use App\Models\VendorProfile;
use App\Models\Wedding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class UserPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_couple_and_vendor_panels_render_responsive_terracota_and_areia_layout(): void
    {
        $couple = User::factory()->couple()->create(['name' => 'Clara & Rafael']);
        $this->actingAs($couple)
            ->get('/painel')
            ->assertOk()
            ->assertSee('#FBF9F7')
            ->assertSee('#FFFFFF')
            ->assertSee('#EAE0DA')
            ->assertSee('#C25E38')
            ->assertSee('#2C2523')
            ->assertSee('Clara & Rafael')
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades')
            ->assertSee('Gerar Novo Token')
            ->assertSee('lg:hidden')
            ->assertSee('hidden lg:flex')
            ->assertSee('Navegação móvel')
            ->assertSee('Menu principal');

        $vendor = User::factory()->vendor()->create(['name' => 'Buffet Horizonte']);
        $this->actingAs($vendor)
            ->get('/fornecedor/painel')
            ->assertOk()
            ->assertSee('Buffet Horizonte')
            ->assertSee('Fornecedor')
            ->assertSee('Gerar Novo Token')
            ->assertSee('lg:hidden')
            ->assertSee('hidden lg:flex');
    }

    public function test_authenticated_user_can_regenerate_api_token(): void
    {
        $couple = User::factory()->couple()->create();
        $coupleOriginalToken = $couple->api_token;

        $this->actingAs($couple);

        Livewire::test(CoupleDashboard::class)
            ->assertOk();

        Livewire::test(ApiTokenCard::class)
            ->assertSee($coupleOriginalToken)
            ->call('regenerateToken')
            ->assertDispatched('toast', message: 'Novo token de integração gerado com sucesso.');

        $couple->refresh();
        $coupleSecondToken = $couple->api_token;

        $this->assertNotSame($coupleOriginalToken, $coupleSecondToken);
        $this->assertGreaterThanOrEqual(40, strlen($coupleSecondToken));

        $this->post(route('api-token.regenerate'))
            ->assertRedirect();

        $couple->refresh();
        $this->assertNotSame($coupleSecondToken, $couple->api_token);
        $this->assertGreaterThanOrEqual(40, strlen($couple->api_token));

        $this->get('/fornecedor/painel')->assertForbidden();
        Livewire::test(UserPanel::class)->assertForbidden();

        $vendor = User::factory()->vendor()->create();
        $vendorOriginalToken = $vendor->api_token;

        $this->actingAs($vendor);

        Livewire::test(UserPanel::class)
            ->assertSee($vendorOriginalToken)
            ->assertSeeLivewire(ApiTokenCard::class);

        Livewire::test(ApiTokenCard::class)
            ->assertSee($vendorOriginalToken)
            ->call('regenerateToken')
            ->assertDispatched('toast', message: 'Novo token de integração gerado com sucesso.');

        $vendor->refresh();
        $this->assertNotSame($vendorOriginalToken, $vendor->api_token);

        $this->post(route('api-token.regenerate'))
            ->assertRedirect();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->get('/fornecedor/painel')->assertForbidden();
        Livewire::test(UserPanel::class)->assertForbidden();
        $this->post(route('api-token.regenerate'))->assertForbidden();
        Livewire::test(ApiTokenCard::class)->assertForbidden();
    }

    public function test_vendor_panel_shows_contact_metrics_island_without_price_or_personal_data(): void
    {
        $vendor = User::factory()->vendor()->create(['name' => 'Foto Essência']);
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendor->id,
            'business_name' => 'Foto Essência Studio',
            'whatsapp' => '(11) 99999-1234',
            'instagram' => '@foto_essencia',
            'preferred_contact_channel' => VendorContactClick::CHANNEL_INSTAGRAM,
        ]);

        $this->actingAs($vendor);

        // Empty state when zero clicks
        Livewire::test(UserPanel::class)
            ->assertSee('Conversas Iniciadas pela Vitrine')
            ->assertSee('Nenhuma conversa registrada ainda')
            ->assertSee('Revisar canais e descrição')
            ->assertSee('Canal preferido: Instagram')
            ->assertDontSee('A partir de');

        $couple = User::factory()->couple()->create(['name' => 'Segredo Casal Individual']);
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'partner_1_name' => 'SegredoNoiva',
            'partner_2_name' => 'SegredoNoivo',
        ]);

        // 3 recent WhatsApp clicks (1 in last 7d, 2 in 15d), 1 Instagram click (3d ago), 1 old click (45d ago)
        VendorContactClick::query()->create([
            'vendor_profile_id' => $profile->id,
            'user_id' => $couple->id,
            'wedding_id' => $wedding->id,
            'channel' => VendorContactClick::CHANNEL_WHATSAPP,
            'source' => VendorContactClick::SOURCE_CARD,
            'created_at' => now()->subDays(2),
        ]);
        VendorContactClick::query()->create([
            'vendor_profile_id' => $profile->id,
            'channel' => VendorContactClick::CHANNEL_WHATSAPP,
            'source' => VendorContactClick::SOURCE_DETAIL,
            'created_at' => now()->subDays(12),
        ]);
        VendorContactClick::query()->create([
            'vendor_profile_id' => $profile->id,
            'channel' => VendorContactClick::CHANNEL_WHATSAPP,
            'source' => VendorContactClick::SOURCE_CARD,
            'created_at' => now()->subDays(18),
        ]);
        VendorContactClick::query()->create([
            'vendor_profile_id' => $profile->id,
            'channel' => VendorContactClick::CHANNEL_INSTAGRAM,
            'source' => VendorContactClick::SOURCE_BANNER,
            'created_at' => now()->subDays(3),
        ]);
        VendorContactClick::query()->create([
            'vendor_profile_id' => $profile->id,
            'channel' => VendorContactClick::CHANNEL_INSTAGRAM,
            'source' => VendorContactClick::SOURCE_CARD,
            'created_at' => now()->subDays(45),
        ]);

        // Exactly 1 aggregated query in overview tab
        $overviewQueries = [];
        DB::listen(static function ($query) use (&$overviewQueries): void {
            $overviewQueries[] = strtolower($query->sql);
        });

        Livewire::test(UserPanel::class)
            ->assertSee('Conversas Iniciadas (30 dias)')
            ->assertSee('2 nos últimos 7 dias • 5 no total')
            ->assertSee('75% das conversas nos últimos 30 dias')
            ->assertSee('25% das conversas nos últimos 30 dias')
            ->assertDontSee('SegredoNoiva')
            ->assertDontSee('SegredoNoivo')
            ->assertDontSee('Segredo Casal Individual')
            ->assertDontSee('A partir de');

        $clickQueriesOverview = array_filter(
            $overviewQueries,
            static fn (string $sql): bool => str_contains($sql, 'vendor_contact_clicks'),
        );
        $this->assertCount(1, $clickQueriesOverview, 'Expected exactly 1 aggregated query on vendor_contact_clicks in overview tab.');

        // Zero queries in portfolio tab
        $portfolioQueries = [];
        DB::listen(static function ($query) use (&$portfolioQueries): void {
            $portfolioQueries[] = strtolower($query->sql);
        });

        Livewire::withQueryParams(['aba' => 'portfolio'])
            ->test(UserPanel::class)
            ->assertSet('activeTab', 'portfolio');

        $clickQueriesPortfolio = array_filter(
            $portfolioQueries,
            static fn (string $sql): bool => str_contains($sql, 'vendor_contact_clicks'),
        );
        $this->assertCount(0, $clickQueriesPortfolio, 'Expected zero queries on vendor_contact_clicks in portfolio tab.');
    }
}
