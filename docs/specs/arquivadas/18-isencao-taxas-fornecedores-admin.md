# Spec 18 — Isenção de Taxas para Fornecedores pelo Administrador

- **Status:** Concluída (`arquivadas`)
- **Dependências:** [05-inspiracoes-pinterest-extensao-chrome-e-pwa](../arquivadas/05-inspiracoes-pinterest-extensao-chrome-e-pwa.md), [06-vitrine-regional-destaque-randomico-e-banner-ciclos](../arquivadas/06-vitrine-regional-destaque-randomico-e-banner-ciclos.md), [07-fornecedor-portfolio-pago-e-sync-instagram](../arquivadas/07-fornecedor-portfolio-pago-e-sync-instagram.md), [14-vitrine-por-regioes-multiplas-e-destaque-por-praca](../arquivadas/14-vitrine-por-regioes-multiplas-e-destaque-por-praca.md), [16-feature-flag-beta-banner-e-destaque-vitrine](../arquivadas/16-feature-flag-beta-banner-e-destaque-vitrine.md), [17-fornecedor-verificado-instagram-e-checkout](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md)

## 1. Objetivo
Permitir que administradores concedam **isenção de taxas** a fornecedores específicos da plataforma (ex.: parceiros fundadores, permutas, contas de teste ou campanhas comerciais), com:
- **Escopo granular por módulo** e atalho **"Isentar de todas"** no modal administrativo:
  1. `verified_portfolio` — **Perfil Verificado & Portfólio Mensal** (Specs 07 e 17)
  2. `regional_highlight` — **Destaque Regional por Praça** (Specs 14 e 16)
  3. `banner_cycle` — **Banner Principal por Ciclo** (Specs 06, 14 e 16)
  4. `pinterest_paywall` — **Paywall das Inspirações do Pinterest** (Spec 05)
- **Validade indeterminada por padrão** (`expires_at = null`, vitalícia até revogação manual), com **data de expiração opcional** para cortesias temporárias.
- **Motivo interno e trilha de auditoria** (quem concedeu, quando, por quê e quem revogou), preservando histórico completo de revogações.
- **Página administrativa dedicada (`/admin/fornecedores`)** com busca, filtros, paginação, KPIs isolados e gestão via `<livewire:ui.modal-host />`.

> **Regra de integração com a Spec 17:** a isenção em `verified_portfolio` substitui **apenas o pagamento/assinatura mensal**. O fornecedor **continua obrigado a verificar a conta do Instagram via OAuth oficial** para exibir o selo **Verificado**, o `@` oficial e sincronizar o portfólio na Vitrine.

---

## 2. Modelagem de Banco (PostgreSQL 18)

### Migration 1 — Nova tabela `vendor_fee_exemptions`
Armazena as isenções vigentes e o histórico completo de auditoria (sem necessidade de tabela extra de logs):
- `id` (PK)
- `vendor_profile_id` (FK `vendor_profiles`, `cascadeOnDelete`)
- `fee_type` (`string(40)`) — `'verified_portfolio' | 'regional_highlight' | 'banner_cycle' | 'pinterest_paywall'`
- `expires_at` (`timestamp`, `nullable`) — `null` = vitalícia; preenchida = válida enquanto `expires_at > now()`
- `reason` (`string(255)`, `nullable`) — motivo interno visível apenas para administradores (ex.: *"Parceiro fundador"*)
- `granted_by_user_id` (FK `users`, `nullable`, `nullOnDelete`) — administrador que concedeu/atualizou
- `granted_at` (`timestamp`) — momento da concessão
- `revoked_by_user_id` (FK `users`, `nullable`, `nullOnDelete`) — administrador que revogou (ou `null` enquanto ativa)
- `revoked_at` (`timestamp`, `nullable`) — `null` enquanto vigente; preenchida ao revogar ou ao encerrar uma linha expirada antes de re-concessão
- `timestamps`
- **Índice único parcial no PostgreSQL 18** (impede duplicidade ativa para o mesmo par fornecedor + taxa, preservando histórico de linhas revogadas):
  ```sql
  CREATE UNIQUE INDEX vendor_fee_exemptions_active_unique
  ON vendor_fee_exemptions (vendor_profile_id, fee_type)
  WHERE revoked_at IS NULL;
  ```
- **Índices compostos:**
  - `['vendor_profile_id', 'revoked_at', 'expires_at']`
  - `['fee_type', 'revoked_at', 'expires_at']`

### Migration 2 — Alteração em `banner_submissions`
Adicionar coluna de snapshot auditável para candidaturas e ativações isentas de taxa no ciclo de banner:
- `is_fee_exempt` (`boolean`, default `false`)

### Model `App\Models\VendorFeeExemption`
- `#[Fillable(['vendor_profile_id', 'fee_type', 'expires_at', 'reason', 'granted_by_user_id', 'granted_at', 'revoked_by_user_id', 'revoked_at'])]`.
- Constantes:
  - `TYPE_VERIFIED_PORTFOLIO = 'verified_portfolio'`
  - `TYPE_REGIONAL_HIGHLIGHT = 'regional_highlight'`
  - `TYPE_BANNER_CYCLE = 'banner_cycle'`
  - `TYPE_PINTEREST_PAYWALL = 'pinterest_paywall'`
  - `FEE_TYPES = [self::TYPE_VERIFIED_PORTFOLIO, self::TYPE_REGIONAL_HIGHLIGHT, self::TYPE_BANNER_CYCLE, self::TYPE_PINTEREST_PAYWALL]`
- Helper estático puro `feeTypeLabels(): array` mapeando cada slug para rótulo em português (ex.: `'Perfil Verificado & Portfólio'`, `'Destaque Regional'`, `'Banner Principal'`, `'Paywall Pinterest'`).
- Relacionamentos: `vendorProfile()` (`BelongsTo`), `grantedBy()` (`BelongsTo` `User`), `revokedBy()` (`BelongsTo` `User`).
- Scopes:
  - `scopeActive(Builder $query, ?CarbonInterface $at = null): Builder` — `whereNull('revoked_at')` e `(expires_at IS NULL OR expires_at > $moment)`.
  - `scopeForFeeType(Builder $query, string $feeType): Builder`.
  - `scopeExpiringSoon(Builder $query, int $days = 7, ?CarbonInterface $at = null): Builder` — ativas com `expires_at` preenchido entre `$moment` e `$moment->copy()->addDays($days)`.
- Helpers: `isActive(?CarbonInterface $at = null): bool`, `isPermanent(): bool`, `isExpired(?CarbonInterface $at = null): bool`, `isRevoked(): bool` e `statusLabel(?CarbonInterface $at = null): string`.
- Casts explícitos: `expires_at => 'datetime'`, `granted_at => 'datetime'`, `revoked_at => 'datetime'`.

---

## 3. Regras de Negócio, Matriz por Módulo & Proteções

### Fonte Única de Verdade em `App\Models\VendorProfile`
Adicionar relacionamentos, helpers e scopes (priorizando relações já carregadas via `relationLoaded()` para evitar N+1):
```php
public function feeExemptions(): HasMany
{
    return $this->hasMany(VendorFeeExemption::class)->latest('granted_at')->latest('id');
}

public function activeFeeExemptions(?CarbonInterface $at = null): HasMany
{
    return $this->hasMany(VendorFeeExemption::class)->active($at);
}

public function activeFeeExemption(string $feeType, ?CarbonInterface $at = null): ?VendorFeeExemption
{
    $moment = $at ?? now();

    if ($this->relationLoaded('activeFeeExemptions')) {
        return $this->activeFeeExemptions->first(
            fn (VendorFeeExemption $exemption): bool => $exemption->fee_type === $feeType
                && $exemption->isActive($moment),
        );
    }

    if ($this->relationLoaded('feeExemptions')) {
        return $this->feeExemptions->first(
            fn (VendorFeeExemption $exemption): bool => $exemption->fee_type === $feeType
                && $exemption->isActive($moment),
        );
    }

    if (! $this->exists) {
        return null;
    }

    return $this->activeFeeExemptions($moment)
        ->forFeeType($feeType)
        ->first();
}

public function hasFeeExemption(string $feeType, ?CarbonInterface $at = null): bool
{
    return $this->activeFeeExemption($feeType, $at) !== null;
}

public function hasActivePaidPortfolio(?CarbonInterface $at = null): bool
{
    $moment = $at ?? now();

    $hasPaid = $this->has_paid_portfolio
        && $this->portfolio_expires_at !== null
        && $this->portfolio_expires_at->greaterThan($moment);

    return $hasPaid || $this->hasFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO, $moment);
}

public function scopeWithActivePaidPortfolio(Builder $query, ?CarbonInterface $at = null): Builder
{
    $moment = ($at ?? now())->format('Y-m-d H:i:s');

    return $query->where(function (Builder $builder) use ($moment): void {
        $builder->where(function (Builder $paid) use ($moment): void {
            $paid->where('vendor_profiles.has_paid_portfolio', true)
                ->whereNotNull('vendor_profiles.portfolio_expires_at')
                ->where('vendor_profiles.portfolio_expires_at', '>', $moment);
        })->orWhereExists(function ($subQuery) use ($moment): void {
            $subQuery->selectRaw('1')
                ->from('vendor_fee_exemptions')
                ->whereColumn('vendor_fee_exemptions.vendor_profile_id', 'vendor_profiles.id')
                ->where('vendor_fee_exemptions.fee_type', VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)
                ->whereNull('vendor_fee_exemptions.revoked_at')
                ->where(function ($expiry) use ($moment): void {
                    $expiry->whereNull('vendor_fee_exemptions.expires_at')
                        ->orWhere('vendor_fee_exemptions.expires_at', '>', $moment);
                });
        });
    });
}

public function scopeWithActiveFeeExemption(
    Builder $query,
    ?string $feeType = null,
    ?CarbonInterface $at = null,
): Builder {
    $moment = ($at ?? now())->format('Y-m-d H:i:s');

    return $query->whereExists(function ($subQuery) use ($feeType, $moment): void {
        $subQuery->selectRaw('1')
            ->from('vendor_fee_exemptions')
            ->whereColumn('vendor_fee_exemptions.vendor_profile_id', 'vendor_profiles.id')
            ->whereNull('vendor_fee_exemptions.revoked_at')
            ->when($feeType !== null, fn ($q) => $q->where('vendor_fee_exemptions.fee_type', $feeType))
            ->where(function ($expiry) use ($moment): void {
                $expiry->whereNull('vendor_fee_exemptions.expires_at')
                    ->orWhere('vendor_fee_exemptions.expires_at', '>', $moment);
            });
    });
}
```
- Como `hasActivePaidSubscription()`, `isVerified()`, `canDisplayPublicPortfolio()`, `InstagramOAuthController` e `InstagramSyncService` delegam para `hasActivePaidPortfolio()`, a isenção de `verified_portfolio` integra-se automaticamente sem duplicar lógica.
- Como `scopeVerified()` e `scopeEligibleForInstagramAutoSync()` (usado por `SyncVendorInstagramPortfoliosJob`) partem de `scopeWithActivePaidPortfolio()`, a listagem pública e o job agendado também passam a reconhecer fornecedores isentos automaticamente.

### Matriz de Comportamento por Módulo

| Módulo (`fee_type`) | Regra de Ativação | Valor Gravado | Trava de Segurança | Efeito ao Revogar ou Expirar |
| :--- | :--- | :--- | :--- | :--- |
| **`verified_portfolio`** | Assinatura mensal considerada ativa enquanto a isenção vigorar | Sem geração de pedido pago (`VendorVerificationOrder`) | **OAuth Instagram continua obrigatório** para selo, `@` oficial e sync; checkout bloqueado enquanto isento | Se houver assinatura paga própria vigente (`portfolio_expires_at > now()`), mantém ativo até vencer; senão oculta selo e portfólio sem apagar itens nem vínculo OAuth |
| **`regional_highlight`** | Ativa destaque na praça atendida sem cobrança | `price_paid = 0.00` em `vendor_regional_highlights` | Respeita `BetaShowcaseHighlights` (Spec 16); **teto máximo de 30 dias** a partir de `now()` (limitado a `exemption.expires_at`) | Destaque já ativado vale até `expires_at` gravado; novas ativações/renovações voltam a cobrar valor padrão |
| **`banner_cycle`** | Candidatura e ativação no ciclo regional sem cobrança | `is_fee_exempt = true` em `banner_submissions` (`paid_at = null` quando ativado sob isenção) | Respeita `BetaShowcaseHighlights` (Spec 16), `BannerCycle::HARD_MAX_SLOTS = 5`, lista de espera e aprovação do admin | Candidaturas já ativas permanecem registradas com snapshot `is_fee_exempt = true`; novas candidaturas voltam a seguir cobrança normal |
| **`pinterest_paywall`** | `requiresPinterestPaywallUnlock()` retorna `false` quando o `WeddingVendor` está vinculado ao `VendorProfile` isento | Sem necessidade de `has_paid_pinterest_unlock` | Válido apenas quando `wedding_vendors.vendor_profile_id` está vinculado ao perfil isento | Se o paywall global estiver ligado e não houver `has_paid_pinterest_unlock`, o moodboard volta a exigir desbloqueio |

### Regras Antifraude, Privacidade e Compatibilidade
1. **Spec 17 (Instagram OAuth obrigatório):** isenção em `verified_portfolio` dispensa apenas a assinatura mensal. Fornecedor isento **sem** OAuth do Instagram **não** exibe selo **Verificado**, **não** exibe `@` oficial e **não** exibe portfólio na Vitrine (mantendo **0 queries** em `vendor_portfolio_items`).
2. **Bloqueio de cobrança duplicada:** `VendorVerificationCheckoutModal` e `VendorVerificationService` recusam criar pedido pago (`pix` ou `credit_card`) enquanto o perfil possuir isenção ativa de `verified_portfolio`, exibindo aviso informativo claro em português.
3. **Compatibilidade com Spec 16 (`BetaShowcaseHighlights`):** isenções de `regional_highlight` ou `banner_cycle` **nunca** burlam a flag global `beta.showcase-highlights`. Enquanto a flag estiver desligada, essas seções continuam ocultas e protegidas com `403 Forbidden`.
4. **Anti-abuso em `regional_highlight`:** para impedir que cliques repetidos em *"Renovar +30 dias"* empilhem anos gratuitos antes de uma eventual revogação, quando houver isenção ativa a data limite calculada é `min(now()->addDays(30), $exemption->expires_at ?? now()->addDays(30))`. Se o destaque já estiver nesse teto, a ação informa *"Seu destaque isento já está ativo até o limite atual"* sem estender indefinidamente.
5. **Limite rígido de 5 vagas em `banner_cycle`:** a isenção não fura `BannerCycle::HARD_MAX_SLOTS = 5`, não ignora lista de espera e não pula aprovação do admin. Quando ativada sob isenção, `is_fee_exempt` permanece `true` e `paid_at` permanece `null` para manter distinção financeira clara nos relatórios.
6. **Vínculo explícito no Paywall Pinterest:** `WeddingVendor::requiresPinterestPaywallUnlock()` verifica isenção via `$this->vendorProfile` (`vendor_profile_id`). Fornecedores cadastrados apenas por nome/e-mail sem vínculo com `VendorProfile` seguem a regra padrão até vincularem a conta.
7. **Privacidade pública:** a Vitrine (`/vitrine`, `/vitrine/{slug}`) e o modal público de detalhes **nunca** expõem se um fornecedor é isento nem exibem `reason`.
8. **Expiração automática sem cron & re-concessão segura:** a validade é avaliada em tempo de leitura (`expires_at === null || expires_at > now()`). Ao re-conceder uma isenção para `(vendor_profile_id, fee_type)` cuja linha anterior já expirou naturalmente (`revoked_at IS NULL AND expires_at <= now()`), o serviço primeiro encerra a linha antiga preenchendo `revoked_at = now()` dentro da mesma transação, garantindo conformidade com o índice único parcial `vendor_fee_exemptions_active_unique` e preservando o histórico.

---

## 4. Serviço de Domínio & Integrações nos Módulos (Octane-Safe)

### Novo Serviço `App\Services\VendorFeeExemptionService`
Registrado via `$this->app->scoped(VendorFeeExemptionService::class)` em `AppServiceProvider` (sem propriedades estáticas mutáveis):
- `syncExemptions(VendorProfile $profile, array $feeTypes, ?CarbonInterface $expiresAt, ?string $reason, User $admin): void`
  - Valida `$feeTypes` contra `VendorFeeExemption::FEE_TYPES` (deduplicado) e normaliza `$reason` (`trim`, `null` se vazio, máx. 255 chars).
  - Executa dentro de `DB::transaction()` com `VendorProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail()`.
  - Busca linhas existentes com `whereNull('revoked_at')` sob lock:
    - Para linhas **expiradas naturalmente** (`expires_at !== null && expires_at <= now()`), marca `revoked_at = now()` e `revoked_by_user_id = null` (encerramento natural antes de eventual nova linha, respeitando o índice único parcial).
    - Para linhas **ativas** cujo `fee_type` foi **desmarcado**, marca `revoked_at = now()` e `revoked_by_user_id = $admin->id`.
    - Para linhas **ativas** cujo `fee_type` permanece **marcado**, atualiza `expires_at`, `reason`, `granted_by_user_id = $admin->id` e `granted_at = now()`.
    - Para `fee_type` **novos** (sem linha ativa vigente), cria novo registro em `vendor_fee_exemptions`.
- `revokeAll(VendorProfile $profile, User $admin): int`
  - Dentro de `DB::transaction()` com `lockForUpdate()`, marca `revoked_at = now()` e `revoked_by_user_id = $admin->id` em todas as linhas com `revoked_at IS NULL` desse perfil e retorna a quantidade revogada.

### Integrações nos Serviços, Resolvers e Componentes Existentes
- **`app/Services/VendorHighlightService.php`:**
  - Checar `$lockedProfile->hasFeeExemption(VendorFeeExemption::TYPE_REGIONAL_HIGHLIGHT, $now)` (dentro da transação já protegida por `lockForUpdate()`).
  - Quando isento: `price_paid = 0.00`, `expires_at` limitado ao teto `min($now->copy()->addDays(30), $exemption->expires_at ?? $now->copy()->addDays(30))`.
- **`app/Services/BannerCycleService.php`:**
  - Em `submitVendor()`: gravar `is_fee_exempt = $vendor->hasFeeExemption(VendorFeeExemption::TYPE_BANNER_CYCLE)` na criação (e atualizar na re-submissão caso ainda não esteja ativa).
  - Em `activateSubmission()`: preservar `is_fee_exempt`; quando isento, manter `paid_at = null` (não simular pagamento).
- **`app/Models/WeddingVendor.php`:**
  - Em `requiresPinterestPaywallUnlock(?PlatformSetting $setting = null)`: retornar `false` se `! $activeSetting->paywall_pinterest_inspirations_enabled` **ou** se `$this->has_paid_pinterest_unlock` **ou** se `$this->vendor_profile_id !== null && $this->vendorProfile?->hasFeeExemption(VendorFeeExemption::TYPE_PINTEREST_PAYWALL) === true`.
- **`app/Services/InviteTokenAccessResolver.php`:**
  - Carregar `WeddingVendor::query()->with(['wedding', 'vendorProfile.activeFeeExemptions'])` para evitar N+1 ao avaliar o paywall no acesso por token.
- **`app/Livewire/Wedding/PinterestBoard.php`:**
  - Em `specialtyVendors()`: fazer eager-load condicional de `vendorProfile.activeFeeExemptions` **apenas** quando `PlatformSetting::current()->paywall_pinterest_inspirations_enabled` for `true` (**0 queries extras** em `vendor_fee_exemptions` com o paywall global desligado).
- **`app/Services/VendorVerificationService.php`:**
  - Em `createPixOrder()` e `createCardOrder()`: lançar exceção de domínio clara se `$profile->hasFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)` for `true`, impedindo cobrança duplicada.
- **`app/Livewire/Vendor/VendorShowcase.php` e `app/Livewire/Vendor/VendorDetailModal.php`:**
  - Incluir `activeFeeExemptions` no eager-load de fornecedores exibidos para que `hasActivePaidPortfolio()` / `isVerified()` não disparem N+1 por card nem no modal.
  - Garantir que `vendor_portfolio_items` continue com **0 queries** para fornecedores não verificados (incluindo isentos sem OAuth).

---

## 5. Interface Admin Dedicada (`/admin/fornecedores`), `ModalHost` & Ajustes de UI

### Rota & Navegação Administrativa
- **Rota em `routes/web.php`:**
  ```php
  Route::get('/admin/fornecedores', VendorFeeExemptions::class)
      ->middleware(EnsureUserIsAdmin::class)
      ->name('admin.vendors.exemptions');
  ```
- **Novo Componente Blade `<x-admin.nav-tabs />`:**
  - Arquivo: `resources/views/components/admin/nav-tabs.blade.php`.
  - Renderiza abas compactas (`Configurações Globais` / `Fornecedores & Isenções`) no topo de `/admin/configuracoes` e `/admin/fornecedores`, facilitando troca rápida no mobile sem estourar a bottom bar fixa de 5 itens.
- **Sidebar desktop (`resources/views/components/layouts/nav-items.blade.php`):**
  - Adicionar link **Fornecedores & Isenções** (`route('admin.vendors.exemptions')`, `match: 'admin.vendors.*'`, `wire:navigate`) apenas na variante `sidebar` para `isAdmin()`, preservando intacta a grade mobile de 5 itens.

### Página `App\Livewire\Admin\VendorFeeExemptions`
- Arquivos:
  - `app/Livewire/Admin/VendorFeeExemptions.php`
  - `resources/views/livewire/admin/vendor-fee-exemptions.blade.php`
- **KPIs isolados em `@island(name: 'exemptions-summary')`** (com `#[Computed]` e `tabular-nums`):
  - Total de fornecedores
  - Fornecedores com isenção ativa
  - Isentos de Perfil Verificado
  - Expirando nos próximos 7 dias
- **Filtros:**
  - Busca textual (`search`): nome comercial, nome do responsável, e-mail ou cidade (`ILIKE`).
  - Status (`statusFilter`): `'all' | 'exempt' | 'non_exempt' | 'expiring_soon'`.
  - Módulo (`feeTypeFilter`): `'all'` + os 4 tipos de `VendorFeeExemption::FEE_TYPES`.
- **Listagem mobile-first paginada (`15/página`):**
  - Cards na paleta **Terracota & Areia** (`#FFFFFF`, borda `#EAE0DA`, fundo `#FBF9F7`, botões `min-h-[44px]`/`min-h-[48px]`, números `tabular-nums`), sem tabela horizontal larga no celular.
  - Cada card exibe: nome comercial, responsável/e-mail, cidade/UF, badges dos módulos isentos ativos, validade (*"Permanente"* ou *"Até DD/MM/AAAA"*), motivo interno (quando houver) e último admin que concedeu.
  - Eager-load de `['user', 'activeFeeExemptions.grantedBy']` (0 N+1).
- **Ações:**
  - **Gerenciar Isenções:** dispara via Alpine.js `$dispatch('open-modal', { modal: 'admin.vendor-fee-exemption', title: 'Gerenciar Isenções de Taxas', params: { vendorProfileId: $vendor->id }, maxWidth: 'lg' })`.
  - **Revogar Todas:** visível quando há isenção ativa; pede confirmação e chama `VendorFeeExemptionService::revokeAll()`, disparando toast global.
- **Reatividade Livewire 4:**
  - Escuta `#[On('vendor-fee-exemptions-updated')]` para invalidar computed properties, recarregar a página e chamar `$this->renderIsland('exemptions-summary')`.
  - Feedback exclusivo via toast global (`$this->dispatch('toast', message: ...)`), sem `public string $statusMessage`.

### Modal Sob Demanda via `<livewire:ui.modal-host />`
- Registrar `'admin.vendor-fee-exemption' => VendorFeeExemptionModal::class` em `ModalHost::ALLOWED_MODALS`.
- Arquivos:
  - `app/Livewire/Admin/Modals/VendorFeeExemptionModal.php`
  - `resources/views/livewire/admin/modals/vendor-fee-exemption-modal.blade.php`
- **Regras Livewire 4 & Octane:**
  - `abort_unless(Auth::user()?->isAdmin(), 403)` em `mount()` e em toda action mutadora.
  - Propriedades `public` mínimas:
    - `#[Locked] public int $vendorProfileId = 0;`
    - `public array $selectedFeeTypes = [];`
    - `public string $expiresAt = '';` (`Y-m-d` opcional; vazio = permanente)
    - `public string $reason = '';`
  - **Proibido** guardar Eloquent `Model` ou `Collection` em propriedades `public`.
  - `#[Computed] public function vendorProfile(): VendorProfile` e `#[Computed] public function recentHistory(): Collection` (últimos 10 registros de auditoria com `grantedBy` e `revokedBy`), carregados **exclusivamente** enquanto o modal está aberto (0 queries na página-pai).
  - Ao salvar, converte `$expiresAt` preenchido para `Carbon::parse($expiresAt)->endOfDay()`, chama `VendorFeeExemptionService::syncExemptions()`, dispara `vendor-fee-exemptions-updated`, `toast` e `close-modal`.
- **Interatividade no cliente (Alpine.js, zero round-trip Livewire):**
  - Atalho *"Isentar de todas / Desmarcar todas"* manipulando os checkboxes ligados a `selectedFeeTypes`.
  - Atalhos rápidos de validade: `Permanente`, `+30 dias`, `+90 dias` e `+1 ano` preenchendo o campo de data.

### Ajustes Pontuais nas Views Existentes
- **`VendorPortfolioTab` (`vendor-portfolio-tab.blade.php`):** quando houver isenção ativa de `verified_portfolio`, o Passo 1 exibe badge `#5A8F7B` *"Isento de cobrança pelo administrador"* (com *"Permanente"* ou *"Válido até DD/MM/AAAA"*), ocultando o botão de checkout pago e mantendo o Passo 2 (OAuth Instagram) em destaque.
- **`VendorRegionalHighlightsSection` (`vendor-regional-highlights-section.blade.php`):** quando isento de `regional_highlight`, exibe `R$ 0,00 (Isento)` nos cards de praça e informa quando o destaque já está no teto gratuito.
- **`VendorBannerCyclesSection` (`vendor-banner-cycles-section.blade.php`):** quando isento de `banner_cycle`, exibe `R$ 0,00 (Isento)` no resumo do ciclo (mantendo o aviso das 5 vagas e lista de espera).
- **`UserPanel` (`user-panel.blade.php`):** refletir status isento de forma discreta no card de visão geral do fornecedor quando aplicável.
- **`Admin\BannerCyclesManager` (`banner-cycles-manager.blade.php`):** exibir badge *"Isento de taxa"* ao lado de candidaturas com `is_fee_exempt === true`.
- **`resources/views/livewire/wedding/pinterest-board.blade.php`:** quando o paywall global estiver ligado e o fornecedor vinculado for isento, exibir status *"Isento pelo administrador"* em vez de *"Paywall ativo para desbloqueio"*.

---

## 6. Organização dos Testes Automatizados & Regressão de Queries

Seguindo `AGENTS.md`, os testes ficam organizados por módulo de domínio (sem criar arquivo por spec):

- **`tests/Feature/Admin/VendorFeeExemptionsTest.php`** *(novo no módulo `Admin`)*:
  - Bloqueio `403` em `/admin/fornecedores` e no modal `admin.vendor-fee-exemption` para visitantes, noivos e fornecedores.
  - Concessão granular por módulo e em lote (todas as 4 taxas), validade permanente (`expires_at = null`) e validade com data (`endOfDay()`).
  - Expiração automática sem cron (`Carbon::setTestNow()`): volta a constar como não isento após `expires_at`.
  - Revogação individual e `revokeAll()` preservando histórico (`revoked_at` e `revoked_by_user_id`).
  - Re-concessão após expiração natural encerra a linha expirada antes de inserir nova, sem violar `vendor_fee_exemptions_active_unique`.
  - Busca textual, filtros (`exempt`, `non_exempt`, `expiring_soon`, `feeTypeFilter`) e paginação.
  - **Regressão `DB::listen()`:** abrir/fechar `admin.vendor-fee-exemption` via `ModalHost` causa **0 re-queries** na página-pai `VendorFeeExemptions`.
- **`tests/Feature/Vendor/VendorPortfolioTest.php`** *(ampliar)*:
  - Isenção `verified_portfolio` libera início do fluxo OAuth Instagram e sync de feed (incluindo `SyncVendorInstagramPortfoliosJob`) sem assinatura paga.
  - Revogar/expirar isenção mantém perfil ativo caso haja assinatura paga própria vigente (`portfolio_expires_at > now()`); sem assinatura, oculta selo/portfólio preservando itens importados e vínculo OAuth.
- **`tests/Feature/Vendor/VendorVerificationCheckoutTest.php`** *(ampliar, criado na Spec 17)*:
  - `VendorVerificationService` e `VendorVerificationCheckoutModal` recusam criar cobrança quando há isenção ativa de `verified_portfolio`.
- **`tests/Feature/Vendor/BannerCyclesAndMonetizationTest.php`** *(ampliar)*:
  - `regional_highlight` isento ativa com `price_paid = 0.00`, respeita teto de 30 dias (limitado a `exemption.expires_at`), impede empilhamento infinito e continua bloqueado (`403`) com `BetaShowcaseHighlights` desligada.
  - `banner_cycle` isento grava `is_fee_exempt = true`, mantém `paid_at = null` ao ativar, respeita `HARD_MAX_SLOTS = 5`, lista de espera e `BetaShowcaseHighlights`.
- **`tests/Feature/Showcase/VendorShowcaseTest.php`** *(ampliar)*:
  - Fornecedor isento de `verified_portfolio` **sem** OAuth não exibe selo Verificado nem portfólio (**0 queries** em `vendor_portfolio_items`).
  - Fornecedor isento **com** OAuth exibe selo e portfólio sem vazar texto de *"isento"* ou `reason` no HTML público.
  - **Regressão `DB::listen()`:** listagem da vitrine não executa N+1 em `vendor_fee_exemptions`.
- **`tests/Feature/Wedding/PinterestInspirationsTest.php`** *(ampliar)*:
  - Com paywall global ligado, fornecedor vinculado isento de `pinterest_paywall` acessa o moodboard sem `has_paid_pinterest_unlock`; fornecedor não vinculado continua bloqueado.
  - **Regressão `DB::listen()`:** com paywall global desligado, `PinterestBoard` executa **0 queries** em `vendor_fee_exemptions`.

### Comandos de Verificação (100% Docker)
```bash
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan test --filter="VendorFeeExemptions|VendorPortfolio|VendorVerification|BannerCyclesAndMonetization|VendorShowcase|PinterestInspirations"
docker compose exec -T app php artisan test
docker compose exec -T app ./vendor/bin/pint --test
docker compose exec -T vite npm run build
```

---

## 7. Critérios de Aceite
- [x] Migrations criam `vendor_fee_exemptions` com índice único parcial `(vendor_profile_id, fee_type) WHERE revoked_at IS NULL` e adicionam `banner_submissions.is_fee_exempt`.
- [x] Admin gerencia isenções em `/admin/fornecedores` (sidebar desktop + `<x-admin.nav-tabs />`) com busca, filtros, paginação, KPIs em `@island`, motivo interno e modal sob demanda `admin.vendor-fee-exemption` via `ModalHost` (`403` para não-admins).
- [x] Modal oferece seleção granular dos 4 módulos, atalho Alpine.js *"Isentar de todas / Desmarcar todas"*, prazos rápidos (`Permanente`, `+30 dias`, `+90 dias`, `+1 ano`) e histórico recente de auditoria via `#[Computed]`.
- [x] Isenção de `verified_portfolio` dispensa apenas a assinatura mensal: continua exigindo OAuth do Instagram (Spec 17), bloqueia cobrança duplicada no checkout e preserva assinatura paga própria em caso de revogação.
- [x] Isenções de `regional_highlight` e `banner_cycle` respeitam `BetaShowcaseHighlights` (Spec 16), teto anti-abuso de 30 dias em destaque (`price_paid = 0.00`), limite rígido de 5 vagas e snapshot `is_fee_exempt = true` (`paid_at = null`) no banner.
- [x] Isenção de `pinterest_paywall` libera automaticamente o moodboard para `WeddingVendor` vinculado mesmo com paywall global ligado, executando 0 queries extras quando o paywall está desligado.
- [x] Vitrine pública (`/vitrine`, `/vitrine/{slug}`) nunca expõe status de isenção nem `reason`, mantém 0 queries em `vendor_portfolio_items` para não verificados e não possui N+1 em `vendor_fee_exemptions`.
- [x] Suíte de testes (`VendorFeeExemptionsTest` e módulos integrados), Pint e build Vite passam sem erros no ambiente Docker.
