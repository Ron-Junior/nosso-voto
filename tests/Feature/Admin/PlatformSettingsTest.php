<?php

namespace Tests\Feature\Admin;

use App\Features\BetaShowcaseHighlights;
use App\Livewire\Admin\BannerCyclesManager;
use App\Livewire\Admin\PlatformSettings;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\TestCase;

class PlatformSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_setting_current_creates_singleton_with_default_values(): void
    {
        $this->assertDatabaseCount('platform_settings', 0);

        $setting = PlatformSetting::current();
        $secondCall = PlatformSetting::current();

        $this->assertSame($setting->id, $secondCall->id);
        $this->assertDatabaseCount('platform_settings', 1);
        $this->assertFalse($setting->paywall_pinterest_inspirations_enabled);
        $this->assertSame('4.99', (string) $setting->platform_gift_fee_percent);
        $this->assertSame(12, $setting->gift_card_max_installments);
        $this->assertSame('20.00', (string) $setting->gift_card_min_installment_amount);
        $this->assertSame('2.99', (string) $setting->gift_card_simulated_monthly_interest_percent);
        $this->assertSame('69.90', (string) $setting->regional_highlight_monthly_price);
        $this->assertSame('39.90', (string) $setting->portfolio_monthly_price);
        $this->assertSame(2, $setting->banner_cycle_months);
        $this->assertSame(5, $setting->banner_max_slots);
        $this->assertSame('149.90', (string) $setting->banner_cycle_price);
    }

    public function test_only_admin_can_access_admin_settings_route(): void
    {
        $this->get('/admin/configuracoes')->assertRedirect('/login');

        $couple = User::factory()->couple()->create();
        $this->actingAs($couple)->get('/admin/configuracoes')->assertForbidden();

        $vendor = User::factory()->vendor()->create();
        $this->actingAs($vendor)->get('/admin/configuracoes')->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get('/admin/configuracoes')
            ->assertOk()
            ->assertSee('Configurações Globais da Plataforma')
            ->assertSee('Cobrança nas Inspirações do Pinterest');
    }

    public function test_admin_can_toggle_pinterest_paywall_and_update_platform_settings(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(PlatformSettings::class)
            ->assertDontSee('Desativado (Padrão MVP)')
            ->call('togglePinterestPaywall')
            ->assertSet('paywall_pinterest_inspirations_enabled', true)
            ->assertDispatched('toast', message: 'Cobrança nas inspirações do Pinterest ativada.');

        $this->assertTrue(PlatformSetting::current()->paywall_pinterest_inspirations_enabled);

        Livewire::test(PlatformSettings::class)
            ->set('paywall_pinterest_inspirations_enabled', false)
            ->set('platform_gift_fee_percent', '3.99')
            ->set('gift_card_max_installments', 10)
            ->set('gift_card_min_installment_amount', '30.00')
            ->set('gift_card_simulated_monthly_interest_percent', '2.49')
            ->set('regional_highlight_monthly_price', '89.90')
            ->set('portfolio_monthly_price', '49.90')
            ->set('banner_cycle_months', 3)
            ->set('banner_max_slots', 5)
            ->set('banner_cycle_price', '199.90')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Configurações globais da plataforma atualizadas com sucesso.');

        $updated = PlatformSetting::current()->fresh();

        $this->assertFalse($updated->paywall_pinterest_inspirations_enabled);
        $this->assertSame('3.99', (string) $updated->platform_gift_fee_percent);
        $this->assertSame(10, $updated->gift_card_max_installments);
        $this->assertSame('30.00', (string) $updated->gift_card_min_installment_amount);
        $this->assertSame('2.49', (string) $updated->gift_card_simulated_monthly_interest_percent);
        $this->assertSame('89.90', (string) $updated->regional_highlight_monthly_price);
        $this->assertSame('49.90', (string) $updated->portfolio_monthly_price);
        $this->assertSame(3, $updated->banner_cycle_months);
        $this->assertSame(5, $updated->banner_max_slots);
        $this->assertSame('199.90', (string) $updated->banner_cycle_price);

        Livewire::test(PlatformSettings::class)
            ->set('gift_card_max_installments', 15)
            ->call('save')
            ->assertHasErrors(['gift_card_max_installments']);
    }

    public function test_database_seeder_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('platform_settings', 1);
        $this->assertDatabaseHas('users', ['email' => 'noivos@nossovoto.com.br', 'role' => User::ROLE_COUPLE]);
        $this->assertDatabaseHas('users', ['email' => 'fornecedor@nossovoto.com.br', 'role' => User::ROLE_VENDOR]);
        $this->assertDatabaseHas('users', ['email' => 'admin@nossovoto.com.br', 'role' => User::ROLE_ADMIN]);
    }

    public function test_platform_setting_current_caches_per_request_and_invalidates_on_update(): void
    {
        DB::table('platform_settings')->insert([
            'paywall_pinterest_inspirations_enabled' => false,
            'platform_gift_fee_percent' => 4.99,
            'regional_highlight_monthly_price' => 69.90,
            'portfolio_monthly_price' => 39.90,
            'banner_cycle_months' => 2,
            'banner_max_slots' => 5,
            'banner_cycle_price' => 149.90,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $first = PlatformSetting::current();
        $second = PlatformSetting::current();
        $third = PlatformSetting::current();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $queries);
        $this->assertSame($first->id, $second->id);
        $this->assertSame($first->id, $third->id);

        $cachedPayload = Cache::memo()->get('nossovoto.platform_setting.current');
        $this->assertIsArray($cachedPayload);
        $this->assertSame(
            $cachedPayload,
            unserialize(serialize($cachedPayload), ['allowed_classes' => false]),
        );

        $first->update(['platform_gift_fee_percent' => '6.50']);

        $this->app->forgetScopedInstances();

        $this->assertSame('6.50', (string) PlatformSetting::current()->platform_gift_fee_percent);
    }

    public function test_saving_global_settings_does_not_query_banner_cycles_or_withdrawals(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $component = Livewire::test(PlatformSettings::class);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $component
            ->set('platform_gift_fee_percent', '5.25')
            ->call('save')
            ->assertHasNoErrors();

        $unrelatedQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'banner_cycles')
                || str_contains($sql, 'banner_submissions')
                || str_contains($sql, 'wallet_withdrawals'),
        );

        $this->assertCount(0, $unrelatedQueries);
    }

    public function test_admin_can_toggle_beta_showcase_highlights_flag_and_state_persists(): void
    {
        $this->assertFalse(BetaShowcaseHighlights::isEnabled());

        $vendor = User::factory()->vendor()->create();
        $this->actingAs($vendor);
        Livewire::test(PlatformSettings::class)->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('Banner Principal & Destaque Regional da Vitrine')
            ->assertSee('Em preparação • Oculto no site')
            ->assertSee('Liberar na Vitrine')
            ->assertSee('Em preparação (Oculto)')
            ->assertSee('Em preparação (Oculto na Vitrine)')
            ->assertSeeLivewire(BannerCyclesManager::class);

        $settingsComponent = Livewire::test(PlatformSettings::class)
            ->assertSet('beta_showcase_highlights_enabled', false)
            ->call('toggleBetaShowcaseHighlights')
            ->assertSet('beta_showcase_highlights_enabled', true)
            ->assertSee('Ativo na Vitrine')
            ->assertSee('Ocultar da Vitrine')
            ->assertDispatched('beta-showcase-highlights-toggled')
            ->assertDispatched('toast', message: 'Banner Principal e Destaque Regional liberados na Vitrine!');

        // Persisted in Pennant database table across cache flushes (global scope)
        Feature::flushCache();
        $this->assertTrue(BetaShowcaseHighlights::isEnabled());
        $this->assertDatabaseHas('features', [
            'name' => 'beta.showcase-highlights',
            'scope' => '__laravel_null',
        ]);

        // BannerCyclesManager reacts to toggle event and removes beta-hidden badge
        Livewire::test(BannerCyclesManager::class)
            ->assertDontSee('Em preparação (Oculto na Vitrine)')
            ->dispatch('beta-showcase-highlights-toggled')
            ->assertDontSee('Em preparação (Oculto na Vitrine)');

        // Toggle back OFF
        $settingsComponent
            ->call('toggleBetaShowcaseHighlights')
            ->assertSet('beta_showcase_highlights_enabled', false)
            ->assertSee('Em preparação • Oculto no site')
            ->assertDispatched('beta-showcase-highlights-toggled')
            ->assertDispatched('toast', message: 'Banner Principal e Destaque Regional ocultados da Vitrine.');

        Feature::flushCache();
        $this->assertFalse(BetaShowcaseHighlights::isEnabled());

        Livewire::test(BannerCyclesManager::class)
            ->assertSee('Em preparação (Oculto na Vitrine)');
    }
}
