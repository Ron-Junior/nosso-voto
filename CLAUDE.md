# Diretrizes do Projeto — **Nosso Voto**

Este repositório contém a plataforma **Nosso Voto** (`PHP 8.5` + `Laravel 13` + `Laravel Octane` + `FrankenPHP` + `Livewire 4` + `Tailwind CSS` + `PostgreSQL 18` + `Redis 7`).

## Ambiente 100% Docker

- **Não** instalar PHP, Composer, Node ou PostgreSQL no host.
- Executar todos os comandos de backend via container `app`:
  - `docker compose exec -T app php artisan test`
  - `docker compose exec -T app ./vendor/bin/pint --test`
  - `docker compose exec -T app php artisan migrate --force`
- Executar comandos de frontend via container `vite`:
  - `docker compose exec -T vite npm run build`

## Produção no Fly.io (Plano Gratuito — 1 Machine de 512 MB)

- **1 única Machine** `shared-cpu-1x` (`512 MB` RAM + `512 MB` swap, região `iad`, ≤ `$5/mês`, mesmo com volume opcional de `1 GB` em `/data/redis` a `+$0,15/mês`). Não adicionar Machines extras ou serviços pagos (ex.: Redis gerenciado) sem aprovação explícita.
- **Orçamento de RAM (`~310–340 MB` via `supervisord`, Modo 2 da Spec 20):** FrankenPHP/Octane (`--workers=2`, OPcache `96M`, `memory_limit = 128M`), Redis local `127.0.0.1` (`--maxmemory 48mb --maxmemory-policy volatile-lru --appendonly yes --save ""` sem RDB/`fork()`), 1 `queue:work redis --queue=payments,integrations,default --sleep=2 --memory=96` e `crond` do Alpine (`schedule:run` a cada 1 min em vez de `schedule:work`).
- **Neon PostgreSQL sem polling:** proibido usar `QUEUE_CONNECTION=database` em produção no Fly.io (usar Redis local DBs `0`–`3` no Modo 2, ou `sync` antes da Spec 20); preservar `DB_PERSISTENT=false`, `DB_EMULATE_PREPARES=true` e evitar `wire:poll` permanente em telas ociosas.
- **Deploy & memória:** `release_command` (`php artisan migrate --force`) roda sem Redis local; manter `min_machines_running = 1` e `kill_signal = "SIGTERM"`/`kill_timeout = "30s"`; usar `chunkById()`/`lazyById()` em lotes e enviar futuros uploads para object storage (S3/R2/Tigris), nunca para o disco efêmero.

## Diretrizes de Interface & Dashboard

Consulte as regras completas em [docs/DIRETRIZES_DASHBOARD.md](docs/DIRETRIZES_DASHBOARD.md) e na skill `.agents/skills/mobile-first-layout/SKILL.md`:

- **Separação de Layouts:**
  - `/` é uma Landing Page dedicada (`resources/views/welcome.blade.php`), sem estrutura de dashboard.
  - `/login` e `/cadastro` usam `layouts::guest` (`resources/views/layouts/guest.blade.php`).
  - Áreas logadas usam `layouts::app` (`resources/views/layouts/app.blade.php`).
- **Sem menções a "Plano 100% Gratuito" no Dashboard:**
  - **Não** exibir selos, badges ou textos dizendo que o plano é *"100% Gratuito"* ou *"Sem mensalidades"* dentro do dashboard/painel logado. Essa comunicação fica restrita à Landing Page e ao fluxo de cadastro.
- **Linguagem Simples (Zero Termos Técnicos para o Usuário):**
  - Nenhum texto visível ao usuário em qualquer tela (Noivos, Fornecedor, Cerimonialista, Público, **Admin** e extensão Chrome) deve conter termos técnicos (`OAuth`, `Paywall`, `Webhook`, `Feature Flag`, `Token`, `Tokenizado`, `PWA`, `URL`, `Slug`, `Moodboard`, `Clipper`, `Service Worker`, `HTTP 4xx/5xx`, `Landing Page`, `Modal`, `Beta`, `Sync`, `em segundo plano`, etc.) nem mensagens cruas de exceção. Use português simples e cotidiano; consulte a tabela completa em [docs/DIRETRIZES_DASHBOARD.md](docs/DIRETRIZES_DASHBOARD.md).
- **Paleta Terracota & Areia:** `#FBF9F7` (fundo), `#FFFFFF` (cards), `#EAE0DA` (bordas), `#C25E38` (primária / `#A84D2B` hover / `#F9EBE6` suave), `#2C2523` (texto / `#6E625F` secundário), `#5A8F7B` (status positivo).
- **Mobile-first:** alvos de toque `min-h-[44px]`/`min-h-[48px]`, cards escaneáveis no celular em vez de tabelas largas, números financeiros com `tabular-nums`.

## Organização dos Testes e Specs

- **Testes por Módulo:** organize testes em `tests/Feature/<Modulo>/...Test.php` (nunca crie um arquivo de teste por spec).
- **Fluxo de Specs:** siga a ordem em `docs/specs/README.md` e mova cada spec concluída de `docs/specs/ativas/` para `docs/specs/arquivadas/`.
