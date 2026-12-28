# Spec 27 — Assinatura Mensal Automatizada do Perfil Verificado (Asaas)

- **Status:** Pronta para implementação (`ativas`)
- **Dependências:** [07-fornecedor-portfolio-pago-e-sync-instagram](../arquivadas/07-fornecedor-portfolio-pago-e-sync-instagram.md), [17-fornecedor-verificado-instagram-e-checkout](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md), [18-isencao-taxas-fornecedores-admin](../arquivadas/18-isencao-taxas-fornecedores-admin.md), [19-migracao-laravel-octane-frankenphp-redis](../arquivadas/19-migracao-laravel-octane-frankenphp-redis.md), [20-jobs-assincronos-filas-e-rotinas-agendadas](../arquivadas/20-jobs-assincronos-filas-e-rotinas-agendadas.md), [23-linguagem-simples-sem-termos-tecnicos](../arquivadas/23-linguagem-simples-sem-termos-tecnicos.md), [24-instagram-login-unificado-meta](../arquivadas/24-instagram-login-unificado-meta.md), [25-paginas-publicas-privacidade-termos-exclusao](../arquivadas/25-paginas-publicas-privacidade-termos-exclusao.md), [26-exclusao-conta-e-dados-usuario](26-exclusao-conta-e-dados-usuario.md)

## 1. Objetivo & Escopo

Evoluir a contratação avulsa de 30 dias do **Perfil Verificado** ([Spec 17](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md), baseada em `VendorVerificationOrder`) para uma **assinatura mensal automática no Cartão de Crédito via Asaas (API v3)**, mantendo total compatibilidade com **Laravel Octane**, **Redis/filas no Fly.io (1 Machine de 512 MB)**, **Livewire 4**, **Linguagem Simples** ([Spec 23](../arquivadas/23-linguagem-simples-sem-termos-tecnicos.md)), **Isenção de Taxas** ([Spec 18](../arquivadas/18-isencao-taxas-fornecedores-admin.md)), **Páginas Legais** ([Spec 25](../arquivadas/25-paginas-publicas-privacidade-termos-exclusao.md)) e **Exclusão de Conta** ([Spec 26](26-exclusao-conta-e-dados-usuario.md)).

### Decisões Consolidadas
- **Gateway do Perfil Verificado:** **Asaas (API v3)** em produção (`VENDOR_BILLING_GATEWAY_DRIVER=asaas`), preservando o driver `simulated` para desenvolvimento local e testes automatizados atrás de um contrato agnóstico (`VendorSubscriptionGatewayInterface`).
- **Separação de provedores:** o **Mercado Pago** permanece exclusivamente responsável pela **Lista de Presentes** ([Specs 08](../arquivadas/08-lista-de-presentes-taxas-e-carteira-pix.md) e [12](../arquivadas/12-checkout-cartao-parcelamento-e-gateway-real.md)). O histórico de pedidos legados em `vendor_verification_orders` (Pix / Mercado Pago) é integralmente preservado.
- **Meio de pagamento:** **somente Cartão de Crédito recorrente** (`billingTypes: ["CREDIT_CARD"]`, `chargeTypes: ["RECURRENT"]`, `cycle: "MONTHLY"`). O Pix avulso deixa de ser oferecido em novas contratações do Perfil Verificado.
- **Segurança PCI-DSS SAQ-A (zero dados de cartão no servidor):** a adesão e a troca de cartão utilizam o **Asaas Checkout hospedado** (`POST /v3/checkouts`, redirecionando para `{$checkoutBaseUrl}/c/{$id}` — `https://www.asaas.com/c/{id}` em produção / `https://sandbox.asaas.com/c/{id}` em sandbox). Regularizações de mensalidades vencidas usam a `invoiceUrl` hospedada do Asaas. O **Nosso Voto** nunca recebe, trafega nem armazena número completo, validade ou código de segurança do cartão.
- **Carência de 5 dias:** em caso de falha na cobrança mensal (`PAYMENT_OVERDUE` / `PAYMENT_CREDIT_CARD_CAPTURE_REFUSED`), a assinatura entra em `past_due` por **5 dias corridos**, mantendo o selo **Verificado** e a galeria de portfólio visíveis na Vitrine enquanto o painel alerta e oferece atalho para regularização.
- **Cancelamento ao fim do ciclo pago:** o fornecedor pode cancelar a renovação automática a qualquer momento (`DELETE /v3/subscriptions/{id}` no Asaas), mantendo o selo e o portfólio ativos até `portfolio_expires_at` (`current_period_ends_at`).

### Fora de Escopo desta Entrega
- Migração da Lista de Presentes para o Asaas (permanece no Mercado Pago).
- Planos anuais, cupons de desconto, pró-rata ou múltiplos níveis (tiers) de assinatura.
- Cobrança recorrente via Pix Automático ou Boleto bancário.

---

## 2. Modelagem de Banco de Dados (PostgreSQL 18)

### Migration 1 — Nova tabela `vendor_subscriptions`
Representa o ciclo de vida completo de cada assinatura mensal automática do fornecedor:

- `id` (PK)
- `vendor_profile_id` (FK `vendor_profiles`, `cascadeOnDelete`)
- `user_id` (FK `users`, `cascadeOnDelete`)
- `status` (`string(20)`, default `'pending'`, `index`) — `'pending' | 'active' | 'past_due' | 'cancelled' | 'suspended' | 'expired'`
- `gateway_provider` (`string(40)`, default `'asaas'`) — `'asaas' | 'simulated'`
- `gateway_customer_id` (`string(120)`, `nullable`, `index`)
- `gateway_checkout_id` (`string(120)`, `nullable`, `unique`)
- `gateway_subscription_id` (`string(120)`, `nullable`, `unique`)
- `amount` (`decimal(10, 2)`) — snapshot de `platform_settings.portfolio_monthly_price` no momento da contratação
- `billing_cycle` (`string(20)`, default `'monthly'`)
- `card_brand` (`string(40)`, `nullable`)
- `card_last_four` (`string(4)`, `nullable`)
- `payer_email` (`string(255)`, `nullable`)
- `started_at` (`timestamp`, `nullable`)
- `current_period_starts_at` (`timestamp`, `nullable`)
- `current_period_ends_at` (`timestamp`, `nullable`, `index`)
- `grace_period_ends_at` (`timestamp`, `nullable`, `index`)
- `next_billing_date` (`date`, `nullable`)
- `cancel_at_period_end` (`boolean`, default `false`)
- `cancelled_at` (`timestamp`, `nullable`)
- `last_payment_failed_at` (`timestamp`, `nullable`)
- `last_invoice_url` (`text`, `nullable`)
- `replaces_subscription_id` (`nullable`, FK `vendor_subscriptions`, `nullOnDelete`) — vínculo utilizado na troca de cartão sem cobrança duplicada
- `timestamps`
- Índice composto: `['vendor_profile_id', 'status', 'created_at']`.
- **Índice único parcial no PostgreSQL 18** (impede duas assinaturas vigentes simultâneas para o mesmo perfil):
  ```sql
  CREATE UNIQUE INDEX vendor_subscriptions_one_live_per_profile
  ON vendor_subscriptions (vendor_profile_id)
  WHERE status IN ('active', 'past_due');
  ```

### Migration 2 — Evolução retrocompatível de `vendor_verification_orders`
Mantém `vendor_verification_orders` como livro-razão de cada cobrança/ciclo mensal (tanto os pedidos avulsos legados da Spec 17 quanto as mensalidades recorrentes da Spec 27):

- `vendor_subscription_id` (`nullable`, FK `vendor_subscriptions`, `nullOnDelete`, `index`)
- `gateway_invoice_url` (`text`, `nullable`) — link hospedado do Asaas para recibo ou regularização
- `cycle_number` (`unsignedInteger`, `nullable`) — número sequencial da mensalidade dentro da assinatura
- Em `App\Models\VendorVerificationOrder`: adicionar `public const PROVIDER_ASAAS = 'asaas';` em `PROVIDERS`, preservando `PROVIDER_MERCADOPAGO` e `PROVIDER_SIMULATED`.

### Migration 3 — Alteração em `vendor_profiles`
Espelha o limite de carência no próprio perfil para preservar performance e **0 queries extras na Vitrine** (sem JOIN com `vendor_subscriptions`):

- `portfolio_grace_until` (`timestamp`, `nullable`, `index`) — preenchido exclusivamente quando uma assinatura está em `past_due` (espelhando `vendor_subscriptions.grace_period_ends_at`) e limpo ao regularizar, cancelar ou suspender.

### Models

#### Novo Model `App\Models\VendorSubscription`
- Constantes de domínio:
  - `STATUS_PENDING`, `STATUS_ACTIVE`, `STATUS_PAST_DUE`, `STATUS_CANCELLED`, `STATUS_SUSPENDED`, `STATUS_EXPIRED` e `STATUSES`.
  - `CYCLE_MONTHLY = 'monthly'`.
  - `PROVIDER_ASAAS = 'asaas'`, `PROVIDER_SIMULATED = 'simulated'` e `PROVIDERS`.
  - `GRACE_PERIOD_DAYS = 5`.
  - `EXTERNAL_REFERENCE_PREFIX = 'vendor_subscription:'`.
- `#[Fillable([...])]` com todos os campos de negócio listados na Migration 1.
- Casts explícitos: `amount` → `decimal:2`, `cancel_at_period_end` → `boolean`, `next_billing_date` → `date`, demais datas → `datetime`.
- Relacionamentos: `vendorProfile()`, `user()`, `orders()` (`HasMany` `VendorVerificationOrder`), `replacesSubscription()` (`BelongsTo` `self`).
- Helpers: `externalReference()`, `isPending()`, `isActive()`, `isPastDue()`, `isInGracePeriod(?CarbonInterface $at = null)`, `isCancelled()`, `isSuspended()`, `isExpired()`, `statusLabel()` (em linguagem simples).

#### Atualização em `App\Models\VendorProfile`
- Incluir `'portfolio_grace_until'` em `#[Fillable]` e cast `'datetime'`.
- Novos relacionamentos: `subscriptions()` (`HasMany`), `activeSubscription()` (`HasOne` filtrando `status IN ('active', 'past_due')` ordenado por `id desc`), `latestSubscription()` (`HasOne` `latestOfMany()`).
- Novo helper `isInSubscriptionGracePeriod(?CarbonInterface $at = null): bool`.
- Atualizar **fonte única de verdade** de vigência (preservando compatibilidade integral com `isVerified()`, `hasActivePaidSubscription()` e `canDisplayPublicPortfolio()`):

```php
public function scopeWithActivePaidPortfolio(Builder $query, ?CarbonInterface $at = null): Builder
{
    $moment = ($at ?? now())->format('Y-m-d H:i:s');

    return $query->where(function (Builder $builder) use ($moment): void {
        $builder->where(function (Builder $paid) use ($moment): void {
            $paid->where('vendor_profiles.has_paid_portfolio', true)
                ->where(function (Builder $validity) use ($moment): void {
                    $validity->where(function (Builder $period) use ($moment): void {
                        $period->whereNotNull('vendor_profiles.portfolio_expires_at')
                            ->where('vendor_profiles.portfolio_expires_at', '>', $moment);
                    })->orWhere(function (Builder $grace) use ($moment): void {
                        $grace->whereNotNull('vendor_profiles.portfolio_grace_until')
                            ->where('vendor_profiles.portfolio_grace_until', '>', $moment);
                    });
                });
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

public function hasActivePaidPortfolio(?CarbonInterface $at = null): bool
{
    $moment = $at ?? now();

    $hasPaid = $this->has_paid_portfolio
        && (
            ($this->portfolio_expires_at !== null && $this->portfolio_expires_at->greaterThan($moment))
            || ($this->portfolio_grace_until !== null && $this->portfolio_grace_until->greaterThan($moment))
        );

    return $hasPaid || $this->hasFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO, $moment);
}
```

---

## 3. Regras de Negócio, Ciclo de Vida e Interação com Outras Specs

### Diagrama de Estados da Assinatura

```mermaid
stateDiagram-v2
    [*] --> pending: Fornecedor inicia adesão (POST /v3/checkouts)
    pending --> active: CHECKOUT_PAID / PAYMENT_CONFIRMED / PAYMENT_RECEIVED
    pending --> expired: Sessão expira sem confirmação (60 min)

    active --> active: Renovação mensal confirmada (PAYMENT_CONFIRMED / PAYMENT_RECEIVED)
    active --> past_due: Falha na cobrança (PAYMENT_OVERDUE / CAPTURE_REFUSED)
    active --> cancelled: Fornecedor cancela / Troca de cartão / Isenção Admin / Exclusão de conta
    active --> suspended: Estorno ou contestação (REFUNDED / CHARGEBACK)

    past_due --> active: Cobrança regularizada dentro dos 5 dias
    past_due --> suspended: Carência de 5 dias esgotada (selo pausado)
    past_due --> cancelled: Fornecedor cancela / Isenção Admin / Exclusão de conta

    cancelled --> expired: Fim do período já pago (current_period_ends_at)
    suspended --> active: Nova assinatura concluída
    expired --> active: Nova assinatura concluída
```

### Matriz de Estados e Visibilidade

| Estado da Assinatura | `portfolio_expires_at` / `portfolio_grace_until` | Selo Verificado (c/ IG verificado) | Portfólio na Vitrine | Sync Instagram | Ação Principal no Painel |
| :--- | :--- | :---: | :---: | :---: | :--- |
| **Não assinada / `pending`** | Nulo / expirado | Oculto | Oculto (0 queries) | Bloqueado | **Assinar Perfil Verificado** |
| **`active`** | `portfolio_expires_at > now()` | **Visível** | **Visível** | Liberado (se token IG válido) | **Trocar cartão** / **Cancelar renovação automática** |
| **`past_due` (carência 5 dias)** | `portfolio_grace_until > now()` | **Visível** | **Visível** | Liberado (se token IG válido) | Alerta + **Regularizar pagamento agora** |
| **`cancelled` (dentro do período)** | `portfolio_expires_at > now()` | **Visível** | **Visível** | Liberado (se token IG válido) | **Reativar assinatura mensal** |
| **`suspended` (pós-carência ou estorno)** | Expirado / limpo | Oculto | Oculto (itens preservados) | Bloqueado | **Assinar Perfil Verificado** |
| **`expired`** | Expirado | Oculto | Oculto (itens preservados) | Bloqueado | **Assinar Perfil Verificado** |
| **Isento pelo Admin (Spec 18)** | Via `vendor_fee_exemptions` | **Visível** | **Visível** | Liberado (se token IG válido) | Selo de isenção (sem cobrança) |

### Regras Detalhadas

1. **Carência de 5 dias (`VendorSubscription::GRACE_PERIOD_DAYS = 5`):**
   - Ao receber `PAYMENT_OVERDUE` ou `PAYMENT_CREDIT_CARD_CAPTURE_REFUSED` para uma assinatura `active` (ou ainda em `past_due`):
     - `status = 'past_due'`.
     - `grace_period_ends_at`: calcula `($subscription->current_period_ends_at ?? now())->copy()->addDays(5)`. Caso essa data já esteja no passado no momento em que o aviso chegar, usar `now()->copy()->addDays(5)` para garantir que o fornecedor tenha prazo real para regularizar.
     - Sincroniza `vendor_profiles.portfolio_grace_until = $grace_period_ends_at`.
     - Salva `last_payment_failed_at = now()` e `last_invoice_url` (quando fornecida pelo Asaas).
   - Ao receber `PAYMENT_CONFIRMED` ou `PAYMENT_RECEIVED` dentro da carência (ou no ciclo regular):
     - Volta `status = 'active'`, limpa `grace_period_ends_at = null`, `last_payment_failed_at = null` e `vendor_profiles.portfolio_grace_until = null`.
     - Avança o período mensal preservando consistência com o ciclo `MONTHLY` do Asaas: `base = max($now, $current_period_ends_at ?? $now)`, `period_starts_at = $base`, `period_ends_at = $base->copy()->addMonthNoOverflow()`.
     - Atualiza `next_billing_date`, `card_brand`, `card_last_four` e `vendor_profiles.has_paid_portfolio = true` / `vendor_profiles.portfolio_expires_at = $period_ends_at`.

2. **Cancelamento pelo fornecedor:**
   - Executa `DELETE /v3/subscriptions/{gateway_subscription_id}` no Asaas (tratando `404` como já cancelada para idempotência).
   - Marca `status = 'cancelled'`, `cancel_at_period_end = true`, `cancelled_at = now()`.
   - Se estava em `past_due`, limpa `grace_period_ends_at = null` e `vendor_profiles.portfolio_grace_until = null`.
   - Mantém `vendor_profiles.portfolio_expires_at` intacto até o fim do período já pago.

3. **Troca de cartão sem cobrança duplicada (PCI-safe):**
   - **Se `past_due`:** o CTA **Regularizar pagamento agora** abre diretamente `last_invoice_url` no ambiente seguro do Asaas (onde o fornecedor atualiza o cartão e quita a fatura em atraso).
   - **Se `active`:** o botão **Trocar cartão** cria um novo `VendorSubscription` (`status = 'pending'`, `replaces_subscription_id = $current->id`) e chama `POST /v3/checkouts` com `subscription.nextDueDate = $current->current_period_ends_at->toDateString()` (sem cobrança imediata duplicada).
   - Ao confirmar a nova assinatura (`CHECKOUT_PAID` / `SUBSCRIPTION_CREATED`), o backend:
     1. Cancela a assinatura anterior no Asaas (`DELETE /v3/subscriptions/{old_id}`).
     2. Marca a anterior como `cancelled` (`cancel_at_period_end = true`, `cancelled_at = now()`).
     3. Promove a nova para `active` preservando `current_period_ends_at` (e mantendo o mesmo `portfolio_expires_at`) dentro de `DB::transaction()` + `lockForUpdate()`, respeitando o índice único parcial `vendor_subscriptions_one_live_per_profile`.

4. **Reativação dentro do período pago:**
   - Se a assinatura estiver `cancelled`, mas `portfolio_expires_at > now()`, iniciar nova assinatura define `subscription.nextDueDate = $portfolio_expires_at->toDateString()`, evitando cobrança sobre dias já pagos.

5. **Preço `R$ 0,00` e estabilidade de preço:**
   - Se `platform_settings.portfolio_monthly_price <= 0.00`, libera 30 dias via `VendorVerificationOrder` auditado (`amount = 0.00`, `status = 'paid'`, `gateway_provider = 'simulated'`) sem acionar o Asaas.
   - Alterações futuras em `platform_settings.portfolio_monthly_price` pelo administrador afetam apenas **novas assinaturas**; assinaturas vigentes mantêm o `amount` gravado no momento da contratação.

6. **Estorno e contestação (`PAYMENT_REFUNDED` / `PAYMENT_CHARGEBACK_REQUESTED`):**
   - Marca a mensalidade correspondente como `cancelled` (estorno) ou `failed` (contestação) em `vendor_verification_orders`.
   - Cancela a recorrência no Asaas (`DELETE /v3/subscriptions/{id}`), marca a assinatura como `suspended` e limpa `portfolio_grace_until` e `portfolio_expires_at` (`now()`) imediatamente como proteção antifraude.

7. **Interação obrigatória com a Spec 18 (`VendorFeeExemptionService`):**
   - Fornecedor com isenção ativa (`VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO`) não pode contratar assinatura.
   - Ao conceder isenção de `verified_portfolio` para um fornecedor que possua assinatura `active` ou `past_due`, o sistema **deve cancelar automaticamente** a assinatura no Asaas — despachando após o commit da transação o job resiliente `App\Jobs\CancelVendorSubscriptionAtGatewayJob` (para nunca bloquear a transação de banco caso a API externa oscile) e atualizando o status local para `cancelled` (`cancel_at_period_end = true`, `cancelled_at = now()`, limpando `portfolio_grace_until`).

8. **Interação obrigatória com a Spec 26 (`AccountDeletionService`):**
   - Antes de excluir o `VendorProfile` no autoatendimento de exclusão (`/conta/excluir-dados`), `AccountDeletionService::deleteAccount()` **deve cancelar automaticamente** eventual assinatura `active` ou `past_due` no Asaas (`DELETE /v3/subscriptions/{id}`), garantindo que um usuário excluído nunca volte a ser cobrado.
   - Se o cancelamento remoto falhar por indisponibilidade temporária do Asaas, impedir a exclusão definitiva exibindo mensagem amigável (Spec 23) e registrar log técnico para evitar cobrança órfã após remoção do perfil.

9. **Compatibilidade com a Spec 16 (`BetaShowcaseHighlights`):**
   - O **Perfil Verificado** (assinatura + Instagram oficial + portfólio exclusivo) continua independente da flag `beta.showcase-highlights`.

---

## 4. Integração Asaas API v3, Configuração e Contratos (Octane-safe)

### Configuração (`config/services.php`, `.env.example`, `phpunit.xml`)
```php
'payments' => [
    'driver' => env('GIFTS_GATEWAY_DRIVER', 'simulated'),
    'vendor_billing_driver' => env('VENDOR_BILLING_GATEWAY_DRIVER', 'simulated'),
    'default_provider' => env('GIFTS_DEFAULT_GATEWAY', 'asaas'),
    'asaas' => [
        'api_key' => env('ASAAS_API_KEY'),
        'base_url' => env('ASAAS_API_BASE_URL', 'https://api-sandbox.asaas.com/v3'),
        'checkout_base_url' => env('ASAAS_CHECKOUT_BASE_URL', 'https://sandbox.asaas.com'),
        'webhook_token' => env('ASAAS_WEBHOOK_TOKEN'),
        'timeout' => (int) env('ASAAS_API_TIMEOUT', 15),
    ],
    // 'mercadopago' => [...] (mantido intacto para Lista de Presentes — Spec 12)
],
```
- **Produção (Fly.io):** `VENDOR_BILLING_GATEWAY_DRIVER=asaas`, `ASAAS_API_BASE_URL=https://api.asaas.com/v3`, `ASAAS_CHECKOUT_BASE_URL=https://www.asaas.com`.
- **Desenvolvimento / CI (`phpunit.xml`):** `VENDOR_BILLING_GATEWAY_DRIVER=simulated`.
- Nenhum SDK externo pesado deve ser instalado — usar exclusivamente `Illuminate\Support\Facades\Http` nativo do Laravel (economia de memória para a Machine de 512 MB).

### Contrato `App\Services\Payments\VendorSubscriptionGatewayInterface`
- `driver(): string` (`'asaas' | 'simulated'`)
- `provider(): string` (`'asaas' | 'simulated'`)
- `createRecurringCardCheckout(VendorSubscription $subscription, array $customerData, array $callbacks): SubscriptionCheckoutResult`
- `fetchCheckout(string $checkoutId): array`
- `fetchSubscription(string $subscriptionId): array`
- `fetchSubscriptionPayments(string $subscriptionId): array`
- `cancelSubscription(string $subscriptionId): void`

DTO imutável `App\Services\Payments\Data\SubscriptionCheckoutResult`: `provider`, `checkoutId`, `checkoutUrl`, `status`, `raw` (opcional).

### Implementação `App\Services\Payments\AsaasSubscriptionGateway`
- Stateless / Octane-safe (sem propriedades estáticas mutáveis, sem reter `Request`/`Auth::user()`).
- Autenticação em todas as chamadas via header `access_token: {ASAAS_API_KEY}`, `Accept: application/json`, `timeout($this->timeout())`.
- **Criação do checkout recorrente (`POST /v3/checkouts`):**
  ```json
  {
    "billingTypes": ["CREDIT_CARD"],
    "chargeTypes": ["RECURRENT"],
    "minutesToExpire": 60,
    "externalReference": "vendor_subscription:{id}",
    "callback": {
      "successUrl": "https://.../painel?aba=portfolio&assinatura=sucesso",
      "cancelUrl": "https://.../painel?aba=portfolio&assinatura=cancelada",
      "expiredUrl": "https://.../painel?aba=portfolio&assinatura=expirada"
    },
    "customerData": {
      "name": "Nome ou Razão Social",
      "email": "fornecedor@exemplo.com",
      "cpfCnpj": "12345678909"
    },
    "items": [
      {
        "name": "Perfil Verificado Nosso Voto",
        "description": "Assinatura mensal automática no cartão de crédito",
        "quantity": 1,
        "value": 39.90
      }
    ],
    "subscription": {
      "cycle": "MONTHLY",
      "nextDueDate": "2027-01-25"
    }
  }
  ```
  - Enviar `customer` (se já existir `gateway_customer_id`) **ou** `customerData`, nunca ambos na mesma requisição.
  - Link hospedado de redirecionamento: utilizar o campo `link` ou `url` se retornado pela API; caso contrário, montar `rtrim($checkoutBaseUrl, '/').'/c/'.$checkoutId`.
- **Endpoints auxiliares:**
  - `GET /v3/checkouts/{id}` — confirmação sob demanda no retorno ou reconciliação.
  - `GET /v3/subscriptions/{id}` — leitura do status remoto da assinatura.
  - `GET /v3/subscriptions/{id}/payments` — consulta de faturas antes de suspender por carência vencida.
  - `DELETE /v3/subscriptions/{id}` — cancelamento (tratar `404` como sucesso idempotente).

### Implementação `App\Services\Payments\SimulatedSubscriptionGateway`
- Permite testar 100% do ciclo offline: adesão aprovada, renovação mensal, falha de pagamento com entrada em carência de 5 dias, regularização, troca de cartão e cancelamento.

### Serviço de Domínio `App\Services\VendorSubscriptionService`
Registrado como `$this->app->scoped(VendorSubscriptionService::class)` em `AppServiceProvider` (Octane-safe):
- `startSubscriptionCheckout(VendorProfile $profile, User $user, array $payerData): array{subscription: VendorSubscription, checkout_url: ?string}`
  - Bloqueia se houver isenção ativa (Spec 18) ou assinatura `active`/`past_due` (nesse caso orienta troca de cartão ou regularização).
  - Reutiliza `nextDueDate = $profile->portfolio_expires_at->toDateString()` se o fornecedor tiver cancelado anteriormente mas ainda estiver dentro do período pago.
  - Trata preço `R$ 0,00` criando pedido auditado sem chamar o Asaas.
- `startCardReplacementCheckout(VendorProfile $profile, User $user, array $payerData): array{subscription: VendorSubscription, checkout_url: ?string}`
  - Exige assinatura `active`. Cria novo registro `pending` com `replaces_subscription_id` e `nextDueDate = $current->current_period_ends_at->toDateString()`.
- `cancelSubscription(VendorProfile $profile, ?string $reason = null, bool $dispatchRemoteCancel = false): ?VendorSubscription`
  - Cancela no Asaas (síncrono no autoatendimento e na exclusão de conta; ou via `CancelVendorSubscriptionAtGatewayJob` após commit na isenção do Admin) e atualiza estado local.
- `handleAsaasEvent(array $payload): void`
  - Executa dentro de `DB::transaction()` + `lockForUpdate()` com idempotência total por `gateway_transaction_id` e proteção contra eventos fora de ordem.
- `reconcileSubscription(VendorSubscription $subscription): VendorSubscription`
  - Consulta estado remoto no Asaas e aplica o mesmo pipeline de atualização do webhook.
- `static parseExternalReference(?string $reference): ?int` — extrai o ID numérico de `vendor_subscription:{id}`.

---

## 5. Webhooks Assíncronos, Filas (Redis DB 3) e Reconciliação (Fly.io 512 MB)

### Endpoint Reutilizado: `POST /api/v1/webhooks/payments/asaas`
Em `App\Http\Controllers\Api\PaymentWebhookController`:
- Mantém validação obrigatória do header `asaas-access-token` com `hash_equals()`.
- Quando `$normalizedProvider === 'asaas'`, valida o token (`401` se inválido) e despacha `App\Jobs\ProcessAsaasWebhookJob` na fila `payments`, respondendo imediatamente **`202 Accepted`**:
  - Mantém compatibilidade com o fluxo de presentes caso algum evento legado de `GiftPurchase` chegue pelo mesmo endpoint (roteamento dentro do job ou antes do despacho quando explicitamente não pertencer a `vendor_subscription` / `checkout`).

### Novo Job `App\Jobs\ProcessAsaasWebhookJob`
- Implements `ShouldBeUnique, ShouldQueue`, fila `payments`, `$tries = 5`, `$timeout = 30`, `$uniqueFor = 30`, `backoff(): [5, 15, 60, 180, 600]`.
- `uniqueId()`: `"asaas-webhook:{$eventId}"` usando `$payload['id']` (ou hash SHA-256 estável de `event + payment.id + subscription.id + checkout.id`).
- Stateless / Octane-safe; `failed()` apenas registra log técnico estruturado.

### Mapeamento de Eventos Asaas

| Evento Asaas | Ação Idempotente em `VendorSubscriptionService` |
| :--- | :--- |
| `CHECKOUT_PAID` | Vincula `gateway_subscription_id` e `gateway_customer_id`; se `replaces_subscription_id` existir, cancela a assinatura antiga no Asaas, promove a nova para `active` preservando `current_period_ends_at`. |
| `CHECKOUT_EXPIRED` / `CHECKOUT_CANCELED` | Se a assinatura ainda estiver `pending`, marca como `expired` / `cancelled`. |
| `SUBSCRIPTION_CREATED` | Garante vínculo de `gateway_subscription_id`, `gateway_customer_id` e `next_billing_date`. |
| `PAYMENT_CREATED` | Registra/atualiza fatura `pending` em `vendor_verification_orders` com `gateway_invoice_url` e `cycle_number`. |
| `PAYMENT_CONFIRMED` / `PAYMENT_RECEIVED` | Marca `vendor_verification_orders` como `paid` (idempotente por `gateway_transaction_id`), grava `card_brand` e `card_last_four`, ativa/renova ciclo mensal (`addMonthNoOverflow()`), limpa `grace_period_ends_at` e `vendor_profiles.portfolio_grace_until`, e atualiza `vendor_profiles.has_paid_portfolio = true` / `portfolio_expires_at`. |
| `PAYMENT_OVERDUE` / `PAYMENT_CREDIT_CARD_CAPTURE_REFUSED` | Registra falha no pedido do ciclo, move assinatura para `past_due`, define `grace_period_ends_at` (+5 dias corridos) e espelha `vendor_profiles.portfolio_grace_until`; salva `last_invoice_url` e `last_payment_failed_at`. |
| `PAYMENT_REFUNDED` | Marca pedido como `cancelled`, cancela recorrência no Asaas, marca assinatura como `suspended` e encerra `portfolio_expires_at` / `portfolio_grace_until` imediatamente. |
| `PAYMENT_CHARGEBACK_REQUESTED` | Marca pedido como `failed`, cancela recorrência no Asaas, marca assinatura como `suspended` e encerra `portfolio_expires_at` / `portfolio_grace_until` imediatamente. |
| `SUBSCRIPTION_DELETED` / `SUBSCRIPTION_INACTIVATED` | Sincroniza `status = 'cancelled'`, `cancel_at_period_end = true`, `cancelled_at` (se já não estiver cancelada ou suspensa) e limpa `portfolio_grace_until` se estava em `past_due`. |

### Novo Job `App\Jobs\CancelVendorSubscriptionAtGatewayJob`
- Despachado após commit quando o Admin concede isenção (Spec 18) para perfil com assinatura ativa/atrasada no Asaas.
- Fila `payments`, `$tries = 5`, backoff `[10, 30, 120, 300, 600]`, idempotente (`DELETE /v3/subscriptions/{id}` ignora `404`).

### Nova Rotina Agendada: `App\Jobs\ReconcileVendorSubscriptionsJob`
Registrada em `routes/console.php` na fila `default`, executada pelo **`crond` já existente** na Machine única de 512 MB (zero processos residentes adicionais):
```php
Schedule::job(new ReconcileVendorSubscriptionsJob, 'default')
    ->hourly()
    ->name('vendor-subscriptions-reconcile')
    ->withoutOverlapping();
```
Usa `chunkById(50)` (memória baixa e zero polling pesado no Neon PostgreSQL):
1. **Checkouts `pending` antigos (`created_at <= now()->subMinutes(65)`):** consulta `fetchCheckout()` quando houver `gateway_checkout_id` e driver `asaas`; se não confirmado, marca como `expired`.
2. **Assinaturas `past_due` com carência vencida (`grace_period_ends_at <= now()`):** consulta `fetchSubscriptionPayments()` antes de suspender (evitando pausar quem acabou de pagar com atraso no aviso); se seguir sem pagamento confirmado, marca como `suspended`, limpa `vendor_profiles.portfolio_grace_until` e preserva vínculo do Instagram e fotos importadas.
3. **Assinaturas `cancelled` vencidas (`current_period_ends_at <= now()`):** marca como `expired` e garante `portfolio_grace_until = null`.

### Orçamento Fly.io (1 Machine de 512 MB)
- Nenhum novo processo no `supervisord`.
- Reutiliza `queue:work redis --queue=payments,integrations,default --sleep=2 --memory=96` e `crond` já configurados.
- `Http` nativo do Laravel + `chunkById(50)` mantêm o consumo estável dentro da margem de `~310–340 MB`.

---

## 6. Interface Livewire 4, ModalHost, Mobile-First & Linguagem Simples (Spec 23)

### Modal `vendor.verification-checkout` (`VendorVerificationCheckoutModal`)
- Mantido no allowlist de `App\Livewire\Ui\ModalHost`.
- **Propriedades `public` mínimas:** `public string $payerName = ''`, `public string $payerEmail = ''`, `public string $payerDocument = ''`, `public string $mode = 'subscribe'` (`'subscribe' | 'replace_card'`), `#[Locked] public ?int $activeSubscriptionId = null`. **Proibido** armazenar `Model`, `Collection`, número de cartão ou CVV em propriedades `public`.
- Remove abas de Pix e elementos do Mercado Pago deste modal.
- Exibe resumo claro da assinatura: valor mensal com `tabular-nums`, informação de **cobrança mensal automática no cartão de crédito**, aviso de cancelamento livre a qualquer momento e que o preenchimento do cartão ocorre no ambiente seguro do **Asaas**.
- Botão principal (`min-h-[48px]`, `#C25E38`, mobile-first) redireciona para a página segura do Asaas (`redirect()->away($checkoutUrl)`).
- Quando `vendorBillingDriver === 'simulated'`, exibe botões discretos de simulação para testes manuais: *"Simular Assinatura Aprovada"* e *"Simular Falha no Cartão"*.

### Retorno do Ambiente Seguro do Asaas
- Callback em `/painel?aba=portfolio&assinatura=sucesso|cancelada|expirada`.
- `VendorPortfolioTab::mount()` detecta o query param, dispara toast global (`<x-toast :listen="true" />`) com mensagem amigável e, em caso de `sucesso`, reconcilia rapidamente a assinatura `pending` mais recente caso a confirmação ainda esteja chegando.

### Aba `Verificado & Portfólio` (`VendorPortfolioTab`)
No **Passo 1 • Assinatura Mensal**, renderizar o card conforme o estado da assinatura (via `#[Computed]`):
- **Isento pelo administrador (Spec 18):** mantém badge e mensagem existentes (sem botão de assinatura).
- **Ativa (renovação automática):** exibe próxima cobrança, bandeira + últimos 4 dígitos (`•••• 1234`), botão **Trocar cartão** e botão discreto **Cancelar renovação automática** (com `wire:confirm` explicando que não haverá novas cobranças e o selo continua ativo até `DD/MM/AAAA`).
- **Pagamento pendente (carência de 5 dias):** destaque suave Terracota (`#F9EBE6`, borda `#C25E38/30`) informando a data limite da carência (*"Regularize até DD/MM/AAAA para manter seu selo Verificado e seu portfólio visíveis na Vitrine."*) + botão **Regularizar pagamento agora** (abre `last_invoice_url` em nova aba com `target="_blank" rel="noopener noreferrer"`).
- **Cancelada (ativa até DD/MM/AAAA):** informa que a renovação automática está encerrada e exibe botão **Reativar assinatura mensal**.
- **Suspensa / Expirada / Não assinada:** exibe botão **Assinar Perfil Verificado**.
- **Ações de QA (somente no driver `simulated`):** botões discretos para simular renovação mensal paga e simular falha no cartão (entrando na carência de 5 dias).
- **Bloco Histórico de Mensalidades (`#[Computed]`, últimos 10 registros de `vendor_verification_orders`):** exibe data, valor (`tabular-nums`), situação (`Pago`, `Aguardando pagamento`, `Recusado`, `Estornado`, `Expirado`) e link *"Ver recibo"* quando `gateway_invoice_url` existir.

### Admin (`/admin/configuracoes`) e Landing Page (`welcome.blade.php`)
- Atualizar o texto auxiliar de `portfolio_monthly_price` em `resources/views/livewire/admin/platform-settings.blade.php` explicando que o valor é usado para **novas assinaturas mensais automáticas no cartão de crédito** (assinaturas já ativas preservam o valor contratado).
- Manter texto de `#fornecedores` em `welcome.blade.php` claro sobre o **Perfil Verificado** mensal com assinatura opcional no cartão.

### Conformidade com a Spec 23 (Linguagem Simples)
- **Proibido exibir ao usuário:** `Webhook`, `Token`, `API`, `Gateway`, `Checkout`, `Dunning`, `Grace Period`, `Paywall`, `Preapproval`, `URL`, `HTTP`, `JSON`, `Job`, `Sync`, `em segundo plano`, ou mensagens cruas de exceção.
- **Termos recomendados:** `Asaas`, `cartão de crédito`, `cobrança mensal automática`, `prazo de 5 dias para regularizar`, `cancelar renovação automática`, `trocar cartão`, `recibo`, `página segura de pagamento`.

---

## 7. Conformidade com Privacidade e Documentos Públicos (Spec 25)

A implementação desta spec **deve** atualizar na mesma entrega os documentos públicos (mantendo linguagem simples da Spec 23):

1. **`resources/views/legal/privacy.blade.php`:**
   - Atualizar a **Seção 4** (*"Pagamentos e segurança"*) separando explicitamente os dois provedores:
     - **Lista de presentes:** pagamentos via Pix ou cartão de crédito processados pelo **Mercado Pago**.
     - **Assinatura mensal do Perfil Verificado:** pagamentos mensais automáticos no cartão de crédito processados pelo **Asaas**.
   - Reforçar que o **Nosso Voto** nunca armazena o número completo, a data de validade ou o código de segurança do cartão de crédito.
   - Atualizar a menção de compartilhamento na **Seção 5** para citar **Mercado Pago** e **Asaas**.

2. **`resources/views/legal/terms.blade.php`:**
   - Atualizar a **Seção 3** (*"Regras de uso para Fornecedores"*) informando que:
     - A assinatura mensal do **Perfil Verificado** é opcional, cobrada automaticamente todo mês no cartão de crédito por meio do **Asaas**.
     - Em caso de falha na cobrança mensal, o fornecedor tem **5 dias** para regularizar o pagamento antes que o selo e a galeria de portfólio fiquem pausados na Vitrine.
     - O fornecedor pode cancelar a renovação automática a qualquer momento pelo painel, mantendo o selo ativo até o fim do período já pago.

3. **`config/legal.php`:**
   - Atualizar `last_updated` com a data da entrega.

---

## 8. Plano de Testes Automatizados (por Módulo de Domínio)

Seguindo `AGENTS.md`, os testes ficam organizados por módulo (sem criar arquivo de teste por spec):

### Novo arquivo: `tests/Feature/Vendor/VendorSubscriptionTest.php`
1. **Adesão Asaas (`Http::fake()`):** valida chamada `POST /v3/checkouts`, header `access_token`, `billingTypes: ["CREDIT_CARD"]`, `chargeTypes: ["RECURRENT"]`, `cycle: "MONTHLY"`, `externalReference: "vendor_subscription:{id}"`, montagem do link `https://sandbox.asaas.com/c/{id}` e ausência total de PAN/CVV no banco e no payload.
2. **Driver `simulated`:** fluxo completo offline (aprovação, renovação mensal, falha com carência de 5 dias, regularização e cancelamento).
3. **Webhook `/api/v1/webhooks/payments/asaas`:**
   - rejeita `asaas-access-token` inválido com `401`;
   - responde `202 Accepted` e despacha `ProcessAsaasWebhookJob` na fila `payments`;
   - processa com **idempotência** todos os eventos (`CHECKOUT_PAID`, `SUBSCRIPTION_CREATED`, `PAYMENT_CREATED`, `PAYMENT_CONFIRMED`, `PAYMENT_RECEIVED`, `PAYMENT_OVERDUE`, `PAYMENT_CREDIT_CARD_CAPTURE_REFUSED`, `PAYMENT_REFUNDED`, `PAYMENT_CHARGEBACK_REQUESTED`, `SUBSCRIPTION_DELETED`, `SUBSCRIPTION_INACTIVATED`).
4. **Carência de 5 dias:**
   - ao falhar cobrança, `status = past_due`, `portfolio_grace_until` preenchido (+5 dias), `isVerified()` e `/vitrine` mantêm selo e portfólio visíveis;
   - pagamento confirmado dentro dos 5 dias volta para `active`, limpa `portfolio_grace_until` e avança `portfolio_expires_at`;
   - após expirar os 5 dias, `ReconcileVendorSubscriptionsJob` consulta o Asaas, suspende a assinatura (`suspended`), limpa `portfolio_grace_until` e oculta selo/portfólio (preservando vínculo do Instagram e fotos importadas).
5. **Cancelamento pelo fornecedor:** chama `DELETE /v3/subscriptions/{id}`, marca `cancelled` / `cancel_at_period_end = true`, mantém selo ativo até `portfolio_expires_at` e `ReconcileVendorSubscriptionsJob` transiciona para `expired` após o vencimento.
6. **Troca de cartão sem cobrança duplicada:** cria checkout com `nextDueDate = current_period_ends_at`, e ao confirmar cancela a assinatura anterior no Asaas preservando o período já pago.
7. **Reativação dentro do período pago:** usa `nextDueDate = portfolio_expires_at->toDateString()`.
8. **Preço `R$ 0,00` e reajuste no Admin:** valor zero aprova sem chamar Asaas; alterar `portfolio_monthly_price` não altera `amount` de assinaturas vigentes.
9. **Integração com Spec 18 (Isenção Admin):** conceder isenção de `verified_portfolio` cancela automaticamente assinatura ativa/atrasada no Asaas (`CancelVendorSubscriptionAtGatewayJob`) e bloqueia novas assinaturas enquanto isento.
10. **Integração com Spec 26 (Exclusão de Conta):** excluir conta de fornecedor cancela automaticamente assinatura ativa/atrasada no Asaas antes de remover o `VendorProfile`.
11. **Regressão de queries (`DB::listen()`):**
    - Vitrine (`/vitrine`) executa **0 queries** em `vendor_subscriptions` e **0 queries** em `vendor_portfolio_items` para fornecedores não verificados;
    - abrir/fechar `vendor.verification-checkout` via `ModalHost` causa **0 re-queries** na página-pai.

### Arquivos de teste existentes a atualizar
- **`tests/Feature/Vendor/VendorVerificationCheckoutTest.php`:** preservar testes históricos/legados de `VendorVerificationOrder` e ajustar asserts do modal `vendor.verification-checkout` para o novo fluxo de assinatura mensal no cartão.
- **`tests/Feature/Ui/UserFacingLanguageTest.php`:** incluir os novos textos da aba `Verificado & Portfólio` e do modal de assinatura na guarda lexical da Spec 23.
- **`tests/Feature/Legal/LegalPagesTest.php`:** validar menção ao **Asaas**, cobrança mensal automática no cartão de crédito, prazo de 5 dias e cancelamento a qualquer momento em `/privacidade` e `/termos`.

### Comandos de Verificação (100% Docker)
```bash
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan test --filter="VendorSubscription|VendorVerification|VendorShowcase|PaymentWebhook|PlatformSettings|AccountDeletion|LegalPages|UserFacingLanguage"
docker compose exec -T app php artisan test
docker compose exec -T app ./vendor/bin/pint --test
docker compose exec -T vite npm run build
```

---

## 9. Critérios de Aceite

- [ ] Migrations criam `vendor_subscriptions` (com índice único parcial `vendor_subscriptions_one_live_per_profile`), evoluem `vendor_verification_orders` (`vendor_subscription_id`, `gateway_invoice_url`, `cycle_number`, provedor `asaas`) e adicionam `vendor_profiles.portfolio_grace_until`.
- [ ] `VendorProfile::hasActivePaidPortfolio()` e `scopeWithActivePaidPortfolio()` consideram `portfolio_grace_until` sem JOIN extra e mantendo 0 queries adicionais na Vitrine.
- [ ] `AsaasSubscriptionGateway`, `SimulatedSubscriptionGateway`, `VendorSubscriptionGatewayInterface` e `VendorSubscriptionService` (Octane-safe via `scoped()`) implementam adesão via checkout hospedado Asaas (`CREDIT_CARD` + `RECURRENT` + `MONTHLY`), troca de cartão sem cobrança duplicada e cancelamento ao fim do ciclo.
- [ ] Zero dados sensíveis de cartão (PAN/validade/CVV) trafegam ou são armazenados pelo **Nosso Voto**.
- [ ] Webhook `POST /api/v1/webhooks/payments/asaas` valida `asaas-access-token`, responde `202 Accepted`, despacha `ProcessAsaasWebhookJob` na fila `payments` e trata todos os eventos com idempotência.
- [ ] Carência de 5 dias mantém selo e portfólio visíveis durante o prazo e pausa automaticamente via `ReconcileVendorSubscriptionsJob` (executado pelo `crond` existente) após o vencimento sem pagamento.
- [ ] Cancelamento pelo fornecedor interrompe cobranças futuras no Asaas e mantém o selo ativo até `portfolio_expires_at`.
- [ ] Isenção de taxa pelo Admin (Spec 18) e exclusão definitiva de conta (Spec 26) cancelam automaticamente eventual assinatura ativa/atrasada no Asaas.
- [ ] Interface Livewire 4 (`VendorVerificationCheckoutModal` + `VendorPortfolioTab`) segue `AGENTS.md` e 100% da linguagem simples da Spec 23.
- [ ] `/privacidade`, `/termos` e `config/legal.php` (`last_updated`) atualizados na mesma entrega (Spec 25).
- [ ] `VendorSubscriptionTest`, testes atualizados, Pint e build Vite passam sem falhas no ambiente Docker.
- [ ] Spec movida de `docs/specs/ativas/` para `docs/specs/arquivadas/` e status atualizado em `docs/specs/README.md` ao concluir a implementação.
