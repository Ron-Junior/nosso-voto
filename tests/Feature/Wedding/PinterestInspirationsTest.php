<?php

namespace Tests\Feature\Wedding;

use App\Jobs\EnrichPinterestInspirationMetadataJob;
use App\Livewire\Admin\PlatformSettings;
use App\Livewire\Wedding\Access\CerimonialistaVendorsTab;
use App\Livewire\Wedding\Access\VendorPinterestTab;
use App\Livewire\Wedding\Modals\InspirationFormModal;
use App\Livewire\Wedding\PinterestBoard;
use App\Livewire\Wedding\PwaShareTarget;
use App\Livewire\Wedding\VendorWeddingAccess;
use App\Models\PinterestInspiration;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use App\Services\PinterestMetadataResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class PinterestInspirationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_couple_can_save_filter_edit_and_delete_inspirations_across_all_categories_on_web_panel(): void
    {
        $couple = User::factory()->couple()->create(['name' => 'Clara & Rafael']);
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);

        $vendorUser = User::factory()->vendor()->create();
        $this->actingAs($vendorUser)->get('/inspiracoes')->assertForbidden();
        auth()->logout();

        $this->get('/inspiracoes')->assertRedirect('/login');

        $this->actingAs($couple);

        $this->get('/inspiracoes')
            ->assertOk()
            ->assertSee('Inspirações do Pinterest')
            ->assertDontSee($couple->api_token)
            ->assertDontSee('Copiar Token')
            ->assertDontSee('Gerar Novo Token')
            ->assertDontSee('Copiar Código')
            ->assertDontSee('Gerar Novo Código')
            ->assertSee('Extensão do Chrome e Captura pelo Celular')
            ->assertDontSee('chrome-extension/')
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades');

        Livewire::test(InspirationFormModal::class)
            ->set('categories', [PinterestInspiration::CATEGORY_DECORACAO])
            ->set('type', PinterestInspiration::TYPE_BOARD)
            ->set('title', 'Pasta Arco Orgânico Terracota')
            ->set('pinterest_url', 'https://br.pinterest.com/clara/arco-terracota/')
            ->set('bride_notes', 'Usar flores secas e vasos em cerâmica.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('inspirations-updated')
            ->assertDispatched('toast', message: 'Inspiração salva com sucesso.')
            ->assertDispatched('close-modal')
            ->set('categories', [PinterestInspiration::CATEGORY_MAQUIAGEM])
            ->set('type', PinterestInspiration::TYPE_PIN)
            ->set('title', 'Make Iluminada Rosê')
            ->set('pinterest_url', 'https://br.pinterest.com/pin/111222333/')
            ->set('bride_notes', 'Olhos esfumados suaves.')
            ->call('save')
            ->assertHasNoErrors()
            ->set('categories', [PinterestInspiration::CATEGORY_PENTEADO])
            ->set('type', PinterestInspiration::TYPE_PIN)
            ->set('title', 'Coque Desconstruído')
            ->set('pinterest_url', 'https://br.pinterest.com/pin/444555666/')
            ->set('bride_notes', 'Fios soltos na frente.')
            ->call('save')
            ->assertHasNoErrors();

        foreach ([
            PinterestInspiration::CATEGORY_FOTOGRAFIA => 'Ensaio Golden Hour',
            PinterestInspiration::CATEGORY_VESTIDO_TRAJES => 'Vestido Fluido Boho',
            PinterestInspiration::CATEGORY_CONVITES_PAPELARIA => 'Convite Lacre Terracota',
            PinterestInspiration::CATEGORY_BUQUE_FLORES => 'Buquê Flores Secas',
            PinterestInspiration::CATEGORY_LEMBRANCINHAS_MIMOS => 'Caixa Padrinhos Vela',
            PinterestInspiration::CATEGORY_CERIMONIA_ESPACO => 'Altar Jardim Varal',
            PinterestInspiration::CATEGORY_ALIANCAS_ACESSORIOS => 'Alianças Ouro Rosé',
        ] as $newCategory => $newTitle) {
            Livewire::test(InspirationFormModal::class)
                ->set('categories', [$newCategory])
                ->set('type', PinterestInspiration::TYPE_PIN)
                ->set('title', $newTitle)
                ->set('pinterest_url', "https://br.pinterest.com/pin/{$newCategory}-1/")
                ->set('bride_notes', "Nota para {$newCategory}")
                ->call('save')
                ->assertHasNoErrors();
        }

        $this->assertDatabaseCount('pinterest_inspirations', 10);
        $this->assertDatabaseHas('pinterest_inspirations', [
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'type' => PinterestInspiration::TYPE_BOARD,
            'source' => PinterestInspiration::SOURCE_WEB,
        ]);
        $this->assertDatabaseHas('pinterest_inspirations', [
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_FOTOGRAFIA,
            'title' => 'Ensaio Golden Hour',
        ]);

        // Invalid category validation fails cleanly
        Livewire::test(InspirationFormModal::class)
            ->set('categories', ['categoria_inexistente'])
            ->set('pinterest_url', 'https://br.pinterest.com/pin/999000111/')
            ->call('save')
            ->assertHasErrors(['categories.0']);

        $component = Livewire::test(PinterestBoard::class);

        // Filter by category tabs (including new categories)
        $component
            ->call('selectCategory', PinterestInspiration::CATEGORY_MAQUIAGEM)
            ->assertSee('Make Iluminada Rosê')
            ->assertDontSee('Pasta Arco Orgânico Terracota')
            ->assertDontSee('Coque Desconstruído')
            ->call('selectCategory', PinterestInspiration::CATEGORY_FOTOGRAFIA)
            ->assertSee('Ensaio Golden Hour')
            ->assertDontSee('Make Iluminada Rosê')
            ->call('selectCategory', 'all')
            ->assertSee('Pasta Arco Orgânico Terracota')
            ->assertSee('Make Iluminada Rosê')
            ->assertSee('Coque Desconstruído')
            ->assertSee('Ensaio Golden Hour')
            ->assertSee('Alianças Ouro Rosé');

        // Edit and delete
        $makeupPin = $wedding->pinterestInspirations()
            ->where('category', PinterestInspiration::CATEGORY_MAQUIAGEM)
            ->firstOrFail();

        Livewire::test(InspirationFormModal::class, ['inspirationId' => $makeupPin->id])
            ->assertSet('inspirationId', $makeupPin->id)
            ->set('title', 'Make Glow Editorial')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('inspirations-updated')
            ->assertDispatched('toast', message: 'Inspiração atualizada com sucesso.');

        $component
            ->dispatch('inspirations-updated')
            ->assertSee('Make Glow Editorial')
            ->call('deleteInspiration', $makeupPin->id)
            ->assertDispatched('toast', message: 'Inspiração removida com sucesso.')
            ->assertDontSee('Make Glow Editorial');

        $this->assertDatabaseMissing('pinterest_inspirations', ['id' => $makeupPin->id]);

        // Cross-couple isolation
        $otherCouple = User::factory()->couple()->create();
        Wedding::factory()->create(['user_id' => $otherCouple->id]);
        $decoBoard = $wedding->pinterestInspirations()->firstOrFail();

        $this->actingAs($otherCouple);

        Livewire::test(InspirationFormModal::class, ['inspirationId' => $decoBoard->id])
            ->assertNotFound();

        Livewire::test(PinterestBoard::class)
            ->call('deleteInspiration', $decoBoard->id)
            ->assertNotFound();
    }

    public function test_api_clip_endpoint_authenticates_via_api_token_enforces_cors_and_saves_chrome_extension_pins(): void
    {
        $couple = User::factory()->couple()->create(['name' => 'Lívia & Thiago']);
        $vendor = User::factory()->vendor()->create();

        // CORS preflight OPTIONS
        $this->options('/api/v1/inspirations/clip')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeader('Access-Control-Allow-Methods', 'POST, OPTIONS');

        // Unauthenticated requests fail with 401 + CORS headers
        $this->postJson('/api/v1/inspirations/clip', [
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'pinterest_url' => 'https://br.pinterest.com/pin/99887766/',
        ])->assertUnauthorized()
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $this->postJson('/api/v1/inspirations/clip', [
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'pinterest_url' => 'https://br.pinterest.com/pin/99887766/',
        ], [
            'Authorization' => 'Bearer token-invalido',
        ])->assertUnauthorized()
            ->assertHeader('Access-Control-Allow-Origin', '*');

        // Vendor token is forbidden
        $this->postJson('/api/v1/inspirations/clip', [
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'pinterest_url' => 'https://br.pinterest.com/pin/99887766/',
        ], [
            'X-Api-Token' => $vendor->api_token,
        ])->assertForbidden()
            ->assertHeader('Access-Control-Allow-Origin', '*');

        // Couple saves Pin using Authorization: Bearer
        $response = $this->postJson('/api/v1/inspirations/clip', [
            'category' => PinterestInspiration::CATEGORY_MAQUIAGEM,
            'title' => 'Delineado Gatinho Clássico',
            'pinterest_url' => 'https://www.pinterest.com/pin/1234567890/',
            'image_url' => 'https://i.pinimg.com/736x/aa/bb/cc/123456.jpg',
            'bride_notes' => 'Batom terracota matte.',
        ], [
            'Authorization' => 'Bearer '.$couple->api_token,
        ]);

        $response->assertCreated()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('data.category', PinterestInspiration::CATEGORY_MAQUIAGEM)
            ->assertJsonPath('data.type', PinterestInspiration::TYPE_PIN)
            ->assertJsonPath('data.source', PinterestInspiration::SOURCE_CHROME_EXTENSION);

        // Couple saves Board using X-Api-Token without explicit type (auto-inferred)
        $boardResponse = $this->postJson('/api/v1/inspirations/clip', [
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'pinterest_url' => 'https://br.pinterest.com/liviathiago/mesas-rusticas/',
        ], [
            'X-Api-Token' => $couple->api_token,
        ]);

        $boardResponse->assertCreated()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('data.type', PinterestInspiration::TYPE_BOARD)
            ->assertJsonPath('data.source', PinterestInspiration::SOURCE_CHROME_EXTENSION);

        $wedding = $couple->fresh()->wedding;
        $this->assertNotNull($wedding);
        $this->assertDatabaseHas('pinterest_inspirations', [
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_MAQUIAGEM,
            'pinterest_url' => 'https://www.pinterest.com/pin/1234567890/',
            'source' => PinterestInspiration::SOURCE_CHROME_EXTENSION,
        ]);
        $this->assertDatabaseHas('pinterest_inspirations', [
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'type' => PinterestInspiration::TYPE_BOARD,
            'source' => PinterestInspiration::SOURCE_CHROME_EXTENSION,
        ]);

        // Couple saves across all 7 new categories via API clip
        foreach ([
            PinterestInspiration::CATEGORY_FOTOGRAFIA,
            PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
            PinterestInspiration::CATEGORY_CONVITES_PAPELARIA,
            PinterestInspiration::CATEGORY_BUQUE_FLORES,
            PinterestInspiration::CATEGORY_LEMBRANCINHAS_MIMOS,
            PinterestInspiration::CATEGORY_CERIMONIA_ESPACO,
            PinterestInspiration::CATEGORY_ALIANCAS_ACESSORIOS,
        ] as $newCategory) {
            $this->postJson('/api/v1/inspirations/clip', [
                'category' => $newCategory,
                'pinterest_url' => "https://br.pinterest.com/pin/api-{$newCategory}/",
            ], [
                'Authorization' => 'Bearer '.$couple->api_token,
            ])->assertCreated()
                ->assertJsonPath('data.category', $newCategory)
                ->assertJsonPath('data.source', PinterestInspiration::SOURCE_CHROME_EXTENSION);
        }

        // Validation failure returns 422 + CORS headers
        $this->postJson('/api/v1/inspirations/clip', [
            'category' => 'buffet',
            'pinterest_url' => 'url-invalida',
        ], [
            'Authorization' => 'Bearer '.$couple->api_token,
        ])->assertUnprocessable()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonValidationErrors(['categories.0', 'pinterest_url']);
    }

    public function test_chrome_extension_mv3_files_exist_with_valid_manifest_and_clip_integration(): void
    {
        $extensionDir = base_path('chrome-extension');

        $expectedFiles = [
            'manifest.json',
            'shared.js',
            'background.js',
            'content.js',
            'content.css',
            'popup.html',
            'popup.js',
        ];

        foreach ($expectedFiles as $file) {
            $this->assertFileExists($extensionDir.'/'.$file);
            $contents = (string) file_get_contents($extensionDir.'/'.$file);
            $this->assertStringNotContainsString('api_token', $contents);
            $this->assertStringNotContainsString('X-Api-Token', $contents);
            $this->assertStringNotContainsString('Configurações avançadas', $contents);
            $this->assertStringNotContainsString('Categoria Padrão', $contents);
            $this->assertStringNotContainsString('default_category', $contents);
            $this->assertStringNotContainsString('base_url', $contents);
            $this->assertStringNotContainsString('NV_UPDATE_SETTINGS', $contents);

            if ($file !== 'background.js') {
                $this->assertStringNotContainsString('defaultCategory', $contents);
            }
        }

        $manifest = json_decode((string) file_get_contents($extensionDir.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(3, $manifest['manifest_version']);
        $this->assertSame('2.1.0', $manifest['version']);
        $this->assertContains('storage', $manifest['permissions']);
        $this->assertContains('tabs', $manifest['permissions']);
        $this->assertSame('background.js', $manifest['background']['service_worker']);
        $this->assertSame('popup.html', $manifest['action']['default_popup']);
        $this->assertContains('*://*.pinterest.com/*', $manifest['content_scripts'][0]['matches']);
        $this->assertContains('*://*.pinterest.com.br/*', $manifest['content_scripts'][0]['matches']);
        $this->assertSame(['shared.js', 'content.js'], $manifest['content_scripts'][0]['js']);
        $this->assertContains('content.css', $manifest['content_scripts'][0]['css']);

        $sharedJs = (string) file_get_contents($extensionDir.'/shared.js');
        $backgroundJs = (string) file_get_contents($extensionDir.'/background.js');
        $contentJs = (string) file_get_contents($extensionDir.'/content.js');
        $contentCss = (string) file_get_contents($extensionDir.'/content.css');
        $popupHtml = (string) file_get_contents($extensionDir.'/popup.html');
        $popupJs = (string) file_get_contents($extensionDir.'/popup.js');

        $appUrl = rtrim((string) config('app.url'), '/');

        $this->assertStringContainsString("const APP_URL = '{$appUrl}'", $sharedJs);
        $this->assertStringContainsString("importScripts('shared.js')", $backgroundJs);
        $this->assertStringContainsString('/api/extension/session', $backgroundJs);
        $this->assertStringContainsString('/api/extension/inspirations', $backgroundJs);
        $this->assertStringContainsString("method: 'PATCH'", $backgroundJs);
        $this->assertStringContainsString('MESSAGE_TYPES.SYNC_SESSION', $backgroundJs);
        $this->assertStringContainsString('MESSAGE_TYPES.SAVE_INSPIRATION', $backgroundJs);
        $this->assertStringContainsString('MESSAGE_TYPES.UPDATE_INSPIRATION', $backgroundJs);
        $this->assertStringContainsString('MESSAGE_TYPES.REMOVE_INSPIRATION', $backgroundJs);
        $this->assertStringContainsString('MESSAGE_TYPES.OPEN_URL', $backgroundJs);

        $this->assertStringContainsString('NV_SYNC_SESSION', $sharedJs);
        $this->assertStringContainsString('NV_SAVE_INSPIRATION', $sharedJs);
        $this->assertStringContainsString('NV_UPDATE_INSPIRATION', $sharedJs);
        $this->assertStringContainsString('NV_REMOVE_INSPIRATION', $sharedJs);
        $this->assertStringContainsString('NV_OPEN_URL', $sharedJs);
        $this->assertStringContainsString('function formatCategoriesLabel', $sharedJs);

        $this->assertStringContainsString('Salvar no Nosso Voto', $contentJs);
        $this->assertStringContainsString('✓ Salvo • Remover', $contentJs);
        $this->assertStringContainsString('const selectedCategories = new Set()', $contentJs);
        $this->assertStringContainsString('aria-pressed', $contentJs);
        $this->assertStringContainsString('formatCategoriesLabel', $contentJs);
        $this->assertStringContainsString('nv-toast', $contentJs);
        $this->assertStringNotContainsString('fetch(', $contentJs);

        $this->assertStringContainsString('.is-saved', $contentCss);
        $this->assertStringContainsString('#5A8F7B', $contentCss);
        $this->assertStringContainsString('#B91C1C', $contentCss);
        $this->assertStringContainsString('.nv-toast', $contentCss);

        $this->assertStringContainsString('Entrar no Nosso Voto', $popupHtml);
        $this->assertStringContainsString('Salvar Página Atual do Pinterest', $popupHtml);
        $this->assertStringContainsString('tabular-nums', $popupHtml);
        $this->assertStringContainsString('id="save-categories-grid"', $popupHtml);
        $this->assertStringContainsString('id="tab-remove-btn"', $popupHtml);
        $this->assertStringNotContainsString('id="save_category"', $popupHtml);
        $this->assertStringNotContainsString('<details', $popupHtml);
        $this->assertStringContainsString('Atualizar Categorias', $popupJs);
        $this->assertStringContainsString('MESSAGE_TYPES.UPDATE_INSPIRATION', $popupJs);
        $this->assertStringContainsString('formatCategoriesLabel', $popupJs);
        $this->assertStringContainsString('Remover Página Atual do Nosso Voto', $popupHtml);
        $this->assertStringNotContainsString('fetch(', $popupJs);

        foreach (PinterestInspiration::categoryLabels() as $key => $label) {
            $this->assertStringContainsString($key, $sharedJs);
            $this->assertStringContainsString($label, $sharedJs);
            $this->assertStringContainsString("data-category=\"{$key}\"", $popupHtml);
            $this->assertStringContainsString(e($label), $popupHtml);
        }
    }

    public function test_pwa_share_target_extracts_pinterest_url_and_saves_in_one_tap(): void
    {
        $couple = User::factory()->couple()->create(['name' => 'Camila & Bruno']);
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);

        $vendor = User::factory()->vendor()->create();
        $this->actingAs($vendor)->get('/compartilhar-pin')->assertForbidden();

        $this->actingAs($couple);

        // Mobile Pinterest app commonly puts the link inside the `text` parameter
        $this->get('/compartilhar-pin?title=Coque+Cl%C3%A1ssico&text=Olha+esse+penteado+lindo+https://pin.it/terracota99!')
            ->assertOk()
            ->assertSee('Salvar Inspiração pelo Celular')
            ->assertSee('https://pin.it/terracota99')
            ->assertDontSee('100% Gratuito');

        Livewire::withQueryParams([
            'title' => 'Coque Clássico com Pérolas',
            'text' => 'Confira esse pin no Pinterest: https://br.pinterest.com/pin/777888999/',
            'url' => '',
        ])->test(PwaShareTarget::class)
            ->assertSet('pinterest_url', 'https://br.pinterest.com/pin/777888999/')
            ->assertSet('type', PinterestInspiration::TYPE_PIN)
            ->set('bride_notes', 'Quero testar na prévia do cabelo.')
            ->call('quickSave', PinterestInspiration::CATEGORY_PENTEADO)
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Inspiração salva em Penteado com sucesso!');

        $this->assertDatabaseHas('pinterest_inspirations', [
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_PENTEADO,
            'type' => PinterestInspiration::TYPE_PIN,
            'title' => 'Coque Clássico com Pérolas',
            'pinterest_url' => 'https://br.pinterest.com/pin/777888999/',
            'bride_notes' => 'Quero testar na prévia do cabelo.',
            'source' => PinterestInspiration::SOURCE_PWA_SHARE,
        ]);

        // Direct board URL in `url` param
        Livewire::withQueryParams([
            'title' => 'Pasta Flores Secas',
            'url' => 'https://br.pinterest.com/camilabruno/decoracao-areia/',
        ])->test(PwaShareTarget::class)
            ->assertSet('pinterest_url', 'https://br.pinterest.com/camilabruno/decoracao-areia/')
            ->assertSet('type', PinterestInspiration::TYPE_BOARD)
            ->call('quickSave', PinterestInspiration::CATEGORY_DECORACAO)
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Inspiração salva em Decoração com sucesso!');

        $this->assertDatabaseHas('pinterest_inspirations', [
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'type' => PinterestInspiration::TYPE_BOARD,
            'source' => PinterestInspiration::SOURCE_PWA_SHARE,
        ]);

        // One-tap save works for all 7 new categories on PWA Share Target
        foreach ([
            PinterestInspiration::CATEGORY_FOTOGRAFIA => 'Fotografia',
            PinterestInspiration::CATEGORY_VESTIDO_TRAJES => 'Vestido & Trajes',
            PinterestInspiration::CATEGORY_CONVITES_PAPELARIA => 'Convites & Papelaria',
            PinterestInspiration::CATEGORY_BUQUE_FLORES => 'Buquê & Flores',
            PinterestInspiration::CATEGORY_LEMBRANCINHAS_MIMOS => 'Lembrancinhas & Mimos',
            PinterestInspiration::CATEGORY_CERIMONIA_ESPACO => 'Cerimônia & Espaço',
            PinterestInspiration::CATEGORY_ALIANCAS_ACESSORIOS => 'Alianças & Acessórios',
        ] as $catKey => $catLabel) {
            Livewire::withQueryParams([
                'url' => "https://br.pinterest.com/pin/pwa-{$catKey}/",
            ])->test(PwaShareTarget::class)
                ->call('quickSave', $catKey)
                ->assertHasNoErrors()
                ->assertDispatched('toast', message: "Inspiração salva em {$catLabel} com sucesso!");

            $this->assertDatabaseHas('pinterest_inspirations', [
                'wedding_id' => $wedding->id,
                'category' => $catKey,
                'source' => PinterestInspiration::SOURCE_PWA_SHARE,
            ]);
        }
    }

    public function test_segmented_vendor_access_respects_specialty_and_admin_paywall_feature_flag(): void
    {
        $couple = User::factory()->couple()->create(['name' => 'Bianca & Felipe']);
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);

        PinterestInspiration::factory()->decoracao()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Altar Minimalista Terracota',
            'pinterest_url' => 'https://br.pinterest.com/pin/100001/',
            'bride_notes' => 'Flores secas e velas baixas.',
        ]);
        PinterestInspiration::factory()->buqueFlores()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Buquê Assimétrico Terracota',
            'pinterest_url' => 'https://br.pinterest.com/pin/100002/',
        ]);
        PinterestInspiration::factory()->cerimoniaEspaco()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Layout Jardim Pôr do Sol',
            'pinterest_url' => 'https://br.pinterest.com/pin/100003/',
        ]);
        PinterestInspiration::factory()->maquiagem()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Pele Glow Natural',
            'pinterest_url' => 'https://br.pinterest.com/pin/200002/',
            'bride_notes' => 'Iluminador suave nas têmporas.',
        ]);
        PinterestInspiration::factory()->penteado()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Semi-Preso Ondulado',
            'pinterest_url' => 'https://br.pinterest.com/pin/300003/',
            'bride_notes' => 'Acessório dourado lateral.',
        ]);
        PinterestInspiration::factory()->fotografia()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Pose Golden Hour com Véu',
            'pinterest_url' => 'https://br.pinterest.com/pin/400004/',
            'bride_notes' => 'Luz quente de fim de tarde.',
        ]);
        PinterestInspiration::factory()->vestidoTrajes()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Vestido Renda Boho',
            'pinterest_url' => 'https://br.pinterest.com/pin/500005/',
        ]);

        $decorador = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Ateliê Botânica Decor',
            'category' => 'decoracao',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        $maquiadora = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Studio Bela Noiva Make',
            'category' => 'maquiagem',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        $penteadista = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Atelier Fios de Seda',
            'category' => 'penteado',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        $fotografo = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Olhar Eterno Fotografia',
            'category' => 'fotografia',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        $espaco = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Fazenda Solar Eventos',
            'category' => 'espaco',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        $buffet = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Buffet Sabor Real',
            'category' => 'buffet',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        $cerimonialista = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Assessoria Harmonia',
            'category' => 'cerimonialista',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        // Couple web panel lists all mapped vendors (and excludes buffet) for authorization control
        $this->actingAs($couple);
        Livewire::test(PinterestBoard::class)
            ->assertSee('Ateliê Botânica Decor')
            ->assertSee('Studio Bela Noiva Make')
            ->assertSee('Atelier Fios de Seda')
            ->assertSee('Olhar Eterno Fotografia')
            ->assertSee('Fazenda Solar Eventos')
            ->assertSee('Assessoria Harmonia')
            ->assertDontSee('Buffet Sabor Real');
        auth()->logout();

        // MVP default: paywall_pinterest_inspirations_enabled = false
        $this->assertFalse(PlatformSetting::current()->paywall_pinterest_inspirations_enabled);

        // Decorador sees decoracao, buque_flores, cerimonia_espaco (never fotografia, maquiagem, penteado or vestido)
        $this->get(route('vendor.wedding.access', $decorador->invite_token))
            ->assertOk()
            ->assertSee('Altar Minimalista Terracota')
            ->assertSee('Flores secas e velas baixas.')
            ->assertSee('Buquê Assimétrico Terracota')
            ->assertSee('Layout Jardim Pôr do Sol')
            ->assertDontSee('Pele Glow Natural')
            ->assertDontSee('Semi-Preso Ondulado')
            ->assertDontSee('Pose Golden Hour com Véu')
            ->assertDontSee('Vestido Renda Boho')
            ->assertDontSeeHtml('data-pinterest-paywall');

        Livewire::test(VendorPinterestTab::class, ['token' => $decorador->invite_token])
            ->call('selectInspirationCategory', PinterestInspiration::CATEGORY_BUQUE_FLORES)
            ->assertSee('Buquê Assimétrico Terracota')
            ->assertDontSee('Altar Minimalista Terracota');

        // Maquiadora and Penteadista see maquiagem and penteado, never decoracao or fotografia
        $this->get(route('vendor.wedding.access', $maquiadora->invite_token))
            ->assertOk()
            ->assertSee('Pele Glow Natural')
            ->assertSee('Semi-Preso Ondulado')
            ->assertDontSee('Altar Minimalista Terracota')
            ->assertDontSee('Pose Golden Hour com Véu')
            ->assertDontSeeHtml('data-pinterest-paywall');

        Livewire::test(VendorPinterestTab::class, ['token' => $penteadista->invite_token])
            ->assertSee('Pele Glow Natural')
            ->assertSee('Semi-Preso Ondulado')
            ->assertDontSee('Altar Minimalista Terracota')
            ->call('selectInspirationCategory', PinterestInspiration::CATEGORY_PENTEADO)
            ->assertSee('Semi-Preso Ondulado')
            ->assertDontSee('Pele Glow Natural');

        // Fotógrafo sees ONLY fotografia
        $this->get(route('vendor.wedding.access', $fotografo->invite_token))
            ->assertOk()
            ->assertSee('Mural de Inspirações')
            ->assertSee('Pose Golden Hour com Véu')
            ->assertSee('Luz quente de fim de tarde.')
            ->assertDontSee('Altar Minimalista Terracota')
            ->assertDontSee('Buquê Assimétrico Terracota')
            ->assertDontSee('Layout Jardim Pôr do Sol')
            ->assertDontSee('Pele Glow Natural')
            ->assertDontSee('Semi-Preso Ondulado')
            ->assertDontSee('Vestido Renda Boho')
            ->assertDontSeeHtml('data-pinterest-paywall');

        // Espaço sees cerimonia_espaco and decoracao, never buque_flores or fotografia
        $this->get(route('vendor.wedding.access', $espaco->invite_token))
            ->assertOk()
            ->assertSee('Layout Jardim Pôr do Sol')
            ->assertSee('Altar Minimalista Terracota')
            ->assertDontSee('Buquê Assimétrico Terracota')
            ->assertDontSee('Pose Golden Hour com Véu')
            ->assertDontSee('Pele Glow Natural');

        Livewire::test(VendorPinterestTab::class, ['token' => $espaco->invite_token])
            ->call('selectInspirationCategory', PinterestInspiration::CATEGORY_CERIMONIA_ESPACO)
            ->assertSee('Layout Jardim Pôr do Sol')
            ->assertDontSee('Altar Minimalista Terracota');

        // Buffet does not see Pinterest moodboard
        $this->get(route('vendor.wedding.access', $buffet->invite_token))
            ->assertOk()
            ->assertDontSee('Altar Minimalista Terracota')
            ->assertDontSee('Pose Golden Hour com Véu')
            ->assertDontSee('Pele Glow Natural')
            ->assertDontSee('Mural de Inspirações');

        // Admin turns paywall ON
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(PlatformSettings::class)
            ->call('togglePinterestPaywall')
            ->assertSet('paywall_pinterest_inspirations_enabled', true);

        auth()->logout();
        $this->assertTrue(PlatformSetting::current()->fresh()->paywall_pinterest_inspirations_enabled);

        // Unpaid vendors see paywall preview with reference count, without leaking pin details
        $this->get(route('vendor.wedding.access', $decorador->invite_token))
            ->assertOk()
            ->assertSeeHtml('data-pinterest-paywall')
            ->assertSee('3 referências prontas')
            ->assertSee('Desbloquear Inspirações do Pinterest')
            ->assertDontSee('Altar Minimalista Terracota')
            ->assertDontSee('https://br.pinterest.com/pin/100001/');

        $this->get(route('vendor.wedding.access', $fotografo->invite_token))
            ->assertOk()
            ->assertSeeHtml('data-pinterest-paywall')
            ->assertSee('1 referência pronta')
            ->assertSee('Desbloquear Inspirações do Pinterest')
            ->assertDontSee('Pose Golden Hour com Véu')
            ->assertDontSee('https://br.pinterest.com/pin/400004/');

        $this->get(route('vendor.wedding.access', $maquiadora->invite_token))
            ->assertOk()
            ->assertSeeHtml('data-pinterest-paywall')
            ->assertSee('2 referências prontas')
            ->assertDontSee('Pele Glow Natural')
            ->assertDontSee('Semi-Preso Ondulado');

        // Unlocking a vendor reveals the segmented moodboard
        Livewire::test(VendorPinterestTab::class, ['token' => $decorador->invite_token])
            ->call('unlockPinterestMoodboard')
            ->assertDispatched('toast', message: 'Acesso às inspirações do Pinterest desbloqueado com sucesso.')
            ->assertSee('Altar Minimalista Terracota')
            ->assertDontSeeHtml('data-pinterest-paywall');

        Livewire::test(VendorPinterestTab::class, ['token' => $fotografo->invite_token])
            ->call('unlockPinterestMoodboard')
            ->assertDispatched('toast', message: 'Acesso às inspirações do Pinterest desbloqueado com sucesso.')
            ->assertSee('Pose Golden Hour com Véu')
            ->assertDontSeeHtml('data-pinterest-paywall');

        $this->assertTrue($decorador->fresh()->has_paid_pinterest_unlock);
        $this->assertTrue($fotografo->fresh()->has_paid_pinterest_unlock);
        $this->assertFalse($maquiadora->fresh()->has_paid_pinterest_unlock);

        // Turn paywall back OFF and test is_pinterest_authorized = false
        $this->actingAs($admin);
        Livewire::test(PlatformSettings::class)
            ->call('togglePinterestPaywall')
            ->assertSet('paywall_pinterest_inspirations_enabled', false);
        auth()->logout();

        $this->actingAs($couple);
        Livewire::test(PinterestBoard::class)
            ->call('toggleVendorPinterestAuthorization', $penteadista->id)
            ->assertDispatched('toast', message: 'Acesso às inspirações pausado para Atelier Fios de Seda.')
            ->call('toggleVendorPinterestAuthorization', $fotografo->id)
            ->assertDispatched('toast', message: 'Acesso às inspirações pausado para Olhar Eterno Fotografia.');
        auth()->logout();

        $this->assertFalse($penteadista->fresh()->is_pinterest_authorized);
        $this->assertFalse($fotografo->fresh()->is_pinterest_authorized);

        $this->get(route('vendor.wedding.access', $penteadista->invite_token))
            ->assertOk()
            ->assertSee('Acesso às inspirações não autorizado no momento')
            ->assertDontSee('Semi-Preso Ondulado')
            ->assertDontSee('Pele Glow Natural');

        $this->get(route('vendor.wedding.access', $fotografo->invite_token))
            ->assertOk()
            ->assertSee('Acesso às inspirações não autorizado no momento')
            ->assertDontSee('Pose Golden Hour com Véu');
    }

    public function test_cerimonialista_sees_consolidated_inspirations_tab_with_all_ten_categories_without_pix_or_vendor_filter_interference(): void
    {
        $couple = User::factory()->couple()->create(['name' => 'Marina & Gustavo']);
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'pix_key_type' => Wedding::PIX_KEY_EMAIL,
            'pix_key' => 'pix-sigiloso@casal.com.br',
        ]);

        foreach (PinterestInspiration::categoryLabels() as $catKey => $catLabel) {
            PinterestInspiration::factory()->create([
                'wedding_id' => $wedding->id,
                'category' => $catKey,
                'title' => "Ref Exclusiva {$catLabel}",
                'pinterest_url' => "https://br.pinterest.com/pin/cerim-{$catKey}/",
            ]);
        }

        $cerimonialista = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Assessoria Plena',
            'category' => 'cerimonialista',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        $fotografo = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Foto & Luz Studio',
            'category' => 'fotografia',
        ]);

        $buffet = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Buffet Gastronomia',
            'category' => 'buffet',
        ]);

        // Default view shows vendors tab with Inspirações tab badge (10)
        $this->get(route('vendor.wedding.access', $cerimonialista->invite_token))
            ->assertOk()
            ->assertSee('Inspirações')
            ->assertSee('Foto & Luz Studio')
            ->assertDontSee('pix-sigiloso@casal.com.br')
            ->assertDontSee('Carteira de Presentes');

        // Direct ?aba=inspirations renders all 10 categories without Pix or promotional clutter
        $inspirationsResponse = $this->get(route('vendor.wedding.access', $cerimonialista->invite_token).'?aba=inspirations')
            ->assertOk()
            ->assertSee('Inspirações do Casamento (Todas as Categorias)')
            ->assertDontSee('pix-sigiloso@casal.com.br')
            ->assertDontSee('Chave Pix')
            ->assertDontSee('Carteira de Presentes')
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades');

        foreach (PinterestInspiration::categoryLabels() as $catLabel) {
            $inspirationsResponse->assertSee("Ref Exclusiva {$catLabel}");
        }

        // Filtering inspirations never interferes with vendor filters and vice versa
        $vendorsTab = Livewire::test(CerimonialistaVendorsTab::class, ['token' => $cerimonialista->invite_token])
            ->set('categoryFilter', 'fotografia')
            ->set('search', 'Foto')
            ->assertSee('Foto & Luz Studio')
            ->assertDontSee('Buffet Gastronomia');

        Livewire::test(VendorWeddingAccess::class, ['token' => $cerimonialista->invite_token])
            ->call('setActiveSection', 'inspirations')
            ->assertSet('activeSection', 'inspirations')
            ->assertSee('Ref Exclusiva Fotografia')
            ->assertSee('Ref Exclusiva Vestido & Trajes')
            ->call('setActiveSection', 'vendors')
            ->assertSet('activeSection', 'vendors')
            ->assertSee('Foto & Luz Studio');

        Livewire::test(VendorPinterestTab::class, ['token' => $cerimonialista->invite_token])
            ->assertSee('Ref Exclusiva Fotografia')
            ->assertSee('Ref Exclusiva Vestido & Trajes')
            ->call('selectInspirationCategory', PinterestInspiration::CATEGORY_FOTOGRAFIA)
            ->assertSee('Ref Exclusiva Fotografia')
            ->assertDontSee('Ref Exclusiva Vestido & Trajes')
            ->call('selectInspirationCategory', PinterestInspiration::CATEGORY_ALIANCAS_ACESSORIOS)
            ->assertSee('Ref Exclusiva Alianças & Acessórios')
            ->assertDontSee('Ref Exclusiva Fotografia');

        $vendorsTab
            ->assertSet('categoryFilter', 'fotografia')
            ->assertSet('search', 'Foto');

        // Paywall & authorization apply to Cerimonialista too
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        Livewire::test(PlatformSettings::class)->call('togglePinterestPaywall');
        auth()->logout();

        Livewire::test(VendorPinterestTab::class, ['token' => $cerimonialista->invite_token])
            ->assertSeeHtml('data-pinterest-paywall')
            ->assertSee('10 referências prontas')
            ->assertDontSee('Ref Exclusiva Fotografia')
            ->call('unlockPinterestMoodboard')
            ->assertDispatched('toast', message: 'Acesso às inspirações do Pinterest desbloqueado com sucesso.')
            ->assertDontSeeHtml('data-pinterest-paywall')
            ->assertSee('Ref Exclusiva Fotografia');

        $this->actingAs($couple);
        Livewire::test(PinterestBoard::class)
            ->call('toggleVendorPinterestAuthorization', $cerimonialista->id);
        auth()->logout();

        Livewire::test(VendorPinterestTab::class, ['token' => $cerimonialista->invite_token])
            ->assertSee('Acesso às inspirações não autorizado no momento')
            ->assertDontSee('Ref Exclusiva Fotografia');

        // Non-cerimonialista cannot switch into cerimonialista sections
        Livewire::test(VendorWeddingAccess::class, ['token' => $fotografo->invite_token])
            ->call('setActiveSection', 'inspirations')
            ->assertForbidden();
    }

    public function test_early_inspiration_auto_provisions_wedding_and_aliases_and_filters_work(): void
    {
        $couple = User::factory()->couple()->create(['name' => 'Fernanda & Diego']);
        $this->assertNull($couple->wedding);

        $originalToken = $couple->api_token;
        $this->actingAs($couple);

        // Couple without a wedding record yet saves a board via on-demand modal
        Livewire::test(InspirationFormModal::class)
            ->set('categories', [PinterestInspiration::CATEGORY_DECORACAO])
            ->set('type', PinterestInspiration::TYPE_BOARD)
            ->set('pinterest_url', 'https://br.pinterest.com/fernandadiego/terracota-boho/')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('inspirations-updated', weddingAutoCreated: true)
            ->assertDispatched('toast', message: 'Inspiração salva com sucesso.');

        $wedding = $couple->fresh()->wedding;
        $this->assertNotNull($wedding);
        $this->assertSame('Fernanda & Diego', $wedding->coupleTitle());
        $this->assertDatabaseHas('pinterest_inspirations', [
            'wedding_id' => $wedding->id,
            'title' => 'Pasta de Decoração',
        ]);

        // Search and type filter
        Livewire::test(InspirationFormModal::class)
            ->set('categories', [PinterestInspiration::CATEGORY_MAQUIAGEM])
            ->set('type', PinterestInspiration::TYPE_PIN)
            ->set('title', 'Batom Terracota')
            ->set('pinterest_url', 'https://br.pinterest.com/pin/555666777/')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::test(PinterestBoard::class)
            ->set('typeFilter', PinterestInspiration::TYPE_PIN)
            ->assertSee('Batom Terracota')
            ->assertDontSee('Pasta de Decoração')
            ->set('typeFilter', 'all')
            ->set('search', 'Batom')
            ->assertSee('Batom Terracota')
            ->assertDontSee('Pasta de Decoração')
            ->set('search', '');

        // Canonical component renders cleanly
        Livewire::test(PinterestBoard::class)
            ->assertSee('Batom Terracota');

        // Legacy API clip supports body api_token and url/notes aliases
        $this->postJson('/api/v1/inspirations/clip', [
            'api_token' => $originalToken,
            'category' => PinterestInspiration::CATEGORY_PENTEADO,
            'url' => 'https://br.pinterest.com/pin/888999000/',
            'notes' => 'Trança boho lateral.',
        ])->assertCreated()
            ->assertJsonPath('data.title', 'Pin de Penteado')
            ->assertJsonPath('data.bride_notes', 'Trança boho lateral.');

        // PWA Share Target validation & rendering
        Livewire::test(PwaShareTarget::class)
            ->call('saveInspiration')
            ->assertHasErrors(['pinterest_url'])
            ->assertSee('Salvar Inspiração pelo Celular');
    }

    public function test_pinterest_board_renders_initial_load_within_three_queries(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);

        PinterestInspiration::factory()->decoracao()->count(2)->create([
            'wedding_id' => $wedding->id,
        ]);
        PinterestInspiration::factory()->maquiagem()->create([
            'wedding_id' => $wedding->id,
        ]);

        $this->actingAs($couple);

        DB::enableQueryLog();
        DB::flushQueryLog();

        Livewire::test(PinterestBoard::class)
            ->assertOk()
            ->assertViewHas('countsByCategory', [
                PinterestInspiration::CATEGORY_DECORACAO => 2,
                PinterestInspiration::CATEGORY_MAQUIAGEM => 1,
                PinterestInspiration::CATEGORY_PENTEADO => 0,
                PinterestInspiration::CATEGORY_FOTOGRAFIA => 0,
                PinterestInspiration::CATEGORY_VESTIDO_TRAJES => 0,
                PinterestInspiration::CATEGORY_CONVITES_PAPELARIA => 0,
                PinterestInspiration::CATEGORY_BUQUE_FLORES => 0,
                PinterestInspiration::CATEGORY_LEMBRANCINHAS_MIMOS => 0,
                PinterestInspiration::CATEGORY_CERIMONIA_ESPACO => 0,
                PinterestInspiration::CATEGORY_ALIANCAS_ACESSORIOS => 0,
            ])
            ->assertViewHas('totalCount', 3);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(3, count($queries));
    }

    public function test_pwa_share_target_and_all_entrypoints_queue_pinterest_metadata_enrichment_without_sync_http(): void
    {
        config()->set('services.pinterest.fetch_metadata', true);

        Http::fake([
            'https://pin.it/terracota42' => Http::response('', 302, [
                'Location' => 'https://br.pinterest.com/pin/999111222/sent/?invite_code=xyz',
            ]),
            'https://br.pinterest.com/pin/999111222/sent*' => Http::response(
                '<!doctype html><html><head>'
                .'<meta property="og:title" content="Arco Floral Terracota | Pinterest">'
                .'<meta content="https://i.pinimg.com/736x/ab/cd/ef/decor-terracota.jpg" property="og:image">'
                .'</head><body></body></html>',
                200,
            ),
        ]);

        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);
        $this->actingAs($couple);

        Queue::fake();

        Livewire::withQueryParams([
            'text' => 'Olha esse pin https://pin.it/terracota42',
        ])->test(PwaShareTarget::class)
            ->assertSet('pinterest_url', 'https://pin.it/terracota42')
            ->assertSet('image_url', null)
            ->call('quickSave', PinterestInspiration::CATEGORY_DECORACAO)
            ->assertHasNoErrors()
            ->assertSee('Capa sendo carregada...')
            ->assertDispatched('toast', message: 'Inspiração salva em Decoração com sucesso!');

        Http::assertNothingSent();

        $pwaInspiration = PinterestInspiration::query()
            ->where('wedding_id', $wedding->id)
            ->where('pinterest_url', 'https://pin.it/terracota42')
            ->firstOrFail();

        Queue::assertPushedOn(
            'integrations',
            EnrichPinterestInspirationMetadataJob::class,
            fn (EnrichPinterestInspirationMetadataJob $job): bool => $job->inspirationId === $pwaInspiration->id
                && $job->allowTitleOverride === true
                && $job->allowTypeOverride === true,
        );

        // Execute the queued job to enrich cover image and fallback title
        (new EnrichPinterestInspirationMetadataJob($pwaInspiration->id, true, true))
            ->handle(app(PinterestMetadataResolver::class));

        $this->assertDatabaseHas('pinterest_inspirations', [
            'id' => $pwaInspiration->id,
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'title' => 'Arco Floral Terracota',
            'pinterest_url' => 'https://pin.it/terracota42',
            'image_url' => 'https://i.pinimg.com/736x/ab/cd/ef/decor-terracota.jpg',
            'source' => PinterestInspiration::SOURCE_PWA_SHARE,
        ]);

        // Legacy API clip also saves immediately without sync HTTP and enqueues enrichment
        Queue::fake();
        $this->postJson('/api/v1/inspirations/clip', [
            'category' => PinterestInspiration::CATEGORY_BUQUE_FLORES,
            'pinterest_url' => 'https://br.pinterest.com/pin/clip-async-001/',
            'title' => 'Título Customizado Pelo Casal',
        ], [
            'Authorization' => 'Bearer '.$couple->api_token,
        ])->assertCreated()
            ->assertJsonPath('data.image_url', null);

        $clipInspiration = PinterestInspiration::query()
            ->where('pinterest_url', 'https://br.pinterest.com/pin/clip-async-001/')
            ->firstOrFail();

        Queue::assertPushedOn(
            'integrations',
            EnrichPinterestInspirationMetadataJob::class,
            fn (EnrichPinterestInspirationMetadataJob $job): bool => $job->inspirationId === $clipInspiration->id
                && $job->allowTitleOverride === false,
        );

        // Moodboard renders Terracota & Areia placeholder while image_url is null
        Livewire::test(PinterestBoard::class)
            ->assertSee('Título Customizado Pelo Casal')
            ->assertSee('Capa sendo carregada...');
    }

    public function test_pinterest_metadata_resolver_falls_back_to_oembed_and_handles_failures(): void
    {
        config()->set('services.pinterest.fetch_metadata', true);

        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);
        $this->actingAs($couple);

        Http::fake([
            'https://br.pinterest.com/pin/555444333/' => Http::response(
                '<html><head><meta property="og:image" content="https://s.pinimg.com/webapp/pinterest_logo.png"></head></html>',
                200,
            ),
            'https://www.pinterest.com/oembed.json?url=https%3A%2F%2Fwww.pinterest.com%2Fpin%2F555444333%2F' => Http::response([
                'thumbnail_url' => 'https://i.pinimg.com/236x/11/22/33/oembed-make.jpg',
                'title' => 'Make Noiva Clássica',
            ], 200),
            'https://br.pinterest.com/pin/666777888/' => Http::response('Error', 500),
            'https://www.pinterest.com/oembed.json?url=https%3A%2F%2Fwww.pinterest.com%2Fpin%2F666777888%2F' => Http::response('Error', 500),
            'https://br.pinterest.com/pin/888111222/' => Http::response(
                '<html><head><meta name="twitter:image" content="https://i.pinimg.com/736x/99/88/77/board-auto.jpg"></head></html>',
                200,
            ),
            'https://br.pinterest.com/pin/custom-title-999/' => Http::response(
                '<html><head><meta property="og:title" content="Título do Pinterest"><meta property="og:image" content="https://i.pinimg.com/736x/12/34/56/custom.jpg"></head></html>',
                200,
            ),
        ]);

        // 1. Generic s.pinimg.com logo is rejected and triggers oEmbed fallback via job
        Livewire::withQueryParams([
            'url' => 'https://br.pinterest.com/pin/555444333/',
        ])->test(PwaShareTarget::class)
            ->call('quickSave', PinterestInspiration::CATEGORY_MAQUIAGEM)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('pinterest_inspirations', [
            'wedding_id' => $wedding->id,
            'pinterest_url' => 'https://br.pinterest.com/pin/555444333/',
            'image_url' => 'https://i.pinimg.com/236x/11/22/33/oembed-make.jpg',
            'title' => 'Make Noiva Clássica',
        ]);

        // 2. Pinterest 500 error never blocks saving the pin
        Livewire::withQueryParams([
            'title' => 'Penteado Resiliente',
            'url' => 'https://br.pinterest.com/pin/666777888/',
        ])->test(PwaShareTarget::class)
            ->call('quickSave', PinterestInspiration::CATEGORY_PENTEADO)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('pinterest_inspirations', [
            'wedding_id' => $wedding->id,
            'pinterest_url' => 'https://br.pinterest.com/pin/666777888/',
            'image_url' => null,
        ]);

        // 3. Direct image_url query param is preserved without hitting HTTP or queuing job
        Queue::fake();
        Livewire::withQueryParams([
            'url' => 'https://br.pinterest.com/pin/777111222/',
            'image_url' => 'https://i.pinimg.com/564x/aa/bb/cc/direct-query.jpg',
        ])->test(PwaShareTarget::class)
            ->assertSet('image_url', 'https://i.pinimg.com/564x/aa/bb/cc/direct-query.jpg')
            ->call('quickSave', PinterestInspiration::CATEGORY_DECORACAO)
            ->assertHasNoErrors();

        Queue::assertNotPushed(EnrichPinterestInspirationMetadataJob::class);

        // 4. InspirationFormModal queues enrichment when image_url omitted (and never hits HTTP synchronously)
        Livewire::test(InspirationFormModal::class)
            ->set('categories', [PinterestInspiration::CATEGORY_DECORACAO])
            ->set('type', PinterestInspiration::TYPE_PIN)
            ->set('pinterest_url', 'https://br.pinterest.com/pin/888111222/')
            ->call('save')
            ->assertHasNoErrors();

        $modalInspiration = PinterestInspiration::query()
            ->where('wedding_id', $wedding->id)
            ->where('pinterest_url', 'https://br.pinterest.com/pin/888111222/')
            ->firstOrFail();

        Queue::assertPushedOn(
            'integrations',
            EnrichPinterestInspirationMetadataJob::class,
            fn (EnrichPinterestInspirationMetadataJob $job): bool => $job->inspirationId === $modalInspiration->id
                && $job->allowTitleOverride === true,
        );

        (new EnrichPinterestInspirationMetadataJob($modalInspiration->id, true))
            ->handle(app(PinterestMetadataResolver::class));

        $this->assertDatabaseHas('pinterest_inspirations', [
            'id' => $modalInspiration->id,
            'image_url' => 'https://i.pinimg.com/736x/99/88/77/board-auto.jpg',
        ]);

        // 5. Job never overrides a couple-customized title and skips HTTP when image_url already set
        $customPin = PinterestInspiration::factory()->create([
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'title' => 'Meu Título Especial',
            'pinterest_url' => 'https://br.pinterest.com/pin/custom-title-999/',
            'image_url' => null,
        ]);

        (new EnrichPinterestInspirationMetadataJob($customPin->id, allowTitleOverride: true))
            ->handle(app(PinterestMetadataResolver::class));

        $customPin->refresh();
        $this->assertSame('Meu Título Especial', $customPin->title);
        $this->assertSame('https://i.pinimg.com/736x/12/34/56/custom.jpg', $customPin->image_url);

        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '777111222'));
        $sentCountBefore = count(Http::recorded());
        (new EnrichPinterestInspirationMetadataJob($customPin->id, allowTitleOverride: true))
            ->handle(app(PinterestMetadataResolver::class));
        $this->assertCount($sentCountBefore, Http::recorded());
    }

    public function test_pinterest_metadata_resolver_blocks_non_pinterest_hosts_and_unsafe_redirects(): void
    {
        config()->set('services.pinterest.fetch_metadata', true);

        Http::fake([
            'https://pin.it/evil-redirect' => Http::response('', 302, [
                'Location' => 'http://127.0.0.1/internal-secret',
            ]),
        ]);

        $resolver = app(PinterestMetadataResolver::class);

        $this->assertSame(
            ['image_url' => null, 'title' => null, 'canonical_url' => null],
            $resolver->resolve('http://127.0.0.1/admin'),
        );
        $this->assertSame(
            ['image_url' => null, 'title' => null, 'canonical_url' => null],
            $resolver->resolve('https://evil.example/pin/1'),
        );
        $this->assertSame(
            ['image_url' => null, 'title' => null, 'canonical_url' => null],
            $resolver->resolve('https://pin.it/evil-redirect'),
        );

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://pin.it/evil-redirect');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '127.0.0.1'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'evil.example'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'oembed.json'));
    }

    public function test_pinterest_board_filtering_pins_does_not_requery_specialty_vendors(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);
        WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'category' => 'decoracao',
        ]);
        PinterestInspiration::factory()->create([
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'title' => 'Mesa Terracota',
        ]);

        $this->actingAs($couple);
        $component = Livewire::test(PinterestBoard::class);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $component
            ->set('search', 'Terracota')
            ->call('selectCategory', PinterestInspiration::CATEGORY_DECORACAO);

        $vendorQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'wedding_vendors'),
        );

        $this->assertCount(0, $vendorQueries);
    }

    public function test_pinterest_inspiration_normalize_key_handles_pins_boards_and_fallback_urls(): void
    {
        $this->assertSame(
            'pin:1234567890',
            PinterestInspiration::normalizeKey('https://www.pinterest.com/pin/1234567890/'),
        );
        $this->assertSame(
            'pin:1234567890',
            PinterestInspiration::normalizeKey('https://br.pinterest.com/pin/1234567890/sent/?invite_code=xyz'),
        );
        $this->assertSame(
            'pin:1234567890',
            PinterestInspiration::normalizeKey('https://pinterest.com.br/pin/1234567890'),
        );
        $this->assertSame(
            'board:claranoiva/arco-terracota',
            PinterestInspiration::normalizeKey('https://br.pinterest.com/ClaraNoiva/Arco-Terracota/?utm=1'),
        );
        $this->assertSame(
            'url:www.pinterest.com/search/pins',
            PinterestInspiration::normalizeKey('https://www.pinterest.com/search/pins/?q=noiva'),
        );
        $this->assertSame(
            'url:pin.it/abcd123',
            PinterestInspiration::normalizeKey('https://pin.it/AbCd123/'),
        );
        $this->assertNull(PinterestInspiration::normalizeKey(''));
        $this->assertNull(PinterestInspiration::normalizeKey('javascript:alert(1)'));
    }

    public function test_extension_session_endpoint_returns_expected_state_for_guest_vendor_and_couple(): void
    {
        $appUrl = rtrim((string) config('app.url'), '/');

        // Guest receives 200 JSON (never HTML redirect)
        $this->get('/api/extension/session')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('authenticated', false)
            ->assertJsonPath('can_use_extension', false)
            ->assertJsonPath('user', null)
            ->assertJsonPath('app_url', $appUrl)
            ->assertJsonPath('items', []);

        // Vendor receives authenticated: true, can_use_extension: false
        $vendor = User::factory()->vendor()->create(['name' => 'Studio Luz']);
        $this->actingAs($vendor)
            ->get('/api/extension/session')
            ->assertOk()
            ->assertJsonPath('authenticated', true)
            ->assertJsonPath('can_use_extension', false)
            ->assertJsonPath('user.name', 'Studio Luz')
            ->assertJsonPath('items', []);

        // Couple receives items with normalized keys and categories
        $couple = User::factory()->couple()->create(['name' => 'Ana & Lucas']);
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);
        $pin = PinterestInspiration::factory()->fotografia()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Ensaio no Campo',
            'pinterest_url' => 'https://br.pinterest.com/pin/456789123/sent/?s=1',
            'image_url' => 'https://i.pinimg.com/736x/11/22/33/campo.jpg',
        ]);

        $response = $this->actingAs($couple)
            ->get('/api/extension/session')
            ->assertOk()
            ->assertJsonPath('authenticated', true)
            ->assertJsonPath('can_use_extension', true)
            ->assertJsonPath('app_url', $appUrl)
            ->assertJsonPath('user.name', 'Ana & Lucas')
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $pin->id)
            ->assertJsonPath('items.0.key', 'pin:456789123')
            ->assertJsonPath('items.0.category', PinterestInspiration::CATEGORY_FOTOGRAFIA)
            ->assertJsonPath('items.0.category_label', 'Fotografia')
            ->assertJsonCount(count(PinterestInspiration::CATEGORIES), 'categories');

        $this->assertNotEmpty($response->json('csrf_token'));
    }

    public function test_extension_store_endpoint_enforces_session_role_metadata_and_idempotency_by_normalized_key(): void
    {
        config()->set('services.pinterest.fetch_metadata', true);

        Http::fake([
            'https://br.pinterest.com/pin/987654321/' => Http::response(
                '<html><head>'
                .'<meta property="og:title" content="Buquê Outonal Terracota | Pinterest">'
                .'<meta property="og:image" content="https://i.pinimg.com/736x/aa/bb/cc/buque.jpg">'
                .'</head></html>',
                200,
            ),
        ]);

        // Guest gets 401 JSON
        $this->postJson('/api/extension/inspirations', [
            'category' => PinterestInspiration::CATEGORY_BUQUE_FLORES,
            'pinterest_url' => 'https://br.pinterest.com/pin/987654321/',
        ])->assertUnauthorized();

        // Vendor gets 403 JSON
        $vendor = User::factory()->vendor()->create();
        $this->actingAs($vendor)
            ->postJson('/api/extension/inspirations', [
                'category' => PinterestInspiration::CATEGORY_BUQUE_FLORES,
                'pinterest_url' => 'https://br.pinterest.com/pin/987654321/',
            ])->assertForbidden();

        // Couple saves pin: persisted immediately and enrichment job is queued (sync HTTP never called)
        Queue::fake();
        $couple = User::factory()->couple()->create(['name' => 'Julia & Pedro']);
        $this->actingAs($couple);

        $created = $this->postJson('/api/extension/inspirations', [
            'category' => PinterestInspiration::CATEGORY_BUQUE_FLORES,
            'pinterest_url' => 'https://br.pinterest.com/pin/987654321/',
            'bride_notes' => 'Flores secas e folhagens.',
        ])->assertCreated()
            ->assertJsonPath('already_saved', false)
            ->assertJsonPath('data.key', 'pin:987654321')
            ->assertJsonPath('data.source', PinterestInspiration::SOURCE_CHROME_EXTENSION)
            ->assertJsonPath('data.image_url', null);

        Http::assertNothingSent();

        $createdId = $created->json('data.id');

        Queue::assertPushedOn(
            'integrations',
            EnrichPinterestInspirationMetadataJob::class,
            fn (EnrichPinterestInspirationMetadataJob $job): bool => $job->inspirationId === $createdId
                && $job->allowTitleOverride === true,
        );

        // Execute enrichment job to verify metadata resolution populates title and cover image
        (new EnrichPinterestInspirationMetadataJob($createdId, true))
            ->handle(app(PinterestMetadataResolver::class));

        $this->assertDatabaseHas('pinterest_inspirations', [
            'id' => $createdId,
            'title' => 'Buquê Outonal Terracota',
            'image_url' => 'https://i.pinimg.com/736x/aa/bb/cc/buque.jpg',
        ]);

        // Saving same pin with different subdomain/query params is idempotent (200 already_saved: true)
        $this->postJson('/api/extension/inspirations', [
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'pinterest_url' => 'https://www.pinterest.com/pin/987654321/sent/?invite_code=abc',
        ])->assertOk()
            ->assertJsonPath('already_saved', true)
            ->assertJsonPath('data.id', $createdId)
            ->assertJsonPath('data.key', 'pin:987654321')
            ->assertJsonPath('data.category', PinterestInspiration::CATEGORY_BUQUE_FLORES);

        $this->assertDatabaseCount('pinterest_inspirations', 1);

        // Omitting category fails with 422 (explicit category choice is required)
        $this->postJson('/api/extension/inspirations', [
            'pinterest_url' => 'https://br.pinterest.com/pin/111000222/',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['categories']);

        // Validation failure returns 422
        $this->postJson('/api/extension/inspirations', [
            'category' => 'invalida',
            'pinterest_url' => 'nao-e-url',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['categories.0', 'pinterest_url']);
    }

    public function test_extension_destroy_endpoint_deletes_own_inspiration_and_isolates_other_couples(): void
    {
        $coupleA = User::factory()->couple()->create();
        $weddingA = Wedding::factory()->create(['user_id' => $coupleA->id]);
        $inspirationA = PinterestInspiration::factory()->decoracao()->create([
            'wedding_id' => $weddingA->id,
            'pinterest_url' => 'https://br.pinterest.com/pin/333222111/',
        ]);

        $coupleB = User::factory()->couple()->create();
        Wedding::factory()->create(['user_id' => $coupleB->id]);

        // Guest gets 401
        $this->deleteJson("/api/extension/inspirations/{$inspirationA->id}")
            ->assertUnauthorized();

        // Vendor gets 403
        $vendor = User::factory()->vendor()->create();
        $this->actingAs($vendor)
            ->deleteJson("/api/extension/inspirations/{$inspirationA->id}")
            ->assertForbidden();

        // Couple B gets 404 for Couple A's inspiration
        $this->actingAs($coupleB)
            ->deleteJson("/api/extension/inspirations/{$inspirationA->id}")
            ->assertNotFound()
            ->assertJsonPath('deleted', false);

        $this->assertDatabaseHas('pinterest_inspirations', ['id' => $inspirationA->id]);

        // Couple A deletes own inspiration
        $this->actingAs($coupleA)
            ->deleteJson("/api/extension/inspirations/{$inspirationA->id}")
            ->assertOk()
            ->assertJsonPath('deleted', true)
            ->assertJsonPath('id', $inspirationA->id)
            ->assertJsonPath('key', 'pin:333222111');

        $this->assertDatabaseMissing('pinterest_inspirations', ['id' => $inspirationA->id]);
    }

    public function test_inspirations_page_hides_api_token_and_shows_session_extension_instructions(): void
    {
        $couple = User::factory()->couple()->create(['name' => 'Beatriz & Caio']);
        Wedding::factory()->create(['user_id' => $couple->id]);

        $this->actingAs($couple)
            ->get('/inspiracoes')
            ->assertOk()
            ->assertDontSee($couple->api_token)
            ->assertDontSee('Copiar Token')
            ->assertDontSee('Gerar Novo Token')
            ->assertDontSee('Copiar Código')
            ->assertDontSee('Gerar Novo Código')
            ->assertDontSee('/api/v1/inspirations/clip')
            ->assertSee('Extensão do Chrome e Captura pelo Celular')
            ->assertSee('✓ Salvo • Remover');
    }

    public function test_model_syncs_multiple_categories_provides_helpers_and_supports_jsonb_scopes(): void
    {
        $wedding = Wedding::factory()->create();

        // Sanitization & normalization helpers
        $this->assertSame(
            [PinterestInspiration::CATEGORY_DECORACAO, PinterestInspiration::CATEGORY_BUQUE_FLORES],
            PinterestInspiration::sanitizeCategories([
                'decoracao',
                'invalida',
                ' decoracao ',
                PinterestInspiration::CATEGORY_BUQUE_FLORES,
                123,
            ]),
        );

        $this->assertSame(
            ['decoracao', 'invalida', 'buque_flores'],
            PinterestInspiration::normalizeCategoriesInput(['decoracao', 'invalida', ' decoracao ', 'buque_flores']),
        );

        $this->assertSame(
            ['maquiagem'],
            PinterestInspiration::normalizeCategoriesInput(null, ' maquiagem '),
        );

        $this->assertSame(
            'Pin de Vestido & Trajes',
            PinterestInspiration::fallbackTitle('', [PinterestInspiration::CATEGORY_VESTIDO_TRAJES, PinterestInspiration::CATEGORY_BUQUE_FLORES]),
        );

        // Creating with categories sets primary category automatically
        $multi = PinterestInspiration::query()->create([
            'wedding_id' => $wedding->id,
            'categories' => [
                PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
                PinterestInspiration::CATEGORY_BUQUE_FLORES,
                PinterestInspiration::CATEGORY_DECORACAO,
                PinterestInspiration::CATEGORY_BUQUE_FLORES,
            ],
            'type' => PinterestInspiration::TYPE_PIN,
            'title' => 'Look Completo no Jardim',
            'pinterest_url' => 'https://br.pinterest.com/pin/multi-001/',
        ]);

        $this->assertSame(PinterestInspiration::CATEGORY_VESTIDO_TRAJES, $multi->category);
        $this->assertSame(
            [
                PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
                PinterestInspiration::CATEGORY_BUQUE_FLORES,
                PinterestInspiration::CATEGORY_DECORACAO,
            ],
            $multi->allCategories(),
        );
        $this->assertTrue($multi->hasCategory(PinterestInspiration::CATEGORY_BUQUE_FLORES));
        $this->assertFalse($multi->hasCategory(PinterestInspiration::CATEGORY_FOTOGRAFIA));
        $this->assertSame('Vestido & Trajes, Buquê & Flores e Decoração', $multi->categoriesSummaryLabel());

        // Legacy creating with only category initializes categories array
        $legacy = PinterestInspiration::query()->create([
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_MAQUIAGEM,
            'type' => PinterestInspiration::TYPE_PIN,
            'title' => 'Make Legada',
            'pinterest_url' => 'https://br.pinterest.com/pin/legacy-001/',
        ]);

        $this->assertSame([PinterestInspiration::CATEGORY_MAQUIAGEM], $legacy->fresh()->categories);

        // Updating categories updates primary category when old primary is removed
        $multi->update([
            'categories' => [PinterestInspiration::CATEGORY_FOTOGRAFIA, PinterestInspiration::CATEGORY_PENTEADO],
        ]);
        $multi->refresh();
        $this->assertSame(PinterestInspiration::CATEGORY_FOTOGRAFIA, $multi->category);
        $this->assertSame('Fotografia e Penteado', $multi->categoriesSummaryLabel());

        // Updating only category on single-category item syncs categories array
        $legacy->update(['category' => PinterestInspiration::CATEGORY_CERIMONIA_ESPACO]);
        $this->assertSame([PinterestInspiration::CATEGORY_CERIMONIA_ESPACO], $legacy->fresh()->categories);

        // Query scopes (forCategory and forAnyCategory) using PostgreSQL JSONB @>
        $this->assertSame(
            [$multi->id],
            $wedding->pinterestInspirations()->forCategory(PinterestInspiration::CATEGORY_PENTEADO)->pluck('id')->all(),
        );
        $this->assertSame(
            [$multi->id],
            $wedding->pinterestInspirations()->forAnyCategory([PinterestInspiration::CATEGORY_ALIANCAS_ACESSORIOS, PinterestInspiration::CATEGORY_PENTEADO])->pluck('id')->all(),
        );
        $this->assertSame(
            [],
            $wedding->pinterestInspirations()->forAnyCategory([])->pluck('id')->all(),
        );
    }

    public function test_inspiration_form_modal_and_board_support_multi_category_counts_distinct_total_and_query_budget(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);

        $this->actingAs($couple);

        // Creating on 'all' tab starts with empty selection
        Livewire::test(InspirationFormModal::class, ['presetCategory' => 'all'])
            ->assertSet('categories', [])
            ->set('pinterest_url', 'https://br.pinterest.com/pin/empty-cats/')
            ->call('save')
            ->assertHasErrors(['categories']);

        // Creating with presetCategory pre-selects that category
        Livewire::test(InspirationFormModal::class, ['presetCategory' => PinterestInspiration::CATEGORY_BUQUE_FLORES])
            ->assertSet('categories', [PinterestInspiration::CATEGORY_BUQUE_FLORES]);

        // Save 1 inspiration in 3 categories (no duplication)
        Livewire::test(InspirationFormModal::class)
            ->set('categories', [
                PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
                PinterestInspiration::CATEGORY_BUQUE_FLORES,
                PinterestInspiration::CATEGORY_DECORACAO,
            ])
            ->set('type', PinterestInspiration::TYPE_PIN)
            ->set('title', 'Noiva Editorial no Altar')
            ->set('pinterest_url', 'https://br.pinterest.com/pin/multi-modal-1/')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('pinterest_inspirations', 1);
        $saved = $wedding->pinterestInspirations()->firstOrFail();
        $this->assertSame(PinterestInspiration::CATEGORY_VESTIDO_TRAJES, $saved->category);
        $this->assertSame(
            [
                PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
                PinterestInspiration::CATEGORY_BUQUE_FLORES,
                PinterestInspiration::CATEGORY_DECORACAO,
            ],
            $saved->allCategories(),
        );

        // Edit existing multi-category inspiration
        Livewire::test(InspirationFormModal::class, ['inspirationId' => $saved->id])
            ->assertSet('categories', [
                PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
                PinterestInspiration::CATEGORY_BUQUE_FLORES,
                PinterestInspiration::CATEGORY_DECORACAO,
            ])
            ->set('categories', [
                PinterestInspiration::CATEGORY_DECORACAO,
                PinterestInspiration::CATEGORY_BUQUE_FLORES,
                PinterestInspiration::CATEGORY_FOTOGRAFIA,
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('pinterest_inspirations', 1);

        // Unfiltered load: <= 3 queries, +1 in each category, DISTINCT total = 1
        DB::enableQueryLog();
        DB::flushQueryLog();

        $board = Livewire::test(PinterestBoard::class)
            ->assertOk()
            ->assertSee('Noiva Editorial no Altar')
            ->assertSee('Decoração')
            ->assertSee('Buquê & Flores')
            ->assertSee('Fotografia')
            ->assertViewHas('totalCount', 1)
            ->assertViewHas('countsByCategory', function (array $counts): bool {
                return $counts[PinterestInspiration::CATEGORY_DECORACAO] === 1
                    && $counts[PinterestInspiration::CATEGORY_BUQUE_FLORES] === 1
                    && $counts[PinterestInspiration::CATEGORY_FOTOGRAFIA] === 1
                    && $counts[PinterestInspiration::CATEGORY_VESTIDO_TRAJES] === 0;
            });

        $initialQueries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(3, count($initialQueries));

        // Add a specialty vendor and verify filtering never requeries wedding_vendors
        WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'category' => 'decoracao',
        ]);
        $board = Livewire::test(PinterestBoard::class);

        // Filtered load: 0 queries on wedding_vendors, DISTINCT total = 1, CROSS JOIN LATERAL counts accurate
        $filterQueries = [];
        DB::listen(static function ($query) use (&$filterQueries): void {
            $filterQueries[] = $query->sql;
        });

        $board
            ->call('selectCategory', PinterestInspiration::CATEGORY_FOTOGRAFIA)
            ->assertSee('Noiva Editorial no Altar')
            ->assertViewHas('totalCount', 1)
            ->assertViewHas('countsByCategory', function (array $counts): bool {
                return $counts[PinterestInspiration::CATEGORY_DECORACAO] === 1
                    && $counts[PinterestInspiration::CATEGORY_BUQUE_FLORES] === 1
                    && $counts[PinterestInspiration::CATEGORY_FOTOGRAFIA] === 1
                    && $counts[PinterestInspiration::CATEGORY_VESTIDO_TRAJES] === 0;
            })
            ->call('selectCategory', PinterestInspiration::CATEGORY_VESTIDO_TRAJES)
            ->assertDontSee('Noiva Editorial no Altar');

        $vendorQueries = array_filter(
            $filterQueries,
            static fn (string $sql): bool => str_contains($sql, 'wedding_vendors'),
        );
        $this->assertCount(0, $vendorQueries);
    }

    public function test_pwa_share_target_saves_multiple_categories_and_validates_empty_selection(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);
        $this->actingAs($couple);

        // Empty selection fails validation
        Livewire::withQueryParams([
            'url' => 'https://br.pinterest.com/pin/pwa-multi-001/',
            'title' => 'Cerimônia Romântica',
        ])->test(PwaShareTarget::class)
            ->assertSet('categories', [])
            ->call('saveInspiration')
            ->assertHasErrors(['categories']);

        // Invalid slug fails validation
        Livewire::withQueryParams([
            'url' => 'https://br.pinterest.com/pin/pwa-multi-001/',
            'title' => 'Cerimônia Romântica',
        ])->test(PwaShareTarget::class)
            ->set('categories', ['decoracao', 'categoria_invalida'])
            ->call('saveInspiration')
            ->assertHasErrors(['categories.1']);

        // Valid multi-category save persists 1 record and displays all areas in toast and confirmation card
        Livewire::withQueryParams([
            'url' => 'https://br.pinterest.com/pin/pwa-multi-001/',
            'title' => 'Cerimônia Romântica',
        ])->test(PwaShareTarget::class)
            ->set('categories', [
                PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
                PinterestInspiration::CATEGORY_BUQUE_FLORES,
                PinterestInspiration::CATEGORY_DECORACAO,
            ])
            ->call('saveInspiration')
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Inspiração salva em Vestido & Trajes, Buquê & Flores e Decoração com sucesso!')
            ->assertSee('Vestido & Trajes, Buquê & Flores e Decoração');

        $this->assertDatabaseCount('pinterest_inspirations', 1);
        $saved = $wedding->pinterestInspirations()->firstOrFail();
        $this->assertSame(
            [
                PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
                PinterestInspiration::CATEGORY_BUQUE_FLORES,
                PinterestInspiration::CATEGORY_DECORACAO,
            ],
            $saved->allCategories(),
        );
    }

    public function test_vendor_access_shows_multi_category_card_once_with_distinct_counts_and_specialty_badge_highlight(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);

        // Pin matching TWO of Decorador's allowed categories (decoracao + buque_flores) plus one complementary (vestido_trajes)
        PinterestInspiration::factory()->categories([
            PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
            PinterestInspiration::CATEGORY_DECORACAO,
            PinterestInspiration::CATEGORY_BUQUE_FLORES,
        ])->create([
            'wedding_id' => $wedding->id,
            'title' => 'Editorial Floral e Vestido',
            'pinterest_url' => 'https://br.pinterest.com/pin/vendor-multi-1/',
        ]);

        // Pin strictly outside Decorador's scope
        PinterestInspiration::factory()->categories([
            PinterestInspiration::CATEGORY_FOTOGRAFIA,
            PinterestInspiration::CATEGORY_MAQUIAGEM,
        ])->create([
            'wedding_id' => $wedding->id,
            'title' => 'Retrato e Make Exclusivos',
            'pinterest_url' => 'https://br.pinterest.com/pin/vendor-multi-2/',
        ]);

        $decorador = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'category' => 'decoracao',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        $cerimonialista = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'category' => 'cerimonialista',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        // Decorador sees the multi-category card ONCE, distinct count = 1, specialty badges before complementary
        $tab = Livewire::test(VendorPinterestTab::class, ['token' => $decorador->invite_token])
            ->assertSee('1 referência salva')
            ->assertSee('Editorial Floral e Vestido')
            ->assertDontSee('Retrato e Make Exclusivos');

        $html = $tab->html();
        $this->assertSame(1, substr_count($html, 'wire:key="vendor-inspiration-'));
        $this->assertSame(1, substr_count($html, '<h3 class="font-serif text-base font-semibold text-[#2C2523]">'));
        $this->assertStringContainsString('bg-[#F9EBE6] px-2.5 py-1 text-xs font-semibold text-[#C25E38]', $html);
        $this->assertStringContainsString('border border-[#EAE0DA] bg-[#FFFFFF] px-2.5 py-1 text-xs font-medium text-[#6E625F]', $html);

        // Decoração and Buquê & Flores badges (Terracota) appear before complementary Vestido & Trajes badge (Areia) inside the card
        $cardPos = strpos($html, 'wire:key="vendor-inspiration-');
        $this->assertNotFalse($cardPos);
        $cardHtml = substr($html, $cardPos);
        $decoPos = strpos($cardHtml, 'Decoração');
        $buquePos = strpos($cardHtml, 'Buquê &amp; Flores');
        $vestidoPos = strpos($cardHtml, 'Vestido &amp; Trajes');
        $this->assertNotFalse($decoPos);
        $this->assertNotFalse($buquePos);
        $this->assertNotFalse($vestidoPos);
        $this->assertLessThan($vestidoPos, $decoPos);
        $this->assertLessThan($vestidoPos, $buquePos);

        // Filtering by sub-tab buque_flores still returns the item with distinct totalCount = 1
        $tab->call('selectInspirationCategory', PinterestInspiration::CATEGORY_BUQUE_FLORES)
            ->assertSee('Editorial Floral e Vestido')
            ->assertSee('1 referência salva');

        // Cerimonialista tab badge counts DISTINCT inspirations = 2 (not 5!)
        Livewire::test(VendorWeddingAccess::class, ['token' => $cerimonialista->invite_token])
            ->assertSee('Inspirações')
            ->assertViewHas('isCerimonialista', true);

        $this->assertSame(
            2,
            $wedding->pinterestInspirations()->forAnyCategory($cerimonialista->pinterestCategories())->count(),
        );

        // Under paywall, Decorador sees "1 referência pronta" (distinct) and Cerimonialista sees "2 referências prontas"
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        Livewire::test(PlatformSettings::class)->call('togglePinterestPaywall');
        auth()->logout();

        Livewire::test(VendorPinterestTab::class, ['token' => $decorador->invite_token])
            ->assertSeeHtml('data-pinterest-paywall')
            ->assertSee('1 referência pronta')
            ->assertDontSee('Editorial Floral e Vestido');

        Livewire::test(VendorPinterestTab::class, ['token' => $cerimonialista->invite_token])
            ->assertSeeHtml('data-pinterest-paywall')
            ->assertSee('2 referências prontas')
            ->assertDontSee('Editorial Floral e Vestido');
    }

    public function test_extension_and_clip_apis_support_multiple_categories_update_patch_and_legacy_fallback(): void
    {
        $coupleA = User::factory()->couple()->create();
        $weddingA = Wedding::factory()->create(['user_id' => $coupleA->id]);
        $coupleB = User::factory()->couple()->create();
        Wedding::factory()->create(['user_id' => $coupleB->id]);
        $vendor = User::factory()->vendor()->create();

        // 1. Legacy API clip supports categories[] array
        $this->postJson('/api/v1/inspirations/clip', [
            'categories' => [PinterestInspiration::CATEGORY_DECORACAO, PinterestInspiration::CATEGORY_BUQUE_FLORES],
            'pinterest_url' => 'https://br.pinterest.com/pin/clip-multi-1/',
            'title' => 'Arco Floral Multi',
        ], [
            'Authorization' => 'Bearer '.$coupleA->api_token,
        ])->assertCreated()
            ->assertJsonPath('data.category', PinterestInspiration::CATEGORY_DECORACAO)
            ->assertJsonPath('data.categories', [PinterestInspiration::CATEGORY_DECORACAO, PinterestInspiration::CATEGORY_BUQUE_FLORES])
            ->assertJsonPath('data.category_labels', ['Decoração', 'Buquê & Flores']);

        // 2. Extension POST with multiple categories + idempotency message containing all categories
        $this->actingAs($coupleA);
        $created = $this->postJson('/api/extension/inspirations', [
            'categories' => [
                PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
                PinterestInspiration::CATEGORY_BUQUE_FLORES,
            ],
            'pinterest_url' => 'https://br.pinterest.com/pin/777000999/',
            'title' => 'Noiva com Buquê',
        ])->assertCreated()
            ->assertJsonPath('already_saved', false)
            ->assertJsonPath('data.category', PinterestInspiration::CATEGORY_VESTIDO_TRAJES)
            ->assertJsonPath('data.categories', [PinterestInspiration::CATEGORY_VESTIDO_TRAJES, PinterestInspiration::CATEGORY_BUQUE_FLORES])
            ->assertJsonPath('data.category_labels', ['Vestido & Trajes', 'Buquê & Flores'])
            ->assertJsonPath('data.categories_label', 'Vestido & Trajes e Buquê & Flores');

        $createdId = (int) $created->json('data.id');

        // Idempotent re-post returns 200 with categories_label in message
        $this->postJson('/api/extension/inspirations', [
            'categories' => [PinterestInspiration::CATEGORY_DECORACAO],
            'pinterest_url' => 'https://www.pinterest.com/pin/777000999/sent/?s=1',
        ])->assertOk()
            ->assertJsonPath('already_saved', true)
            ->assertJsonPath('message', 'Este item já estava salvo em Vestido & Trajes e Buquê & Flores.')
            ->assertJsonPath('data.id', $createdId);

        // Session returns serialized multi-category metadata
        $this->get('/api/extension/session')
            ->assertOk()
            ->assertJsonPath('items.0.id', $createdId)
            ->assertJsonPath('items.0.categories', [PinterestInspiration::CATEGORY_VESTIDO_TRAJES, PinterestInspiration::CATEGORY_BUQUE_FLORES])
            ->assertJsonPath('items.0.categories_label', 'Vestido & Trajes e Buquê & Flores');

        // 3. PATCH /api/extension/inspirations/{id} authorization & validation
        auth()->logout();
        $this->patchJson("/api/extension/inspirations/{$createdId}", [
            'categories' => [PinterestInspiration::CATEGORY_FOTOGRAFIA],
        ])->assertUnauthorized();

        $this->actingAs($vendor)
            ->patchJson("/api/extension/inspirations/{$createdId}", [
                'categories' => [PinterestInspiration::CATEGORY_FOTOGRAFIA],
            ])->assertForbidden();

        $this->actingAs($coupleB)
            ->patchJson("/api/extension/inspirations/{$createdId}", [
                'categories' => [PinterestInspiration::CATEGORY_FOTOGRAFIA],
            ])->assertNotFound();

        $this->actingAs($coupleA)
            ->patchJson("/api/extension/inspirations/{$createdId}", [
                'categories' => [],
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['categories']);

        $this->actingAs($coupleA)
            ->patchJson("/api/extension/inspirations/{$createdId}", [
                'categories' => ['invalida'],
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['categories.0']);

        // Valid PATCH updates categories and primary category
        $this->actingAs($coupleA)
            ->patchJson("/api/extension/inspirations/{$createdId}", [
                'categories' => [
                    PinterestInspiration::CATEGORY_FOTOGRAFIA,
                    PinterestInspiration::CATEGORY_DECORACAO,
                ],
            ])->assertOk()
            ->assertJsonPath('updated', true)
            ->assertJsonPath('message', 'Categorias atualizadas para Fotografia e Decoração.')
            ->assertJsonPath('data.category', PinterestInspiration::CATEGORY_FOTOGRAFIA)
            ->assertJsonPath('data.categories', [PinterestInspiration::CATEGORY_FOTOGRAFIA, PinterestInspiration::CATEGORY_DECORACAO])
            ->assertJsonPath('data.categories_label', 'Fotografia e Decoração');

        // Legacy PATCH with single category string also works
        $this->actingAs($coupleA)
            ->patchJson("/api/extension/inspirations/{$createdId}", [
                'category' => PinterestInspiration::CATEGORY_PENTEADO,
            ])->assertOk()
            ->assertJsonPath('data.category', PinterestInspiration::CATEGORY_PENTEADO)
            ->assertJsonPath('data.categories', [PinterestInspiration::CATEGORY_PENTEADO]);
    }

    public function test_pinterest_paywall_exemption_unlocks_linked_vendor_and_runs_zero_queries_when_paywall_disabled(): void
    {
        $admin = User::factory()->admin()->create();
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);

        PinterestInspiration::factory()->create([
            'wedding_id' => $wedding->id,
            'category' => PinterestInspiration::CATEGORY_DECORACAO,
            'title' => 'Arranjo Terracota Especial',
        ]);

        $exemptProfile = VendorProfile::factory()->create(['business_name' => 'Decor Isenta']);
        VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_PINTEREST_PAYWALL)->permanent()->create([
            'vendor_profile_id' => $exemptProfile->id,
            'granted_by_user_id' => $admin->id,
        ]);

        $linkedVendor = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_profile_id' => $exemptProfile->id,
            'vendor_name' => 'Decor Isenta',
            'category' => 'decoracao',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        $unlinkedVendor = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_profile_id' => null,
            'vendor_name' => 'Decor Sem Vínculo',
            'category' => 'decoracao',
            'is_pinterest_authorized' => true,
            'has_paid_pinterest_unlock' => false,
        ]);

        // Paywall global desligado: 0 queries em vendor_fee_exemptions no PinterestBoard
        PlatformSetting::current()->update(['paywall_pinterest_inspirations_enabled' => false]);
        $this->actingAs($couple);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        Livewire::test(PinterestBoard::class)->assertOk();

        $exemptionQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'vendor_fee_exemptions'),
        );
        $this->assertCount(0, $exemptionQueries, 'Expected zero queries on vendor_fee_exemptions when global paywall is disabled.');

        // Paywall global ligado: vinculado isento acessa sem pagar; não vinculado segue bloqueado
        PlatformSetting::current()->update(['paywall_pinterest_inspirations_enabled' => true]);

        Livewire::test(PinterestBoard::class)
            ->assertSee('Isento pelo administrador')
            ->assertSee('Cobrança de acesso ativa');

        Livewire::test(VendorPinterestTab::class, ['token' => $linkedVendor->invite_token])
            ->assertSee('Arranjo Terracota Especial');

        Livewire::test(VendorPinterestTab::class, ['token' => $unlinkedVendor->invite_token])
            ->assertDontSee('Arranjo Terracota Especial');
    }
}
