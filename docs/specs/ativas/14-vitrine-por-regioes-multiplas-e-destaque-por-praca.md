# Spec 14 — Vitrine por Regiões/Polos, Multi-Atuação e Destaque por Praça

- **Status:** Em planejamento (`ativas`)
- **Dependências:** [06-vitrine-regional-destaque-randomico-e-banner-ciclos](../arquivadas/06-vitrine-regional-destaque-randomico-e-banner-ciclos.md), [07-fornecedor-portfolio-pago-e-sync-instagram](../arquivadas/07-fornecedor-portfolio-pago-e-sync-instagram.md)

## 1. Objetivo
Reformular a Vitrine de Fornecedores (`/vitrine`), a cobertura geográfica do fornecedor, a monetização de **Destaque Regional** e os **Ciclos do Banner Principal (máx. 5 vagas)**, substituindo o modelo engessado de **Estado (UF) → Cidade única** por um modelo **híbrido de Regiões/Polos de Casamento + mapeamento de cidades**:

- **Vitrine sem filtro por Estado (UF):** busca unificada (*"Onde será o seu casamento?"*) aceitando tanto **Regiões/Polos** quanto **cidades específicas** mapeadas para seu polo, inclusive polos que cruzam divisas estaduais.
- **Atendimento Multi-Região + Todo o Brasil:** o fornecedor mantém sua **Cidade-base (sede)** para transparência de deslocamento, seleciona **múltiplas Regiões/Polos** onde atua (`vendor_service_regions`) e pode ativar a flag opcional **Atende todo o Brasil (Destination Wedding)** (`serves_nationwide`).
- **Destaque Pago por Praça específica:** o destaque deixa de ser um booleano global no perfil e passa a ser contratado **por região** (`vendor_regional_highlights`), garantindo ordenação em **3 camadas com embaralhamento randômico justo** (`shuffleSeed` determinístico, compatível com Laravel Octane).
- **Banner Principal por Região/Polo (máx. 5 vagas):** os ciclos de banner passam a operar por `region_slug`, permitindo candidatura de **qualquer fornecedor que atenda aquela região** (mesmo com sede em outra cidade/estado).

## 2. Catálogo Geográfico Stateless (Backend + Frontend)
- **`App\Support\BrazilRegions`:**
  - Classe pura e stateless (apenas `private const` e métodos `public static`, sem propriedades estáticas mutáveis, 100% compatível com Laravel Octane e `RefreshDatabase` sem dependência de seeds).
  - Define ~60 **Regiões/Polos** curados de casamento no Brasil (`slug`, `name`, `states`, `macro_label`, `cities`), cobrindo **100% das cidades já existentes em `App\Support\BrazilLocations`** acrescidas de destinos/cidades populares de casamento (ex.: *Valinhos*, *Holambra*, *Itatiba*, *Monte Verde*, *Maresias*, *Caraíva*, *Arraial d'Ajuda*).
  - Helpers obrigatórios: `all()`, `slugs()`, `options()`, `name(?string $slug)`, `isValid(?string $slug)`, `resolveRegionForCity(?string $city, ?string $state = null)` (busca normalizada case-insensitive e accent-insensitive), `resolveDefaultRegionForState(?string $state)`.
- **`resources/js/brazil-regions.js` + `resources/js/app.js`:**
  - Módulo estático compilado pelo Vite espelhando os polos e suas cidades para busca instantânea no cliente (evitando serializar tabelas grandes via `@js(...)` em views Livewire).
  - Expõe `window.BRAZIL_SERVICE_REGIONS` e `window.searchBrazilRegions(query)` com normalização sem acentos para o autocomplete em Alpine.js.

## 3. Modelagem de Banco (PostgreSQL 18) e Backfill

### Alterações em `vendor_profiles`
- `serves_nationwide` (`boolean`, default `false`, indexado) — indica atendimento nacional (*Destination Wedding*).
- `city` e `state` são preservados como **Cidade-base (sede)** para transparência de deslocamento.
- Colunas legadas `is_regional_highlight` e `highlight_expires_at` são mantidas sem remoção destrutiva nesta etapa, porém a fonte única de verdade passa a ser `vendor_regional_highlights`.

### Nova tabela `vendor_service_regions`
- `id`
- `vendor_profile_id` (`foreignId` → `vendor_profiles`, `cascadeOnDelete`)
- `region_slug` (`string(64)`)
- `timestamps`
- Constraints/Índices: `unique(['vendor_profile_id', 'region_slug'])`, `index(['region_slug', 'vendor_profile_id'])`.

### Nova tabela `vendor_regional_highlights`
- `id`
- `vendor_profile_id` (`foreignId` → `vendor_profiles`, `cascadeOnDelete`)
- `region_slug` (`string(64)`)
- `starts_at` (`timestamp`, `nullable`)
- `expires_at` (`timestamp`)
- `price_paid` (`decimal(10,2)`, `nullable`)
- `timestamps`
- Constraints/Índices: `unique(['vendor_profile_id', 'region_slug'])`, `index(['region_slug', 'expires_at', 'vendor_profile_id'])`.

### Alterações em `banner_cycles`
- `region_slug` (`string(64)`, `nullable` apenas antes do backfill, com índice composto `['region_slug', 'is_active', 'starts_at', 'ends_at']`).
- Tornar `city` e `state` `nullable`, pois novos ciclos passam a ser definidos por `region_slug`.

### Backfill Automático na Migration
- Para cada registro em `vendor_profiles`: resolver `region_slug` a partir de `(city, state)` via `BrazilRegions::resolveRegionForCity()` (com fallback `resolveDefaultRegionForState`), inserir em `vendor_service_regions` e, caso possua `is_regional_highlight = true` com `highlight_expires_at` nulo ou futuro, migrar o registro para `vendor_regional_highlights`.
- Para cada registro em `banner_cycles`: preencher `region_slug` a partir de `(city, state)`.

## 4. Regras de Negócio
1. **Cobertura Multi-Região e Cidade-base (Sede):**
   - Ao cadastrar ou editar o perfil profissional, o fornecedor informa sua **Cidade-base (sede)** e seleciona **uma ou mais Regiões/Polos** onde atende (e/ou ativa `serves_nationwide = true`).
   - É obrigatório possuir ao menos **1 região** em `vendor_service_regions` **ou** `serves_nationwide = true`.
   - Na criação de um `VendorProfile`, caso ainda não existam regiões vinculadas, o polo correspondente à cidade-sede é automaticamente vinculado em `vendor_service_regions`.
2. **Busca Unificada na Vitrine sem Filtro por Estado:**
   - `/vitrine` utiliza o parâmetro de URL `?regiao=<region_slug>` (e opcionalmente `?cidade=<nome>` como contexto visual quando o usuário escolheu uma cidade específica mapeada ao polo).
   - **Retrocompatibilidade:** URLs legadas `?uf=SP&cidade=Campinas` são resolvidas automaticamente no `mount()` para o `region_slug` correspondente.
3. **Ordenação em 3 Camadas com Rotação Randômica Justa:**
   - Ao filtrar uma região (`$regionSlug`), a consulta retorna fornecedores que atendem a região (`vendor_service_regions`), possuem `serves_nationwide = true` ou possuem destaque ativo naquela região, ordenados em **3 camadas** seguidas de `md5(vendor_profiles.id::text || '-' || $shuffleSeed)` (determinístico por visita para paginação sem duplicatas e compatível com Octane):
     1. **Camada 1 (Topo):** Fornecedores com **Destaque Pago ativo naquela região específica** (`vendor_regional_highlights.region_slug = ? AND expires_at > now()`).
     2. **Camada 2 (Meio):** Fornecedores orgânicos que atendem explicitamente **aquela região** (`vendor_service_regions`).
     3. **Camada 3 (Base):** Fornecedores com `serves_nationwide = true` sem cobertura explícita nem destaque pago naquela praça.
   - **Isolamento por Praça:** Um fornecedor que pagou destaque em **São Paulo** mas também atende **Campinas** (sem destaque pago em Campinas) aparece na **Camada 2 (orgânico)** e **sem selo de destaque** quando o casal filtra Campinas.
4. **Monetização de Destaque por Praça (`VendorHighlightService`):**
   - `activateForRegion(VendorProfile $profile, string $regionSlug, int $months = 1)` valida que `$regionSlug` existe em `BrazilRegions` e que o fornecedor atende a região (`$profile->servesRegion($regionSlug)`).
   - Executa em `DB::transaction` + `lockForUpdate()`, estendendo `expires_at` em `+30 dias` se já ativo ou iniciando novo período com `price_paid` obtido de `PlatformSetting::current()->regional_highlight_monthly_price`.
5. **Banner Principal por Região/Polo (Máx. 5 Vagas):**
   - Os ciclos do Banner passam a ser vinculados a `region_slug`.
   - `BannerCycleService::submitVendor()` autoriza a candidatura de **qualquer fornecedor que atenda aquela região** (`$vendor->servesRegion($cycle->region_slug)`), mesmo que sua sede fique em outra cidade ou estado.
   - Mantém intacta a trava rígida de no máximo `5` vagas ativas por ciclo (`BannerCycle::HARD_MAX_SLOTS`), usando `lockForUpdate()` e `BannerCycleFullException`.

## 5. Interface & Rotas (Livewire 4 + Alpine.js)
- **`/vitrine` (`VendorShowcase`, `showcase-card`, `VendorDetailModal`, `@island('showcase-banners')`):**
  - Remove os selects dependentes de `Estado (UF)` e `Cidade`, substituindo por um combobox unificado **"Onde será o seu casamento?"** alimentado no cliente via Alpine.js + `brazil-regions.js` (sugere polos e cidades mapeadas).
  - Botão de 1 clique para noivos logados (`applyCoupleRegion()`) aplica diretamente o polo do casamento.
  - `@island('showcase-banners')` exibe até 5 slots ativos do ciclo vigente para o `regionFilter` selecionado.
  - Cards (`showcase-card`) exibem **Cidade-base (sede)**, badges das regiões atendidas, badge `Atende todo o Brasil` quando aplicável, e selo contextual **`Destaque em [Região]`** apenas quando o destaque está ativo na praça filtrada — tudo carregado sem N+1 (`with(['serviceRegions'])` e subquery/exists `has_active_highlight_for_filter`).
  - `VendorDetailModal` exibe a seção **"Regiões de Atendimento"**, sede e badge nacional.
- **`/fornecedor/painel` (`VendorProfileModal`, `VendorRegionalHighlightsSection`, `VendorBannerCyclesSection`, `UserPanel`):**
  - `VendorProfileModal`: mantém Cidade/UF como **Cidade-base (Sede)**, adiciona seleção múltipla de **Regiões onde você atende** (filtro instantâneo em Alpine.js + chips removíveis `min-h-[44px]`) e toggle **Atendo em todo o Brasil (Destination Wedding)**.
  - Novo componente dedicado `VendorRegionalHighlightsSection`: lista cada região atendida com status individual (`Ativo até DD/MM/AAAA` ou `Orgânico`) e botão `min-h-[44px]` para ativar/renovar +30 dias por praça (plus seletor rápido para destacar qualquer polo quando `serves_nationwide = true`), com confirmação via toast global.
  - `VendorBannerCyclesSection`: exibe todos os ciclos abertos das regiões atendidas pelo fornecedor (incluindo ciclos fora da cidade-sede, quando atendidos).
- **`/admin/configuracoes` (`BannerCyclesManager`):**
  - Substitui os selects de UF + Cidade pelo seletor de **Região/Polo** (`cycle_region_slug`) com busca rápida client-side.

## 6. Critérios de Aceite
- [ ] **Catálogo (`BrazilRegionsTest`):** 100% das cidades de `BrazilLocations` resolvem para uma região válida em `BrazilRegions`, com busca accent-insensitive e sincronia de slugs com `resources/js/brazil-regions.js`.
- [ ] **Cobertura Multi-Região (`VendorShowcaseTest`):** fornecedor com sede em uma cidade que atende múltiplas regiões aparece na busca de todas as regiões selecionadas (por nome do polo ou por qualquer cidade mapeada dentro dele) e não aparece em regiões não atendidas.
- [ ] **Ordenação em 3 Camadas e Isolamento de Praça (`VendorShowcaseTest`):** na região filtrada, Camada 1 (destaque pago naquela região) > Camada 2 (orgânicos da região, incluindo quem tem destaque pago *em outra região*, sem selo de destaque) > Camada 3 (`serves_nationwide = true` sem cobertura explícita), mantendo embaralhamento randômico entre requisições, paginação determinística sem duplicatas e zero queries N+1 (`DB::listen()`).
- [ ] **Retrocompatibilidade (`VendorShowcaseTest`):** URLs antigas `/vitrine?uf=SP&cidade=...` e `applyCoupleRegion()` resolvem automaticamente para a região correspondente.
- [ ] **Monetização por Praça e Banner (`BannerCyclesAndMonetizationTest`):** fornecedor edita múltiplas regiões + `serves_nationwide`, contrata/renova destaque por região (bloqueado se não atender a região), se candidata a ciclos de banner das regiões que atende mesmo com sede fora, e a trava rígida de 5 vagas (`BannerCycleFullException`) permanece garantida em UI, Service e Model.
- [ ] **Qualidade & Build:** `php artisan migrate --force`, `php artisan test`, `./vendor/bin/pint --test` e `npm run build` (via containers `app` e `vite`) passam sem erros.
