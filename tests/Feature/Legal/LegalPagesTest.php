<?php

namespace Tests\Feature\Legal;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private const STRICT_FORBIDDEN_PATTERNS = [
        '/\boauth\b/i',
        '/\btoken\b/i',
        '/\bwebhooks?\b/i',
        '/\bapi\b/i',
        '/\bgraph api\b/i',
        '/\burl\b/i',
        '/\bpwa\b/i',
        '/\bmoodboards?\b/i',
        '/\bpaywall\b/i',
        '/\bfeature flags?\b/i',
        '/\bslug\b/i',
        '/\bhttps?\b/i',
        '/\bbeta\b/i',
        '/\bem segundo plano\b/i',
        '/\bgateway\b/i',
        '/\bservice worker\b/i',
        '/\bclipper\b/i',
        '/\blanding page\b/i',
        '/\bmodal\b/i',
        '/\bsync\b/i',
        '/\bdriver\b/i',
        '/\bcookie\b/i',
        '/\bcache\b/i',
        '/\bcheckout\b/i',
    ];

    public function test_legal_pages_are_accessible_to_guests_and_all_authenticated_roles(): void
    {
        $routes = [
            route('legal.privacy'),
            route('legal.terms'),
            route('legal.data-deletion'),
        ];

        foreach ($routes as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('livewire.js', false)
                ->assertDontSee('wire:id', false);
        }

        $roles = [
            User::factory()->couple()->create(),
            User::factory()->vendor()->create(),
            User::factory()->admin()->create(),
        ];

        foreach ($roles as $user) {
            $this->actingAs($user);

            foreach ($routes as $url) {
                $this->get($url)
                    ->assertOk()
                    ->assertDontSee('livewire.js', false)
                    ->assertDontSee('wire:id', false);
            }
        }
    }

    public function test_legal_pages_render_configured_entity_contact_and_deletion_instructions(): void
    {
        config([
            'legal.contact_email' => 'privacidade@nossovoto.test',
            'legal.entity_name' => 'Nosso Voto Legal',
            'legal.company_trade_name' => 'Realloc Sistemas',
            'legal.company_legal_name' => 'Ronaldo Barros da Costa Junior',
            'legal.last_updated' => '25/12/2026',
        ]);

        $this->get(route('legal.privacy'))
            ->assertOk()
            ->assertSee('Política de Privacidade')
            ->assertSee('Nosso Voto Legal')
            ->assertSee('Realloc Sistemas')
            ->assertSee('Ronaldo Barros da Costa Junior')
            ->assertSee('privacidade@nossovoto.test')
            ->assertSee('25/12/2026')
            ->assertSee('Instagram')
            ->assertSee('nunca acessa mensagens privadas')
            ->assertSee('Mercado Pago')
            ->assertSee('Asaas')
            ->assertSee('assinatura mensal do Perfil Verificado')
            ->assertSee('código de segurança');

        $this->get(route('legal.terms'))
            ->assertOk()
            ->assertSee('Termos de Uso')
            ->assertSee('Nosso Voto Legal')
            ->assertSee('Realloc Sistemas')
            ->assertSee('Ronaldo Barros da Costa Junior')
            ->assertSee('privacidade@nossovoto.test')
            ->assertSee('25/12/2026')
            ->assertSee('Perfil Verificado')
            ->assertSee('Asaas')
            ->assertSee('5 dias')
            ->assertSee('renovação automática pode ser cancelada a qualquer momento');

        $this->get(route('legal.data-deletion'))
            ->assertOk()
            ->assertSee('Exclusão de Dados do Usuário')
            ->assertSee('Nosso Voto Legal')
            ->assertSee('Realloc Sistemas')
            ->assertSee('Ronaldo Barros da Costa Junior')
            ->assertSee('privacidade@nossovoto.test')
            ->assertSee('25/12/2026')
            ->assertSee('Aplicativos e sites')
            ->assertSee('15 dias corridos');
    }

    public function test_legal_pages_execute_zero_database_queries(): void
    {
        $routes = ['/privacidade', '/termos', '/exclusao-de-dados'];
        $user = User::factory()->couple()->create();

        foreach ($routes as $uri) {
            $guestQueries = 0;
            DB::listen(static function () use (&$guestQueries): void {
                $guestQueries++;
            });

            $this->get($uri)->assertOk();
            $this->assertSame(0, $guestQueries, "Expected 0 database queries for guest GET {$uri}, got {$guestQueries}.");
            DB::flushQueryLog();
            app('events')->forget('Illuminate\Database\Events\QueryExecuted');

            $authQueries = 0;
            DB::listen(static function () use (&$authQueries): void {
                $authQueries++;
            });

            $this->actingAs($user)->get($uri)->assertOk();
            $this->assertSame(0, $authQueries, "Expected 0 database queries for authenticated GET {$uri}, got {$authQueries}.");
            app('events')->forget('Illuminate\Database\Events\QueryExecuted');

            auth()->logout();
        }
    }

    public function test_welcome_and_guest_auth_footers_link_to_legal_pages(): void
    {
        foreach (['/', '/login', '/cadastro'] as $uri) {
            $this->get($uri)
                ->assertOk()
                ->assertSee(route('legal.privacy'), false)
                ->assertSee(route('legal.terms'), false)
                ->assertSee(route('legal.data-deletion'), false)
                ->assertSee('Realloc Sistemas')
                ->assertSee('Ronaldo Barros da Costa Junior');
        }
    }

    public function test_legal_pages_strictly_avoid_technical_jargon(): void
    {
        foreach (['/privacidade', '/termos', '/exclusao-de-dados'] as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();
            $stripped = (string) preg_replace('#<!--[\s\S]*?-->#', ' ', $html);
            $stripped = (string) preg_replace('#<(script|style|noscript)\b[^>]*>[\s\S]*?</\1>#i', ' ', $stripped);
            $visibleText = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($stripped), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

            foreach (self::STRICT_FORBIDDEN_PATTERNS as $pattern) {
                $this->assertDoesNotMatchRegularExpression(
                    $pattern,
                    $visibleText,
                    "Forbidden technical term matching {$pattern} found on {$uri}.",
                );
            }
        }
    }
}
