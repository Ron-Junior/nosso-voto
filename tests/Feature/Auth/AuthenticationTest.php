<?php

namespace Tests\Feature\Auth;

use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Wedding\CoupleDashboard;
use App\Models\User;
use App\Models\VendorProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_renders_without_dashboard_chrome(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('#FBF9F7')
            ->assertSee('#FFFFFF')
            ->assertSee('#EAE0DA')
            ->assertSee('#C25E38')
            ->assertSee('#2C2523')
            ->assertSee('Funcionalidades')
            ->assertSee('Como Funciona')
            ->assertSee('Para Noivos')
            ->assertSee('Para Fornecedores')
            ->assertDontSee('Navegação móvel')
            ->assertDontSee('Menu principal');
    }

    public function test_login_and_register_pages_use_guest_layout_without_dashboard_chrome(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Bem-vindo de volta')
            ->assertSee('Voltar para a página inicial')
            ->assertDontSee('Navegação móvel')
            ->assertDontSee('Menu principal');

        $this->get('/cadastro')
            ->assertOk()
            ->assertSee('Sou Noivo/Noiva')
            ->assertSee('Sou Fornecedor')
            ->assertSee('Voltar para a página inicial')
            ->assertDontSee('Navegação móvel')
            ->assertDontSee('Menu principal');
    }

    public function test_user_can_register_as_couple_with_free_access(): void
    {
        Livewire::test(Register::class)
            ->set('role', User::ROLE_COUPLE)
            ->set('name', 'Mariana & Pedro')
            ->set('state', 'MG')
            ->set('city', 'Belo Horizonte')
            ->set('email', 'mariana.pedro@exemplo.com.br')
            ->set('password', 'segredo123')
            ->set('password_confirmation', 'segredo123')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect('/painel');

        $user = User::query()->where('email', 'mariana.pedro@exemplo.com.br')->first();

        $this->assertNotNull($user);
        $this->assertSame(User::ROLE_COUPLE, $user->role);
        $this->assertSame('MG', $user->state);
        $this->assertSame('Belo Horizonte', $user->city);
        $this->assertTrue($user->hasFreeAccess());
        $this->assertAuthenticatedAs($user);

        // Couple onboarding prefills the region selected during registration
        Livewire::test(CoupleDashboard::class)
            ->assertSet('state', 'MG')
            ->assertSet('city', 'Belo Horizonte');

        // Auto-provisioned wedding also inherits the user's region
        $wedding = $user->resolveOrCreateWedding();
        $this->assertSame('MG', $wedding->state);
        $this->assertSame('Belo Horizonte', $wedding->city);
    }

    public function test_user_can_register_as_vendor_and_redirect_to_vendor_panel(): void
    {
        Livewire::test(Register::class)
            ->call('selectRole', User::ROLE_VENDOR)
            ->set('name', 'Flores do Campo Decoração')
            ->set('state', 'PR')
            ->set('city', 'Curitiba')
            ->set('email', 'contato@floresdocampo.com.br')
            ->set('vendor_categories', ['decoracao', 'espaco'])
            ->set('password', 'segredo123')
            ->set('password_confirmation', 'segredo123')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect('/fornecedor/painel');

        $user = User::query()->where('email', 'contato@floresdocampo.com.br')->first();

        $this->assertNotNull($user);
        $this->assertSame(User::ROLE_VENDOR, $user->role);
        $this->assertSame('PR', $user->state);
        $this->assertSame('Curitiba', $user->city);
        $this->assertFalse($user->hasFreeAccess());
        $this->assertAuthenticatedAs($user);

        $profile = VendorProfile::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($profile);
        $this->assertSame('PR', $profile->state);
        $this->assertSame('Curitiba', $profile->city);
        $this->assertSame('decoracao', $profile->category);
        $this->assertSame(['decoracao', 'espaco'], $profile->categories);
    }

    public function test_registration_requires_valid_state_and_city(): void
    {
        Livewire::test(Register::class)
            ->set('role', User::ROLE_COUPLE)
            ->set('name', 'Sem Região')
            ->set('email', 'semregiao@exemplo.com.br')
            ->set('password', 'segredo123')
            ->set('password_confirmation', 'segredo123')
            ->call('register')
            ->assertHasErrors(['state', 'city']);

        $this->assertDatabaseMissing('users', ['email' => 'semregiao@exemplo.com.br']);

        Livewire::test(Register::class)
            ->set('role', User::ROLE_VENDOR)
            ->set('name', 'Região Incompatível')
            ->set('state', 'SP')
            ->set('city', 'São Paulo')
            ->set('state', 'rj')
            ->assertSet('city', '')
            ->set('city', 'São Paulo')
            ->set('vendor_categories', ['fotografia'])
            ->set('email', 'incompativel@exemplo.com.br')
            ->set('password', 'segredo123')
            ->set('password_confirmation', 'segredo123')
            ->call('register')
            ->assertHasErrors(['city']);

        $this->assertDatabaseMissing('users', ['email' => 'incompativel@exemplo.com.br']);
    }

    public function test_vendor_registration_requires_at_least_one_category_and_validates_values(): void
    {
        Livewire::test(Register::class)
            ->call('selectRole', User::ROLE_VENDOR)
            ->set('name', 'Estúdio Sem Área')
            ->set('state', 'SP')
            ->set('city', 'São Paulo')
            ->set('email', 'semarea@exemplo.com.br')
            ->set('vendor_categories', [])
            ->set('password', 'segredo123')
            ->set('password_confirmation', 'segredo123')
            ->call('register')
            ->assertHasErrors(['vendor_categories']);

        $this->assertDatabaseMissing('users', ['email' => 'semarea@exemplo.com.br']);
        $this->assertGuest();

        Livewire::test(Register::class)
            ->call('selectRole', User::ROLE_VENDOR)
            ->set('name', 'Estúdio Área Inválida')
            ->set('state', 'SP')
            ->set('city', 'São Paulo')
            ->set('email', 'areainvalida@exemplo.com.br')
            ->set('vendor_categories', ['categoria_inexistente'])
            ->set('password', 'segredo123')
            ->set('password_confirmation', 'segredo123')
            ->call('register')
            ->assertHasErrors(['vendor_categories.0']);

        $this->assertDatabaseMissing('users', ['email' => 'areainvalida@exemplo.com.br']);
    }

    public function test_public_registration_blocks_admin_role(): void
    {
        Livewire::test(Register::class)
            ->set('role', User::ROLE_ADMIN)
            ->set('name', 'Tentativa Admin')
            ->set('email', 'invasor@exemplo.com.br')
            ->set('password', 'segredo123')
            ->set('password_confirmation', 'segredo123')
            ->call('register')
            ->assertHasErrors(['role']);

        $this->assertDatabaseMissing('users', ['email' => 'invasor@exemplo.com.br']);
        $this->assertGuest();
    }

    public function test_users_can_login_and_are_redirected_by_role(): void
    {
        $couple = User::factory()->couple()->create(['password' => 'senha1234']);
        $vendor = User::factory()->vendor()->create(['password' => 'senha1234']);
        $admin = User::factory()->admin()->create(['password' => 'senha1234']);

        Livewire::test(Login::class)
            ->set('email', $couple->email)
            ->set('password', 'senha1234')
            ->call('login')
            ->assertRedirect('/painel');
        $this->post('/logout')->assertRedirect('/');

        Livewire::test(Login::class)
            ->set('email', $vendor->email)
            ->set('password', 'senha1234')
            ->call('login')
            ->assertRedirect('/fornecedor/painel');
        $this->post('/logout')->assertRedirect('/');

        Livewire::test(Login::class)
            ->set('email', $admin->email)
            ->set('password', 'senha1234')
            ->call('login')
            ->assertRedirect('/admin/configuracoes');
    }

    public function test_login_fails_gracefully_with_invalid_credentials(): void
    {
        $couple = User::factory()->couple()->create(['password' => 'senha1234']);

        Livewire::test(Login::class)
            ->set('email', $couple->email)
            ->set('password', 'senha-errada')
            ->call('login')
            ->assertHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_pwa_entry_route_redirects_guests_to_login_and_authenticated_users_to_home_route(): void
    {
        $guestQueries = 0;
        DB::listen(static function () use (&$guestQueries): void {
            $guestQueries++;
        });

        $this->get('/app')->assertRedirect(route('login'));
        $this->assertSame(0, $guestQueries, 'GET /app for guests must not execute database queries.');

        $couple = User::factory()->couple()->create();
        $vendor = User::factory()->vendor()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($couple)->get('/app')->assertRedirect('/painel');
        $this->actingAs($vendor)->get('/app')->assertRedirect('/fornecedor/painel');
        $this->actingAs($admin)->get('/app')->assertRedirect('/admin/configuracoes');
    }

    public function test_pwa_manifest_and_service_worker_use_app_start_url_and_preserve_identity(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.json')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('/', $manifest['id']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('/app', $manifest['start_url']);

        $serviceWorker = (string) file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString('${CACHE_PREFIX}v2', $serviceWorker);
    }

    public function test_landing_page_includes_standalone_redirect_script_without_affecting_web_visitors(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('window.__nossoVotoStandalone', false)
            ->assertSee('window.location.replace', false)
            ->assertSee(json_encode(route('login'), JSON_UNESCAPED_SLASHES), false)
            ->assertSee('Planeje cada detalhe do seu casamento');

        $vendor = User::factory()->vendor()->create();

        $this->actingAs($vendor)
            ->get('/')
            ->assertOk()
            ->assertSee('window.__nossoVotoStandalone', false)
            ->assertSee(json_encode('/fornecedor/painel', JSON_UNESCAPED_SLASHES), false);
    }

    public function test_logout_redirects_to_login_when_triggered_from_pwa_standalone_and_home_on_web(): void
    {
        $couple = User::factory()->couple()->create();

        $this->actingAs($couple)
            ->post('/logout', ['pwa_standalone' => '1'])
            ->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($couple)
            ->post('/logout')
            ->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_authenticated_app_layout_brand_logo_links_to_user_home_route(): void
    {
        $couple = User::factory()->couple()->create();
        $vendor = User::factory()->vendor()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($couple)
            ->get('/painel')
            ->assertOk()
            ->assertSee('href="/painel"', false);

        $this->actingAs($vendor)
            ->get('/fornecedor/painel')
            ->assertOk()
            ->assertSee('href="/fornecedor/painel"', false);

        $this->actingAs($admin)
            ->get('/admin/configuracoes')
            ->assertOk()
            ->assertSee('href="/admin/configuracoes"', false);
    }
}
