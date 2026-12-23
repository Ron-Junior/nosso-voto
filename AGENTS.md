# Diretrizes do Projeto — **Nosso Voto**

Este repositório contém a plataforma **Nosso Voto** (`PHP 8.5` + `Laravel 13` + `Laravel Octane` + `Livewire 4` + `Tailwind CSS` + `PostgreSQL 18`).

## Ambiente 100% Docker

- **Não** instalar PHP, Composer, Node ou PostgreSQL no host.
- Executar todos os comandos de backend via container `app`:
  - `docker compose exec -T app php artisan test`
  - `docker compose exec -T app ./vendor/bin/pint --test`
  - `docker compose exec -T app php artisan migrate --force`
- Executar comandos de frontend via container `vite`:
  - `docker compose exec -T vite npm run build`

## Laravel Octane & Estado por Requisição

A aplicação executa em workers persistentes do **Laravel Octane** — todo código deve evitar vazamento de estado entre requisições:

- **Proibido usar propriedades estáticas mutáveis (`static $...`):** nunca armazenar flags, caches em memória, usuários, casamentos, fornecedores ou dados de requisição em propriedades estáticas de classes.
- **Métodos estáticos devem ser puros/stateless:** utilizar métodos estáticos apenas para helpers sem estado (ex.: mapas de constantes/labels, formatação, cálculos puros), nunca para manter ou mutar estado compartilhado entre requisições.
- **Estado temporário por requisição:** usar `$this->app->scoped(...)`, `Illuminate\Support\Facades\Context` ou `Cache::memo()` (o Octane reinicia/limpa instâncias `scoped` e caches de request ao final de cada requisição).
- **Singletons (`$this->app->singleton(...)`):** nunca injetar nem reter `Request`, `Auth::user()`, `Config` mutável ou `Application` dentro de um singleton; preferir `scoped()` ou resolução sob demanda via container.

## Produção no Fly.io (Plano Gratuito — 1 Machine de 512 MB)

A operação em produção prioriza permanecer dentro da cota gratuita do **Fly.io** (≤ `$5/mês` na região `iad`, com **1 única Machine** `shared-cpu-1x` de `512 MB` RAM + `512 MB` swap, mesmo considerando 1 Volume opcional de `1 GB` em `/data/redis` a `+$0,15/mês`) combinada ao **Neon PostgreSQL 18**:

- **1 única Machine (All-in-One via `supervisord`):** não adicionar Machines extras nem serviços pagos (ex.: Redis gerenciado, workers em máquinas separadas) sem aprovação explícita. No Fly.io a cobrança é por Machine — múltiplos processos devem coexistir na mesma Machine de `512 MB` (Modo 2 da Spec 20).
- **Orçamento rígido de RAM (`~310–340 MB` totais, mantendo `~170–200 MB` livres anti-OOM):**
  - **FrankenPHP / Octane:** manter `--workers=2`, `--max-requests=500`, `opcache.memory_consumption = 96` e `memory_limit = 128M` (`docker/php/php.prod.ini`). Não elevar esses limites sem revisar o orçamento total.
  - **Redis local (`127.0.0.1`):** `--maxmemory 48mb --maxmemory-policy volatile-lru --appendonly yes --save ""` (sem snapshots RDB/`fork()` para evitar picos copy-on-write em `512 MB`).
  - **Filas e Scheduler:** no máximo 1 processo `queue:work redis --queue=payments,integrations,default --sleep=2 --memory=96`, e `crond` do Alpine (`schedule:run` a cada 1 min, `~2 MB`) em vez de `php artisan schedule:work` residente (`~30 MB`).
  - **Código econômico em memória:** usar `chunkById()`/`lazyById()` em lotes; nunca carregar grandes coleções ou processar arquivos/imagens/PDFs pesados em memória na Machine.
- **Zero polling no Neon PostgreSQL & eficiência de conexões:**
  - **Proibido** usar `QUEUE_CONNECTION=database` em produção no Fly.io (evita polling contínuo e gasto de compute no Neon). Usar Modo 1 (`sync`/`cookie`/`file`) antes da Spec 20 e Modo 2 (Redis local `127.0.0.1` DBs `0`–`3` + `queue:work redis`) a partir da Spec 20.
  - Preservar `DB_PERSISTENT=false` e `DB_EMULATE_PREPARES=true` (pooler Neon + Octane) e evitar `wire:poll` permanente em telas ociosas.
- **Deploy, `release_command` e armazenamento efêmero:**
  - `release_command = "php artisan migrate --force"` executa em Machine efêmera **sem** `supervisord`/`redis-server` local — migrações e boot de console não podem depender de Redis (evitar flags como `--isolated` apoiadas em lock Redis).
  - Manter `min_machines_running = 1` (para `crond` e `queue:work` não hibernarem) e `kill_signal = "SIGTERM"` / `kill_timeout = "30s"` para shutdown gracioso.
  - O disco da Machine é efêmero (exceto o volume opcional `/data/redis`): futuros uploads de usuários devem ir para object storage (S3/R2/Tigris), nunca para o filesystem local.

## Livewire 4: Estado, `#[Computed]`, `@island` e Componentização

- **Propriedades `public` mínimas:** manter em `public` apenas estado mínimo de entrada/UI (filtros, campos de formulário, flags de modal, IDs e identificadores/seeds com `#[Locked]`). Nunca armazenar Eloquent `Model`, `Collection`, payloads grandes (ex.: Base64 de QR Code) ou `$statusMessage` em propriedades `public`.
- **`#[Computed]` para memoização e carregamento lazy:** usar `#[Computed]` no lugar de propriedades manuais `private ?Model $cached...`, e para dados condicionais (modais, abas, modos de visualização). Sempre proteger modais condicionais com `@if ($showModal)` no Blade (nunca apenas `x-show`), para que `#[Computed]` não execute com o modal fechado.
- **`render()` sem efeitos colaterais:** nunca mutar propriedades públicas dentro de `render()`; normalizações de estado pertencem a `mount()`, hooks `updated*` ou actions.
- **Alpine.js antes de `wire:model.live`:** evitar `wire:model.live` para cálculos puros, seleção sobre coleções já carregadas (ex.: trocar de dia dentro do mesmo mês no calendário) ou previews de data/valor que não dependam de consulta ao banco; calcular reativamente no cliente com Alpine.js.
- **Isolamento com `@island`:** usar `@island` do Livewire 4 + `#[Computed]` para isolar seções/widgets independentes e atualizar apenas a ilha afetada com `$this->renderIsland(...)`, evitando re-queries em seções não relacionadas.
- **Composição e paginação:** preferir composição (subcomponentes dedicados e Services) em vez de herança entre componentes Livewire (`extends OutroComponente`), e paginar listagens públicas ou crescentes com ordenação determinística compatível com Octane (sem `setseed()` de sessão). Nunca usar `Schema::hasTable()` em runtime.
- **Regressão de queries:** adicionar testes com `DB::listen()` garantindo que otimizações críticas e novos modais mantenham zero queries desnecessárias no carregamento inicial e zero re-queries da página-pai ao abrir/fechar modais.

### Componentização Blade + Livewire 4 (Payload HTML & Queries)

- **Modais: Shell em Blade + Conteúdo Livewire Sob Demanda:**
  - Todo modal deve usar o componente Blade `<x-ui.modal>` (nunca duplicar overlays `fixed inset-0` manualmente).
  - O conteúdo interativo ou com queries de um modal deve viver em um componente Livewire dedicado, **montado apenas quando aberto** via `<livewire:ui.modal-host />` (com allowlist estrita `ALLOWED_MODALS`) — ou, quando exigir deep-link SSR, protegido com `@if ($open)` sem renderizar DOM fechado (proibido `x-show` isolado para modais com estado/queries).
  - Páginas-pai não devem guardar propriedades `public` de formulários de modais nem re-executar queries da listagem ao abrir/fechar modais.
  - Parâmetros vindos de eventos de abertura (`$params`) são não-confiáveis: resolver `Wedding`/`VendorProfile` server-side via `Auth::user()` (ou `InviteTokenAccessResolver` validado) e checar posse com `where('wedding_id', ...)->findOrFail(...)`.
- **Critério de Decisão (Blade vs Livewire vs `@island` vs Alpine.js):**
  - **Componente Blade (`<x-ui.*>`, `<x-calendar.*>`, `<x-wedding.*>`, `<x-vendor.*>`):** qualquer UI reutilizável sem estado próprio de servidor (casca de modal, cards de KPI, badges, campos de formulário, empty states, botões de cópia, grades de calendário).
  - **Livewire filho / Modal sob demanda:** formulários/modais, abas independentes ou blocos pesados cujas queries só devem rodar quando visíveis.
  - **`@island` + `#[Computed]`:** seções independentes na mesma tela cujas queries não devem rodar quando outra seção muda.
  - **Alpine.js + JS estático:** previews de cálculo, filtros sobre dados já carregados, clipboard e disparo de `$dispatch('open-modal', ...)`. Proibido serializar tabelas estáticas grandes via `@js(...)` em views Livewire (ex.: cidades brasileiras → usar módulo JS estático em `resources/js/`).
- **Toast Global Único:** usar `$this->dispatch('toast', message: ...)` capturado pelo `<x-toast :listen="true" />` do layout, sem declarar `public string $statusMessage` ou `<x-toast>` interno por componente.

## Diretrizes de Interface & Dashboard

Consulte as regras completas em [docs/DIRETRIZES_DASHBOARD.md](docs/DIRETRIZES_DASHBOARD.md) e na skill `.agents/skills/mobile-first-layout/SKILL.md`:

- **Separação de Layouts:**
  - `/` é uma Landing Page dedicada (`resources/views/welcome.blade.php`), sem estrutura de dashboard.
  - `/login` e `/cadastro` usam `layouts::guest` (`resources/views/layouts/guest.blade.php`).
  - Áreas logadas usam `layouts::app` (`resources/views/layouts/app.blade.php`).
- **Sem menções a "Plano 100% Gratuito" no Dashboard:**
  - **Não** exibir selos, badges ou textos dizendo que o plano é *"100% Gratuito"* ou *"Sem mensalidades"* dentro do dashboard/painel logado. Essa comunicação fica restrita à Landing Page e ao fluxo de cadastro.
- **Linguagem Simples (Zero Termos Técnicos para o Usuário):**
  - **Todo** texto visível ao usuário em qualquer tela (Noivos, Fornecedor, Cerimonialista, Público, **Admin** e extensão Chrome) — incluindo labels, botões, dicas, badges, validações, toasts e mensagens de erro — deve usar português simples e cotidiano, proibindo termos técnicos (`OAuth`, `Paywall`, `Webhook`, `Feature Flag`, `Token`, `Tokenizado`, `PWA`, `URL`, `Slug`, `Moodboard`, `Clipper`, `Service Worker`, `HTTP 4xx/5xx`, `Landing Page`, `Modal`, `Beta`, `Sync`, `em segundo plano`, etc.) e nunca expondo mensagens cruas de exceção (`$exception->getMessage()`) ao usuário. Apenas termos do cotidiano popular (`Pix`, `WhatsApp`, `Instagram`, `Pinterest`, `Google Chrome`, `Mercado Pago`, `QR Code`, `link`) são aceitos; consulte a tabela completa em [docs/DIRETRIZES_DASHBOARD.md](docs/DIRETRIZES_DASHBOARD.md).
- **Paleta Terracota & Areia:** `#FBF9F7` (fundo), `#FFFFFF` (cards), `#EAE0DA` (bordas), `#C25E38` (primária / `#A84D2B` hover / `#F9EBE6` suave), `#2C2523` (texto / `#6E625F` secundário), `#5A8F7B` (status positivo).
- **Feedback de Ações via Toast:** quando uma ação é concluída, exibir um **toast** flutuante temporário de confirmação, e não um badge ou alerta fixo inline.
- **Mobile-first:** alvos de toque `min-h-[44px]`/`min-h-[48px]`, cards escaneáveis no celular em vez de tabelas largas, números financeiros com `tabular-nums`.

## Conformidade com Privacidade e Documentos Públicos

- **Validação obrigatória a cada modificação:** antes de concluir qualquer alteração no sistema (novos campos coletados, novas integrações com terceiros, mudanças em pagamentos/taxas, permissões, armazenamento de mídias ou fluxos de exclusão/desconexão), **sempre** verificar se o comportamento está 100% alinhado com a **Política de Privacidade** (`/privacidade`), os **Termos de Uso** (`/termos`), as **Instruções de Exclusão de Dados** (`/exclusao-de-dados`) e qualquer outra documentação pública ou legal da plataforma.
- **Atualização sincronizada:** caso uma mudança altere dados coletados, integrações externas, regras comerciais ou direitos do titular, atualizar os documentos públicos correspondentes (em `resources/views/legal/` e na documentação pública) e revisar a data de última atualização na mesma entrega, mantendo linguagem simples (sem termos técnicos).

## Organização dos Testes e Specs

- **Testes por Módulo:** organize testes em `tests/Feature/<Modulo>/...Test.php` (nunca crie um arquivo de teste por spec).
- **Fluxo de Specs:** siga a ordem em `docs/specs/README.md` e mova cada spec concluída de `docs/specs/ativas/` para `docs/specs/arquivadas/`.
