# Spec 21 — Contato Direto sem Preço (WhatsApp & Instagram), Perfil dos Noivos e Métricas de Conversas

- **Status:** Implementada (`arquivadas`)
- **Dependências:** [02-noivos-orcamento-e-contratos-autonomos](../arquivadas/02-noivos-orcamento-e-contratos-autonomos.md), [04-fornecedor-agenda-e-noivos-autonomos](../arquivadas/04-fornecedor-agenda-e-noivos-autonomos.md), [06-vitrine-regional-destaque-randomico-e-banner-ciclos](../arquivadas/06-vitrine-regional-destaque-randomico-e-banner-ciclos.md), [14-vitrine-por-regioes-multiplas-e-destaque-por-praca](../arquivadas/14-vitrine-por-regioes-multiplas-e-destaque-por-praca.md), [17-fornecedor-verificado-instagram-e-checkout](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md)

## 1. Objetivo & Filosofia de Produto

Substituir a exibição de preços iniciais de fornecedores (`vendor_profiles.price_from`) na Vitrine por uma experiência orientada a **orçamento sob medida e geração direta de conversa** entre noivos e fornecedores.

Com esta entrega:
- **Remoção completa de `price_from`:** fornecedores deixam de informar e exibir preço de serviços na plataforma; cada proposta passa a ser tratada diretamente em conversa.
- **Contato direto em 1 clique (sem chat interno e sem modal intermediário):** botões diretos no card, no banner e no modal de detalhes levam o casal ou visitante imediatamente para **WhatsApp** (`https://wa.me/{digits}?text=...`) ou **Instagram Direct** (`https://ig.me/m/{username}`).
- **Link do Perfil Público dos Noivos (`/noivos/{slug}`) na mensagem inicial:** quando o casal está autenticado e mantém o perfil público ativo, a mensagem inicial leva automaticamente o link de uma página dedicada com o briefing essencial do casamento (**nomes, data, cidade/UF, local, estimativa de convidados, estilo e apresentação**), **sem expor orçamento, contratos, checklist privado ou lista/carteira de presentes**.
- **Pelo menos 1 canal obrigatório + canal preferido:** o fornecedor pode informar apenas WhatsApp, apenas Instagram ou ambos, escolhendo qual canal recebe destaque como CTA primário na Vitrine.
- **Métricas agregadas de conversas no painel do fornecedor (`UserPanel`):** contabiliza cliques iniciados por canal (**WhatsApp** vs. **Instagram**) em KPIs agregados com `tabular-nums`, deduplicação de 10 minutos, exclusão de auto-clique e sem expor dados pessoais individuais dos casais.
- **Atalho opcional "Em orçamento":** casais logados continuam podendo salvar o fornecedor no próprio planejamento com `status = quoting` e `estimated_amount = 0`, inclusive via sugestão inline reativa após clicar para conversar.

### Fluxo Ponta a Ponta

```mermaid
flowchart LR
    Showcase["Vitrine Regional\n(card, banner e detalhes)"] -->|"Clique direto (target=_blank)\n+ Alpine copia texto se Instagram"| Redirect["GET /vitrine/{slug}/conversar/{channel}\n(VendorContactRedirectController)"]
    Redirect -->|"Valida canal + throttle:60,1\nIgnora auto-clique + dedupe 10 min"| Clicks["INSERT vendor_contact_clicks\n(PostgreSQL 18)"]
    Redirect -->|"302 Found (URL segura server-side)"| External["WhatsApp (wa.me?text=... com /noivos/{slug})\nou Instagram Direct (ig.me/m/...)"]
    External -.->|"Fornecedor abre briefing"| Profile["GET /noivos/{slug}\n(PublicCoupleProfile — noindex)"]
    Showcase -.->|"Atalho opcional 1-clique\n(inline Alpine após clicar)"| Link["WeddingVendorLinkService\n(status=quoting, estimated_amount=0)"]
    Clicks -->|"1 query SQL FILTER (WHERE ...)\n@island vendor-contact-metrics"| Panel["Painel do Fornecedor (UserPanel)\nKPIs 30d: Total, WhatsApp, Instagram"]
```

---

## 2. Modelagem de Banco (PostgreSQL 18)

### Migration 1 — `alter_vendor_profiles_for_direct_contact`
Remove o preço público, torna `whatsapp` anulável (desde que haja Instagram) e adiciona o canal preferido de contato:

```php
public function up(): void
{
    Schema::table('vendor_profiles', function (Blueprint $table): void {
        $table->dropColumn('price_from');
        $table->string('whatsapp')->nullable()->change();
        $table->string('preferred_contact_channel', 20)->nullable()->after('instagram');
    });
}

public function down(): void
{
    Schema::table('vendor_profiles', function (Blueprint $table): void {
        $table->dropColumn('preferred_contact_channel');
        $table->string('whatsapp')->nullable(false)->change();
        $table->decimal('price_from', 10, 2)->nullable()->after('cover_image_url');
    });
}
```

- Valores válidos para `preferred_contact_channel`: `'whatsapp' | 'instagram' | null`.

### Migration 2 — `create_vendor_contact_clicks_table`
Tabela **append-only** de eventos de início de conversa (sem `updated_at`):

- `id` (PK)
- `vendor_profile_id` (FK `vendor_profiles`, `cascadeOnDelete`)
- `user_id` (FK `users`, `nullable`, `nullOnDelete`)
- `wedding_id` (FK `weddings`, `nullable`, `nullOnDelete`)
- `channel` (`string(20)`) — `'whatsapp' | 'instagram'`
- `source` (`string(20)`, default `'card'`) — `'card' | 'detail' | 'banner'`
- `category_context` (`string(50)`, `nullable`)
- `region_context` (`string(80)`, `nullable`)
- `visitor_hash` (`string(64)`, `nullable`) — HMAC-SHA256 com `config('app.key')` sobre identificador de sessão/usuário ou `IP|UA` (privacidade LGPD: **nunca** armazenar IP bruto)
- `created_at` (`timestamp`, `useCurrent()`)
- **Índices compostos:**
  - `['vendor_profile_id', 'created_at']` (KPIs gerais e janela de 30 dias)
  - `['vendor_profile_id', 'channel', 'created_at']` (quebra por canal)
  - `['vendor_profile_id', 'channel', 'visitor_hash', 'created_at']` (deduplicação de 10 minutos)

### Migration 3 — `add_couple_brief_fields_to_weddings_table`
Campos opcionais de briefing público para os fornecedores e controle de visibilidade do link `/noivos/{slug}`:

- `estimated_guests` (`unsignedSmallInteger`, `nullable`) — estimativa de convidados
- `wedding_style` (`string(40)`, `nullable`) — catálogo fixo opcional: `'classico' | 'campo' | 'praia' | 'minimalista' | 'boho' | 'urbano' | 'intimo' | 'destination'`
- `couple_brief` (`text`, `nullable`) — breve apresentação/briefing do casal para fornecedores (validação `max:1000`)
- `public_profile_enabled` (`boolean`, default `true`) — permite ao casal desativar `/noivos/{slug}` a qualquer momento (`404` na rota e omissão do link na mensagem inicial)

### Model `App\Models\VendorContactClick`
- `public const UPDATED_AT = null;`
- `#[Fillable(['vendor_profile_id', 'user_id', 'wedding_id', 'channel', 'source', 'category_context', 'region_context', 'visitor_hash', 'created_at'])]`
- Constantes:
  - `CHANNEL_WHATSAPP = 'whatsapp'`
  - `CHANNEL_INSTAGRAM = 'instagram'`
  - `CHANNELS = [self::CHANNEL_WHATSAPP, self::CHANNEL_INSTAGRAM]`
  - `SOURCE_CARD = 'card'`
  - `SOURCE_DETAIL = 'detail'`
  - `SOURCE_BANNER = 'banner'`
  - `SOURCES = [self::SOURCE_CARD, self::SOURCE_DETAIL, self::SOURCE_BANNER]`
- Relacionamentos: `vendorProfile()` (`BelongsTo`), `user()` (`BelongsTo`), `wedding()` (`BelongsTo`).
- Casts explícitos: `'created_at' => 'datetime'`.

### Atualizações em `App\Models\VendorProfile`
- **Remover** `'price_from'` de `#[Fillable]` e de `casts()`.
- **Adicionar** `'preferred_contact_channel'` em `#[Fillable]`.
- Relacionamento `contactClicks(): HasMany` (`hasMany(VendorContactClick::class)`).
- **Preservar integralmente** `officialInstagramHandle()` e `instagramProfileUrl()` da [Spec 17](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md) (exclusivos do selo Verificado via OAuth).
- Novos helpers puros/stateless:
  - `publicInstagramHandle(): ?string` — prioriza `officialInstagramHandle()` e faz fallback para `$this->instagram` normalizado com `@`.
  - `publicInstagramUsername(): ?string` — retorna apenas o `username` sem `@`, validado contra `/^[a-zA-Z0-9._]{1,30}$/` (retorna `null` se inválido).
  - `instagramContactUrl(): ?string` — retorna `'https://ig.me/m/'.$username` quando `publicInstagramUsername()` não for `null`.
  - `resolvedPreferredContactChannel(): ?string` — respeita `$this->preferred_contact_channel` se o canal correspondente estiver configurado e válido; senão retorna `'whatsapp'` se disponível, depois `'instagram'`, ou `null`.
  - `availableContactChannels(): array` — retorna lista ordenada com o canal preferido em primeiro lugar (`['whatsapp', 'instagram']`, `['instagram', 'whatsapp']`, `['whatsapp']`, `['instagram']` ou `[]`).
  - `hasAnyContactChannel(): bool` — retorna `count($this->availableContactChannels()) > 0`.

### Atualizações em `App\Models\Wedding`
- Adicionar `'estimated_guests'`, `'wedding_style'`, `'couple_brief'` e `'public_profile_enabled'` em `#[Fillable]`.
- Adicionar casts: `'estimated_guests' => 'integer'`, `'public_profile_enabled' => 'boolean'`.
- Constantes de estilo (`STYLE_CLASSICO`, `STYLE_CAMPO`, `STYLE_PRAIA`, `STYLE_MINIMALISTA`, `STYLE_BOHO`, `STYLE_URBANO`, `STYLE_INTIMO`, `STYLE_DESTINATION` e `STYLES`).
- Helper estático puro `styleLabels(): array` e método `styleLabel(): ?string`.
- Método `publicProfileUrl(): ?string`:
  ```php
  public function publicProfileUrl(): ?string
  {
      if (! $this->public_profile_enabled || blank($this->slug)) {
          return null;
      }

      return route('couple.public-profile', ['slug' => $this->slug]);
  }
  ```

---

## 3. Remoção Completa de `price_from` (Inventário Exato)

| Arquivo | Ação na Spec 21 |
| :--- | :--- |
| `app/Models/VendorProfile.php` | Remover `'price_from'` de `#[Fillable]` e `'price_from' => 'decimal:2'` de `casts()`. |
| `app/Livewire/Vendor/VendorProfileModal.php` | Remover propriedade `public ?string $price_from`, regras/mensagens de validação e atribuições em `fillProfileForm()`, `prefillProfileFormFromUser()`, `saveVendorProfile()` e `resetFormFields()`. |
| `resources/views/livewire/vendor/vendor-profile-modal.blade.php` | Remover o bloco de input `#profile_price_from`. |
| `resources/views/components/vendor/showcase-card.blade.php` | Remover exibição *"A partir de R$ ..."*. |
| `resources/views/livewire/vendor/vendor-detail-modal.blade.php` | Remover bloco *"Pacotes a partir de R$ ..."*. |
| `resources/views/livewire/dashboard/user-panel.blade.php` | Remover *"• A partir de R$ ..."* no cabeçalho do fornecedor. |
| `app/Services/WeddingVendorLinkService.php` | Alterar `'estimated_amount' => $vendorProfile->price_from ?? 0` para `'estimated_amount' => 0`. |
| `app/Services/VendorScheduleService.php` | Remover `'price_from'` em `resolveOrCreateProfileForUser()` e ajustar o fallback de `whatsapp` para aceitar criação/resolução quando o fornecedor informar apenas Instagram. |
| `database/factories/VendorProfileFactory.php` | Remover `price_from`, definir `preferred_contact_channel` e adicionar states opcionais (`whatsappOnly()`, `instagramOnly()`). |
| `database/seeders/VendorSeeder.php` | Remover `price_from` e incluir exemplos reais com só WhatsApp, só Instagram e ambos (com preferências distintas). |

> **O que NÃO muda:** as colunas financeiras privadas `wedding_vendors.estimated_amount`, `contracted_amount` e `paid_amount` permanecem intactas. Elas representam o orçamento e controle interno do casal e a agenda contratada do fornecedor após a negociação em conversa.

---

## 4. Perfil Público dos Noivos para Fornecedores (`/noivos/{slug}`)

### Rota & Componente
- **Rota:** `GET /noivos/{slug}` → `App\Livewire\Wedding\PublicCoupleProfile` (`name('couple.public-profile')`).
- **Layout:** `#[Layout('layouts::public')]`.
- **Proteção contra indexação:** enviar cabeçalho HTTP `X-Robots-Tag: noindex, nofollow` (via middleware leve ou response header) **e** `<meta name="robots" content="noindex, nofollow">` no `<head>` quando a rota exigir privacidade em buscadores.
- **Generalização de `resources/views/layouts/public.blade.php`:** ajustar título padrão e rodapé (atualmente hardcoded como *"Lista de Presentes — Nosso Voto"* e *"Lista de presentes acolhedora e segura"*) para aceitar textos neutros da marca ou slot/variável opcional, atendendo tanto `/casamento/{slug}` quanto `/noivos/{slug}`.

### Escopo de Exibição (Exclusivamente Briefing do Evento)
A consulta no componente executa **1 única query** na tabela `weddings`:

```php
Wedding::query()
    ->where('slug', $this->slug)
    ->where('public_profile_enabled', true)
    ->firstOrFail();
```

Campos exibidos em layout acolhedor **Terracota & Areia** (mobile-first):
- Nomes do casal (`coupleTitle()`);
- Data do casamento + contagem regressiva (`daysUntilWedding()`) ou *"Data a definir"*;
- Cidade / UF + Polo Regional (`BrazilRegions::resolveRegion` / `BrazilRegions::name`);
- Local / Espaço (`venue_name`, se preenchido);
- Estimativa de convidados (`estimated_guests`, se preenchido, com `tabular-nums`);
- Estilo do casamento (`styleLabel()`, se preenchido);
- Briefing / apresentação do casal (`couple_brief`, se preenchido);
- Rodapé discreto institucional do Nosso Voto com CTA opcional para fornecedores conhecerem a plataforma.

### Garantias Rígidas de Privacidade
**Nunca** consultar nem renderizar em `/noivos/{slug}`:
- `estimated_budget` ou qualquer métrica financeira;
- fornecedores cadastrados/contratados (`wedding_vendors`) ou valores pagos;
- checklist privado (`wedding_checklist_items`) ou calendário interno (`wedding_events`);
- e-mail, telefone privado ou dados do usuário (`users`);
- lista de presentes (`gift_items`), carteira Pix (`wallet_*`) ou `pix_key`.

### Gestão pelo Casal (`WeddingSettingsModal`)
- Adicionar campos opcionais em `App\Livewire\Wedding\Modals\WeddingSettingsModal` e `resources/views/livewire/wedding/modals/wedding-settings-modal.blade.php`:
  - `estimated_guests` (`nullable|integer|min:1|max:5000`);
  - `wedding_style` (`nullable`, `Rule::in(Wedding::STYLES)`);
  - `couple_brief` (`nullable|string|max:1000`);
  - `public_profile_enabled` (`boolean`, rótulo: *"Permitir que fornecedores visualizem o perfil do nosso casamento pelo link"*).
- Exibir o link `/noivos/{slug}` com `<x-ui.copy-button>` e ação *"Pré-visualizar perfil"* quando `public_profile_enabled` estiver ativo (no modal de configurações e/ou card de resumo no `CoupleDashboard`).

---

## 5. Serviço de Contato, Mensagem Inicial & Redirecionamento Rastreado

### Service Stateless `App\Services\VendorContactService`
100% stateless e compatível com Laravel Octane (zero propriedades estáticas mutáveis, zero estado retido entre requisições).

#### Normalização de Instagram (`normalizeInstagramHandle`)
- Aceita `@usuario`, `usuario`, `https://instagram.com/usuario/`, `https://www.instagram.com/usuario?igsh=...`, `ig.me/m/usuario`.
- Extrai o username, converte para minúsculas e valida contra `/^[a-zA-Z0-9._]{1,30}$/`.
- Retorna `@usuario` quando válido ou `null` caso contrário.

#### Mensagem Inicial (`buildInitialMessage`)
Assinatura: `buildInitialMessage(VendorProfile $vendor, ?Wedding $wedding = null, ?string $categoryFilter = null, ?string $regionSlug = null): string`

- **Casal autenticado com casamento (`$wedding !== null`):**
  - Resolve a categoria priorizando `$categoryFilter` (se o fornecedor atender aquela categoria), senão `$vendor->categoryLabel()`.
  - Com `public_profile_enabled === true` (inclui link do perfil):
    > `"Olá, {business_name}! Encontrei seu perfil no Nosso Voto. Somos {coupleTitle}, vamos casar em {dd/mm/YYYY ou 'data a definir'} em {cidade - UF} e gostaríamos de conversar sobre {categoria}. Veja o perfil do nosso casamento com os detalhes: {url_perfil_noivos}"`
  - Com `public_profile_enabled === false` (omite a frase do link):
    > `"Olá, {business_name}! Encontrei seu perfil no Nosso Voto. Somos {coupleTitle}, vamos casar em {dd/mm/YYYY ou 'data a definir'} em {cidade - UF} e gostaríamos de conversar sobre {categoria}."`
- **Visitante (`guest`) ou usuário sem casamento:**
  - Com região filtrada válida:
    > `"Olá, {business_name}! Encontrei seu perfil no Nosso Voto e gostaria de conversar sobre {categoria} para um casamento em {nome_da_regiao}. Podemos falar sobre disponibilidade e orçamento?"`
  - Sem região filtrada:
    > `"Olá, {business_name}! Encontrei seu perfil no Nosso Voto e gostaria de conversar sobre {categoria} para um casamento. Podemos falar sobre disponibilidade e orçamento?"`

#### URLs Seguras Server-Side
- `buildWhatsappContactUrl(VendorProfile $vendor, ?Wedding $wedding = null, ?string $categoryFilter = null, ?string $regionSlug = null): ?string` → `'https://wa.me/'.$digits.'?text='.rawurlencode($message)` (ou `null` se `< 10` dígitos).
- `buildInstagramContactUrl(VendorProfile $vendor): ?string` → `'https://ig.me/m/'.$username` (ou `null` se username inválido).
- `resolveDestinationUrl(VendorProfile $vendor, string $channel, ?Wedding $wedding = null, ?string $categoryFilter = null, ?string $regionSlug = null): ?string` → despacha apenas para os dois métodos acima (proteção estrita contra *open-redirect*).

#### Registro de Clique com Privacidade e Anti-Duplicidade (`recordContactClick`)
- **Exclusão de auto-clique:** se `$user !== null && $vendor->user_id === $user->id`, **não** grava registro (retorna `recorded: false`), mas permite o redirecionamento `302` normalmente para o fornecedor testar seus botões.
- **`visitor_hash` sem PII:** `hash_hmac('sha256', $identifier, (string) config('app.key'))`, onde `$identifier` é `'user:'.$user->id` para autenticados ou `'guest:'.($sessionId !== '' ? $sessionId : $ip.'|'.$userAgent)` para visitantes. Nunca persistir IP bruto.
- **Deduplicação de 10 minutos:** antes de inserir, verifica se já existe linha em `vendor_contact_clicks` com mesmo `(vendor_profile_id, channel, visitor_hash)` e `created_at >= now()->subMinutes(10)`. Se existir, ignora a inserção repetida.
- Caso contrário, insere 1 linha append-only em `vendor_contact_clicks`.

#### Agregação SQL Única (`buildVendorMetrics`)
Retorna em **1 única query PostgreSQL** (com `COUNT(*) FILTER (WHERE ...)`):
- `total30Days` (`int`)
- `whatsapp30Days` (`int`)
- `instagram30Days` (`int`)
- `total7Days` (`int`)
- `totalAllTime` (`int`)
- `whatsappSharePercent` (`int`, 0–100)
- `instagramSharePercent` (`int`, 0–100)

```sql
SELECT
    COUNT(*) AS total_all_time,
    COUNT(*) FILTER (WHERE created_at >= :thirtyDaysAgo) AS total_30_days,
    COUNT(*) FILTER (WHERE created_at >= :sevenDaysAgo) AS total_7_days,
    COUNT(*) FILTER (WHERE channel = 'whatsapp' AND created_at >= :thirtyDaysAgo) AS whatsapp_30_days,
    COUNT(*) FILTER (WHERE channel = 'instagram' AND created_at >= :thirtyDaysAgo) AS instagram_30_days
FROM vendor_contact_clicks
WHERE vendor_profile_id = :vendorProfileId;
```

### Controller & Rota (`App\Http\Controllers\Vendor\VendorContactRedirectController`)
- **Rota em `routes/web.php`:**
  ```php
  Route::get('/vitrine/{slug}/conversar/{channel}', VendorContactRedirectController::class)
      ->whereIn('channel', VendorContactClick::CHANNELS)
      ->middleware('throttle:60,1')
      ->name('showcase.contact');
  ```
- **Fluxo do controller:**
  1. Sanitiza query params opcionais: `categoria`, `regiao`, `origem` (normalizando `origem` para `SOURCES` com fallback `'card'`).
  2. Busca `VendorProfile::query()->where('slug', $slug)->firstOrFail()`.
  3. Resolve `$wedding` apenas se o usuário autenticado for casal ou admin (`$user->isCouple() || $user->isAdmin()`).
  4. Resolve `$destinationUrl = $contactService->resolveDestinationUrl(...)`; se `null`, aborta com `404`.
  5. Registra o evento via `$contactService->recordContactClick(...)`.
  6. Retorna `redirect()->away($destinationUrl)` (`302 Found`).

> **Limitação oficial do Instagram Direct:** o link `https://ig.me/m/{username}` não aceita parâmetro `?text=` pré-preenchido. Por isso, no clique do botão do Instagram na UI, um micro-handler **Alpine.js** (1 clique, sem modal) copia automaticamente a mensagem inicial (já contendo `/noivos/{slug}` para casais) via `navigator.clipboard.writeText(...)` e dispara o Toast global (`"Mensagem com o link do seu perfil copiada! Cole no Direct do Instagram."` ou versão visitante) enquanto o `<a href="{{ route('showcase.contact', ...) }}" target="_blank" rel="noopener noreferrer">` abre o Direct em nova aba.

---

## 6. UI/UX Mobile-First (Paleta Terracota & Areia)

### Modal de Perfil do Fornecedor (`VendorProfileModal` & Blade)
- Remover `#profile_price_from`.
- Seção **"Canais de Contato na Vitrine"** com texto explicativo: *"Informe pelo menos um canal (WhatsApp ou Instagram). Não exibimos preços na Vitrine — o foco é gerar conversa direta com os noivos."*
- `whatsapp` passa a ser obrigatório **apenas** se `instagram` estiver vazio (validação de pelo menos 1 canal preenchido e válido: WhatsApp com mín. 10 dígitos **ou** Instagram normalizável).
- `instagram` é normalizado no save (`@usuario`), exibindo nota quando a conta estiver verificada via OAuth (prioridade do `@` oficial).
- Seletor visual de `preferred_contact_channel` (**WhatsApp** vs. **Instagram**) exibido via Alpine.js quando ambos estiverem preenchidos; no backend, limpar/ajustar automaticamente caso um canal seja removido.

### Vitrine (`VendorShowcase`, `showcase-card.blade.php`, `vendor-detail-modal.blade.php` e Banner)
- **Zero exibição de preço** em qualquer ponto da Vitrine.
- **Hierarquia invertida (Conversa em 1º lugar):**
  - **CTA primário Terracota** (`bg-[#C25E38] hover:bg-[#A84D2B] text-white min-h-[44px]`) no canal preferido: *"Conversar no WhatsApp"* ou *"Conversar no Instagram"*.
  - **CTA secundário** (`min-h-[44px]`) no outro canal quando ambos existirem:
    - WhatsApp secundário: `border-[#5A8F7B]/30 bg-[#EBF3F0] text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white`.
    - Instagram secundário: `border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38]`.
  - Ambos com `target="_blank" rel="noopener noreferrer"` apontando para `route('showcase.contact', [...])` com `origem` (`card`, `detail` ou `banner`).
  - **Visitantes (`guest`)** conversam em 1 clique sem barreira de login.
- **Atalho opcional "Salvar em Em orçamento" (para casais logados):**
  - Botão discreto abaixo dos CTAs de conversa (*"Salvar em Em orçamento"* → quando salvo, badge/link *"Em orçamento • Ver no Painel"*).
  - **Sugestão inline reativa via Alpine.js** (zero modal, zero query extra): ao clicar em WhatsApp ou Instagram em um card/detalhe ainda não salvo, exibe discretamente abaixo dos botões: *"Iniciou conversa? Salvar em Em orçamento"* com botão 1-clique (`wire:click="linkVendorToWedding(...)"`).
- **Sem N+1:** passar `$coupleWedding` (já resolvido em `VendorShowcase::coupleWedding()`) ao `<x-vendor.showcase-card>` para montar o texto copiável do Instagram apenas quando o fornecedor possuir Instagram, sem nenhuma query adicional por card.

### Painel do Fornecedor (`UserPanel.php` & `user-panel.blade.php`)
- Remover exibição de `price_from` no cabeçalho; exibir canais ativos (WhatsApp/Instagram) e indicação do canal preferido.
- Novo bloco isolado `@island(name: 'vendor-contact-metrics')` na aba `overview`, alimentado por `#[Computed] public function contactMetrics(): array`:
  - 3 `<x-ui.stat-card>` com `tabular-nums`:
    1. **Conversas Iniciadas (30 dias)** (subtítulo: últimos 7 dias + total histórico);
    2. **Via WhatsApp (30 dias)** (subtítulo: % de participação);
    3. **Via Instagram (30 dias)** (subtítulo: % de participação).
  - Empty state acolhedor quando `totalAllTime === 0`, com botão direto `@click="$dispatch('open-vendor-profile-modal')"` para revisar canais e descrição.
  - Zero nomes ou dados pessoais de casais exibidos nos KPIs.

---

## 7. Regras de Arquitetura Livewire 4, Laravel Octane & Segurança

- `VendorContactService` 100% stateless e compatível com workers persistentes do **Laravel Octane** (zero `static $...` mutável, zero retenção de `Request`/`Auth::user()`).
- Zero `Schema::hasTable()` em runtime.
- Zero re-render ou re-query da listagem da Vitrine ao clicar nos links de WhatsApp/Instagram (links `target="_blank"` para rota HTTP dedicada).
- Zero queries em `vendor_contact_clicks` quando o fornecedor estiver na aba `portfolio` do `UserPanel` (isolamento com `@island` + `#[Computed]`).
- Proteção contra *open-redirect*: destinos construídos exclusivamente server-side em `https://wa.me/...` e `https://ig.me/m/...`.
- Rate limit `throttle:60,1` em `GET /vitrine/{slug}/conversar/{channel}`.
- Privacidade em `/noivos/{slug}`: cabeçalho `X-Robots-Tag: noindex, nofollow`, `<meta name="robots" content="noindex, nofollow">`, respeito a `public_profile_enabled` e zero vazamento de orçamento, contratos, checklist, e-mail, presentes ou carteira Pix.
- Feedback ao usuário sempre via Toast global (`<x-toast :listen="true" />`), sem badges fixos ou `$statusMessage`.

---

## 8. Plano de Testes Automatizados (por Módulo de Domínio)

- **`tests/Feature/Showcase/VendorShowcaseTest.php`:**
  - Ausência total de `price_from` / *"A partir de R$"* nos cards, banner e modal de detalhes.
  - Renderização de CTAs diretos para fornecedor WhatsApp-only, Instagram-only e ambos (com destaque visual do canal preferido).
  - Mensagem pré-preenchida do WhatsApp contendo o link `/noivos/{slug}` para casal autenticado com `public_profile_enabled = true`.
  - Omissão do link `/noivos/{slug}` na mensagem quando `public_profile_enabled = false`.
  - Mensagem contextual para visitante (`guest`) sem exigir login.
  - Redirect `302` em `GET /vitrine/{slug}/conversar/{channel}` (WhatsApp e Instagram), `404` para canal ausente/inválido e garantia anti-open-redirect.
  - Registro em `vendor_contact_clicks`, deduplicação em 10 minutos, nova contabilização após 10 minutos e auto-clique do dono ignorado.
  - Vínculo via `WeddingVendorLinkService` criando registro com `status = quoting` e `estimated_amount = 0`.
  - Regressão de queries (`DB::listen()`) confirmando ausência de N+1 na listagem da Vitrine.
- **`tests/Feature/Vendor/VendorScheduleTest.php`:**
  - Remoção de `price_from` dos testes existentes de `VendorProfileModal`.
  - Validação de canais: aceita só WhatsApp, só Instagram, ambos com canal preferido; rejeita ambos vazios; normaliza URL/`@` do Instagram; rejeita handle inválido; limpa/ajusta `preferred_contact_channel` se um canal for removido.
- **`tests/Feature/Dashboard/UserPanelTest.php`:**
  - Ausência de `price_from` no cabeçalho do painel do fornecedor.
  - Exibição dos KPIs agregados (30 dias, 7 dias, total, quebra WhatsApp vs. Instagram e %) e empty state.
  - Regressão de queries (`DB::listen()`) garantindo 1 única query agregada em `vendor_contact_clicks` na aba `overview` e 0 queries na aba `portfolio`.
- **`tests/Feature/Wedding/PublicCoupleProfileTest.php` (novo módulo de teste):**
  - Renderização de `/noivos/{slug}` com nomes, data, cidade/UF, local, convidados, estilo e briefing + cabeçalho `X-Robots-Tag: noindex, nofollow`.
  - Retorno `404` quando `public_profile_enabled = false` ou slug inexistente.
  - Garantia estrita de privacidade (zero menção a `estimated_budget`, contratos, presentes, carteira Pix ou `pix_key`).
  - Regressão `DB::listen()` confirmando exatamente 1 query na tabela `weddings`.
- **`tests/Feature/Wedding/BudgetTest.php`:**
  - Salvamento e validação de `estimated_guests`, `wedding_style`, `couple_brief` e `public_profile_enabled` via `WeddingSettingsModal`.

---

## 9. Critérios de Aceite

- [x] Coluna `price_from` removida de `vendor_profiles` e de toda a UI, services, factories e seeders (mantendo `wedding_vendors.estimated_amount` intacto).
- [x] `vendor_profiles.whatsapp` anulável, `preferred_contact_channel` persistido e validação exigindo ao menos 1 canal válido (WhatsApp ou Instagram).
- [x] `WeddingVendorLinkService` salva fornecedores da Vitrine com `status = quoting` e `estimated_amount = 0`.
- [x] Nova página pública `/noivos/{slug}` exibe apenas briefing do casamento com `noindex, nofollow`, respeita `public_profile_enabled` e executa 1 única query em `weddings`.
- [x] `WeddingSettingsModal` permite editar convidados estimados, estilo, briefing, visibilidade pública e copiar o link `/noivos/{slug}`.
- [x] CTAs diretos (sem modal intermediário) na Vitrine e banner abrem WhatsApp (com mensagem pré-preenchida e link `/noivos/{slug}` para casais) e Instagram Direct (`ig.me/m/{username}` com cópia automática da mensagem + Toast).
- [x] Rota `GET /vitrine/{slug}/conversar/{channel}` com `throttle:60,1`, anti-open-redirect, exclusão de auto-clique e deduplicação de 10 minutos gravando em `vendor_contact_clicks` (sem IP bruto).
- [x] Painel do fornecedor exibe KPIs agregados via `@island(name: 'vendor-contact-metrics')` com 1 query SQL na aba `overview` e 0 queries na aba `portfolio`.
- [x] Todos os testes listados na Seção 8 e `./vendor/bin/pint --test` passando no container `app`.
- [x] Spec movida de `docs/specs/ativas/` para `docs/specs/arquivadas/` após conclusão.
