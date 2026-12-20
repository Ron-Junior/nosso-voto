# Spec 17 — Fornecedor Verificado: Instagram OAuth, Portfólio Exclusivo e Checkout Mensal

- **Status:** Em planejamento (`ativas`)
- **Dependências:** [07-fornecedor-portfolio-pago-e-sync-instagram](../arquivadas/07-fornecedor-portfolio-pago-e-sync-instagram.md), [12-checkout-cartao-parcelamento-e-gateway-real](../arquivadas/12-checkout-cartao-parcelamento-e-gateway-real.md)

## 1. Objetivo
Unificar e evoluir o atual módulo de **Portfólio Pago** (Spec 07) em um único produto pago mensal chamado **Perfil Verificado** para fornecedores.

Com esta entrega:
- O fornecedor exibe o **selo Verificado**, o **`@` oficial autenticado** e a **galeria de portfólio** na Vitrine pública (`/vitrine` e `/vitrine/{slug}`) **exclusivamente** quando possuir:
  1. **assinatura mensal paga ativa (30 dias)**; **E**
  2. **conta do Instagram verificada via OAuth oficial** (Meta Graph / Instagram).
- A ativação instantânea em 1 clique existente em `VendorPortfolioTab::activatePaidPortfolio()` é substituída por um **checkout mensal real via Mercado Pago** (**Pix QR Code** + **Cartão de Crédito 1x à vista PCI-safe**), mantendo **driver simulado** configurável para desenvolvimento local e testes automatizados.
- Após a verificação OAuth inicial, mesmo que o *access token* do Instagram expire posteriormente (ex.: após 60 dias), o fornecedor **mantém o selo Verificado e o portfólio já sincronizado visíveis** até o fim do período pago — apenas o disparo de novas sincronizações exige reconexão OAuth.
- As colunas existentes (`vendor_profiles.has_paid_portfolio`, `vendor_profiles.portfolio_expires_at` e `platform_settings.portfolio_monthly_price`) são preservadas para 100% de retrocompatibilidade com migrations, factories, seeders e com a **Spec 16** ([16-feature-flag-beta-banner-e-destaque-vitrine](16-feature-flag-beta-banner-e-destaque-vitrine.md)).

---

## 2. Modelagem de Banco (PostgreSQL 18)

### Migration 1 — Alteração em `vendor_profiles`
Adicionar metadados de identidade verificada do Instagram e trava antifraude de unicidade:
- `instagram_verified_at` (`timestamp`, `nullable`, `index`) — momento em que a titularidade da conta Instagram foi comprovada via OAuth.
- `instagram_verified_username` (`string(100)`, `nullable`) — `@` oficial retornado exclusivamente pelo endpoint `/me?fields=id,username` no fluxo OAuth (protegido contra spoofing via edição manual no modal de perfil).
- **Índice único parcial no PostgreSQL 18** (impede que dois fornecedores diferentes vinculem/verifiquem a mesma conta do Instagram):
  ```sql
  CREATE UNIQUE INDEX vendor_profiles_instagram_user_id_unique
  ON vendor_profiles (instagram_user_id)
  WHERE instagram_user_id IS NOT NULL AND instagram_user_id <> '';
  ```
- **Backfill seguro na migration:** para perfis legados que já possuam `instagram_user_id` preenchido (sem duplicidade), popular `instagram_verified_at` com `instagram_last_synced_at ?? now()` e `instagram_verified_username` com `instagram` normalizado com `@`. Caso existam `instagram_user_id` duplicados na base legada, preservar apenas o perfil mais antigo/ativo com o vínculo e limpar o ID duplicado nos demais antes de criar o índice único parcial.

### Migration 2 — Nova tabela `vendor_verification_orders`
Registra cada contratação ou renovação mensal (30 dias) com trilha de auditoria para Pix e Cartão:
- `id` (PK)
- `vendor_profile_id` (FK `vendor_profiles`, `cascadeOnDelete`)
- `user_id` (FK `users`, `cascadeOnDelete`)
- `plan_days` (`unsignedSmallInteger`, default `30`)
- `amount` (`decimal(10, 2)`) — snapshot de `platform_settings.portfolio_monthly_price` no momento da criação do pedido
- `payment_method` (`string(20)`) — `'pix' | 'credit_card'`
- `status` (`string(20)`, default `'pending'`, `index`) — `'pending' | 'paid' | 'failed' | 'expired' | 'cancelled'`
- `gateway_provider` (`string(40)`, default `'mercadopago'`) — `'mercadopago' | 'simulated'`
- `gateway_transaction_id` (`string(120)`, `nullable`, `unique`)
- `gateway_status` (`string(60)`, `nullable`)
- `gateway_status_detail` (`string(120)`, `nullable`)
- `pix_qr_code` (`text`, `nullable`)
- `pix_qr_code_base64` (`text`, `nullable`)
- `pix_expires_at` (`timestamp`, `nullable`)
- `card_brand` (`string(40)`, `nullable`)
- `card_last_four` (`string(4)`, `nullable`)
- `payer_email` (`string(255)`, `nullable`)
- `period_starts_at` (`timestamp`, `nullable`)
- `period_ends_at` (`timestamp`, `nullable`)
- `paid_at` (`timestamp`, `nullable`)
- `timestamps`
- Índice composto: `['vendor_profile_id', 'status', 'created_at']`.

### Model `App\Models\VendorVerificationOrder`
- Constantes de status (`STATUS_PENDING`, `STATUS_PAID`, `STATUS_FAILED`, `STATUS_EXPIRED`, `STATUS_CANCELLED`), método (`METHOD_PIX`, `METHOD_CREDIT_CARD`) e provedor (`PROVIDER_MERCADOPAGO`, `PROVIDER_SIMULATED`).
- Relacionamentos `vendorProfile()` e `user()`.
- Helpers `isPending()`, `isPaid()`, `isFailed()`, `statusLabel()` e `paymentMethodLabel()`.
- `#[Hidden(['pix_qr_code_base64'])]` opcional na serialização pública; casts explícitos (`amount` → `decimal:2`, `plan_days` → `integer`, timestamps → `datetime`).

---

## 3. Regras de Negócio & Ciclo de Vida da Verificação

### Fonte Única de Verdade em `App\Models\VendorProfile`
Adicionar `$fillable` e casts para `instagram_verified_at` (`datetime`) e `instagram_verified_username` (`string`), além dos métodos de domínio:
```php
public function hasActivePaidSubscription(?CarbonInterface $at = null): bool
{
    return $this->hasActivePaidPortfolio($at);
}

public function hasVerifiedInstagram(): bool
{
    return filled($this->instagram_user_id) && $this->instagram_verified_at !== null;
}

public function isVerified(?CarbonInterface $at = null): bool
{
    return $this->hasActivePaidSubscription($at) && $this->hasVerifiedInstagram();
}

public function canDisplayPublicPortfolio(?CarbonInterface $at = null): bool
{
    return $this->isVerified($at);
}

public function officialInstagramHandle(): ?string
{
    if (! $this->hasVerifiedInstagram() || blank($this->instagram_verified_username)) {
        return null;
    }

    return '@'.ltrim(trim((string) $this->instagram_verified_username), '@');
}

public function instagramProfileUrl(): ?string
{
    $handle = $this->officialInstagramHandle();

    if ($handle === null) {
        return null;
    }

    return 'https://www.instagram.com/'.ltrim($handle, '@').'/';
}

public function scopeVerified(Builder $query, ?CarbonInterface $at = null): Builder
{
    return $query
        ->withActivePaidPortfolio($at)
        ->whereNotNull('vendor_profiles.instagram_user_id')
        ->where('vendor_profiles.instagram_user_id', '<>', '')
        ->whereNotNull('vendor_profiles.instagram_verified_at');
}
```
- `hasConnectedInstagram(?CarbonInterface $at = null)` **mantém** a validação de `instagram_token_expires_at > now()`, pois controla exclusivamente permissão de chamada à Graph API (`Sincronizar Feed Agora` e `SyncVendorInstagramPortfoliosJob`).
- `hasVerifiedInstagram()` **não** depende de `instagram_token_expires_at`, garantindo que o selo e o portfólio permaneçam ativos até o fim dos 30 dias pagos mesmo após expiração do token.

### Matriz de Estados e Ciclo de Vida

| Estado | Assinatura (30d) | OAuth Instagram | Token IG | Selo Verificado | `@` Oficial | Portfólio na Vitrine | Sync do Feed |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **Gratuito** | Inativa | Não conectado | — | Oculto | Oculto | Oculto (0 queries) | Bloqueado |
| **Pago sem OAuth** | Ativa | Pendente | — | Oculto | Oculto | Oculto (0 queries) | Bloqueado (painel destaca 1 passo restante) |
| **Verificado Completo** | Ativa | Verificado | Válido | **Visível** | **Visível** | **Visível** | Liberado |
| **Token IG Expirado** | Ativa | Verificado | Expirado | **Visível** | **Visível** | **Visível** | Pede reconexão OAuth (sem perder selo) |
| **Assinatura Expirada** | Expirada | Preservado | Qualquer | Oculto | Oculto | Oculto (itens preservados) | Bloqueado até renovar |
| **Desconexão Manual** | Preservada | Removido | Removido | Oculto | Oculto | Oculto (itens preservados) | Bloqueado até reconectar |

### Regras Antifraude & Exceções
1. **Unicidade de Conta Instagram:** em `InstagramSyncService::connectAccountFromCode()`, validar antes de salvar se já existe outro `VendorProfile` (`id != $profile->id`) com o mesmo `instagram_user_id`. Caso exista, abortar com mensagem clara em português (*"Esta conta do Instagram já está verificada em outro perfil profissional."*) e não vincular.
2. **Integridade do `@` Oficial:** `instagram_verified_username` é gravado exclusivamente a partir do retorno oficial OAuth (`/me?fields=id,username`) — ou do modo simulado em dev/testes. Alterações manuais no campo `instagram` via `VendorProfileModal` **nunca** modificam `instagram_verified_username` nem `instagram_verified_at`.
3. **Desconexão Manual (`disconnectProfile()`):** limpa `instagram_user_id`, `instagram_access_token`, `instagram_token_expires_at`, `instagram_verified_at` e `instagram_verified_username`, mantendo `vendor_portfolio_items` e a assinatura paga intactos. A UI exibe confirmação explícita avisando que desconectar oculta o selo Verificado e o portfólio da Vitrine até reconectar.
4. **Expiração da Assinatura:** ao vencer `portfolio_expires_at <= now()`, selo e portfólio deixam de aparecer na Vitrine imediatamente, sem apagar itens sincronizados nem o vínculo OAuth. Ao renovar o pagamento, ambos voltam a ficar visíveis na hora sem precisar refazer OAuth.
5. **Preço Zero (`R$ 0,00`):** se o administrador configurar `platform_settings.portfolio_monthly_price = 0.00`, a criação do pedido registra um `VendorVerificationOrder` com `amount = 0.00`, `status = 'paid'`, `gateway_provider = 'simulated'` e estende a assinatura por 30 dias imediatamente sem acionar gateway externo.
6. **Compatibilidade com Spec 16 (`BetaShowcaseHighlights`):** o Perfil Verificado e seu Portfólio Exclusivo **não** ficam bloqueados pela flag `beta.showcase-highlights`; continuam operando normalmente na Vitrine orgânica mesmo quando Banner Principal e Destaque Regional estão ocultos.

---

## 4. Checkout Mensal, Gateway Mercado Pago & Webhook Unificado

### Configuração (`config/services.php`, `.env.example`, `phpunit.xml`)
- Adicionar chave sob `services.payments`:
  ```php
  'vendor_billing_driver' => env('VENDOR_BILLING_GATEWAY_DRIVER', env('GIFTS_GATEWAY_DRIVER', 'simulated')),
  ```
- Reutiliza integralmente as credenciais `MERCADOPAGO_PUBLIC_KEY`, `MERCADOPAGO_ACCESS_TOKEN`, `MERCADOPAGO_WEBHOOK_SECRET`, `MERCADOPAGO_API_BASE_URL` e `MERCADOPAGO_API_TIMEOUT` configuradas na Spec 12.

### Serviço de Domínio `App\Services\VendorVerificationService` (Octane-safe)
Registrado via `$this->app->scoped(VendorVerificationService::class)` em `AppServiceProvider` (sem propriedades estáticas mutáveis):
- `createPixOrder(VendorProfile $profile, User $user, array $payerData = []): VendorVerificationOrder`
  - Cria pedido `pending` com snapshot de `platform_settings.portfolio_monthly_price` e `plan_days = 30`.
  - Se `amount <= 0`, confirma imediatamente via `confirmOrder()`.
  - Caso contrário, aciona gateway (`mercadopago` ou `simulated`) enviando `external_reference: "vendor_verification:{$order->id}"` e `X-Idempotency-Key: "nossovoto-vendor-verif-pix-{$order->id}"`.
- `createCardOrder(VendorProfile $profile, User $user, array $cardPayload): VendorVerificationOrder`
  - Cobrança **1x à vista** e **PCI-safe**: exige `card_token` (rejeita strings numéricas de 13–19 dígitos), CPF válido (`CpfValidator::isValid`) e e-mail válido.
  - Envia `external_reference: "vendor_verification:{$order->id}"`, `installments: 1` e `X-Idempotency-Key: "nossovoto-vendor-verif-card-{$order->id}"`.
  - Se o gateway retornar aprovado de imediato, chama `confirmOrder()`.
- `refreshOrderStatus(VendorVerificationOrder $order): VendorVerificationOrder`
  - Consulta `fetchPaymentStatus($order->gateway_transaction_id)` e aplica o resultado via `applyPaymentResult()`.
- `applyPaymentResult(VendorVerificationOrder $order, PaymentResult $result): VendorVerificationOrder`
  - Mapeia status `approved` → `confirmOrder()`, `rejected`/`cancelled`/`failed` → marca pedido como `failed` com `gateway_status`/`gateway_status_detail`, ou mantém `pending`.
- `confirmOrder(VendorVerificationOrder $order): VendorVerificationOrder`
  - Executa dentro de `DB::transaction()` com `lockForUpdate()` em `vendor_verification_orders` e `vendor_profiles`.
  - **Idempotente:** se `$order->status === 'paid'`, retorna sem somar novos 30 dias.
  - Calcula `period_starts_at` = `portfolio_expires_at` (se ativa e futura) ou `now()` (se nova/expirada) e `period_ends_at = period_starts_at->copy()->addDays($order->plan_days)`.
  - Atualiza `vendor_profiles.has_paid_portfolio = true` e `portfolio_expires_at = period_ends_at`.

### Extensão de Gateways (Reuso da Spec 12)
- Estender `MercadoPagoPaymentGateway` e `SimulatedPaymentGateway` (ou extrair interface `VendorBillingGatewayInterface` / métodos `createVendorVerificationPixPayment` e `createVendorVerificationCardPayment`) compartilhando `parsePaymentResponse`, validação HMAC, tradução de erros (`PaymentStatusMessageTranslator`) e timeout configurados.
- Em `SimulatedPaymentGateway`, suportar geração de Pix payload simulado e aprovação de cartão via token simulado (com cenário de recusa para QA/testes).

### Webhook Unificado (`App\Http\Controllers\Api\PaymentWebhookController`)
- Reutiliza integralmente a rota existente `POST /api/v1/webhooks/payments/{provider}` e a validação HMAC `x-signature` do Mercado Pago.
- Ordem de roteamento antes do fluxo de `GiftPurchase`:
  1. Se `external_reference` começar com `vendor_verification:` (extraindo o ID numérico) **OU** se `gateway_transaction_id` pertencer a um registro em `vendor_verification_orders`, delegar para `VendorVerificationService::applyPaymentResult()`.
  2. Caso contrário, manter 100% intacto o fluxo atual de `GiftPurchase` (Spec 12).
- Retornar `200 OK` de forma idempotente em reentregas de webhooks já pagos.

---

## 5. Interface Livewire 4, Blade, Mobile-First & Octane

### Novo Componente Blade `<x-vendor.verified-badge />`
- Arquivo: `resources/views/components/vendor/verified-badge.blade.php`.
- Visual discreto na paleta **Terracota & Areia**: fundo `#EBF3F0`, texto e ícone `#5A8F7B` (`min-h` confortável, tipografia compacta).
- Props: `handle` (`?string`, default `null`), `url` (`?string`, default `null`), `size` (`'xs' | 'sm'`, default `'xs'`).
- Quando `url` é informado, renderiza o `@` oficial como link seguro (`target="_blank" rel="noopener noreferrer"`).

### Novo Modal Sob Demanda via `<livewire:ui.modal-host />`
- Registrar `'vendor.verification-checkout' => VendorVerificationCheckoutModal::class` em `ModalHost::ALLOWED_MODALS`.
- Arquivo: `app/Livewire/Vendor/Modals/VendorVerificationCheckoutModal.php` + `resources/views/livewire/vendor/modals/vendor-verification-checkout-modal.blade.php`.
- **Regras Livewire 4 & Octane:**
  - Propriedades `public` mínimas: apenas `$activeOrderId` (`?int`), `$paymentMethod` (`'pix' | 'credit_card'`), `$payerEmail`, `$payerCpf`, e metadados não sensíveis do Brick/token (`$cardToken`, `$paymentMethodId`, `$issuerId`, `$cardBrand`, `$cardLastFour`). **Proibido** armazenar Eloquent `Model`, `Collection` ou `pix_qr_code_base64` em propriedades `public`.
  - Carregar o pedido ativo e seus dados de QR Code exclusivamente via `#[Computed] public function activeOrder(): ?VendorVerificationOrder`.
  - Resolver `VendorProfile` server-side via `Auth::user()` (nunca confiar em IDs de perfil passados em `$params`).
  - Alternância de abas **Pix / Cartão (1x)** via **Alpine.js** (zero round-trip Livewire para trocar aba) + botão *"Copiar código Pix"* no cliente.
  - Botão *"Já paguei, verificar status"* (`refreshOrderStatus()`) e, exclusivamente quando `vendorBillingDriver === 'simulated'`, botão *"Simular Pagamento Aprovado"* para facilitar dev/QA.
  - Ao confirmar pagamento: disparar `$this->dispatch('vendor-verification-updated')`, `$this->dispatch('toast', message: ...)` e `$this->dispatch('close-modal')`.
  - Alvos de toque `min-h-[44px]`/`min-h-[48px]` e valores com `tabular-nums`.

### Atualizações em Componentes Existentes
- **`app/Livewire/Vendor/VendorPortfolioTab.php` & `resources/views/livewire/vendor/vendor-portfolio-tab.blade.php`:**
  - Ouvir `#[On('vendor-verification-updated')]` para recarregar `vendorProfile` e `recentOrders`.
  - Substituir a ativação direta em `activatePaidPortfolio()` pelo disparo do modal `$dispatch('open-modal', { modal: 'vendor.verification-checkout', title: 'Assinar Perfil Verificado', maxWidth: 'lg' })`.
  - Exibir checklist visual em 2 passos claros:
    1. **Assinatura Verificada (R$ XX,XX / 30 dias)** — status (`Ativa até DD/MM/AAAA`, `Expirada` ou `Não assinada`) + botão *Assinar / Renovar Perfil Verificado*.
    2. **Verificação Instagram (OAuth)** — status (`Verificado • @oficial`, `Token expirado — selo ativo, reconecte para sincronizar` ou `Aguardando conexão`) + botões *Conectar Instagram*, *Sincronizar Feed Agora*, *Reconectar* e *Desconectar Instagram* (com confirmação explícita do impacto no selo e portfólio).
  - Exibir bloco compacto **Histórico de Pagamentos** (últimos pedidos via `#[Computed]`, paginado ou limitado aos 10 mais recentes).
- **`app/Livewire/Dashboard/UserPanel.php` & `resources/views/livewire/dashboard/user-panel.blade.php`:**
  - Exibir `<x-vendor.verified-badge />` no cabeçalho quando `$vendorProfile->isVerified()`.
  - Renomear aba **Portfólio & Instagram** para **Verificado & Portfólio** (mantendo `?aba=portfolio` para retrocompatibilidade).
  - Atualizar card da aba `overview` para **Perfil Verificado & Portfólio** (mantendo total compatibilidade com o estado ligado/desligado da Spec 16).
- **`app/Livewire/Vendor/VendorShowcase.php`, `resources/views/components/vendor/showcase-card.blade.php` & `app/Livewire/Vendor/VendorDetailModal.php` (+ blade):**
  - Substituir checagens de `hasActivePaidPortfolio()` para exibição pública por `$vendor->isVerified()` (tanto na busca em lote `portfolioPreviewsByVendorId()` quanto no `loadMissing('visiblePortfolioItems')` do modal).
  - Quando `! $vendor->isVerified()`, executar **zero queries** em `vendor_portfolio_items`.
  - Exibir `<x-vendor.verified-badge />` no card da vitrine e no modal de detalhes (no modal, com link clicável para o Instagram oficial).
- **`app/Livewire/Vendor/VendorProfileModal.php`:**
  - Garantir que editar o campo manual `instagram` não sobrescreva `instagram_verified_username` nem `instagram_verified_at`.
- **`resources/views/livewire/admin/platform-settings.blade.php`:**
  - Atualizar rótulo de `portfolio_monthly_price` para **Perfil Verificado & Portfólio Mensal (R$)** com texto auxiliar explicando que o valor vale para 30 dias de selo + portfólio exclusivo.
- **`resources/views/welcome.blade.php`:**
  - Na seção `#fornecedores`, atualizar o item de portfólio para **Perfil Verificado com Instagram & Portfólio** (compatível com os dois estados da Spec 16).

---

## 6. Organização dos Testes Automatizados & Regressão de Queries

Seguindo `AGENTS.md`, os testes devem ser organizados por módulo de domínio (sem criar arquivo de teste por spec):
- **`tests/Feature/Vendor/VendorPortfolioTest.php`** (ampliar):
  - Fluxo OAuth grava `instagram_verified_at`, `instagram_verified_username` e mantém selo mesmo após `instagram_token_expires_at` estar no passado (bloqueando apenas novo `syncProfile()` até reconectar).
  - Bloqueio antifraude ao tentar conectar o mesmo `instagram_user_id` em um segundo `VendorProfile`.
  - Editar campo manual `instagram` no `VendorProfileModal` não altera `instagram_verified_username` nem concede verificação.
  - Desconexão manual limpa `instagram_user_id`, `instagram_verified_at`, `instagram_verified_username` e tokens, preservando `vendor_portfolio_items` e a assinatura paga.
  - Assinatura expirada oculta selo e portfólio sem apagar dados; renovação restaura imediatamente.
- **`tests/Feature/Vendor/VendorVerificationCheckoutTest.php`** (novo no módulo `Vendor`):
  - Criação de pedido Pix e Cartão 1x (driver `simulated` + `Http::fake()` no fluxo `mercadopago` validando `external_reference`, `X-Idempotency-Key` e `installments: 1`).
  - Validação PCI-safe rejeitando PAN cru (13–19 dígitos), CPF inválido e e-mail inválido.
  - Webhook `/api/v1/webhooks/payments/mercadopago` com assinatura HMAC válida: roteia corretamente para `vendor_verification_orders` (sem afetar `GiftPurchase`), confirma pagamento de forma **idempotente** e estende `portfolio_expires_at` cumulativamente (+30 dias).
  - Preço `R$ 0,00` aprova imediatamente registrando pedido auditado.
  - Regressão com `DB::listen()`: abrir/fechar `vendor.verification-checkout` via `ModalHost` causa **0 re-queries** na listagem/página-pai.
- **`tests/Feature/Showcase/VendorShowcaseTest.php`** (ampliar):
  - Fornecedor pago sem OAuth **não** exibe selo nem portfólio.
  - Fornecedor com OAuth sem pagamento ativo **não** exibe selo nem portfólio.
  - Fornecedor verificado exibe selo `<x-vendor.verified-badge />`, `@` oficial clicável no modal e galeria de portfólio (incluindo quando o token IG expirou durante o período pago).
  - Regressão com `DB::listen()`: página com fornecedores não verificados (incluindo pagos sem OAuth e conectados expirados) executa **0 queries** em `vendor_portfolio_items`.

### Comandos de Verificação (100% Docker)
```bash
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan test --filter="VendorPortfolio|VendorVerification|VendorShowcase|PaymentWebhook|PlatformSettings"
docker compose exec -T app php artisan test
docker compose exec -T app ./vendor/bin/pint --test
docker compose exec -T vite npm run build
```

---

## 7. Critérios de Aceite
- [ ] Migrations adicionam `instagram_verified_at`, `instagram_verified_username`, índice único parcial em `vendor_profiles.instagram_user_id` (com backfill seguro) e criam `vendor_verification_orders`.
- [ ] Apenas fornecedores com `hasActivePaidSubscription() === true` **E** `hasVerifiedInstagram() === true` exibem selo **Verificado**, `@` oficial e galeria de portfólio em `/vitrine` e `/vitrine/{slug}` (0 queries em `vendor_portfolio_items` para não verificados).
- [ ] Expiração do token do Instagram durante período pago mantém selo e portfólio visíveis até `portfolio_expires_at`, exigindo reconexão apenas para ressincronizar novas mídias.
- [ ] Não é possível verificar o mesmo `instagram_user_id` em dois perfis diferentes, nem falsificar o `@` oficial via edição manual do perfil.
- [ ] Desconexão manual do Instagram oculta selo e portfólio até nova conexão, preservando fotos sincronizadas e período pago; expiração da assinatura oculta ambos sem apagar dados nem vínculo OAuth.
- [ ] Checkout mensal via `<livewire:ui.modal-host />` (`vendor.verification-checkout`) suporta Pix e Cartão 1x PCI-safe (Mercado Pago + driver simulado), sem payloads grandes em propriedades `public`.
- [ ] Webhook unificado (`/api/v1/webhooks/payments/mercadopago`) valida assinatura HMAC, roteia `vendor_verification:*` com idempotência e preserva integralmente o fluxo de presentes (Spec 12).
- [ ] Rótulo no Admin (`/admin/configuracoes`) e texto em `#fornecedores` (`welcome.blade.php`) atualizados para refletir **Perfil Verificado & Portfólio**, mantendo compatibilidade com a Spec 16.
- [ ] Suíte de testes (`VendorPortfolioTest`, `VendorVerificationCheckoutTest`, `VendorShowcaseTest`), Pint e build Vite passam sem erros no ambiente Docker.
