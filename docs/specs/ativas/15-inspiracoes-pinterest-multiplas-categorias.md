# Spec 15 — Inspirações do Pinterest: Múltiplas Categorias por Referência

- **Status:** Em planejamento (`ativas`)
- **Dependências:** [10-inspiracoes-pinterest-categoria-fotografia](../arquivadas/10-inspiracoes-pinterest-categoria-fotografia.md), [13-extensao-chrome-autenticacao-sessao-persistencia-e-remocao](../arquivadas/13-extensao-chrome-autenticacao-sessao-persistencia-e-remocao.md)

## 1. Objetivo
Permitir que os noivos selecionem **uma ou mais categorias/áreas do casamento** para uma mesma inspiração do Pinterest (Pin ou Pasta) — por exemplo, uma única foto de casamento marcada simultaneamente como **Vestido & Trajes**, **Buquê & Flores** e **Decoração** — em todos os pontos de captura e edição (**Painel Web**, **PWA Celular**, **Extensão Chrome MV3** e **APIs**), mantendo um único registro sem duplicação e refletindo corretamente filtros, contadores e o acesso segmentado de fornecedores e da cerimonialista.

## 2. Modelagem de Banco (PostgreSQL 18) e Backfill

### Alterações em `pinterest_inspirations`
Seguindo o mesmo padrão já adotado em `vendor_profiles` (`database/migrations/2026_11_22_000008_add_categories_to_vendor_profiles_table.php`):
- Nova coluna `categories` (`jsonb`, default `'[]'`, após `category`).
- Manter coluna `category` (`string`, indexada) sincronizada com a primeira categoria selecionada para retrocompatibilidade e consultas sem necessidade de `JOIN`s extras (preservando o teto de `<= 3` queries no carregamento inicial de `/inspiracoes`).

### Backfill Automático e Índice GIN na Migration
- Criar `database/migrations/2026_12_18_000023_add_categories_to_pinterest_inspirations_table.php`:
  - Backfill seguro dos registros existentes:
    ```sql
    UPDATE pinterest_inspirations
    SET categories = jsonb_build_array(category)
    WHERE categories = '[]'::jsonb AND category IS NOT NULL AND category <> '';
    ```
  - Índice GIN para consultas rápidas com operador `@>`:
    ```sql
    CREATE INDEX pinterest_inspirations_categories_gin_index
    ON pinterest_inspirations USING GIN (categories);
    ```
  - No `down()`: executar `DROP INDEX IF EXISTS pinterest_inspirations_categories_gin_index` e remover a coluna `categories`.

### Model `App\Models\PinterestInspiration` (Stateless / Octane-safe)
- Adicionar `'categories'` em `#[Fillable([...])]` e o cast `'categories' => 'array'` em `casts()`.
- **Sincronização em `booted()` (`creating` e `updating`):**
  - Quando `categories` vier preenchido (após sanitização), ele é a fonte de verdade (`category` recebe o primeiro item caso a atual não pertença à lista).
  - Quando apenas `category` for informado (fluxos legados/factories), inicializa `categories = [$category]`.
- **Helpers estáticos (puros/stateless) e de instância:**
  - `sanitizeCategories(mixed $categories): array` — valida cada slug contra `self::CATEGORIES`, remove duplicatas e preserva a ordem.
  - `normalizeCategoriesInput(mixed $categories = null, mixed $category = null): array` — normaliza entrada vinda de formulários/APIs aceitando `categories` (array) ou fallback legado `category` (string).
  - `fallbackTitle(?string $title, string|array $category, string $type = self::TYPE_PIN): string` — aceita também array (usando a primeira categoria).
  - `allCategories(): array` (`list<string>`)
  - `categoryLabelsList(): array` (`array<string, string>` mapeando slug => label)
  - `categoriesSummaryLabel(): string` (ex.: `"Vestido & Trajes e Buquê & Flores"` ou `"Decoração, Buquê & Flores e Fotografia"`)
  - `hasCategory(string $category): bool`
- **Query Scopes compatíveis com PostgreSQL 18 + PDO** (evitando `?|` para não colidir com placeholders `?` do PDO):
  - `scopeForCategory(Builder $query, string $category): Builder` usando `category = ? OR categories @> ?::jsonb`.
  - `scopeForAnyCategory(Builder $query, array $categories): Builder` usando `whereIn('category', $clean)` + `orWhereRaw('categories @> ?::jsonb', [json_encode([$cat])])`.

### Factory e Seeder
- **`PinterestInspirationFactory`:** adicionar estado `categories(array $categories): static` e atualizar os estados de categoria única para preencher tanto `category` quanto `categories`.
- **`CoupleSeeder`:** enriquecer ao menos **2 inspirações de demonstração** com múltiplas categorias (mantendo idempotência em `firstOrCreate`).

## 3. Regras de Negócio
1. **Seleção Obrigatória de 1 ou Mais Categorias:**
   - Toda criação ou edição exige pelo menos **1** categoria válida dentre `PinterestInspiration::CATEGORIES` (`required|array|min:1` e `categories.*` em `Rule::in(PinterestInspiration::CATEGORIES)`), sem duplicatas.
   - **Compatibilidade retroativa nas APIs:** `POST /api/extension/inspirations` e `POST /api/v1/inspirations/clip` aceitam `categories` (array) ou `category` (string legada).
2. **Registro Único, Contadores Distintos e Filtros:**
   - Uma inspiração marcada em `N` categorias permanece como **1 único registro** em `pinterest_inspirations`.
   - Contadores de abas individuais somam `+1` em cada categoria associada à referência (calculados em memória quando sem filtros em `/inspiracoes`, mantendo `<= 3` queries totais, e via `CROSS JOIN LATERAL jsonb_array_elements_text(categories)` quando filtrado ou sob paywall).
   - O contador global (`Todas` em `/inspiracoes`, `pinterestTotalCount` em `VendorWeddingAccess` e `VendorPinterestTab`, cabeçalho *"X referências salvas"* e aviso de paywall *"X referências prontas"*) conta **sempre inspirações distintas** — nunca `array_sum($countsByCategory)`.
3. **Acesso Segmentado de Fornecedores & Cerimonialista (`/acesso/profissional/{token}`):**
   - Um fornecedor visualiza uma inspiração se **qualquer** uma das categorias marcadas pertencer a `$vendor->pinterestCategories()` (`forAnyCategory($allowed)`), exibindo cada card **uma única vez** na listagem mesmo quando múltiplas categorias da mesma foto forem compatíveis com a especialidade (ex.: `decoracao` + `buque_flores` para o Decorador).
   - A filtragem por sub-aba usa `forCategory($filter)`.
   - Nos cards do fornecedor, os badges das categorias pertencentes à sua especialidade aparecem primeiro em destaque Terracota (`bg-[#F9EBE6] text-[#C25E38]`) e eventuais áreas complementares da mesma foto aparecem em tom Areia neutro (`border border-[#EAE0DA] bg-[#FFFFFF] text-[#6E625F]`).
   - Autorização (`is_pinterest_authorized`) e paywall (`paywall_pinterest_inspirations_enabled` / `has_paid_pinterest_unlock`) continuam aplicados integralmente, com contagem distinta.
4. **Idempotência e Atualização na Extensão Chrome:**
   - `POST /api/extension/inspirations` mantém idempotência por `normalizeKey()` (retorna `200` com `already_saved: true` e `categories_label` na mensagem, sem duplicar).
   - Novo endpoint `PATCH /api/extension/inspirations/{inspiration}` permite atualizar `categories` de um item já salvo respeitando sessão (`401`), perfil casal/admin (`403`), isolamento por `wedding_id` (`404`) e validação (`422`).
   - No botão sobreposto do Pin no Pinterest, mantém-se a remoção direta em 1 clique (**`✓ Salvo • Remover`**) com tooltip listando todas as categorias salvas.

## 4. Interface, Rotas e Extensão Chrome (Livewire 4 + Alpine.js + MV3)

### Painel Web (`/inspiracoes`)
- **`InspirationFormModal` (`app/Livewire/Wedding/Modals/InspirationFormModal.php` + `resources/views/livewire/wedding/modals/inspiration-form-modal.blade.php`):**
  - Troca `public string $category` por `public array $categories = []`.
  - Na edição carrega `allCategories()`; na criação pré-seleciona `$presetCategory` apenas quando válido (na aba `all` inicia vazio para evitar marcação acidental).
  - UI com grade mobile-first de checkboxes/chips táteis (`min-h-[44px]`, paleta Terracota & Areia seguindo `vendor-profile-modal.blade.php`) e contador reativo em Alpine.js (sem `wire:model.live`).
  - Exibe `@error('categories')` e `@error('categories.*')`.
- **`PinterestBoard` (`app/Livewire/Wedding/PinterestBoard.php` + `resources/views/livewire/wedding/pinterest-board.blade.php`):**
  - Filtra com `forCategory()`, calcula contadores multi-categoria com `totalCount` distinto e exibe todos os badges de categoria nos cards.

### PWA Web Share Target (`/compartilhar-pin` — `PwaShareTarget`)
- Substitui os botões de salvamento imediato + `<select>` duplicado por uma **grade única mobile-first de chips multi-seleção** (`min-h-[44px]`) com botão principal **"Salvar Inspiração"** (ex.: `Salvar em N áreas`).
- Mantém `quickSave()` e `saveToCategory()` no PHP por compatibilidade e exibe todas as áreas no toast e no card de confirmação (`$savedInspiration`).

### Acesso do Profissional (`/acesso/profissional/{token}` — `VendorWeddingAccess` & `VendorPinterestTab`)
- Usa `forAnyCategory($allowed)` e `forCategory($filter)`.
- Adiciona `#[Computed] public function pinterestTotalCount(): int` com contagem distinta (substituindo `array_sum($pinterestCountsByCategory)` no cabeçalho, aba `Todas` e paywall).
- Agrega `pinterestCountsByCategory()` via `CROSS JOIN LATERAL jsonb_array_elements_text(categories)` quando filtrado ou sob paywall.
- Renderiza múltiplos badges nos cards (categorias permitidas primeiro em Terracota e complementares em tom Areia).

### Rotas e Controllers
- **`routes/web.php`:** adicionar no grupo `/api/extension` (`extension.*`):
  ```php
  Route::patch('/inspirations/{inspiration}', [ExtensionInspirationController::class, 'update'])
      ->whereNumber('inspiration')
      ->name('inspirations.update');
  ```
- **`ExtensionInspirationController`:** `session()`, `store()` e `update()` serializando `categories`, `category_labels` e `categories_label` (além de manter `category` e `category_label` legados).
- **`Api\InspirationClipController`:** aceita `categories[]` ou `category` e retorna `categories` e `category_labels` junto com `category` em `data`.

### Extensão Chrome MV3 (`chrome-extension/`)
- **`manifest.json`:** incrementar versão para `2.1.0`.
- **`shared.js`:** adicionar `MESSAGE_TYPES.UPDATE_INSPIRATION` (`NV_UPDATE_INSPIRATION`) e helper `formatCategoriesLabel(item)`.
- **`background.js`:** adicionar ação `updateInspiration()` enviando `PATCH /api/extension/inspirations/{id}` com retry automático de CSRF (`419`) e atualização de `savedItems` em `chrome.storage.local`.
- **`content.js` & `content.css`:** popover com `Set` (`selectedCategories`) permitindo marcar/desmarcar múltiplas categorias (`aria-pressed`, contador dinâmico no botão) e tooltip completo no estado salvo.
- **`popup.html` & `popup.js`:** substituir `<select id="save_category">` por grade de chips multi-seleção (`#save-categories-grid`); em aba já salva, exibir as categorias atuais marcadas com botão **"Atualizar Categorias"** + botão **"Remover Página Atual do Nosso Voto"**.

## 5. Critérios de Aceite & Testes
- **Organização dos Testes:** ampliar a suíte existente em `tests/Feature/Wedding/PinterestInspirationsTest.php` (nunca criar um arquivo de teste separado por spec) e manter `DemoSeedersTest` verde.
- [ ] **Migration & Model:** coluna `categories` JSONB + índice GIN aplicados com backfill automático dos registros existentes e sincronia bidirecional `category`/`categories` em `PinterestInspiration` (incluindo helpers e scopes `forCategory`/`forAnyCategory`).
- [ ] **Painel Web (`InspirationFormModal`):** criação e edição com múltiplas categorias persistem sem duplicação, validando array vazio e slugs inválidos.
- [ ] **Board & Performance (`PinterestBoard`):** item com múltiplas categorias aparece e soma `+1` em cada aba correspondente, mantém `totalCount` distinto em `Todas`, preserva `<= 3` queries no carregamento inicial e `0` queries em `wedding_vendors` ao filtrar (`DB::listen()`).
- [ ] **PWA Share Target (`PwaShareTarget`):** permite selecionar e salvar múltiplas categorias em `/compartilhar-pin`, validando seleção vazia e exibindo todas as áreas na confirmação e no toast.
- [ ] **Acesso Segmentado (`VendorPinterestTab` & `VendorWeddingAccess`):** visibilidade cruzada sem cards duplicados, contagem distinta no cabeçalho/abas/paywall, destaque visual das categorias da especialidade e isolamento estrito de categorias fora do escopo.
- [ ] **APIs & Sessão da Extensão:** `POST /api/v1/inspirations/clip`, `GET /api/extension/session`, `POST /api/extension/inspirations` e `PATCH /api/extension/inspirations/{id}` suportam múltiplas categorias, compatibilidade legada com `category` único, idempotência por chave normalizada e isolamento entre casais (`401`/`403`/`404`/`422`).
- [ ] **Extensão Chrome MV3:** arquivos em `chrome-extension/` passam em `node --check` e assertions estruturais cobrindo multi-seleção no popover/popup, tooltip completo e `NV_UPDATE_INSPIRATION`.
- [ ] **Qualidade & Build:** `php artisan migrate --force`, `php artisan test`, `./vendor/bin/pint --test` e `npm run build` (via containers `app` e `vite`) passam sem erros.
