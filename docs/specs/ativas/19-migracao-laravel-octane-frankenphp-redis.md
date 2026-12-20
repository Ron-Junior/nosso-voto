# Spec 19 — Migração para Laravel Octane (FrankenPHP) + Redis & Padronização Docker

- **Status:** Em planejamento (`ativas`)
- **Dependências:** [00-setup-inicial-docker-stack](../arquivadas/00-setup-inicial-docker-stack.md)

## 1. Objetivo & Decisões Arquiteturais

Migrar o runtime HTTP do **Nosso Voto** (`PHP 8.5.13` + `Laravel 13.43.0` + `Livewire 4.4.8` + `PostgreSQL 18`) de `php artisan serve` (desenvolvimento) e `Anybuild` com `php -S` (produção) para **Laravel Octane (`^2.28`) com FrankenPHP**, introduzindo **Redis 7 (`phpredis`)** para cache e sessões com bancos lógicos isolados e padronizando **dev e produção 100% em Docker multi-stage**.

### Ganhos e Invariantes Preservados
- **Workers persistentes em memória:** elimina o bootstrap completo do framework a cada requisição HTTP, reduzindo TTFB e pressão de CPU em páginas Livewire 4 e APIs.
- **Servidor moderno nativo (Caddy/FrankenPHP):** entrega HTTP/2, compressão Zstd/Brotli/Gzip e assets estáticos de `public/` diretamente pela camada Go do servidor, sem camada PHP-FPM/Nginx separada.
- **Porta e integrações preservadas em dev:** mantém `http://localhost:8000` (container `nossovoto_app`), garantindo 100% de compatibilidade com **Vite HMR (`5173`)**, **PWA** e **Extensão Chrome MV3**.
- **Escopo enxuto para filas e feature flags:** mantém `QUEUE_CONNECTION=database` e `PENNANT_STORE=database` nesta etapa, focando o Redis em **cache e sessões** sem quebrar jobs ou feature flags existentes.
- **Docker como alvo único de deploy:** remove definitivamente `Anybuild`, `php.ini` da raiz e `RuntimeConfigCache`, eliminando contornos de deploy fora de container.

### Arquitetura Alvo

```mermaid
flowchart LR
    Client["Navegador / PWA / Extensão Chrome MV3"] --> Proxy["Reverse Proxy TLS (Prod) / Porta 8000 (Dev)"]
    Proxy --> App["Container app (FrankenPHP + PHP 8.5 + Octane)"]
    App -->|"PDO (non-persistent)"| PG["PostgreSQL 18 (Dados, Filas, Pennant)"]
    App -->|"phpredis (DB 1: Cache / DB 2: Sessão)"| Redis["Redis 7 Alpine"]
    Worker["Containers queue / scheduler (Prod, mesma imagem)"] --> PG
    Worker --> Redis
```

### Diagnóstico de Auditoria do Repositório (Estado Atual)

A auditoria prévia do código confirmou que a base já está preparada para Octane nos principais padrões de estado, restando **4 ajustes obrigatórios**:

| Área Auditada | Status Atual | Ação na Spec 19 |
| :--- | :--- | :--- |
| Stack (`PHP 8.5.13`, `Laravel 13.43.0`, `Livewire 4.4.8`, `Pennant 1.28.0`) | Compatível com `laravel/octane ^2.28` | Instalar `laravel/octane` com servidor `frankenphp` |
| Propriedades estáticas mutáveis (`static $...`) em `app/`, `bootstrap/`, `routes/` | Zero ocorrências | Preservar e cobrir com testes de regressão |
| Container bindings (`AppServiceProvider`) | Todos em `$this->app->scoped(...)` | Preservar |
| `PlatformSetting::current()` | `Cache::memo()` com escalares (`serializable_classes => false`) | Preservar (compartilhado entre workers via Redis DB `1`) |
| `BetaShowcaseHighlights` (Laravel Pennant) | `PennantServiceProvider` já escuta eventos Octane para `flushCache()` | Preservar e validar em teste |
| `AddServerTimingHeader` + `RequestTiming` | **Bug sob Octane:** lê `LARAVEL_START` (definido 1x no boot do worker) | **Corrigir** com listener `StartRequestTiming` + `resetQueries()` |
| `config/database.php` (`pgsql`) | **Risco sob Octane:** `PDO::ATTR_PERSISTENT` assume `true` em produção | **Corrigir** default para `false` |
| `Anybuild`, `php.ini` (raiz), `RuntimeConfigCache`, `public/index.php` | Legado Wasmer/Anybuild (`php -S`) | **Remover** e padronizar em Docker multi-stage |
| `bootstrap/app.php` (`trustProxies`) | Ausente | **Adicionar** via `config('app.trusted_proxies')` |

---

## 2. Infraestrutura Docker Multi-Stage (Dev & Produção) e Remoção do Legado

### `docker/php/Dockerfile` (Multi-Stage `dunglas/frankenphp:1-php8.5-alpine`)

Substituir o `docker/php/Dockerfile` atual (`php:8.5-cli-alpine`) por um build multi-stage usando a imagem oficial do FrankenPHP com PHP 8.5 Alpine:

```dockerfile
# Stage 1: Base compartilhada (PHP 8.5 + FrankenPHP + extensões)
FROM dunglas/frankenphp:1-php8.5-alpine AS base

RUN apk add --no-cache \
    bash \
    curl \
    git \
    unzip \
    tzdata \
    && install-php-extensions \
        pdo_pgsql \
        pgsql \
        zip \
        intl \
        bcmath \
        mbstring \
        pcntl \
        opcache \
        redis

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Stage 2: Desenvolvimento (Node/npm apenas para chokidar + --watch)
FROM base AS dev

RUN apk add --no-cache nodejs npm

COPY docker/php/php.dev.ini /usr/local/etc/php/conf.d/99-nossovoto.ini

# Stage 3: Build de assets estáticos (Vite + Tailwind v4)
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json vite.config.js ./
COPY resources ./resources
COPY public ./public
COPY app ./app

RUN npm ci && npm run build

# Stage 4: Produção (imagem enxuta sem Node, com OPcache rígido e classmap autoritativo)
FROM base AS prod

COPY docker/php/php.prod.ini /usr/local/etc/php/conf.d/99-nossovoto.ini
COPY . /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh \
    && composer install \
        --no-dev \
        --prefer-dist \
        --no-interaction \
        --optimize-autoloader \
        --classmap-authoritative \
    && mkdir -p \
        storage/framework/sessions \
        storage/framework/views \
        storage/framework/cache \
        storage/framework/testing \
        storage/logs \
        bootstrap/cache

ENV SERVER_NAME=:8000 \
    OCTANE_SERVER=frankenphp \
    OCTANE_WORKERS=auto \
    OCTANE_MAX_REQUESTS=500

EXPOSE 8000

HEALTHCHECK --interval=15s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8000/up || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["sh", "-c", "exec php artisan octane:frankenphp --host=0.0.0.0 --port=8000 --workers=${OCTANE_WORKERS:-auto} --max-requests=${OCTANE_MAX_REQUESTS:-500}"]
```

### Arquivos INI por Ambiente

- **Criar `docker/php/php.dev.ini`:**
  ```ini
  memory_limit = 256M
  upload_max_filesize = 20M
  post_max_size = 20M
  display_errors = On
  log_errors = On
  error_log = /dev/stderr

  [opcache]
  opcache.enable = 1
  opcache.enable_cli = 1
  opcache.validate_timestamps = 1
  opcache.revalidate_freq = 0
  opcache.save_comments = 1
  ```

- **Criar `docker/php/php.prod.ini`:**
  ```ini
  expose_php = Off
  display_errors = Off
  display_startup_errors = Off
  log_errors = On
  error_log = /dev/stderr
  memory_limit = 256M
  upload_max_filesize = 20M
  post_max_size = 20M
  max_execution_time = 60
  zend.assertions = -1

  [opcache]
  opcache.enable = 1
  opcache.enable_cli = 1
  opcache.memory_consumption = 128
  opcache.interned_strings_buffer = 16
  opcache.max_accelerated_files = 20000
  opcache.validate_timestamps = 0
  opcache.file_update_protection = 0
  opcache.max_file_size = 0
  opcache.save_comments = 1
  ```

### Entrypoint de Produção (`docker/php/entrypoint.sh`)

```sh
#!/bin/sh
set -eu

mkdir -p \
    storage/framework/sessions \
    storage/framework/views \
    storage/framework/cache \
    storage/framework/testing \
    storage/logs \
    bootstrap/cache

if [ "${APP_ENV:-production}" = "production" ]; then
    case "$*" in
        *octane:frankenphp*|*octane:start*)
            php artisan config:cache
            php artisan route:cache
            php artisan view:cache
            php artisan event:cache
            ;;
    esac
fi

exec "$@"
```

> **Regra operacional obrigatória:** **não** executar `php artisan migrate --force` dentro do `entrypoint.sh`. Em deploys com múltiplas réplicas HTTP ou inicialização simultânea de `app`, `queue` e `scheduler`, migrations automáticas no boot causam *race conditions*. Migrations devem rodar sempre em etapa explícita de release (`docker compose exec -T app php artisan migrate --force`).

- O `exec "$@"` final (combinado com `exec php artisan octane:frankenphp ...` no `CMD`) garante que o FrankenPHP assuma o **PID 1**, recebendo `SIGTERM` diretamente para *graceful shutdown* dos workers sem derrubar requisições em andamento.

### Atualização de `docker-compose.yml` (Desenvolvimento)

```yaml
services:
  app:
    build:
      context: .
      dockerfile: docker/php/Dockerfile
      target: dev
    container_name: nossovoto_app
    working_dir: /var/www/html
    volumes:
      - .:/var/www/html
    ports:
      - "8000:8000"
    environment:
      COMPOSER_ALLOW_SUPERUSER: "1"
    depends_on:
      db:
        condition: service_healthy
      redis:
        condition: service_healthy
    command: php artisan octane:frankenphp --host=0.0.0.0 --port=8000 --workers=2 --max-requests=500 --watch --poll

  redis:
    image: redis:7-alpine
    container_name: nossovoto_redis
    restart: unless-stopped
    command: redis-server --appendonly yes --maxmemory 256mb --maxmemory-policy volatile-lru
    volumes:
      - nossovoto_redisdata:/data
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 3s
      timeout: 3s
      retries: 10

  vite:
    image: node:22-alpine
    container_name: nossovoto_vite
    working_dir: /var/www/html
    volumes:
      - .:/var/www/html
    ports:
      - "5173:5173"
    depends_on:
      - app
    command: sh -c "rm -f public/hot && npm install && npm run dev"

  db:
    image: postgres:18-alpine
    container_name: nossovoto_db
    restart: unless-stopped
    environment:
      POSTGRES_DB: nossovoto
      POSTGRES_USER: nossovoto
      POSTGRES_PASSWORD: nossovoto
    ports:
      - "5435:5432"
    volumes:
      - nossovoto_pgdata:/var/lib/postgresql
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U nossovoto -d nossovoto"]
      interval: 3s
      timeout: 3s
      retries: 10

volumes:
  nossovoto_pgdata:
  nossovoto_redisdata:
```

> **Nota sobre `--watch` no container `app`:** o serviço `vite` executa `npm install` sobre o volume compartilhado `.:/var/www/html`, populando `node_modules/chokidar` consumido pelo `--watch --poll` do Octane no container `app`. Se `app` subir antes da instalação inicial do `chokidar`, basta executar `docker compose exec -T vite npm install` e reiniciar `app`.

### Referência de Produção (`docker-compose.prod.yml`) e `.dockerignore`

- **Criar `docker-compose.prod.yml`** reutilizando a mesma imagem `target: prod` para os 3 papéis da aplicação:
  ```yaml
  services:
    app:
      build:
        context: .
        dockerfile: docker/php/Dockerfile
        target: prod
      image: nossovoto:prod
      restart: unless-stopped
      env_file: .env
      ports:
        - "8000:8000"
      depends_on:
        db:
          condition: service_healthy
        redis:
          condition: service_healthy

    queue:
      image: nossovoto:prod
      restart: unless-stopped
      env_file: .env
      command: php artisan queue:work --sleep=3 --tries=3 --max-time=3600
      depends_on:
        db:
          condition: service_healthy
        redis:
          condition: service_healthy
      healthcheck:
        disable: true

    scheduler:
      image: nossovoto:prod
      restart: unless-stopped
      env_file: .env
      command: php artisan schedule:work
      depends_on:
        db:
          condition: service_healthy
        redis:
          condition: service_healthy
      healthcheck:
        disable: true

    redis:
      image: redis:7-alpine
      restart: unless-stopped
      command: redis-server --appendonly yes --maxmemory 256mb --maxmemory-policy volatile-lru
      volumes:
        - nossovoto_redisdata:/data
      healthcheck:
        test: ["CMD", "redis-cli", "ping"]
        interval: 5s
        timeout: 3s
        retries: 10

    db:
      image: postgres:18-alpine
      restart: unless-stopped
      env_file: .env
      volumes:
        - nossovoto_pgdata:/var/lib/postgresql
      healthcheck:
        test: ["CMD-SHELL", "pg_isready -U ${DB_USERNAME:-nossovoto} -d ${DB_DATABASE:-nossovoto}"]
        interval: 5s
        timeout: 3s
        retries: 10

  volumes:
    nossovoto_pgdata:
    nossovoto_redisdata:
  ```

- **Criar `.dockerignore`:**
  ```dockerignore
  .git
  node_modules
  vendor
  storage/logs/*
  storage/framework/cache/*
  storage/framework/sessions/*
  storage/framework/views/*
  storage/framework/testing/*
  public/build
  public/hot
  .env
  .phpunit.result.cache
  chrome-extension
  docs
  ```

### Remoção do Legado Wasmer/Anybuild

- **Remover** `Anybuild` (raiz do repositório).
- **Remover** `php.ini` (raiz — substituído por `docker/php/php.dev.ini` e `docker/php/php.prod.ini`).
- **Remover** `app/Support/RuntimeConfigCache.php`.
- **Restaurar `public/index.php`** ao bootstrap padrão limpo do Laravel 13 (sem `RuntimeConfigCache::prepare()` nem `RuntimeConfigCache::persist()`):
  ```php
  <?php

  use Illuminate\Foundation\Application;
  use Illuminate\Http\Request;

  define('LARAVEL_START', microtime(true));

  // Determine if the application is in maintenance mode...
  if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
      require $maintenance;
  }

  // Register the Composer autoloader...
  require __DIR__.'/../vendor/autoload.php';

  // Bootstrap Laravel and handle the request...
  /** @var Application $app */
  $app = require_once __DIR__.'/../bootstrap/app.php';

  $app->handleRequest(Request::capture());
  ```

---

## 3. Instalação e Configuração do Laravel Octane (`config/octane.php`)

### Instalação (100% Docker)
```bash
docker compose exec -T app composer require laravel/octane
docker compose exec -T app php artisan octane:install --server=frankenphp --no-interaction
docker compose exec -T vite npm install --save-dev chokidar
```
- **Nota sobre binário FrankenPHP:** como o binário `frankenphp` já está disponível no `PATH` da imagem `dunglas/frankenphp:1-php8.5-alpine`, **não** baixar nem versionar binário estático na raiz do projeto. Adicionar `/frankenphp` ao `.gitignore` por segurança.
- A versão esperada é `laravel/octane ^2.28` (compatível com `laravel/framework v13.43.0` e `PHP 8.5`).

### Ajustes em `config/octane.php`
- `'server' => env('OCTANE_SERVER', 'frankenphp')`
- `'https' => env('OCTANE_HTTPS', false)`
- `'max_execution_time' => 30`
- `'garbage' => 50`
- `'listeners'`: manter os listeners padrão do Octane e registrar `App\Listeners\Octane\StartRequestTiming::class` em `RequestReceived::class`:
  ```php
  RequestReceived::class => [
      ...Octane::prepareApplicationForNextOperation(),
      ...Octane::prepareApplicationForNextRequest(),
      StartRequestTiming::class,
  ],
  ```
- `'watch'`:
  ```php
  'watch' => [
      'app',
      'bootstrap',
      'config/**/*.php',
      'database/**/*.php',
      'public/**/*.php',
      'resources/**/*.php',
      'routes',
      'composer.lock',
      '.env',
  ],
  ```

### Operação em Runtime
- Verificar status dos workers: `docker compose exec -T app php artisan octane:status`
- Recarregar workers sem downtime (sempre após alterar `.env` ou `config/` quando rodando sem `--watch`): `docker compose exec -T app php artisan octane:reload`

---

## 4. Redis para Cache & Sessão (`phpredis`)

### Cliente Nativo em C
- Extensão `redis` (`phpredis`) instalada no stage `base` de `docker/php/Dockerfile` — menor latência e menor consumo de memória por worker Octane em relação a clientes em userland.
- Remover dependência duplicada do `composer.json`:
  ```bash
  docker compose exec -T app composer remove predis/predis
  ```

### Separação Obrigatória de Bancos Lógicos

| Conexão Redis (`config/database.php`) | Variável de DB | Default | Uso |
| :--- | :--- | :---: | :--- |
| `default` | `REDIS_DB` | `0` | Locks distribuídos (`Cache::lock` / `withoutOverlapping`) e uso geral |
| `cache` | `REDIS_CACHE_DB` | `1` | `CACHE_STORE=redis`, `REDIS_CACHE_CONNECTION=cache` (`PlatformSetting::current()`, etc.) |
| `session` *(nova)* | `REDIS_SESSION_DB` | `2` | `SESSION_DRIVER=redis`, `SESSION_CONNECTION=session` |

> **Por que separar DB `1` (`cache`) e DB `2` (`session`)?** Executar `php artisan cache:clear` executa flush apenas no banco da conexão `cache` (DB `1`), preservando **100% das sessões autenticadas** armazenadas no DB `2`.

- **Em `config/database.php` (`redis`):**
  - Manter `'persistent' => env('REDIS_PERSISTENT', false)` (padrão seguro sob Octane; workers já mantêm conexão viva durante seu ciclo de vida).
  - Adicionar conexão `'session'` espelhando `'cache'`:
    ```php
    'session' => [
        'url' => env('REDIS_URL'),
        'host' => env('REDIS_HOST', '127.0.0.1'),
        'username' => env('REDIS_USERNAME'),
        'password' => env('REDIS_PASSWORD'),
        'port' => env('REDIS_PORT', '6379'),
        'database' => env('REDIS_SESSION_DB', '2'),
        'max_retries' => env('REDIS_MAX_RETRIES', 3),
        'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
        'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
        'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
    ],
    ```
- **Filas, Feature Flags e Testes:**
  - `QUEUE_CONNECTION=database` e `PENNANT_STORE=database` permanecem inalterados nesta spec.
  - `phpunit.xml` mantém `CACHE_STORE=array`, `SESSION_DRIVER=array` e `QUEUE_CONNECTION=sync` para testes rápidos, determinísticos e sem acoplamento com flush do Redis.

---

## 5. Hardening de Código & Isolamento entre Requisições (Octane)

### 5.1. Correção de Métricas `Server-Timing` sob Workers Persistentes

Hoje `AddServerTimingHeader` utiliza `LARAVEL_START`, constante definida **uma única vez** no boot do worker FrankenPHP. A partir da segunda requisição, `boot;dur` e `app;dur` cresceriam indefinidamente até a reciclagem do worker.

- **Atualizar `app/Support/RequestTiming.php`:**
  ```php
  <?php

  namespace App\Support;

  class RequestTiming
  {
      private ?float $requestStartedAt = null;

      private int $queryCount = 0;

      private float $queryTimeMs = 0.0;

      public function markStarted(float $timestamp): void
      {
          $this->requestStartedAt = $timestamp;
          $this->queryCount = 0;
          $this->queryTimeMs = 0.0;
      }

      public function startedAt(): ?float
      {
          return $this->requestStartedAt;
      }

      public function resetQueries(): void
      {
          $this->queryCount = 0;
          $this->queryTimeMs = 0.0;
      }

      public function reset(): void
      {
          $this->requestStartedAt = null;
          $this->queryCount = 0;
          $this->queryTimeMs = 0.0;
      }

      public function recordQuery(float $timeMs): void
      {
          $this->queryCount++;
          $this->queryTimeMs += $timeMs;
      }

      public function queryCount(): int
      {
          return $this->queryCount;
      }

      public function queryTimeMs(): float
      {
          return $this->queryTimeMs;
      }
  }
  ```

- **Criar `app/Listeners/Octane/StartRequestTiming.php`:**
  ```php
  <?php

  namespace App\Listeners\Octane;

  use App\Support\RequestTiming;
  use Laravel\Octane\Events\RequestReceived;

  class StartRequestTiming
  {
      public function handle(RequestReceived $event): void
      {
          $event->sandbox->make(RequestTiming::class)->markStarted(microtime(true));
      }
  }
  ```

- **Atualizar `app/Http/Middleware/AddServerTimingHeader.php`:**
  ```php
  public function handle(Request $request, Closure $next): Response
  {
      $timing = app(RequestTiming::class);
      $timing->resetQueries();

      $middlewareStart = microtime(true);
      $startedAt = $timing->startedAt();
      $isOctane = isset($_SERVER['LARAVEL_OCTANE']) || $startedAt !== null;

      if ($startedAt !== null) {
          $requestStart = $startedAt;
      } elseif ($isOctane && is_numeric($request->server('REQUEST_TIME_FLOAT'))) {
          $requestStart = (float) $request->server('REQUEST_TIME_FLOAT');
      } elseif (! $isOctane && defined('LARAVEL_START')) {
          $requestStart = (float) LARAVEL_START;
      } else {
          $requestStart = $middlewareStart;
      }

      $response = $next($request);

      $now = microtime(true);
      $bootMs = max(0.0, ($middlewareStart - $requestStart) * 1000);
      $totalMs = max(0.0, ($now - $requestStart) * 1000);
      $dbMs = $timing->queryTimeMs();
      $queries = $timing->queryCount();

      $cfg = app()->configurationIsCached() ? 1 : 0;
      $opcacheStatus = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
      $opc = is_array($opcacheStatus) && ($opcacheStatus['opcache_enabled'] ?? false) ? 1 : 0;
      $oct = $isOctane ? 1 : 0;
      $ses = preg_replace('/[^a-z0-9_-]/i', '', (string) config('session.driver', 'unknown')) ?: 'unknown';

      $response->headers->set(
          'Server-Timing',
          sprintf(
              'boot;dur=%.1f, db;dur=%.1f;desc="%dq", app;dur=%.1f, runtime;desc="cfg:%d opc:%d oct:%d ses:%s"',
              $bootMs,
              $dbMs,
              $queries,
              $totalMs,
              $cfg,
              $opc,
              $oct,
              $ses,
          ),
      );

      return $response;
  }
  ```
  - Preserva 100% compatibilidade com `tests/Feature/Wedding/BudgetTest.php` (`boot;dur=`, `db;dur=`, `app;dur=` e `runtime;desc="cfg:`).

### 5.2. Conexões PostgreSQL (`PDO::ATTR_PERSISTENT`)
- Em `config/database.php` (conexão `pgsql`), alterar o default de `PDO::ATTR_PERSISTENT` para `false`:
  ```php
  PDO::ATTR_PERSISTENT => filter_var(
      env('DB_PERSISTENT', false),
      FILTER_VALIDATE_BOOLEAN,
  ),
  ```
- **Por quê?** Sob Octane, cada worker já mantém sua conexão PDO aberta em memória entre requisições. Ativar `ATTR_PERSISTENT` no `pdo_pgsql` acrescenta risco de conexões *stale* após reinício de banco/firewall, transações abertas residuais e conflitos de *prepared statements*.
- **Dimensionamento de conexões:**
  ```text
  max_connections >= (OCTANE_WORKERS × réplicas HTTP) + workers de fila + scheduler + margem administrativa (ex.: 10)
  ```
  Ao escalar múltiplas réplicas, recomenda-se **PgBouncer** (em modo *transaction* ou *session*) à frente do PostgreSQL 18.

### 5.3. Trusted Proxies para Reverse Proxy TLS
- Em `config/app.php`, adicionar (evitando `env()` fora de `config/`):
  ```php
  'trusted_proxies' => env('TRUSTED_PROXIES'),
  ```
- Em `bootstrap/app.php`, dentro de `withMiddleware(function (Middleware $middleware): void { ... })`:
  ```php
  $trustedProxies = config('app.trusted_proxies');
  if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
      $middleware->trustProxies(
          at: $trustedProxies === '*'
              ? '*'
              : array_values(array_filter(array_map('trim', explode(',', $trustedProxies)))),
      );
  }
  ```
- Garante detecção correta de `X-Forwarded-Proto` / `X-Forwarded-Host` atrás de Traefik, Nginx, Caddy ou Cloudflare — essencial para cookies `Secure`, geração de URLs HTTPS (`url()`, `route()`), callback OAuth do Instagram e URLs temporárias assinadas do Livewire.

### 5.4. Checklist de Isolamento Auditado (Invariantes a Preservar)
- **`AppServiceProvider`:** manter `scoped()` em `RequestTiming`, `InviteTokenAccessResolver`, `VendorHighlightService`, `WeddingChecklistService` e `PaymentGatewayInterface`. `DB::listen()` é registrado uma única vez em `boot()` e resolve `app(RequestTiming::class)` dinamicamente do container sandbox ativo.
- **`PlatformSetting::current()`:** mantém `Cache::memo()->rememberForever(...)` serializando apenas valores escalares/nulos (`serializable_classes => false`). O memo é limpo a cada requisição pelo Octane enquanto o cache compartilhado entre workers vive no Redis DB `1`.
- **`BetaShowcaseHighlights` (Laravel Pennant):** `PennantServiceProvider` já registra `flushCache()` nos eventos `RequestReceived`, `TaskReceived` e `TickReceived`.
- **Livewire 4:** manter componentes sem propriedades estáticas mutáveis, respeitando `#[Locked]`, `#[Computed]` e `@island`.

---

## 6. Variáveis de Ambiente & Documentação

### Atualizações em `.env.example`
```dotenv
OCTANE_SERVER=frankenphp
OCTANE_HTTPS=false
OCTANE_WORKERS=2
OCTANE_MAX_REQUESTS=500
TRUSTED_PROXIES=

DB_PERSISTENT=false

SESSION_DRIVER=redis
SESSION_CONNECTION=session
CACHE_STORE=redis

REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PASSWORD=null
REDIS_PORT=6379
REDIS_DB=0
REDIS_CACHE_DB=1
REDIS_SESSION_DB=2
```

### Documentação & Git
- **`README.md`:** atualizar seção de stack (`FrankenPHP + Laravel Octane + Redis 7`), comandos Docker e notas de dev/produção.
- **`CLAUDE.md`:** alinhar referência à stack (`Laravel Octane` + `Redis 7`) com `AGENTS.md`.
- **`.gitignore`:** adicionar `/frankenphp`.

---

## 7. Organização dos Testes Automatizados & Smoke Tests (100% Docker)

Seguindo `AGENTS.md`, os testes ficam organizados por módulo de domínio (sem criar arquivo por spec):

- **`tests/Unit/PerformanceSupportTest.php`** *(atualizar)*:
  - Remover `test_runtime_config_cache_prepares_persists_and_reuses_config_file` (classe removida).
  - Ampliar cobertura de `RequestTiming`: `markStarted()`, `resetQueries()` preservando `startedAt()` e `reset()` completo.
  - Adicionar teste de `InviteTokenAccessResolver` garantindo limpeza de cache por requisição após `$this->app->forgetScopedInstances()`.

- **`tests/Feature/Runtime/OctaneIsolationTest.php`** *(novo módulo `Runtime`)*:
  - **Isolamento multi-requisição (simulando `RequestReceived` / `RequestTerminated` / `forgetScopedInstances()`):**
    - `StartRequestTiming` + `AddServerTimingHeader` com `LARAVEL_OCTANE=1` não utilizam `LARAVEL_START` defasado (garantindo `boot;dur` e `app;dur` realistas `< 5000ms`), emitem `oct:1` e preservam `runtime;desc="cfg:`.
    - `DB::listen()` em `AppServiceProvider` não acumula `queryCount` entre duas requisições consecutivas nem duplica listeners.
    - `Auth::user()` não vaza entre usuários distintos em requisições consecutivas.
    - `PlatformSetting::current()` com `Cache::memo()` reflete atualizações após limpeza do memo cache entre requisições.
    - `BetaShowcaseHighlights` (Pennant) reflete ativação/desativação entre requisições após `Feature::flushCache()`.
  - **Invariantes de configuração:**
    - `config('database.connections.pgsql.options')[PDO::ATTR_PERSISTENT] ?? false` é `false` por padrão.
    - Conexões Redis `cache` (`database = 1`) e `session` (`database = 2`) estão distintas em `config/database.php`.
    - `config('octane.server') === 'frankenphp'` e `StartRequestTiming::class` está registrado em `config('octane.listeners')[RequestReceived::class]`.

### Comandos de Verificação & Smoke Tests em Docker
```bash
# 1. Build e subida do ambiente dev com FrankenPHP + Redis 7
docker compose build app && docker compose up -d

# 2. Conferir extensões PHP obrigatórias e status do Octane
docker compose exec -T app php -m | grep -E "redis|opcache|pdo_pgsql|pcntl"
docker compose exec -T app php artisan octane:status

# 3. Suíte automatizada, Pint e build Vite
docker compose exec -T app php artisan test
docker compose exec -T app ./vendor/bin/pint --test
docker compose exec -T vite npm run build

# 4. Smoke test HTTP e Server-Timing (2 requisições consecutivas — sem drift de boot;dur)
curl -i -s http://localhost:8000/up | grep -iE "^(HTTP/|server-timing:)"
curl -i -s http://localhost:8000/ | grep -iE "^(HTTP/|server-timing:)"
curl -i -s http://localhost:8000/vitrine | grep -iE "^(HTTP/|server-timing:)"
curl -i -s http://localhost:8000/login | grep -iE "^(HTTP/|server-timing:)"

# 5. Smoke test de isolamento Redis (cache:clear no DB 1 não derruba sessão no DB 2)
# (após login no navegador/curl com cookie jar)
docker compose exec -T redis redis-cli -n 2 DBSIZE
docker compose exec -T app php artisan cache:clear
docker compose exec -T redis redis-cli -n 2 DBSIZE

# 6. Smoke test de build da imagem de produção
docker build --target prod -f docker/php/Dockerfile -t nossovoto:prod-test .
```

---

## 8. Critérios de Aceite

- [ ] `docker/php/Dockerfile` multi-stage (`dunglas/frankenphp:1-php8.5-alpine`) constrói os targets `dev` (com Node/npm para `--watch`) e `prod` (sem Node, com `public/build`, `composer --no-dev --classmap-authoritative`, `entrypoint.sh` e `HEALTHCHECK` em `/up`).
- [ ] `docker-compose.yml` executa `app` via `php artisan octane:frankenphp --watch --poll` na porta `8000` e inclui o serviço `redis` (`redis:7-alpine`, AOF e healthcheck).
- [ ] `docker-compose.prod.yml` e `.dockerignore` estão criados, sem migrations automáticas no entrypoint HTTP e com `exec` preservando `SIGTERM`/PID 1.
- [ ] Legado removido: `Anybuild`, `php.ini` (raiz), `app/Support/RuntimeConfigCache.php` e chamadas em `public/index.php` excluídos; `predis/predis` removido em favor da extensão nativa `phpredis`.
- [ ] `laravel/octane` instalado e configurado em `config/octane.php` com `frankenphp`, `chokidar` em `devDependencies` e `/frankenphp` no `.gitignore`.
- [ ] Redis configurado com separação explícita entre `default` (DB `0`), `cache` (DB `1`) e `session` (DB `2`); executar `php artisan cache:clear` preserva sessões ativas.
- [ ] `StartRequestTiming`, `RequestTiming` e `AddServerTimingHeader` medem o tempo por requisição corretamente sob Octane (`oct:1`, `ses:redis`, sem drift de `LARAVEL_START`) mantendo compatibilidade com `BudgetTest`.
- [ ] `config/database.php` define `PDO::ATTR_PERSISTENT` com default `false` para `pgsql`.
- [ ] `config/app.php` e `bootstrap/app.php` configuram `trustProxies` via `TRUSTED_PROXIES` (sem chamada `env()` fora de `config/`).
- [ ] `.env.example`, `README.md` e `CLAUDE.md` atualizados para refletir FrankenPHP, Octane e Redis.
- [ ] Smoke tests reais (HTTP `200`, `Server-Timing`, isolamento Redis e `docker build --target prod`) e suíte completa (`OctaneIsolationTest`, `PerformanceSupportTest`, `php artisan test`, `pint --test`, `npm run build`) passam sem erros no Docker.
