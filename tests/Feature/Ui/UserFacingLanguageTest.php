<?php

namespace Tests\Feature\Ui;

use App\Exceptions\InstagramAccountAlreadyVerifiedException;
use App\Exceptions\InstagramAccountNotFoundException;
use App\Exceptions\PaymentGatewayException;
use App\Features\BetaShowcaseHighlights;
use App\Livewire\Admin\Modals\VendorFeeExemptionModal;
use App\Livewire\Gifts\GiftCheckoutModal;
use App\Livewire\Gifts\Modals\GiftItemModal;
use App\Livewire\Vendor\Modals\VendorVerificationCheckoutModal;
use App\Livewire\Vendor\VendorBannerCyclesSection;
use App\Livewire\Vendor\VendorPortfolioTab;
use App\Livewire\Vendor\VendorProfileModal;
use App\Livewire\Wedding\Modals\InspirationFormModal;
use App\Models\BannerCycle;
use App\Models\GiftItem;
use App\Models\PinterestInspiration;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Models\VendorSubscription;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingEvent;
use App\Models\WeddingVendor;
use App\Services\InstagramSyncService;
use App\Services\VendorSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class UserFacingLanguageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private const FORBIDDEN_WEB_PATTERNS = [
        '/\boauth\b/i',
        '/\bpaywall\b/i',
        '/\bfeature flags?\b/i',
        '/\bwebhooks?\b/i',
        '/\bpwa\b/i',
        '/\bservice worker\b/i',
        '/tokeniz/i',
        '/\btoken de api\b/i',
        '/\btoken de integra[cç][aã]o\b/i',
        '/\btoken expirado\b/i',
        '/\bmoodboards?\b/i',
        '/\bclipper\b/i',
        '/\blanding page\b/i',
        '/\bmodal de detalhes\b/i',
        '/\bsync do feed\b/i',
        '/\bem segundo plano\b/i',
        '/\bmodo simulado\b/i',
        '/\bdev\/testes\b/i',
        '/\bjuros mensal simulado\b/i',
        '/\bhttp\s*4\d{0,2}\b/i',
        '/\bhttp\s*5\d{0,2}\b/i',
        '/\burl da\s+/i',
        '/\burl de\s+/i',
        '/\burl v[aá]lida\b/i',
        '/\bbeta\b/i',
        '/\bmanifest v3\b/i',
        '/\bmv3\b/i',
        '/\bin_process\b/i',
        '/\brejected\b/i',
    ];

    /**
     * @var list<string>
     */
    private const FORBIDDEN_EXTENSION_PATTERNS = [
        '/\bclipper\b/i',
        '/\bmoodboards?\b/i',
        '/\boffline\b/i',
        '/\bservice worker\b/i',
        '/\bsess[aã]o web\b/i',
        '/http\s*\$\{/i',
        '/\burl inv[aá]lida\b/i',
        '/\boauth\b/i',
        '/\bpaywall\b/i',
        '/\bwebhooks?\b/i',
        '/\btoken de api\b/i',
        '/\btoken expirado\b/i',
    ];

    public function test_user_facing_web_pages_and_modals_do_not_expose_technical_jargon(): void
    {
        config([
            'services.payments.driver' => 'simulated',
            'services.vendor_billing.driver' => 'simulated',
            'services.instagram.driver' => 'simulated',
        ]);

        PlatformSetting::current()->update([
            'paywall_pinterest_inspirations_enabled' => true,
        ]);

        $couple = User::factory()->couple()->create([
            'name' => 'Clara & Henrique',
            'email' => 'clara.henrique@example.com',
        ]);
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'partner_1_name' => 'Clara',
            'partner_2_name' => 'Henrique',
            'slug' => 'clara-e-henrique',
            'public_profile_enabled' => true,
        ]);

        $specialtyVendor = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'category' => 'decoracao',
            'vendor_name' => 'Ateliê Terracota Flores',
            'is_pinterest_authorized' => true,
        ]);
        $cerimonialista = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'category' => 'cerimonialista',
            'vendor_name' => 'Marina Assessoria',
            'is_pinterest_authorized' => true,
        ]);

        PinterestInspiration::factory()->create([
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'categories' => [PinterestInspiration::CATEGORY_DECORACAO],
            'title' => 'Arco floral ao pôr do sol',
            'source' => PinterestInspiration::SOURCE_PWA_SHARE,
        ]);

        $giftItem = GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Jantar especial em Campos do Jordão',
            'is_active' => true,
        ]);

        WeddingChecklistItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Definir repertório da cerimônia',
        ]);

        WeddingEvent::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Reunião de alinhamento com a decoração',
        ]);

        $vendorUser = User::factory()->vendor()->create([
            'name' => 'Studio Luz & Foto',
            'email' => 'studio@example.com',
        ]);
        $vendorProfile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'business_name' => 'Studio Luz & Foto',
            'slug' => 'studio-luz-e-foto',
            'city' => 'São Paulo',
            'state' => 'SP',
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => now()->addDays(25),
            'instagram_user_id' => 'ig_expired_test_1',
            'instagram_verified_at' => now()->subDays(65),
            'instagram_verified_username' => '@studioluzefoto',
            'instagram_access_token' => 'expired-internal-token',
            'instagram_token_expires_at' => now()->subDay(),
        ]);

        VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)->permanent()->create([
            'vendor_profile_id' => $vendorProfile->id,
        ]);

        $admin = User::factory()->admin()->create([
            'name' => 'Equipe Nosso Voto',
            'email' => 'admin@example.com',
        ]);

        // Public routes
        foreach ([
            '/',
            '/vitrine',
            '/login',
            '/cadastro',
            '/privacidade',
            '/termos',
            '/exclusao-de-dados',
            '/casamento/'.$wedding->slug,
            '/noivos/'.$wedding->slug,
            '/acesso/profissional/'.$specialtyVendor->invite_token,
            '/acesso/profissional/'.$cerimonialista->invite_token,
        ] as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();
            $this->assertNoForbiddenTerms($html, self::FORBIDDEN_WEB_PATTERNS, "GET {$uri}");
        }

        // Couple routes
        $this->actingAs($couple);
        foreach ([
            '/painel',
            '/checklist',
            '/calendario',
            '/presentes',
            '/inspiracoes',
            '/compartilhar-pin',
            '/conta/excluir-dados',
        ] as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();
            $this->assertNoForbiddenTerms($html, self::FORBIDDEN_WEB_PATTERNS, "GET {$uri}");
        }

        // Couple modals
        $this->assertNoForbiddenTerms(
            Livewire::test(InspirationFormModal::class)->html(),
            self::FORBIDDEN_WEB_PATTERNS,
            'Livewire InspirationFormModal',
        );
        $this->assertNoForbiddenTerms(
            Livewire::test(GiftItemModal::class)->html(),
            self::FORBIDDEN_WEB_PATTERNS,
            'Livewire GiftItemModal',
        );
        $this->assertNoForbiddenTerms(
            Livewire::test(GiftCheckoutModal::class, ['weddingSlug' => $wedding->slug])
                ->call('openCheckout', $giftItem->id)
                ->set('guest_name', 'Tia Helena')
                ->set('guest_email', 'helena@example.com')
                ->set('payment_method', 'credit_card')
                ->call('startCheckout')
                ->html(),
            self::FORBIDDEN_WEB_PATTERNS,
            'Livewire GiftCheckoutModal (card step)',
        );

        // Vendor routes
        $this->actingAs($vendorUser);
        foreach ([
            '/fornecedor/painel',
            '/fornecedor/painel?aba=portfolio',
            '/fornecedor/agenda',
            '/conta/excluir-dados',
        ] as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();
            $this->assertNoForbiddenTerms($html, self::FORBIDDEN_WEB_PATTERNS, "GET {$uri}");
        }

        // Vendor modals and expired-connection portfolio state
        $this->assertNoForbiddenTerms(
            Livewire::test(VendorPortfolioTab::class)->html(),
            self::FORBIDDEN_WEB_PATTERNS,
            'Livewire VendorPortfolioTab (expired Instagram connection)',
        );
        $this->assertNoForbiddenTerms(
            Livewire::test(VendorProfileModal::class)
                ->call('openProfileModal')
                ->html(),
            self::FORBIDDEN_WEB_PATTERNS,
            'Livewire VendorProfileModal',
        );

        // Vendor verification checkout (non-exempt) + active & past_due subscription states
        VendorFeeExemption::query()->delete();
        $this->assertNoForbiddenTerms(
            Livewire::test(VendorVerificationCheckoutModal::class)->html(),
            self::FORBIDDEN_WEB_PATTERNS,
            'Livewire VendorVerificationCheckoutModal',
        );

        $liveSubscription = VendorSubscription::factory()->active()->create([
            'vendor_profile_id' => $vendorProfile->id,
            'user_id' => $vendorUser->id,
        ]);
        $this->assertNoForbiddenTerms(
            Livewire::test(VendorPortfolioTab::class)->html(),
            self::FORBIDDEN_WEB_PATTERNS,
            'Livewire VendorPortfolioTab (active subscription)',
        );

        $liveSubscription->forceFill([
            'status' => VendorSubscription::STATUS_PAST_DUE,
            'grace_period_ends_at' => now()->addDays(5),
            'last_invoice_url' => 'https://sandbox.asaas.com/i/guard-test',
        ])->save();
        $vendorProfile->forceFill(['portfolio_grace_until' => now()->addDays(5)])->save();
        $this->assertNoForbiddenTerms(
            Livewire::test(VendorPortfolioTab::class)->html(),
            self::FORBIDDEN_WEB_PATTERNS,
            'Livewire VendorPortfolioTab (past_due grace period)',
        );

        // Banner cycles section (with showcase highlights enabled)
        BetaShowcaseHighlights::activate();
        BannerCycle::factory()->create([
            'title' => 'Ciclo Especial São Paulo',
            'region_slug' => 'sao-paulo-e-grande-sp',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonths(2),
            'is_active' => true,
        ]);
        $this->assertNoForbiddenTerms(
            Livewire::test(VendorBannerCyclesSection::class)->html(),
            self::FORBIDDEN_WEB_PATTERNS,
            'Livewire VendorBannerCyclesSection',
        );
        BetaShowcaseHighlights::deactivate();

        // Admin routes & modal
        $this->actingAs($admin);
        foreach ([
            '/admin/configuracoes',
            '/admin/fornecedores',
        ] as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();
            $this->assertNoForbiddenTerms($html, self::FORBIDDEN_WEB_PATTERNS, "GET {$uri}");
        }

        $this->assertNoForbiddenTerms(
            Livewire::test(VendorFeeExemptionModal::class, ['vendorProfileId' => $vendorProfile->id])->html(),
            self::FORBIDDEN_WEB_PATTERNS,
            'Livewire VendorFeeExemptionModal',
        );
    }

    public function test_chrome_extension_user_facing_texts_do_not_expose_technical_jargon(): void
    {
        $extensionDir = base_path('chrome-extension');

        $manifest = json_decode((string) file_get_contents($extensionDir.'/manifest.json'), true);
        $this->assertIsArray($manifest);

        foreach ([
            'manifest.name' => $manifest['name'] ?? '',
            'manifest.description' => $manifest['description'] ?? '',
            'manifest.action.default_title' => $manifest['action']['default_title'] ?? '',
        ] as $label => $value) {
            $this->assertNoForbiddenTerms((string) $value, self::FORBIDDEN_EXTENSION_PATTERNS, $label);
        }

        $popupHtml = (string) file_get_contents($extensionDir.'/popup.html');
        $this->assertNoForbiddenTerms($popupHtml, self::FORBIDDEN_EXTENSION_PATTERNS, 'chrome-extension/popup.html');

        foreach (['popup.js', 'content.js', 'background.js', 'shared.js'] as $file) {
            $content = (string) file_get_contents($extensionDir.'/'.$file);
            // Strip single-line and block comments so only code/string literals remain
            $withoutComments = (string) preg_replace('#/\*[\s\S]*?\*/|(?<!:)//.*$#m', '', $content);
            $this->assertNoForbiddenTerms($withoutComments, self::FORBIDDEN_EXTENSION_PATTERNS, "chrome-extension/{$file}");
        }
    }

    public function test_instagram_oauth_and_verification_checkout_shield_raw_technical_exceptions(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => now()->addDays(20),
        ]);

        // 1. Redirect failure must NOT leak env var/technical text
        $redirectMock = Mockery::mock(InstagramSyncService::class);
        $redirectMock->shouldReceive('getAuthorizationUrl')
            ->once()
            ->andThrow(new RuntimeException('Credenciais do Instagram/Meta (INSTAGRAM_CLIENT_ID) não estão configuradas.'));
        $this->app->instance(InstagramSyncService::class, $redirectMock);

        $this->actingAs($vendorUser)
            ->get(route('vendor.instagram.connect'))
            ->assertRedirect(route('vendor.dashboard', ['aba' => 'portfolio']))
            ->assertSessionHas('status', function (string $status): bool {
                return ! str_contains($status, 'INSTAGRAM_CLIENT_ID')
                    && ! str_contains($status, 'Meta')
                    && str_contains($status, 'Não foi possível iniciar a conexão com o Instagram');
            });

        // 2. Callback unexpected failure must NOT leak SQL/stack error
        $callbackMock = Mockery::mock(InstagramSyncService::class);
        $callbackMock->shouldReceive('connectAccountFromCode')
            ->once()
            ->andThrow(new RuntimeException('SQLSTATE[42P01] internal stack error'));
        $this->app->instance(InstagramSyncService::class, $callbackMock);

        $this->actingAs($vendorUser)
            ->withSession(['instagram_oauth_state' => 'safe-state-1'])
            ->get(route('vendor.instagram.callback', [
                'state' => 'safe-state-1',
                'code' => 'auth-code-1',
            ]))
            ->assertRedirect(route('vendor.dashboard', ['aba' => 'portfolio']))
            ->assertSessionHas('status', function (string $status): bool {
                return ! str_contains($status, 'SQLSTATE')
                    && str_contains($status, 'Não foi possível conectar sua conta do Instagram');
            });

        // 3. Domain duplicate Instagram error IS surfaced clearly
        $duplicateMock = Mockery::mock(InstagramSyncService::class);
        $duplicateMock->shouldReceive('connectAccountFromCode')
            ->once()
            ->andThrow(new InstagramAccountAlreadyVerifiedException('Esta conta do Instagram já está verificada em outro perfil profissional.'));
        $this->app->instance(InstagramSyncService::class, $duplicateMock);

        $this->actingAs($vendorUser)
            ->withSession(['instagram_oauth_state' => 'safe-state-2'])
            ->get(route('vendor.instagram.callback', [
                'state' => 'safe-state-2',
                'code' => 'auth-code-2',
            ]))
            ->assertRedirect(route('vendor.dashboard', ['aba' => 'portfolio']))
            ->assertSessionHas('status', 'Esta conta do Instagram já está verificada em outro perfil profissional.');

        // 3b. Account-not-found domain exception surfaces plain Portuguese without technical jargon
        $notFoundException = new InstagramAccountNotFoundException;
        $this->assertNoForbiddenTerms(
            $notFoundException->getMessage(),
            [...self::FORBIDDEN_WEB_PATTERNS, '/\bgraph api\b/i', '/\bconfig_id\b/i', '/\bsystem user\b/i', '/\bbisu\b/i', '/\bbusiness portfolio\b/i', '/\bcode\s*190\b/i', '/\btoken\b/i'],
            'InstagramAccountNotFoundException message',
        );

        $notFoundMock = Mockery::mock(InstagramSyncService::class);
        $notFoundMock->shouldReceive('connectAccountFromCode')
            ->once()
            ->andThrow($notFoundException);
        $this->app->instance(InstagramSyncService::class, $notFoundMock);

        $this->actingAs($vendorUser)
            ->withSession(['instagram_oauth_state' => 'safe-state-3'])
            ->get(route('vendor.instagram.callback', [
                'state' => 'safe-state-3',
                'code' => 'auth-code-3',
            ]))
            ->assertRedirect(route('vendor.dashboard', ['aba' => 'portfolio']))
            ->assertSessionHas('status', function (string $status) use ($notFoundException): bool {
                $this->assertNoForbiddenTerms(
                    $status,
                    [...self::FORBIDDEN_WEB_PATTERNS, '/\bgraph api\b/i', '/\bconfig_id\b/i', '/\bsystem user\b/i', '/\bbisu\b/i', '/\bbusiness portfolio\b/i', '/\bcode\s*190\b/i', '/\btoken\b/i'],
                    'Instagram callback account-not-found status',
                );

                return $status === $notFoundException->getMessage();
            });

        // 4. VendorVerificationCheckoutModal Asaas gateway exception must NOT leak key/config names
        $subscriptionMock = Mockery::mock(VendorSubscriptionService::class)->makePartial();
        $subscriptionMock->shouldReceive('monthlyPrice')->andReturn(39.90);
        $subscriptionMock->shouldReceive('billingDriver')->andReturn('asaas');
        $subscriptionMock->shouldReceive('startSubscriptionCheckout')
            ->once()
            ->andThrow(new PaymentGatewayException('Credencial ASAAS_API_KEY não configurada.'));
        $this->app->instance(VendorSubscriptionService::class, $subscriptionMock);

        $this->actingAs($vendorUser);
        $component = Livewire::test(VendorVerificationCheckoutModal::class)
            ->set('payerName', 'Studio Teste')
            ->set('payerEmail', 'studio-guard@example.com')
            ->set('payerDocument', '52998224725')
            ->call('startCheckout')
            ->assertHasErrors(['subscription']);

        $subscriptionError = $component->instance()->getErrorBag()->first('subscription');
        $this->assertStringNotContainsString('ASAAS_API_KEY', $subscriptionError);
        $this->assertSame('Não foi possível abrir a página segura de pagamento agora. Tente novamente em instantes.', $subscriptionError);
    }

    /**
     * @param  list<string>  $patterns
     */
    private function assertNoForbiddenTerms(string $rawContent, array $patterns, string $context): void
    {
        $visibleText = $this->extractVisibleText($rawContent);

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $visibleText, $matches) === 1) {
                $this->fail(sprintf(
                    'Found forbidden technical term "%s" (pattern %s) in %s.',
                    $matches[0],
                    $pattern,
                    $context,
                ));
            }
        }

        $this->addToAssertionCount(1);
    }

    private function extractVisibleText(string $html): string
    {
        $stripped = (string) preg_replace('#<!--[\s\S]*?-->#', ' ', $html);
        $stripped = (string) preg_replace('#<(script|style|noscript)\b[^>]*>[\s\S]*?</\1>#i', ' ', $stripped);
        $stripped = strip_tags($stripped);
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $decoded));
    }
}
