# Spec 22 — Isolamento do Módulo Admin e Navegação

- **Status:** Implementada (`arquivadas`)
- **Dependências:** [01-autenticacao-perfis-e-design-system](../arquivadas/01-autenticacao-perfis-e-design-system.md), [02-noivos-orcamento-e-contratos-autonomos](../arquivadas/02-noivos-orcamento-e-contratos-autonomos.md), [04-fornecedor-agenda-e-noivos-autonomos](../arquivadas/04-fornecedor-agenda-e-noivos-autonomos.md), [05-inspiracoes-pinterest-extensao-chrome-e-pwa](../arquivadas/05-inspiracoes-pinterest-extensao-chrome-e-pwa.md), [06-vitrine-regional-destaque-randomico-e-banner-ciclos](../arquivadas/06-vitrine-regional-destaque-randomico-e-banner-ciclos.md), [08-lista-de-presentes-taxas-e-carteira-pix](../arquivadas/08-lista-de-presentes-taxas-e-carteira-pix.md), [09-noivos-checklist-e-itens-do-grande-dia](../arquivadas/09-noivos-checklist-e-itens-do-grande-dia.md), [11-visualizacao-calendario-agenda-e-compromissos](../arquivadas/11-visualizacao-calendario-agenda-e-compromissos.md), [13-extensao-chrome-autenticacao-sessao-persistencia-e-remocao](../arquivadas/13-extensao-chrome-autenticacao-sessao-persistencia-e-remocao.md), [17-fornecedor-verificado-instagram-e-checkout](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md), [18-isencao-taxas-fornecedores-admin](../arquivadas/18-isencao-taxas-fornecedores-admin.md)

## 1. Objetivo & Filosofia de Produto

Eliminar todas as telas, menus, atalhos e permissões não administrativas do perfil **Administrador (`role = admin`)**, aplicando **isolamento estrito de papéis (*Role Isolation*)**.

### Problema Atual
- Na sidebar desktop (`resources/views/components/layouts/nav-items.blade.php`), o Admin visualiza **11 itens**, misturando governança com `Início`, as 5 telas dos Noivos (`Painel dos Noivos`, `Checklist do Grande Dia`, `Calendário`, `Lista de Presentes & Pix`, `Inspirações Pinterest`) e as 2 telas de Fornecedor (`Área do Fornecedor`, `Agenda de Noivos`).
- Na barra inferior mobile (`resources/views/layouts/app.blade.php`), o Admin vê `Início`, `Painel`, `Vitrine`, `Fornecedor` e `Admin` (`grid-cols-5`).
- Praticamente todos os componentes Livewire, modais, controllers OAuth e APIs exclusivas de Noivos e Fornecedores concedem acesso via `$user->isCouple() || $user->isAdmin()` ou `$user->isVendor() || $user->isAdmin()`, permitindo que o Admin acesse e mute recursos fora do escopo administrativo.
- O `UserPanel` exibe um botão *"Abrir Configurações Globais"* para o Admin e ainda mantém um bloco legado de fallback (`Spec 02 / Spec 09 / Spec 05 / Spec 08`).

### Comportamento Alvo
- **`admin`:** governa exclusivamente a plataforma (`/admin/configuracoes` e `/admin/fornecedores`) e consulta `/vitrine` e `/vitrine/{slug}` em **modo somente leitura** (sem ações de planejamento e sem queries em `weddings`/`wedding_vendors`).
- **`couple`:** acessa exclusivamente as telas e APIs de planejamento do casamento (`/painel`, `/calendario`, `/checklist`, `/presentes`, `/inspiracoes`, `/compartilhar-pin`, APIs de extensão/clip e vínculo de fornecedores pela Vitrine).
- **`vendor`:** acessa exclusivamente a área do fornecedor (`/fornecedor/painel`, `/fornecedor/agenda`, `/fornecedor/instagram/conectar` e `/fornecedor/instagram/callback`).
- **Rotas públicas e colaborativas:** `/`, `/vitrine`, `/vitrine/{slug}`, `/casamento/{slug}` e `/acesso/profissional/{token}` permanecem públicas e inalteradas.

### Fluxo de Roteamento & Barreiras por Papel

```mermaid
flowchart LR
    Admin["Administrador (role = admin)"] -->|"Permitido"| AdminRoutes["/admin/configuracoes\n/admin/fornecedores"]
    Admin -->|"Somente leitura (0 queries wedding)"| ShowcaseRO["/vitrine e /vitrine/{slug}"]
    Admin -->|"403 Forbidden"| CoupleRoutes["Rotas/Modais/APIs de Noivos\n(/painel, /checklist, /calendario,\n/presentes, /inspiracoes, /api/extension)"]
    Admin -->|"403 Forbidden"| VendorRoutes["Rotas/Modais/OAuth de Fornecedor\n(/fornecedor/painel, /fornecedor/agenda,\n/fornecedor/instagram/*)"]
    Admin -->|"403 Forbidden"| TokenRoute["POST /painel/api-token\n& ApiTokenCard"]

    Couple["Noivos (role = couple)"] -->|"Permitido"| CoupleRoutes
    Couple -->|"Com CTA 'Adicionar ao planejamento'"| ShowcaseRO
    Couple -->|"403 Forbidden"| AdminRoutes
    Couple -->|"403 Forbidden"| VendorRoutes

    Vendor["Fornecedor (role = vendor)"] -->|"Permitido"| VendorRoutes
    Vendor -->|"Somente leitura"| ShowcaseRO
    Vendor -->|"403 Forbidden"| AdminRoutes
    Vendor -->|"403 Forbidden"| CoupleRoutes

    Guest["Visitante (guest)"] -->|"Publico"| Public["/, /vitrine, /vitrine/{slug},\n/casamento/{slug}, /acesso/profissional/{token}"]
```

---

## 2. Modelagem de Banco de Dados

**Zero migrations e zero alterações de schema.** Todo o controle apoia-se na coluna existente `users.role` e nas constantes `User::ROLE_COUPLE`, `User::ROLE_VENDOR` e `User::ROLE_ADMIN`.

---

## 3. Navegação Mobile-First & Layout (`layouts::app`)

### `resources/views/components/layouts/nav-items.blade.php`
Quando `$user->isAdmin()`, o menu passa a ter exatamente **3 itens**, tanto na sidebar desktop quanto na barra inferior mobile:

#### Sidebar Desktop (`variant="sidebar"` — 3 itens, nesta ordem)
1. **Configurações Globais** — `route: 'admin.settings'`, `match: 'admin.settings'`, `icon: 'settings'`, `navigate: true`
2. **Fornecedores & Isenções** — `route: 'admin.vendors.exemptions'`, `match: 'admin.vendors.*'`, `icon: 'shield-check'`, `navigate: true`
3. **Vitrine Regional** — `route: 'showcase.index'`, `match: 'showcase.*'`, `icon: 'showcase'`, `navigate: true`

#### Barra Inferior Mobile (`variant="mobile"` — 3 itens, nesta ordem)
1. **Configurações** — `route: 'admin.settings'`, `match: 'admin.settings'`, `icon: 'settings'`, `navigate: true`
2. **Fornecedores** — `route: 'admin.vendors.exemptions'`, `match: 'admin.vendors.*'`, `icon: 'shield-check'`, `navigate: true`
3. **Vitrine** — `route: 'showcase.index'`, `match: 'showcase.*'`, `icon: 'showcase'`, `navigate: true`

#### Limpeza dos Demais Ramos
- Tratar `$user->isAdmin()` como um ramo explícito e isolado no topo do `@php`.
- Remover todos os testes redundantes `&& ! $user->isAdmin()` e `|| $user->isAdmin()` dos ramos de `couple` e `vendor`, preservando integralmente:
  - **Noivos:** sidebar com `Início`, `Vitrine Regional` e as 5 telas de planejamento; mobile com os 6 itens em scroll horizontal.
  - **Fornecedor:** sidebar com `Início`, `Vitrine Regional`, `Área do Fornecedor` e `Agenda de Noivos`; mobile com os 4 itens (`Início`, `Vitrine`, `Fornecedor`, `Agenda`).

### `resources/views/layouts/app.blade.php`
Atualizar `$mobileNavContainerClass` para ajustar o grid do Admin de 5 para 3 colunas (alvos de toque `min-h-[48px]` na paleta Terracota & Areia):

```php
$mobileNavContainerClass = match (true) {
    $user->isCouple() => 'flex items-center overflow-x-auto gap-0.5 px-1.5 py-1.5',
    $user->isAdmin() => 'grid grid-cols-3 gap-1 px-2 py-1.5',
    default => 'grid grid-cols-4 gap-1 px-2 py-1.5',
};
```

### Elementos Preservados
- `resources/views/components/admin/nav-tabs.blade.php`: mantido como alternador contextual dentro das páginas `/admin/*`.
- `App\Models\User::homeRoute()`: mantido retornando `'/admin/configuracoes'` para `User::ROLE_ADMIN` (usado no login e na Landing Page `welcome.blade.php`).

---

## 4. Camada de Autorização (`403 Forbidden`) — Middlewares & Defesa em Profundidade

### Novos Middlewares Stateless (simétricos ao `EnsureUserIsAdmin`)

#### `app/Http/Middleware/EnsureUserIsCouple.php`
```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsCouple
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->user()->isCouple()) {
            abort(403, 'Acesso restrito a noivos.');
        }

        return $next($request);
    }
}
```

#### `app/Http/Middleware/EnsureUserIsVendor.php`
```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsVendor
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->user()->isVendor()) {
            abort(403, 'Acesso restrito a fornecedores.');
        }

        return $next($request);
    }
}
```

### Agrupamento de Rotas em `routes/web.php`
Dentro do grupo `Route::middleware('auth')`:
- **`Route::middleware(EnsureUserIsCouple::class)`:**
  - `GET /painel` (`dashboard`)
  - `GET /calendario` (`calendar.index`)
  - `GET /checklist` (`checklist.index`)
  - `GET /presentes` (`gifts.index`)
  - `GET /inspiracoes` (`inspirations.index`)
  - `GET /compartilhar-pin` (`inspirations.pwa-share`)
- **`Route::middleware(EnsureUserIsVendor::class)`:**
  - `GET /fornecedor/painel` (`vendor.dashboard`)
  - `GET /fornecedor/agenda` (`vendor.schedule`)
  - `GET /fornecedor/instagram/conectar` (`vendor.instagram.connect`)
  - `GET /fornecedor/instagram/callback` (`vendor.instagram.callback`)
- **`POST /painel/api-token` (`api-token.regenerate`):**
  - Adicionar guarda explícita:
    ```php
    abort_unless($request->user()->isCouple() || $request->user()->isVendor(), 403);
    ```
- **`Route::middleware(EnsureUserIsAdmin::class)` (mantido):**
  - `GET /admin/configuracoes` (`admin.settings`)
  - `GET /admin/fornecedores` (`admin.vendors.exemptions`)

### Inventário de Defesa em Profundidade (Componentes Livewire, Modais e Controllers)
Como o Livewire executa atualizações via `/livewire/update` e monta modais sob demanda via `<livewire:ui.modal-host />`, a checagem de papel no nível de rota **não substitui** a validação interna em cada componente e controller.

#### Noivos — substituir `($user->isCouple() || $user->isAdmin())` por `$user->isCouple()`
- **Páginas:**
  1. `app/Livewire/Wedding/CoupleDashboard.php` (linha 353)
  2. `app/Livewire/Wedding/CoupleChecklist.php` (linha 245)
  3. `app/Livewire/Wedding/CoupleCalendar.php` (linha 320)
  4. `app/Livewire/Wedding/PinterestBoard.php` (linha 225)
  5. `app/Livewire/Wedding/PwaShareTarget.php` (linha 198)
  6. `app/Livewire/Gifts/CoupleGiftsWallet.php` (linha 282)
- **Modais (`ModalHost`):**
  7. `app/Livewire/Gifts/Modals/GiftItemModal.php` (linha 173)
  8. `app/Livewire/Wedding/Modals/CalendarEventModal.php` (linha 79)
  9. `app/Livewire/Wedding/Modals/ChecklistItemModal.php` (linha 172)
  10. `app/Livewire/Wedding/Modals/ChecklistPaymentModal.php` (linha 84)
  11. `app/Livewire/Wedding/Modals/InspirationFormModal.php` (linha 155)
  12. `app/Livewire/Wedding/Modals/VendorFormModal.php` (linha 79)
  13. `app/Livewire/Wedding/Modals/WeddingSettingsModal.php` (linha 141)

#### Fornecedores — substituir `($user->isVendor() || $user->isAdmin())` por `$user->isVendor()`
- **Painel Principal:**
  14. `app/Livewire/Dashboard/UserPanel.php` (linha 190):
      - `canManageVendorArea(User $user)` passa a retornar apenas `$user->isVendor()`.
      - Adicionar `abort_unless(Auth::user()?->isVendor(), 403);` em `mount()` e `render()` (bloqueando tanto `admin` quanto `couple`).
  - **`resources/views/livewire/dashboard/user-panel.blade.php`:**
      - Remover o botão `@if ($user->isAdmin())` (*"Abrir Configurações Globais"*, linhas 101–107).
      - Remover o bloco legado não-fornecedor (`@else` com cards `Spec 02 / Spec 09 / Spec 05 / Spec 08`), já que `UserPanel` passa a ser exclusivo de `vendor`.
- **Páginas e Seções:**
  15. `app/Livewire/Vendor/VendorSchedule.php` (linha 337)
  16. `app/Livewire/Vendor/VendorPortfolioTab.php` (linha 207)
  17. `app/Livewire/Vendor/VendorBannerCyclesSection.php` (linha 200)
  18. `app/Livewire/Vendor/VendorRegionalHighlightsSection.php` (linha 141)
- **Modais:**
  19. `app/Livewire/Vendor/VendorProfileModal.php` (linhas 264 e 293)
  20. `app/Livewire/Vendor/Modals/BlockDatesModal.php` (linha 187)
  21. `app/Livewire/Vendor/Modals/ScheduleEntryModal.php` (linha 200)
  22. `app/Livewire/Vendor/Modals/VendorVerificationCheckoutModal.php` (linha 374)
- **Controller OAuth:**
  23. `app/Http/Controllers/Vendor/InstagramOAuthController.php` (`redirect()` linha 18 e `callback()` linha 55)

#### APIs, Extensão Chrome e Componente Compartilhado
24. `app/Http/Controllers/Api/InspirationClipController.php` (linha 43):
    - Trocar `if (! ($user->isCouple() || $user->isAdmin()))` por `if (! $user->isCouple())` (a mensagem `403` já indica *"Apenas contas de noivos podem salvar inspirações via extensão."*).
25. `app/Http/Controllers/Extension/ExtensionInspirationController.php` (linha 312):
    - `canUseExtension(User $user): bool` passa a retornar `$user->isCouple()` (garantindo `'can_use_extension' => false` em `GET /api/extension/session` e `403` em `POST`/`PATCH`/`DELETE` de `/api/extension/inspirations*` para Admin).
26. `app/Livewire/Shared/ApiTokenCard.php`:
    - Em `regenerateToken()` e `render()`, substituir `abort_unless($user !== null, 403)` por `abort_unless($user !== null && ($user->isCouple() || $user->isVendor()), 403)`.

---

## 5. Vitrine Regional em Modo Somente Leitura para Admin

O Administrador mantém acesso visual a `/vitrine` e `/vitrine/{slug}` (inclusive `VendorDetailModal`, selos Verificado, portfólio, regiões e banners) para curadoria e auditoria, porém **sem ações de planejamento e sem queries em `weddings`/`wedding_vendors`**.

### Alterações Exatas
- **`app/Livewire/Vendor/VendorShowcase.php`:**
  - `linkVendorToWedding()` (linha 207): `abort_unless($user !== null && $user->isCouple(), 403);`
  - `coupleWedding()` (linha 222): retornar `null` imediatamente quando `$user === null || ! $user->isCouple()`.
  - `render()` (linha 352): `$canLinkVendors = $user !== null && $user->isCouple();`
- **`resources/views/livewire/vendor/vendor-showcase.blade.php`:**
  - Dentro de `@island(name: 'showcase-banners')` (linha 190): `$islandCanLinkVendors = $islandUser !== null && $islandUser->isCouple();`
- **`app/Livewire/Vendor/VendorDetailModal.php`:**
  - `linkVendorToWedding()` (linha 57): `abort_unless($user !== null && $user->isCouple(), 403);`
  - `canLinkVendors()` (linha 97): `return $user !== null && $user->isCouple();`

---

## 6. Compatibilidade com Specs Ativas (`ativas/`)

- **[Spec 21 — Contato Direto sem Preço](21-contato-direto-sem-preco-whatsapp-instagram-e-leads.md):** na implementação de `VendorContactRedirectController`, resolver `$wedding` **apenas** quando `$user->isCouple()` (nunca `$user->isAdmin()`), assegurando que o Admin seja tratado em modo visitante/somente leitura ao testar ou inspecionar links na Vitrine.
- **[Spec 20 — Jobs Assíncronos e Filas](20-jobs-assincronos-filas-e-rotinas-agendadas.md):** sem conflito ou sobreposição de escopo.

---

## 7. Regras de Arquitetura (Laravel Octane, Livewire 4 & Performance)

- **Laravel Octane:** `EnsureUserIsCouple` e `EnsureUserIsVendor` devem ser 100% stateless (sem propriedades `static` mutáveis e sem retenção de `Request` ou `User`).
- **Sem `Schema::hasTable()` em runtime.**
- **Zero queries desnecessárias:** ao autenticar como Admin e acessar `/admin/configuracoes`, `/admin/fornecedores`, `/vitrine` ou `/vitrine/{slug}`, o número de queries em `weddings` e `wedding_vendors` (e em `vendor_profiles` pertencentes ao próprio admin) deve ser exatamente `0`.
- **Feedback via Toast global:** preservar `<x-toast :listen="true" />` e `<livewire:ui.modal-host />` sem introduzir `$statusMessage` ou overlays duplicados.

---

## 8. Plano de Testes Automatizados (por Módulo de Domínio)

### Novo Arquivo: `tests/Feature/Admin/AdminIsolationTest.php`
1. **Navegação Admin (desktop e mobile):**
   - Em `/admin/configuracoes` e `/admin/fornecedores`, a sidebar e a barra mobile exibem `Configurações Globais` / `Configurações`, `Fornecedores & Isenções` / `Fornecedores` e `Vitrine Regional` / `Vitrine` (com `grid-cols-3` no mobile).
   - Ausência total de `Painel dos Noivos`, `Checklist do Grande Dia`, `Calendário`, `Lista de Presentes & Pix`, `Inspirações Pinterest`, `Área do Fornecedor`, `Agenda de Noivos` e do link de navegação `Início`.
2. **Matriz `403 Forbidden` em rotas web:**
   - Admin recebe `403` em `/painel`, `/calendario`, `/checklist`, `/presentes`, `/inspiracoes`, `/compartilhar-pin`, `/fornecedor/painel`, `/fornecedor/agenda`, `/fornecedor/instagram/conectar`, `/fornecedor/instagram/callback` e `POST /painel/api-token`.
3. **Bloqueio em APIs e Extensão Chrome:**
   - Admin recebe `403` em `POST /api/v1/inspirations/clip` (com `api_token` válido).
   - `GET /api/extension/session` retorna `'can_use_extension' => false` e `items => []` para Admin.
   - `POST /api/extension/inspirations`, `PATCH /api/extension/inspirations/{id}` e `DELETE /api/extension/inspirations/{id}` retornam `403` para Admin.
4. **Defesa em profundidade em componentes e modais Livewire:**
   - Autenticado como Admin, `Livewire::test(...)` recebe `403` ao tentar montar/acionar os componentes exclusivos de Noivos, Fornecedores (incluindo `UserPanel`, `VendorSchedule`, `VendorPortfolioTab`, `VendorProfileModal`, `BlockDatesModal`, `ScheduleEntryModal`, `VendorVerificationCheckoutModal`) e `ApiTokenCard`.
5. **Vitrine Regional somente leitura + regressão de queries (`DB::listen()`):**
   - Admin acessa `GET /vitrine` e `GET /vitrine/{slug}` com `200 OK`, sem exibir *"Adicionar ao meu planejamento"* / *"No meu planejamento"*.
   - `VendorShowcase::linkVendorToWedding` e `VendorDetailModal::linkVendorToWedding` retornam `403` para Admin.
   - `DB::listen()` confirma **0 queries** nas tabelas `weddings` e `wedding_vendors` ao carregar `/vitrine` e `/vitrine/{slug}` como Admin.
6. **Regressão cruzada de papéis:**
   - `couple` continua acessando `/painel`, `/checklist`, `/calendario`, `/presentes` e `/inspiracoes` e recebe `403` em `/fornecedor/*` e `/admin/*`.
   - `vendor` continua acessando `/fornecedor/painel` e `/fornecedor/agenda` e recebe `403` em `/painel`, `/checklist`, `/calendario`, `/presentes`, `/inspiracoes` e `/admin/*`.

### Atualização Obrigatória de Testes Existentes
- `tests/Feature/Gifts/WalletTest.php` — inverter `$this->actingAs($admin)->get('/presentes')->assertOk()` para `assertForbidden()` e ajustar o nome do teste para refletir acesso exclusivo de noivos.
- `tests/Feature/Wedding/ChecklistTest.php` — inverter `$this->actingAs($admin)->get('/checklist')->assertOk()` para `assertForbidden()`.
- `tests/Feature/Wedding/WeddingCalendarTest.php` — inverter `$this->actingAs($admin)->get('/calendario')->assertOk()` para `assertForbidden()`.
- `tests/Feature/Dashboard/UserPanelTest.php` — ajustar `test_authenticated_user_can_regenerate_api_token` (que hoje monta `UserPanel` como `couple`) para testar `CoupleDashboard` (casal), `UserPanel` (fornecedor), `403` para casal/admin em `/fornecedor/painel` e `403` para admin em `POST /painel/api-token`.

---

## 9. Critérios de Aceite

- [x] Menu do Admin (sidebar desktop e bottom nav mobile `grid-cols-3`) exibe apenas `Configurações Globais`, `Fornecedores & Isenções` e `Vitrine Regional`, sem `Início` nem itens de Noivos/Fornecedor.
- [x] Middlewares `EnsureUserIsCouple` e `EnsureUserIsVendor` criados (stateless/Octane-safe) e aplicados em `routes/web.php`.
- [x] `POST /painel/api-token` e `ApiTokenCard` bloqueiam `admin` com `403`.
- [x] Todos os 26 arquivos listados na Seção 4 removem `isAdmin()` das permissões de Noivos e Fornecedores (incluindo remoção do botão *"Abrir Configurações Globais"* e bloco legado em `user-panel.blade.php`).
- [x] Vitrine Regional (`/vitrine` e `/vitrine/{slug}`) funciona em modo somente leitura para Admin, com `403` nas actions de vínculo e `0 queries` em `weddings` e `wedding_vendors`.
- [x] `tests/Feature/Admin/AdminIsolationTest.php` criado e os 4 testes existentes (`WalletTest`, `ChecklistTest`, `WeddingCalendarTest`, `UserPanelTest`) atualizados.
- [x] `docker compose exec -T app php artisan test` e `docker compose exec -T app ./vendor/bin/pint --test` passando sem falhas.
- [x] Spec movida de `docs/specs/ativas/` para `docs/specs/arquivadas/` ao concluir a implementação.
