# Spec 16 — Flag Beta: Banner Principal e Destaque Regional da Vitrine (Laravel Pennant)

- **Status:** Em planejamento (`ativas`)
- **Dependências:** [06-vitrine-regional-destaque-randomico-e-banner-ciclos](../arquivadas/06-vitrine-regional-destaque-randomico-e-banner-ciclos.md), [14-vitrine-por-regioes-multiplas-e-destaque-por-praca](../arquivadas/14-vitrine-por-regioes-multiplas-e-destaque-por-praca.md)

## 1. Objetivo
Adotar o **Laravel Pennant** (`laravel/pennant`), pacote oficial do Laravel para *feature flags* (compatível com Laravel 13 e Laravel Octane), para encapsular as funcionalidades de **Banner Principal por Ciclo** e **Destaque Regional por Praça** sob uma única flag global de beta (`beta.showcase-highlights`), desligada por padrão em produção.

Enquanto a flag estiver **desligada** (`false`):
- A **Vitrine Regional** (`/vitrine` e `/vitrine/{slug}`) continua 100% funcional (filtros por região/cidade, categoria e busca, rotação justa orgânica, modal de detalhes, vínculo em 1 clique ao casamento e galeria de **Portfólio Pago**).
- Ficam **completamente ocultos** o carrossel de Banner Principal, a ordenação prioritária e os badges de Destaque Regional na Vitrine e no Modal de Detalhes, os cards/seções de contratação no Painel do Fornecedor e as menções na Landing Page — executando **zero queries** em `banner_cycles`, `banner_submissions` e `vendor_regional_highlights`.
- O **Painel Administrativo** (`/admin/configuracoes`) mantém acesso à gestão de ciclos e preços com selo **"Beta (Oculto)"** e oferece um toggle global para ligar/desligar a flag quando a funcionalidade estiver pronta para produção, sem necessidade de redeploy.

## 2. Infraestrutura de Feature Flag (Laravel Pennant + Octane)

### Instalação e Publicação (100% Docker)
- Instalar o pacote oficial via container `app`:
  - `docker compose exec -T app composer require laravel/pennant`
  - `docker compose exec -T app php artisan vendor:publish --provider="Laravel\Pennant\PennantServiceProvider"`
- Arquivos publicados pelo pacote:
  - `config/pennant.php` (store padrão `env('PENNANT_STORE', 'database')`).
  - Migration `database/migrations/*_create_features_table.php` (tabela `features` com colunas `name`, `scope`, `value` e índice único `[name, scope]`).

### Configuração e Variáveis de Ambiente
- **Criar `config/features.php`:**
  ```php
  <?php

  return [
      'beta' => [
          'showcase_highlights' => (bool) env('FEATURE_BETA_SHOWCASE_HIGHLIGHTS', false),
      ],
  ];
  ```
- **Atualizar `.env.example`:**
  ```dotenv
  PENNANT_STORE=database
  FEATURE_BETA_SHOWCASE_HIGHLIGHTS=false
  ```
- **Atualizar `phpunit.xml`:**
  ```xml
  <env name="PENNANT_STORE" value="database"/>
  <env name="FEATURE_BETA_SHOWCASE_HIGHLIGHTS" value="false"/>
  ```

### Classe de Feature `App\Features\BetaShowcaseHighlights` (Stateless / Octane-safe)
- Criar `app/Features/BetaShowcaseHighlights.php`:
  - Propriedade pública `public string $name = 'beta.showcase-highlights';`.
  - Método `resolve(mixed $scope): bool` retornando `(bool) config('features.beta.showcase_highlights', false)`.
  - Helpers estáticos puros/stateless (sem estado estático mutável, 100% compatíveis com Laravel Octane) operando sempre no **escopo global `Feature::for(null)`** (`scope = '__laravel_null'` na tabela `features`):
    - `isEnabled(): bool` → `Feature::for(null)->active(self::class)`
    - `activate(): void` → `Feature::for(null)->activate(self::class)`
    - `deactivate(): void` → `Feature::for(null)->deactivate(self::class)`
- **Por que `Feature::for(null)` em vez de `@feature(...)` padrão?**
  - A diretiva `@feature` do Pennant avalia contra o escopo padrão (`Auth::user()`), o que criaria registros por usuário e divergiria entre visitantes deslogados, noivos, fornecedores e admins. Usar `Feature::for(null)` garante uma única chave global consistente para todos os perfis e visitantes.
- **Comportamento operacional (`.env` vs banco):**
  - Na primeira leitura, o Pennant avalia `resolve()` (lendo `FEATURE_BETA_SHOWCASE_HIGHLIGHTS`) e persiste o resultado em `features`.
  - A partir daí, alternar o toggle no `/admin/configuracoes` atualiza imediatamente o estado para todas as requisições e workers Octane.
  - Para descartar o estado persistido e reavaliar apenas pelo `.env`, usar `docker compose exec -T app php artisan pennant:purge beta.showcase-highlights`.

## 3. Regras de Negócio e Comportamento por Estado da Flag

1. **Padrão Seguro em Produção (`false`):**
   - Nenhuma funcionalidade de Banner Principal ou Destaque Regional fica visível ou contratável para visitantes, noivos ou fornecedores enquanto a flag estiver desligada.
   - Os dados existentes nas tabelas `banner_cycles`, `banner_submissions` e `vendor_regional_highlights` são integralmente preservados (sem exclusão nem alteração destrutiva).
2. **Vitrine Orgânica e Portfólio Pago Preservados:**
   - `/vitrine` e `/vitrine/{slug}` continuam operando normalmente com filtros de região/cidade, categoria e busca textual, paginação determinística, vínculo em 1 clique ao casamento, WhatsApp e galeria de Portfólio Pago.
   - Com a flag desligada, a ordenação com filtro de região passa a ter **2 camadas orgânicas** (fornecedores que atendem a região via `vendor_service_regions` > fornecedores `serves_nationwide`), com embaralhamento justo via `md5(vendor_profiles.id::text || '-' || ?)`. Sem filtro de região, aplica embaralhamento justo entre todos os fornecedores.
3. **Defesa em Profundidade (Server-Side):**
   - Componentes Livewire do fornecedor exclusivos de destaque e banner (`VendorRegionalHighlightsSection` e `VendorBannerCyclesSection`) devem recusar renderização e ações mutadoras com `403 Forbidden` quando `BetaShowcaseHighlights::isEnabled()` for `false`.
4. **Zero Queries Desnecessárias:**
   - Com a flag desligada, carregar `/vitrine`, abrir `VendorDetailModal` ou carregar `/fornecedor/painel` deve executar **0 queries** (incluindo subqueries `EXISTS`) nas tabelas `banner_cycles`, `banner_submissions` e `vendor_regional_highlights`.
5. **Preparação e Liberação pelo Admin:**
   - Em `/admin/configuracoes`, o administrador continua visualizando e editando os preços/parâmetros de destaque e banner bem como o `BannerCyclesManager`, acompanhados de selos visuais **"Beta (Oculto)"** enquanto a flag estiver desligada, podendo ativar ou desativar a funcionalidade globalmente em 1 clique.

## 4. Alterações por Módulo (Model, Livewire 4, Blade e Admin)

### Modelo de Domínio
- **`app/Models/VendorProfile.php`:**
  - `scopeForRegion(Builder $query, string $regionSlug, ?CarbonInterface $at = null, bool $includeHighlights = true): Builder`: incluir `orWhereExists` em `vendor_regional_highlights` apenas quando `$includeHighlights === true`.
  - `scopeOrderedForShowcase(Builder $query, ?CarbonInterface $at = null, ?string $shuffleSeed = null, ?string $regionSlug = null, bool $includeHighlights = true): Builder`:
    - Quando `$includeHighlights === true`: mantém exatamente a ordenação atual em 3 camadas (Destaque na praça > Orgânico na praça > Nacional).
    - Quando `$includeHighlights === false` e `$slug !== null`: ordena em 2 camadas (Orgânico na praça > Nacional) + shuffle determinístico.
    - Quando `$includeHighlights === false` e `$slug === null`: ordena apenas pelo shuffle determinístico.

### Vitrine Pública & Modal de Detalhes
- **`app/Livewire/Vendor/VendorShowcase.php`:**
  - `activeBannerSubmissions()`: retornar `collect()` imediatamente se `! BetaShowcaseHighlights::isEnabled()`.
  - Proteger todas as chamadas a `unset($this->activeBannerSubmissions); $this->renderIsland('showcase-banners');` (`updatedRegionFilter`, `selectRegion`, `clearRegionFilter`, `applyCoupleRegion`, `clearFilters`, `handleVendorLinkedToWedding`, `linkVendorToWedding`) com `if (BetaShowcaseHighlights::isEnabled())`, evitando re-renderizar uma ilha ausente no DOM.
  - `vendors()`: chamar `withHighlightFlagForRegion($regionSlug)` apenas se `$highlightsEnabled === true` e passar `includeHighlights: $highlightsEnabled` para `forRegion()` e `orderedForShowcase()`.
  - `render()`: repassar `'showcaseHighlightsEnabled' => BetaShowcaseHighlights::isEnabled()`.
- **`resources/views/livewire/vendor/vendor-showcase.blade.php`:**
  - Envolver `@island(name: 'showcase-banners') ... @endisland` em `@if ($showcaseHighlightsEnabled) ... @endif`.
  - Ajustar o subtítulo do cabeçalho quando desligado para remover menção a *"Profissionais com destaque na praça escolhida"* (ex.: *"Busque por região, polo ou cidade do seu casamento e encontre profissionais disponíveis em rotação justa a cada visita."*).
  - Passar `:show-highlight-badge="$showcaseHighlightsEnabled"` ao componente `<x-vendor.showcase-card />`.
- **`resources/views/components/vendor/showcase-card.blade.php`:**
  - Adicionar prop `'showHighlightBadge' => true`.
  - Calcular `$isHighlighted = $showHighlightBadge && $vendor->hasActiveHighlightInFilteredRegion(...)`, ocultando borda terracota, badge de destaque e marcando `data-highlight="false"` quando `false`.
- **`app/Livewire/Vendor/VendorDetailModal.php` & `resources/views/livewire/vendor/vendor-detail-modal.blade.php`:**
  - Em `selectedVendor()`: fazer eager-load de `activeRegionalHighlights` apenas quando `BetaShowcaseHighlights::isEnabled()` for `true`.
  - Em `render()`: repassar `'showcaseHighlightsEnabled' => BetaShowcaseHighlights::isEnabled()`.
  - Na view, só avaliar/exibir o badge de destaque regional quando `$showcaseHighlightsEnabled` for `true`.

### Painel do Fornecedor & Proteção Server-Side
- **`app/Livewire/Dashboard/UserPanel.php` & `resources/views/livewire/dashboard/user-panel.blade.php`:**
  - Em `vendorProfile()`: incluir `'activeRegionalHighlights'` no `with(...)` apenas quando `BetaShowcaseHighlights::isEnabled()` for `true`.
  - Em `render()`: repassar `'showcaseHighlightsEnabled' => BetaShowcaseHighlights::isEnabled()`.
  - Na view (aba `overview`):
    - Grid de KPIs com `sm:grid-cols-2 lg:grid-cols-3` quando ativa e `sm:grid-cols-2` quando desligada.
    - Ocultar o card **"Destaque por Praça"** com `@if ($showcaseHighlightsEnabled)`.
    - No card **"Portfólio & Banner"**: quando desligada, renomear para **"Portfólio na Vitrine"**, atualizar a descrição para focar em galeria de portfólio + sync Instagram (sem citar ciclos/valores de banner) e trocar o botão `"Candidatar ao Banner"` por `"Ver Vitrine"` (`route('showcase.index')`).
    - Envolver `<livewire:vendor.vendor-regional-highlights-section />` e `<livewire:vendor.vendor-banner-cycles-section />` em `@if ($showcaseHighlightsEnabled) ... @endif`.
- **`app/Livewire/Vendor/VendorRegionalHighlightsSection.php`:**
  - Adicionar `abort_unless(BetaShowcaseHighlights::isEnabled(), 403);` em `render()`, `activateHighlightForRegion()` e `activateNationwideHighlight()`.
- **`app/Livewire/Vendor/VendorBannerCyclesSection.php`:**
  - Adicionar `abort_unless(BetaShowcaseHighlights::isEnabled(), 403);` em `render()` e `submitToBannerCycle()`.

### Landing Page
- **`resources/views/welcome.blade.php`:**
  - Na seção `#fornecedores` (*Para Fornecedores & Profissionais*), consultar `\App\Features\BetaShowcaseHighlights::isEnabled()`:
    - Quando `true`: mantém os 4 itens (Agenda, Destaque Regional Justo, Banner Principal por Ciclo, Portfólio Pago).
    - Quando `false`: oculta **Destaque Regional Justo** e **Banner Principal por Ciclo** e exibe **Vitrine Regional Gratuita** (*apareça gratuitamente para casais que buscam profissionais na sua região e categoria*), mantendo o card visualmente equilibrado.

### Painel Administrativo (`/admin/configuracoes`)
- **`app/Livewire/Admin/PlatformSettings.php` & `resources/views/livewire/admin/platform-settings.blade.php`:**
  - Adicionar `public bool $beta_showcase_highlights_enabled = false;` carregado em `mount()` via `BetaShowcaseHighlights::isEnabled()`.
  - Adicionar action `toggleBetaShowcaseHighlights()` protegida por `abort_unless(Auth::user()?->isAdmin(), 403);`, alternando via `BetaShowcaseHighlights::activate()` / `BetaShowcaseHighlights::deactivate()`, disparando `$this->dispatch('beta-showcase-highlights-toggled')` e `$this->dispatch('toast', message: ...)`.
  - Renderizar card dedicado de feature flag **Beta: Banner Principal & Destaque Regional da Vitrine** com selo `Beta • Oculto em Produção` / `Ativo na Vitrine` e botão `Liberar na Vitrine` / `Ocultar (Voltar para Beta)` (alvo de toque `min-h-[44px]`, paleta Terracota & Areia).
  - Manter campos de preço/configuração (`regional_highlight_monthly_price`, `banner_cycle_price`, `banner_cycle_months`, `banner_max_slots`) editáveis com selo inline discreto `Beta (Oculto)` enquanto `! $beta_showcase_highlights_enabled`.
- **`app/Livewire/Admin/BannerCyclesManager.php` & `resources/views/livewire/admin/banner-cycles-manager.blade.php`:**
  - Ouvir `#[On('beta-showcase-highlights-toggled')]` para atualizar o status sem recarregar a página.
  - Exibir badge/aviso `Beta (Oculto na Vitrine)` no cabeçalho enquanto `! $showcaseHighlightsEnabled`, indicando que os ciclos podem ser configurados previamente mas só serão exibidos na vitrine pública após ativação da flag.

## 5. Critérios de Aceite & Testes
- **Organização dos Testes:** ampliar as suítes existentes por módulo (`tests/Feature/Showcase/VendorShowcaseTest.php`, `tests/Feature/Vendor/BannerCyclesAndMonetizationTest.php` e `tests/Feature/Admin/PlatformSettingsTest.php`) — nunca criar arquivo de teste separado por spec.
- [ ] **Laravel Pennant & Configuração:** `laravel/pennant` instalado, migration da tabela `features` aplicada, `config/features.php`, `.env.example`, `phpunit.xml` e `App\Features\BetaShowcaseHighlights` configurados com padrão `false` e escopo global `Feature::for(null)`.
- [ ] **Vitrine, Modal e Landing com Flag Desligada (`VendorShowcaseTest`):**
  - Testes existentes de destaque/banner ativam explicitamente `BetaShowcaseHighlights::activate()`.
  - Novo teste garante que com a flag desligada (padrão): `/vitrine`, `VendorShowcase`, `VendorDetailModal` e `/` funcionam normalmente (filtros, busca, vínculo em 1 clique, Portfólio Pago), não exibem Banner Principal nem badges/textos de destaque, e executam **0 queries** em `banner_cycles`, `banner_submissions` e `vendor_regional_highlights` (`DB::listen()`).
- [ ] **Painel do Fornecedor & Bloqueio Server-Side (`BannerCyclesAndMonetizationTest`):**
  - Testes existentes de contratação/candidatura ativam explicitamente `BetaShowcaseHighlights::activate()`.
  - Novo teste garante que com a flag desligada `/fornecedor/painel` oculta cards e subcomponentes de Destaque por Praça e Banner Principal, mantém Agenda e Portfólio na Vitrine, executa **0 queries** em `banner_cycles`, `banner_submissions` e `vendor_regional_highlights`, retorna `403` em chamadas diretas a `VendorRegionalHighlightsSection` e `VendorBannerCyclesSection`, e volta a renderizá-los ao ativar a flag.
- [ ] **Painel Admin & Toggle Global (`PlatformSettingsTest`):**
  - Novo teste confirma estado inicial `false`, exibição do selo `Beta • Oculto em Produção`, acesso preservado ao `BannerCyclesManager` e persistência do toggle ON/OFF após `Feature::flushCache()`.
- [ ] **Qualidade & Build (Docker):** `php artisan migrate --force`, `php artisan test`, `./vendor/bin/pint --test` e `npm run build` (via containers `app` e `vite`) passam sem erros.
