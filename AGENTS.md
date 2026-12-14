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

## Livewire 4: Estado, `#[Computed]`, `@island` e Componentização

- **Propriedades `public` mínimas:** manter em `public` apenas estado mínimo de entrada/UI (filtros, campos de formulário, flags de modal, IDs e identificadores/seeds com `#[Locked]`). Nunca armazenar Eloquent `Model`, `Collection` ou listas derivadas em propriedades `public`.
- **`#[Computed]` para memoização e carregamento lazy:** usar `#[Computed]` no lugar de propriedades manuais `private ?Model $cached...`, e para dados condicionais (modais, abas, modos de visualização). Sempre proteger modais condicionais com `@if ($showModal)` no Blade (nunca apenas `x-show`), para que `#[Computed]` não execute com o modal fechado.
- **`render()` sem efeitos colaterais:** nunca mutar propriedades públicas dentro de `render()`; normalizações de estado pertencem a `mount()`, hooks `updated*` ou actions.
- **Alpine.js antes de `wire:model.live`:** evitar `wire:model.live` para cálculos puros ou previews de data/valor que não dependam de consulta ao banco; calcular reativamente no cliente com Alpine.js.
- **Isolamento com `@island`:** usar `@island` do Livewire 4 + `#[Computed]` para isolar seções/widgets independentes e atualizar apenas a ilha afetada com `$this->renderIsland(...)`, evitando re-queries em seções não relacionadas.
- **Composição e paginação:** preferir composição (subcomponentes dedicados e Services) em vez de herança entre componentes Livewire (`extends OutroComponente`), e paginar listagens públicas ou crescentes com ordenação determinística compatível com Octane (sem `setseed()` de sessão).
- **Regressão de queries:** adicionar testes com `DB::listen()` garantindo que otimizações críticas mantenham zero queries desnecessárias.

## Diretrizes de Interface & Dashboard

Consulte as regras completas em [docs/DIRETRIZES_DASHBOARD.md](docs/DIRETRIZES_DASHBOARD.md) e na skill `.agents/skills/mobile-first-layout/SKILL.md`:

- **Separação de Layouts:**
  - `/` é uma Landing Page dedicada (`resources/views/welcome.blade.php`), sem estrutura de dashboard.
  - `/login` e `/cadastro` usam `layouts::guest` (`resources/views/layouts/guest.blade.php`).
  - Áreas logadas usam `layouts::app` (`resources/views/layouts/app.blade.php`).
- **Sem menções a "Plano 100% Gratuito" no Dashboard:**
  - **Não** exibir selos, badges ou textos dizendo que o plano é *"100% Gratuito"* ou *"Sem mensalidades"* dentro do dashboard/painel logado. Essa comunicação fica restrita à Landing Page e ao fluxo de cadastro.
- **Paleta Terracota & Areia:** `#FBF9F7` (fundo), `#FFFFFF` (cards), `#EAE0DA` (bordas), `#C25E38` (primária / `#A84D2B` hover / `#F9EBE6` suave), `#2C2523` (texto / `#6E625F` secundário), `#5A8F7B` (status positivo).
- **Feedback de Ações via Toast:** quando uma ação é concluída, exibir um **toast** flutuante temporário de confirmação, e não um badge ou alerta fixo inline.
- **Mobile-first:** alvos de toque `min-h-[44px]`/`min-h-[48px]`, cards escaneáveis no celular em vez de tabelas largas, números financeiros com `tabular-nums`.

## Organização dos Testes e Specs

- **Testes por Módulo:** organize testes em `tests/Feature/<Modulo>/...Test.php` (nunca crie um arquivo de teste por spec).
- **Fluxo de Specs:** siga a ordem em `docs/specs/README.md` e mova cada spec concluída de `docs/specs/ativas/` para `docs/specs/arquivadas/`.
