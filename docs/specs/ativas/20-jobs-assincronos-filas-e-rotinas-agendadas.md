# Spec 20 — Jobs Assíncronos, Filas (Redis DB 3) e Rotinas Agendadas

- **Status:** Em planejamento (`ativas`)
- **Dependências:** [05-inspiracoes-pinterest-extensao-chrome-e-pwa](../arquivadas/05-inspiracoes-pinterest-extensao-chrome-e-pwa.md), [06-vitrine-regional-destaque-randomico-e-banner-ciclos](../arquivadas/06-vitrine-regional-destaque-randomico-e-banner-ciclos.md), [07-fornecedor-portfolio-pago-e-sync-instagram](../arquivadas/07-fornecedor-portfolio-pago-e-sync-instagram.md), [08-lista-de-presentes-taxas-e-carteira-pix](../arquivadas/08-lista-de-presentes-taxas-e-carteira-pix.md), [12-checkout-cartao-parcelamento-e-gateway-real](../arquivadas/12-checkout-cartao-parcelamento-e-gateway-real.md), [17-fornecedor-verificado-instagram-e-checkout](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md), [19-migracao-laravel-octane-frankenphp-redis](../arquivadas/19-migracao-laravel-octane-frankenphp-redis.md)

## 1. Objetivo, Metodologia de Auditoria & Critérios de Decisão

Esta especificação consolida a **auditoria completa dos fluxos síncronos** do **Nosso Voto** e define a arquitetura, o padrão de engenharia e o plano faseado para migrar operações lentas ou orientadas a I/O externo para **Jobs assíncronos em fila (`Redis DB 3`)** e **rotinas agendadas (`routes/console.php`)**.

### Motivação (Complemento à Spec 19 — Laravel Octane + FrankenPHP)
Com os workers persistentes do **Laravel Octane (FrankenPHP)** introduzidos na [Spec 19](../arquivadas/19-migracao-laravel-octane-frankenphp-redis.md), cada requisição HTTP ou ação Livewire que aguarda uma chamada externa (Pinterest, Instagram/Meta ou Mercado Pago) **ocupa um worker inteiro em memória** até o timeout. Retirar esse I/O do caminho crítico HTTP:
- reduz latência percebida no painel, PWA, Extensão Chrome MV3 e APIs;
- evita timeouts e reenvios em cascata de webhooks do Mercado Pago;
- isola falhas transitórias de terceiros com retentativa exponencial controlada;
- preserva a vazão dos workers FrankenPHP sob picos de acesso.

### Estado Atual Auditado
- **Apenas 1 Job existente:** `app/Jobs/SyncVendorInstagramPortfoliosJob.php` (`implements ShouldQueue`), agendado a cada 6 horas em `routes/console.php` (`vendor-instagram-portfolio-sync`).
- **Ausência de filas para outros canais:** zero classes/usos ativos de `Mail`, `Notification`, `Event`/`Listener`, processamento de arquivos via `Storage::` ou exportações PDF/CSV.
- **Lacunas operacionais:** `after_commit` está `false` em `config/queue.php`; `docker-compose.yml` de dev não possui serviço `queue`; o job atual processa todos os perfis em série no mesmo processo sem `$tries`, `$backoff`, `$timeout`, `failed()` nem `ShouldBeUnique`.

### Árvore de Decisão: Síncrono vs. Cache vs. Job em Fila vs. Job Agendado

```mermaid
flowchart TD
    Start["Fluxo ou operação no Nosso Voto"] --> External{"Depende de HTTP externo\nou processamento em lote?"}
    External -->|"Não (DB local rápido)"| Batch{"É expiração, limpeza ou\nmanutenção periódica?"}
    Batch -->|"Não"| Sync["Manter Síncrono\n(validação, CRUD, transação local)"]
    Batch -->|"Sim"| Sched["Job Agendado (cron)\nroutes/console.php"]
    External -->|"Sim"| Immediate{"O usuário precisa do resultado\nexato antes do próximo passo?"}
    Immediate -->|"Não (enriquecimento,\nwebhook, sync em lote)"| Queue["Job em Fila (ShouldQueue)\nRedis DB 3 com after_commit"]
    Immediate -->|"Sim"| Cacheable{"Resposta curta, somente leitura\ne repetitiva (ex.: parcelas)?"}
    Cacheable -->|"Sim"| Cache["Cache curto no Redis DB 1\n(não usar Job)"]
    Cacheable -->|"Não (ex.: QR Code Pix,\nunicidade OAuth)"| Sync
```

| Estratégia | Quando Aplicar | Exemplos no Nosso Voto |
| :--- | :--- | :--- |
| **Job em fila (`ShouldQueue`)** | I/O HTTP externo tolerante a retentativa, webhooks de gateway, fan-out em lote, ações que não bloqueiam o próximo passo da UI. | Metadados do Pinterest, webhook oficial Mercado Pago, sync de feed do Instagram (agendado, OAuth e manual). |
| **Job agendado (`routes/console.php`)** | Reconciliação periódica de estados externos, renovação proativa de tokens, expiração em lote, poda de tabelas operacionais. | Reconciliação de pagamentos pendentes/Pix vencidos, renovação de tokens IG, encerramento de ciclos de banner, `queue:prune-failed`/`queue:prune-batches`. |
| **Cache curto (`Redis DB 1`)** | Leituras externas rápidas e repetitivas necessárias interativamente na tela. | Cálculo de parcelas via API do Mercado Pago (`amount + bin`). |
| **Manter síncrono** | Operações locais rápidas no PostgreSQL, criação inicial de checkout (QR Code Pix / resposta de cartão), validação imediata de OAuth. | `GiftCheckoutModal`, `VendorVerificationCheckoutModal`, `connectAccountFromCode()`, CRUDs do dashboard. |

---

## 2. Inventário Completo da Auditoria do Repositório

### Tabela 2.1 — Fluxos Candidatos a Jobs (Priorizados P0 → P3)

| Prioridade | Fluxo Atual & Arquivos / Métodos | Gargalo / Risco Atual | Destino na Spec 20 | Fila |
| :---: | :--- | :--- | :--- | :---: |
| **P0 — Base** | **Infraestrutura de filas** — `config/database.php`, `config/queue.php`, `docker-compose.yml`, `docker-compose.prod.yml`, `.env.example`, `.env.production.example`, `docker/php/Dockerfile` (stage `fly`), `docker/php/entrypoint.sh`, `docker/fly/supervisord.conf`, `docker/fly/crontab`, `fly.toml` | `after_commit` está `false` (risco de *race condition* após transações); dev não sobe worker; sem isolamento lógico de fila no Redis; produção Fly.io ainda está no Modo 1 (`cookie`/`file`/`sync`) sem Redis local, worker ou scheduler; job atual sem `$tries`/`$backoff`/`$timeout`/`failed()`/`ShouldBeUnique`. | Conexão Redis `queue` (DB `3`), `after_commit => true`, filas priorizadas (`payments,integrations,default`), worker Docker, empacotamento **Modo 2 All-in-One no Fly.io (1 Machine de 512 MB com `supervisord`, Redis local `127.0.0.1` DB 0–3, `queue:work` e `crond`)** e contrato padrão Octane-safe. | — |
| **P1 — Alta** | **Scraping de capa/título do Pinterest** — `PinterestMetadataResolver::resolve()` chamado em:\n- `app/Livewire/Wedding/Modals/InspirationFormModal.php` (`save()`)\n- `app/Http/Controllers/Extension/ExtensionInspirationController.php` (`store()`)\n- `app/Http/Controllers/Api/InspirationClipController.php` (`__invoke()`)\n- `app/Livewire/Wedding/PwaShareTarget.php` (`hydrateMetadataFromPinterestUrl()`, `saveInspiration()`) | Faz até 5 redirects HTTP (`4s` cada) + fallback `oembed` sincronamente na criação (pior caso >20s travando worker Octane e UX). | `App\Jobs\EnrichPinterestInspirationMetadataJob` (`ShouldBeUnique` por `inspirationId`). Salva a inspiração imediatamente e preenche metadados em background. | `integrations` |
| **P1 — Alta** | **Webhook oficial do Mercado Pago** — `app/Http/Controllers/Api/PaymentWebhookController.php` (`handleOfficialMercadoPagoWebhook()`) | Executa `MercadoPagoPaymentGateway::fetchPaymentStatus($paymentId)` (`timeout = 15s`) dentro do POST do webhook. Risco de timeout no MP, reenvios em cascata e exaustão de workers. | `App\Jobs\ProcessMercadoPagoWebhookJob` (`ShouldBeUnique` por `paymentId`). Controller valida provedor, assinatura HMAC `x-signature`/secret e `paymentId`, enfileira e responde `202 Accepted` imediato. | `payments` |
| **P1 — Alta** | **Sync de feed do Instagram (agendado, OAuth e botão manual)** —\n- `app/Jobs/SyncVendorInstagramPortfoliosJob.php` (`handle()`)\n- `app/Http/Controllers/Vendor/InstagramOAuthController.php` (`callback()`)\n- `app/Livewire/Vendor/VendorPortfolioTab.php` (`syncInstagramFeed()`) | Callback OAuth já faz 3 chamadas HTTP à Meta e ainda roda `syncProfile()` síncrono (`timeout = 10s` + upsert de até 25 itens); botão manual trava o worker Livewire; batch agendado processa todos os perfis em série no mesmo job (risco de estourar `retry_after`). | Refatorar `SyncVendorInstagramPortfoliosJob` para **dispatcher de fan-out** que enfileira 1 `App\Jobs\SyncVendorInstagramPortfolioJob` por perfil (`ShouldBeUnique`, rate-limited), reutilizado no callback OAuth e no botão manual. | `integrations` |
| **P2 — Média** | **Reconciliação de pagamentos pendentes & expiração de Pix** — `app/Models/VendorVerificationOrder.php` (`pix_expires_at` de 30 min) e `app/Models/GiftPurchase.php` (`status = pending`) | Pedidos Pix vencidos nunca são expirados e pagamentos pendentes nunca são reconciliados caso um webhook se perca ou o pagador feche a tela. | `App\Jobs\ReconcilePendingPaymentsJob` agendado a cada 15 min (`withoutOverlapping()`). | `default` |
| **P2 — Média** | **Renovação proativa de tokens long-lived do Instagram** — `app/Services/InstagramSyncService.php` e `app/Models/VendorProfile.php` (`scopeEligibleForInstagramAutoSync`) | Tokens long-lived expiram em 60 dias (`instagram_token_expires_at`) sem chamada a `ig_refresh_token`; o auto-sync para silenciosamente até reconexão manual. | `App\Jobs\RefreshInstagramTokensJob` agendado diariamente às `03:00` + método `InstagramSyncService::refreshLongLivedToken()`. | `integrations` |
| **P3 — Baixa** | **Encerramento de ciclos de banner vencidos** — `app/Models/BannerCycle.php` | `is_active` permanece `true` no banco após `ends_at` vencer. | `App\Jobs\ExpireBannerCyclesJob` agendado diariamente às `00:15`. | `default` |
| **P3 — Baixa** | **Higiene operacional de tabelas de fila** — `routes/console.php` | `failed_jobs` e `job_batches` no PostgreSQL crescem sem poda automática. | `queue:prune-failed --hours=168` (`04:00`) e `queue:prune-batches --hours=48` (`04:15`). | — |

### Tabela 2.2 — Fluxos Auditados que Permanecem Síncronos

| Fluxo & Arquivo | Motivo para Permanecer Síncrono |
| :--- | :--- |
| **Criação de pagamento Pix e Cartão** (`GiftCheckoutModal`, `VendorVerificationCheckoutModal`) | O comprador/fornecedor precisa receber imediatamente o QR Code Pix ou a confirmação/recusa da operadora na mesma interação. |
| **Cálculo de parcelas no Mercado Pago** (`MercadoPagoPaymentGateway::calculateInstallments()`) | Resposta interativa de seleção de parcelas na UI. Quando houver necessidade de reduzir chamadas externas, aplicar **cache curto no Redis DB `1`** (chave por `amount + bin`), e não Job. |
| **Troca de código OAuth e unicidade do Instagram** (`InstagramSyncService::connectAccountFromCode()`) | O fornecedor precisa de feedback imediato no redirect se o código falhar ou se aquela conta `@` já estiver verificada em outro perfil (`assertUniqueInstagramAccount()`). |
| **CRUDs internos do dashboard** (orçamento, checklist, calendário, agenda, saques Pix, isenções) | Operações transacionais rápidas no PostgreSQL local com feedback imediato via Toast global (`$this->dispatch('toast', ...)`). |
| **Features futuras (e-mails, notificações push/WhatsApp, exports CSV/PDF, upload/redimensionamento de imagens)** | Inexistentes na base atual, mas **devem nascer já com `ShouldQueue`** seguindo o contrato da Seção 4 desta spec. |

---

## 3. Fundação de Filas: Redis DB 3, `after_commit`, Docker e Produção Fly.io (Modo 2 All-in-One)

### 3.1. Alinhamento com os Bancos Lógicos Redis da Spec 19

A Spec 20 tem a [Spec 19](../arquivadas/19-migracao-laravel-octane-frankenphp-redis.md) como **dependência obrigatória** e estende a segregação lógica do Redis com um banco exclusivo para filas:

| Conexão Redis (`config/database.php`) | Variável de DB | Default | Uso |
| :--- | :--- | :---: | :--- |
| `default` | `REDIS_DB` | `0` | Locks distribuídos (`Cache::lock` / `WithoutOverlapping` / `ShouldBeUnique`) |
| `cache` | `REDIS_CACHE_DB` | `1` | `CACHE_STORE=redis`, `REDIS_CACHE_CONNECTION=cache` |
| `session` | `REDIS_SESSION_DB` | `2` | `SESSION_DRIVER=redis`, `SESSION_CONNECTION=session` |
| `queue` *(nova na Spec 20)* | `REDIS_QUEUE_DB` | `3` | `QUEUE_CONNECTION=redis`, `REDIS_QUEUE_CONNECTION=queue` |

> **Por que isolar a fila no DB `3`?** Limpezas de cache (`php artisan cache:clear` no DB `1`) e expiração/manutenção de sessões (DB `2`) nunca atingem jobs enfileirados no DB `3`, e locks (`default` DB `0`) permanecem separados da estrutura de listas da fila.

### 3.2. Configuração em `config/database.php`

Adicionar a conexão `'queue'` dentro de `'redis'`, espelhando `'cache'` e `'session'`:

```php
'queue' => [
    'url' => env('REDIS_URL'),
    'host' => env('REDIS_HOST', '127.0.0.1'),
    'username' => env('REDIS_USERNAME'),
    'password' => env('REDIS_PASSWORD'),
    'port' => env('REDIS_PORT', '6379'),
    'database' => env('REDIS_QUEUE_DB', '3'),
    'max_retries' => env('REDIS_MAX_RETRIES', 3),
    'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
    'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
    'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
],
```

### 3.3. Configuração em `config/queue.php`

- Alterar o default para `redis` e ativar `after_commit => true` nas conexões `redis` e `database`:

```php
'default' => env('QUEUE_CONNECTION', 'redis'),

'connections' => [
    // ...
    'database' => [
        'driver' => 'database',
        'connection' => env('DB_QUEUE_CONNECTION'),
        'table' => env('DB_QUEUE_TABLE', 'jobs'),
        'queue' => env('DB_QUEUE', 'default'),
        'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 120),
        'after_commit' => true,
    ],

    'redis' => [
        'driver' => 'redis',
        'connection' => env('REDIS_QUEUE_CONNECTION', 'queue'),
        'queue' => env('REDIS_QUEUE', 'default'),
        'retry_after' => (int) env('REDIS_QUEUE_RETRY_AFTER', 120),
        'block_for' => (int) env('REDIS_QUEUE_BLOCK_FOR', 5),
        'after_commit' => true,
    ],
],

'failed' => [
    'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
    'database' => env('DB_CONNECTION', 'sqlite'),
    'table' => 'failed_jobs',
],
```

> **Invariante obrigatória (`retry_after > timeout`):** `REDIS_QUEUE_RETRY_AFTER=120` deve permanecer estritamente maior que o `--timeout=90` do worker (e que o `$timeout` individual de qualquer Job), impedindo que um job ainda em execução seja reentregue em paralelo a outro worker.

> **Nota operacional sobre memória no Redis:** a arquitetura opera com dois perfis de `--maxmemory` — `256mb` no Docker Compose (dev/VPS) e `48mb` no **Fly.io Modo 2** (Machine de 512 MB, ver Seção 3.6) — ambos com `--maxmemory-policy volatile-lru`. Como chaves de fila Redis (DB `3`) não possuem TTL, elas não sofrem *eviction* prematura sob `volatile-lru`, enquanto chaves de cache e sessão com TTL (DBs `1` e `2`) são descartadas primeiro sob pressão de memória. Ainda assim, é obrigatório monitorar a ocupação de memória e, ao escalar o volume, separar uma instância Redis exclusiva para filas com política `noeviction`.

> **Testes (`phpunit.xml`):** manter `QUEUE_CONNECTION=sync` para testes rápidos e determinísticos, utilizando `Queue::fake()` para validar despachos e executando `->handle(...)` diretamente para testar lógica, retries e idempotência.

### 3.4. Variáveis em `.env.example`

```dotenv
QUEUE_CONNECTION=redis
REDIS_QUEUE_CONNECTION=queue
REDIS_QUEUE=default
REDIS_QUEUE_DB=3
REDIS_QUEUE_RETRY_AFTER=120
REDIS_QUEUE_BLOCK_FOR=5
```

### 3.5. Workers e Scheduler no Docker

- **`docker-compose.yml` (desenvolvimento):** adicionar serviço `queue` reutilizando o build `target: dev` do serviço `app`:

```yaml
  queue:
    build:
      context: .
      dockerfile: docker/php/Dockerfile
      target: dev
    container_name: nossovoto_queue
    working_dir: /var/www/html
    volumes:
      - .:/var/www/html
    depends_on:
      db:
        condition: service_healthy
      redis:
        condition: service_healthy
    command: php artisan queue:work redis --queue=payments,integrations,default --sleep=1 --tries=3 --timeout=90 --max-time=3600
```

  *(Em dev, o scheduler pode ser acionado sob demanda com `docker compose exec -T app php artisan schedule:run` ou `schedule:work` em serviço opcional.)*

- **`docker-compose.prod.yml` (produção multi-container / VPS — alinhado à Spec 19):** mantém o `target: prod` (imagem enxuta sem `supervisor` nem `redis-server`, com containers separados para `app`, `queue`, `scheduler`, `redis` e `db`). Atualizar o `command` do serviço `queue` para consumir explicitamente a conexão `redis` e respeitar a ordem de prioridade das filas:

```yaml
    command: php artisan queue:work redis --queue=payments,integrations,default --sleep=1 --tries=3 --timeout=90 --max-time=3600
```

  *(No **Fly.io**, utiliza-se o stage dedicado `target: fly` All-in-One em 1 Machine de 512 MB descrito na Seção 3.6 abaixo.)*

### 3.6. Produção no Fly.io: Modo 2 — Completo com Spec 20 (All-in-One em 1 Machine de 512 MB)

No **Fly.io**, a cobrança é feita pela **Machine**, e não pela quantidade de processos dentro dela. Para rodar toda a Spec 20 (**Redis DB 0–3 + `queue:work` + scheduler**) dentro do plano gratuito/enxuto, todos os processos devem ser executados na mesma Machine de **512 MB** usando `supervisord` — garantindo zero queries no Neon quando a fila está vazia e paridade total dos DBs Redis `0`–`3` após o merge.

#### 3.6.1. Orçamento de Processos e Memória (`shared-cpu-1x`, 512 MB RAM + 512 MB swap)

| Processo dentro da Machine (512 MB) | RAM média | Papel & Benefício |
| :--- | :---: | :--- |
| **FrankenPHP / Octane (`--workers=2`, OPcache `96M`)** | `~240 MB` | Atende requisições HTTP/Livewire com alta vazão (50–100 req/s em 1 vCPU). |
| **Redis local (`127.0.0.1`) (`--maxmemory 48mb`)** | `~20–48 MB` | Latência `< 0,1ms`, comandos ilimitados, DBs `0`, `1`, `2` e `3` idênticos às Specs 19 e 20, custo `$0`. |
| **`queue:work redis` (`--queue=payments,integrations,default --sleep=2`)** | `~45 MB` | Faz polling apenas no Redis local — zero queries no Neon quando a fila está vazia. |
| **`crond` do Alpine (`schedule:run` a cada 1 min)** | `~2 MB` | Muito mais leve que `php artisan schedule:work` (`~30 MB`). |
| **Total estimado** | **`~310–340 MB`** | **`~170–200 MB` livres (`+ 512 MB` de swap gratuito como proteção anti-OOM).** |

> **`docker/php/php.prod.ini`:** já define `opcache.memory_consumption = 96` e `memory_limit = 128M`, alinhados ao orçamento acima — deve ser preservado sem alterações.

#### 3.6.2. Stage `fly` em `docker/php/Dockerfile` (`FROM prod AS fly`)

Manter o stage `prod` enxuto (sem `supervisor` nem `redis`) para `docker-compose.prod.yml` e adicionar um stage final dedicado para o Fly.io (`busybox crond` já vem nativamente no Alpine):

```dockerfile
# Stage 5: Produção All-in-One para Fly.io (1 Machine 512 MB com supervisord)
FROM prod AS fly

RUN apk add --no-cache \
    supervisor \
    redis \
    && mkdir -p /data/redis

COPY docker/fly/supervisord.conf /etc/supervisord.conf
COPY docker/fly/crontab /etc/crontabs/root

RUN chmod 0600 /etc/crontabs/root

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]
```

#### 3.6.3. Ajustes em `docker/php/entrypoint.sh`

1. Garantir a criação de `/data/redis` (`mkdir -p ... /data/redis`), funcionando tanto em armazenamento efêmero quanto quando houver um Fly Volume montado.
2. Ampliar o `case "$*"` de aquecimento de caches de produção (`config:cache`, `route:cache`, `view:cache`, `event:cache`) para incluir `*supervisord*` além de `*octane:frankenphp*|*octane:start*`. Gerar `bootstrap/cache/config.php` antes de `exec supervisord` também garante que o `php artisan schedule:run` disparado pelo `busybox crond` enxergue todas as variáveis e secrets do Fly.io.

```sh
mkdir -p \
    storage/framework/sessions \
    storage/framework/views \
    storage/framework/cache \
    storage/framework/cache/data \
    storage/framework/testing \
    storage/logs \
    bootstrap/cache \
    /data/redis

if [ "${APP_ENV:-production}" = "production" ]; then
    case "$*" in
        *octane:frankenphp*|*octane:start*|*supervisord*)
            php artisan config:cache
            php artisan route:cache
            php artisan view:cache
            php artisan event:cache
            ;;
    esac
fi

exec "$@"
```

> **Salvaguarda do `release_command`:** no Fly.io, `release_command = "php artisan migrate --force"` executa em uma Machine efêmera **sem** `supervisord` e **sem** `redis-server` local. Como o comando não casa com o `case "$*"` acima, ele não aquece caches desnecessariamente — e o comando de migração não deve depender de Redis (evitar flags como `--isolated` apoiadas em lock Redis).

#### 3.6.4. Arquivos `docker/fly/supervisord.conf` e `docker/fly/crontab`

**`docker/fly/supervisord.conf`** (logs enviados para `stdout`/`stderr` sem rotação em disco para consumo direto pelo `fly logs`):

```ini
[supervisord]
nodaemon=true
user=root
logfile=/dev/null
logfile_maxbytes=0
pidfile=/tmp/supervisord.pid

[unix_http_server]
file=/tmp/supervisor.sock

[supervisorctl]
serverurl=unix:///tmp/supervisor.sock

[rpcinterface:supervisor]
supervisor.rpcinterface_factory = supervisor.rpcinterface:make_main_rpcinterface

[program:redis]
command=/usr/bin/redis-server --bind 127.0.0.1 --protected-mode yes --port 6379 --dir /data/redis --appendonly yes --appendfsync everysec --auto-aof-rewrite-percentage 100 --auto-aof-rewrite-min-size 16mb --save "" --maxmemory 48mb --maxmemory-policy volatile-lru
priority=10
autostart=true
autorestart=true
stopwaitsecs=10
stdout_logfile=/dev/stdout
stdout_logfile_maxbytes=0
stderr_logfile=/dev/stderr
stderr_logfile_maxbytes=0

[program:octane]
command=/bin/sh -c 'until redis-cli -h 127.0.0.1 -p 6379 ping >/dev/null 2>&1; do sleep 0.2; done; exec php artisan octane:frankenphp --host=0.0.0.0 --port=8000 --workers=%(ENV_OCTANE_WORKERS)s --max-requests=%(ENV_OCTANE_MAX_REQUESTS)s'
priority=20
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=20
stdout_logfile=/dev/stdout
stdout_logfile_maxbytes=0
stderr_logfile=/dev/stderr
stderr_logfile_maxbytes=0

[program:queue]
command=/bin/sh -c 'until redis-cli -h 127.0.0.1 -p 6379 ping >/dev/null 2>&1; do sleep 0.2; done; exec php artisan queue:work redis --queue=payments,integrations,default --sleep=2 --tries=3 --timeout=90 --max-time=3600 --memory=96'
priority=30
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=25
stdout_logfile=/dev/stdout
stdout_logfile_maxbytes=0
stderr_logfile=/dev/stderr
stderr_logfile_maxbytes=0

[program:crond]
command=/usr/sbin/crond -f -l 8
priority=40
autostart=true
autorestart=true
stopwaitsecs=5
stdout_logfile=/dev/stdout
stdout_logfile_maxbytes=0
stderr_logfile=/dev/stderr
stderr_logfile_maxbytes=0
```

> **Detalhes importantes dessa configuração:**
> - `--save ""` desativa snapshots RDB (`fork()`), evitando picos de memória que poderiam disparar OOM em uma Machine de 512 MB; a durabilidade fica com `--appendonly yes --appendfsync everysec` e rewrite controlado (`--auto-aof-rewrite-min-size 16mb`).
> - Os programas `octane` e `queue` aguardam `redis-cli -h 127.0.0.1 -p 6379 ping` para eliminar *race conditions* enquanto o Redis carrega o `appendonly.aof` no boot.
> - `--memory=96` no `queue:work` força reciclagem graciosa preventiva anti-OOM; combinado com `REDIS_QUEUE_BLOCK_FOR=5` e `--sleep=2`, mantém zero queries no Neon quando a fila está ociosa.
> - Caso `OCTANE_WORKERS`/`OCTANE_MAX_REQUESTS` não estejam definidas no ambiente, usar fallback `${OCTANE_WORKERS:-2}` e `${OCTANE_MAX_REQUESTS:-500}` diretamente no `/bin/sh -c` em vez de `%(ENV_...)s` (que falha se a variável estiver ausente).

**`docker/fly/crontab`:**

```cron
* * * * * cd /var/www/html && /usr/local/bin/php artisan schedule:run >> /proc/1/fd/1 2>> /proc/1/fd/2
```

#### 3.6.5. Migração de `fly.toml` e `.env.production.example` (Modo 1 → Modo 2)

No **`fly.toml`**:
- Definir `kill_signal = "SIGTERM"` e `kill_timeout = "30s"` (dá tempo ao `supervisord` para drenar HTTP, finalizar o job em andamento e concluir o flush do `appendonly.aof` em restarts/deploys).
- Em `[build]`, trocar `build-target = "prod"` por `build-target = "fly"`.
- Em `[env]`, substituir o bloco do Modo 1 (`SESSION_DRIVER="cookie"`, `CACHE_STORE="file"`, `QUEUE_CONNECTION="sync"`) pelo bloco do Modo 2:

```toml
  # --- Modo 2: Completo com Spec 20 (Redis local 127.0.0.1 DB 0–3) ---
  SESSION_DRIVER = "redis"
  SESSION_CONNECTION = "session"
  SESSION_LIFETIME = "120"
  SESSION_ENCRYPT = "false"
  SESSION_SECURE_COOKIE = "true"
  SESSION_HTTP_ONLY = "true"
  SESSION_SAME_SITE = "lax"

  CACHE_STORE = "redis"
  REDIS_CACHE_CONNECTION = "cache"
  REDIS_CACHE_LOCK_CONNECTION = "default"

  QUEUE_CONNECTION = "redis"
  REDIS_QUEUE_CONNECTION = "queue"
  REDIS_QUEUE = "default"
  REDIS_QUEUE_RETRY_AFTER = "120"
  REDIS_QUEUE_BLOCK_FOR = "5"

  REDIS_CLIENT = "phpredis"
  REDIS_HOST = "127.0.0.1"
  REDIS_PORT = "6379"
  REDIS_DB = "0"
  REDIS_CACHE_DB = "1"
  REDIS_SESSION_DB = "2"
  REDIS_QUEUE_DB = "3"
```

> **Atenção:** **não** declarar `REDIS_PASSWORD = "null"` no `fly.toml`. Omitir a variável garante que `env('REDIS_PASSWORD')` avalie nativamente como `null` no PHP, evitando que o cliente `phpredis` tente enviar `AUTH "null"` para o Redis local sem senha.

- Manter `[http_service]` com `min_machines_running = 1` (obrigatório para que `crond` e `queue:work` permaneçam ativos sem hibernar) e `[[vm]]` com `size = "shared-cpu-1x"`, `memory = "512mb"`, `swap_size_mb = 512`.
- Incluir o bloco `[[mounts]]` comentado para o volume opcional (Seção 3.6.6).

No **`.env.production.example`**:
- Promover o bloco do **Modo 2 (Spec 20 All-in-One com Redis local `127.0.0.1`)** como configuração ativa padrão e manter o bloco do **Modo 1** comentado como fallback emergencial.

#### 3.6.6. Volume Opcional para Persistência do Redis AOF entre Deploys

- **Sem volume (custo `$0`):** `/data/redis` usa o disco efêmero da Machine — sessões, cache e jobs ainda em fila são reiniciados a cada deploy/recriação da Machine.
- **Com volume opcional (`+$0,15/mês`):** crie 1 Volume de **1 GB** montado em `/data/redis` para persistir o arquivo `appendonly.aof` do Redis entre restarts/deploys. Em `iad`, o custo total estimado fica em **`~$3,84/mês`** (ainda dentro dos `$5` gratuitos):

```bash
fly volumes create redis_data --region iad --size 1
```

Descomentar no `fly.toml`:

```toml
[[mounts]]
  source = "redis_data"
  destination = "/data/redis"
```

### 3.7. Arquitetura Alvo

```mermaid
flowchart LR
    HTTP["HTTP / Livewire / API\n(Workers FrankenPHP Octane)"] -->|"after_commit: true"| QPay["Redis DB 3 — Fila: payments\nProcessMercadoPagoWebhookJob"]
    HTTP -->|"after_commit: true"| QInt["Redis DB 3 — Fila: integrations\nEnrichPinterestInspirationMetadataJob\nSyncVendorInstagramPortfolioJob"]
    Sched["Scheduler\n(routes/console.php)"] --> QInt
    Sched --> QDef["Redis DB 3 — Fila: default\nReconcilePendingPaymentsJob\nRefreshInstagramTokensJob\nExpireBannerCyclesJob"]
    QPay --> Worker["queue:work redis\n--queue=payments,integrations,default"]
    QInt --> Worker
    QDef --> Worker
    Worker --> PG["PostgreSQL 18\n(Dados & failed_jobs)"]
    Worker --> RedisLock["Redis DB 0\n(Locks / ShouldBeUnique)"]
```

---

## 4. Padrão Obrigatório de Engenharia para Jobs (Octane & Livewire 4 Safe)

Todo Job novo ou refatorado em `app/Jobs/` deve cumprir integralmente o checklist abaixo:

1. **Payload mínimo e escalar:** declarar apenas IDs e primitivos (`public readonly int $vendorProfileId`, etc.) em vez de serializar Eloquent `Model`s inteiros, coleções grandes ou payloads sensíveis. Quando utilizar `SerializesModels`, definir `public bool $deleteWhenMissingModels = true`.
2. **Timeouts e retentativas explícitos:** definir `public int $tries`, `public int $timeout` (sempre `< retry_after = 120`), `public function backoff(): array` com espera crescente e, quando aplicável, `public int $maxExceptions`.
3. **Falha observável e segura:** implementar `public function failed(?Throwable $exception): void` com `Log::error(...)` ou `Log::warning(...)` estruturado (apenas IDs técnicos e mensagem sanitizada — **proibido** registrar `instagram_access_token`, `access_token` de gateway, `card_token`, CPF ou dados pessoais completos).
4. **Consistência transacional:** contar com `after_commit => true` na conexão (e explicitar `->afterCommit()` quando despachar dentro de `DB::transaction()` crítico) para que o worker nunca leia um registro antes do commit no PostgreSQL.
5. **Idempotência obrigatória:** executar o mesmo job duas ou mais vezes deve produzir o mesmo estado final — reutilizando `lockForUpdate()` e guards já presentes em `GiftWalletService`, `VendorVerificationService` e `InstagramSyncService`.
6. **Unicidade (`ShouldBeUnique`):** jobs sujeitos a cliques duplos ou rajadas de webhook devem implementar `ShouldBeUnique`, definindo `uniqueId()` e `uniqueFor`.
7. **Compatibilidade com workers persistentes (Octane / `queue:work`):** **proibido** usar propriedades estáticas mutáveis (`static $...`) ou reter estado de requisição/usuário entre execuções. Resolver serviços via injeção de método em `handle(...)`.
8. **Filas priorizadas por criticidade:**
   - `payments` (prioridade máxima): confirmações financeiras e webhooks.
   - `integrations` (prioridade média): chamadas externas de portfólio e metadados.
   - `default` (manutenção): reconciliações periódicas e rotinas de limpeza.

---

## 5. Especificação Detalhada por Fase de Entrega

### Fase 1 — Infraestrutura de Filas, Fly.io Modo 2 + Instagram Fan-Out, OAuth Callback e Botão Manual

#### 1.0. Fundação de Filas, Docker e Produção Fly.io (Modo 2 All-in-One)
- Entregar toda a fundação descrita na Seção 3:
  - `config/database.php`: conexão Redis `'queue'` (`REDIS_QUEUE_DB=3`).
  - `config/queue.php`: default `'redis'`, `REDIS_QUEUE_CONNECTION=queue`, `after_commit => true` (`redis` e `database`), `retry_after=120` (`> timeout=90`), `block_for=5`.
  - `.env.example` e `docker-compose.yml`: novas variáveis e serviço `queue` (`target: dev`).
  - `docker-compose.prod.yml`: serviço `queue` atualizado para `queue:work redis --queue=payments,integrations,default --sleep=1 --tries=3 --timeout=90 --max-time=3600`, mantendo `target: prod` enxuto (multi-container).
  - `docker/php/Dockerfile`: stage `FROM prod AS fly` com `supervisor`, `redis`, `/data/redis`, `supervisord.conf` e `crontab`.
  - `docker/php/entrypoint.sh`: `mkdir -p /data/redis` e aquecimento de caches para `*supervisord*`, mantendo `php artisan migrate --force` independente de Redis.
  - `docker/fly/supervisord.conf` e `docker/fly/crontab`: orquestração dos 4 processos (FrankenPHP `--workers=2`, Redis local `127.0.0.1 --maxmemory 48mb --save ""`, `queue:work redis --sleep=2 --memory=96` e `crond -f`).
  - `fly.toml` e `.env.production.example`: migração Modo 1 → Modo 2 (`build-target = "fly"`, `kill_signal = "SIGTERM"`, `kill_timeout = "30s"`, `min_machines_running = 1`, `memory = "512mb"`, `swap_size_mb = 512`, Redis DBs `0`–`3` sem `REDIS_PASSWORD="null"`, e `[[mounts]]` opcional `/data/redis` documentado).

#### 1.1. `App\Jobs\SyncVendorInstagramPortfolioJob` *(novo)*
- **Fila:** `integrations`
- **Contrato:** `implements ShouldQueue, ShouldBeUnique`
- **Configuração:**
  - `public int $tries = 3;`
  - `public int $timeout = 60;`
  - `public int $uniqueFor = 120;`
  - `backoff(): array` → `[30, 120, 300]`
  - `uniqueId(): string` → `"instagram-portfolio:{$this->vendorProfileId}"`
  - `middleware(): array` → `[new WithoutOverlapping("instagram-sync:{$this->vendorProfileId}")]` (mais `RateLimited` caso configurado limite global para a Meta API).
- **Construtor:** `public function __construct(public readonly int $vendorProfileId, public readonly ?int $limit = null)`
- **`handle(InstagramSyncService $instagramSyncService): void`:**
  - Busca `VendorProfile::query()->eligibleForInstagramAutoSync()->find($this->vendorProfileId)`.
  - Se não encontrado ou inelegível (assinatura expirada ou token ausente/expirado), encerra silenciosamente sem erro.
  - Executa `$instagramSyncService->syncProfile($profile, $this->limit)`.
  - Ao concluir (sucesso ou falha definitiva em `failed()`), limpa o indicador de sincronização pendente do fornecedor no cache Redis (ver item 1.4).
- **`failed(?Throwable $exception): void`:** registra log `warning` estruturado com `vendor_profile_id` e erro, e libera o marcador de "sincronização em andamento".

#### 1.2. `App\Jobs\SyncVendorInstagramPortfoliosJob` *(refatorar para dispatcher de fan-out)*
- **Fila:** `integrations`
- **Configuração:** `public int $tries = 2; public int $timeout = 30;`
- **`handle(): void`:** não executa mais chamadas HTTP nem `syncProfile()` dentro do loop. Apenas itera perfis elegíveis com `chunkById(100)` e despacha `SyncVendorInstagramPortfolioJob::dispatch($profile->id)`.
- Benefício: falha ou lentidão em um fornecedor nunca bloqueia nem derruba o lote inteiro.

#### 1.3. `InstagramOAuthController::callback()` *(alterar)*
- Mantém `connectAccountFromCode()` **síncrono** (para validar imediatamente a troca do código OAuth e a unicidade de `instagram_user_id`).
- Remove a chamada síncrona `$instagramSyncService->syncProfile($connectedProfile)`.
- Despacha `SyncVendorInstagramPortfolioJob::dispatch($connectedProfile->id)`.
- Redireciona imediatamente para `vendor.dashboard` (`aba=portfolio`) com mensagem de status informando que o Instagram foi conectado e o portfólio está sendo sincronizado em segundo plano.

#### 1.4. `VendorPortfolioTab::syncInstagramFeed()` *(alterar)*
- Mantém síncronas as validações de permissão, existência de perfil, assinatura ativa e conexão Instagram válida.
- Em vez de chamar `syncProfile()` sincronamente:
  - Verifica se já há sincronização em andamento (evita duplo clique).
  - Grava um marcador curto em cache (ex.: `vendor:ig-sync-pending:{$profile->id}`, TTL `120s`, armazenando o timestamp ISO de `instagram_last_synced_at` antes do despacho).
  - Despacha `SyncVendorInstagramPortfolioJob::dispatch($profile->id)`.
  - Emite toast global: `$this->dispatch('toast', message: 'Sincronização do Instagram iniciada em segundo plano. Suas fotos aparecerão em instantes.');`.
- **Atualização automática na UI:** enquanto o marcador de pendência estiver ativo, a seção da aba de portfólio renderiza um estado sutil de andamento com `wire:poll.3s="checkInstagramSyncStatus"` (somente quando há sync pendente — **zero** polling e **zero** queries extras quando ocioso!). Quando o marcador sumir ou `instagram_last_synced_at` avançar (ou após timeout de 30s de espera visual), desativa o polling, invalida os `#[Computed]` (`portfolioItems`, `visiblePortfolioItemsCount`, `vendorProfile`) e exibe toast de confirmação.

---

### Fase 2 — Enriquecimento Assíncrono de Metadados do Pinterest

#### 2.1. `App\Jobs\EnrichPinterestInspirationMetadataJob` *(novo)*
- **Fila:** `integrations`
- **Contrato:** `implements ShouldQueue, ShouldBeUnique`
- **Configuração:**
  - `public int $tries = 3;`
  - `public int $timeout = 30;`
  - `public int $uniqueFor = 120;`
  - `backoff(): array` → `[10, 30, 120]`
  - `uniqueId(): string` → `"pinterest-meta:{$this->inspirationId}"`
- **Construtor:**
  ```php
  public function __construct(
      public readonly int $inspirationId,
      public readonly bool $allowTitleOverride = false,
      public readonly bool $allowTypeOverride = false,
  ) {}
  ```
- **`handle(PinterestMetadataResolver $resolver): void`:**
  - Busca `PinterestInspiration::query()->find($this->inspirationId)`. Se nulo (excluído antes da execução), retorna sem erro.
  - Se `filled($inspiration->image_url)`, retorna sem executar chamada HTTP externa.
  - Resolve metadados via `$resolver->resolve($inspiration->pinterest_url)`.
  - Monta `$updates` apenas para campos realmente enriquecidos:
    - `image_url`: preenche se o resolver retornou URL válida.
    - `title`: atualiza **somente** se `$this->allowTitleOverride === true` **e** o título atual ainda for idêntico ao `fallbackTitle(null, $inspiration->allCategories(), $inspiration->type)` — garantindo que um título editado manualmente pelo casal nunca seja sobrescrito.
    - `type`: atualiza **somente** se `$this->allowTypeOverride === true` e a `canonical_url` indicar `board` ou `pin` diferente do atual.
  - Se `$updates !== []`, persiste com `$inspiration->update($updates)`.

#### 2.2. Pontos de Entrada a Atualizar (Remover Chamada HTTP Síncrona)

| Arquivo | Comportamento Atual | Novo Comportamento |
| :--- | :--- | :--- |
| `app/Livewire/Wedding/Modals/InspirationFormModal.php` (`save()`) | Chama `PinterestMetadataResolver::resolve()` antes do `create`/`update` quando `image_url` está vazio. | Salva/atualiza imediatamente no PostgreSQL; se `image_url === null`, despacha `EnrichPinterestInspirationMetadataJob::dispatch($inspiration->id, allowTitleOverride: blank($rawTitle))`. |
| `app/Http/Controllers/Extension/ExtensionInspirationController.php` (`store()`) | Chama `resolve()` antes do `create` quando `image_url` está vazio. | Persiste imediatamente e retorna `201 Created`; se `image_url === null`, despacha `EnrichPinterestInspirationMetadataJob::dispatch($inspiration->id, allowTitleOverride: blank($rawTitle))`. |
| `app/Http/Controllers/Api/InspirationClipController.php` (`__invoke()`) | Chama `resolve()` antes do `create` quando `image_url` está vazio. | Persiste imediatamente e retorna `201 Created`; se `image_url === null`, despacha `EnrichPinterestInspirationMetadataJob::dispatch($inspiration->id, allowTitleOverride: blank($rawTitle))`. |
| `app/Livewire/Wedding/PwaShareTarget.php` (`resolveIncomingMetadata()`, `saveInspiration()`) | Chama `resolve()` durante `mount`/`updated*`/`save`. | Remove chamadas HTTP síncronas de `updated*`/`save`; ao salvar sem `image_url`, despacha `EnrichPinterestInspirationMetadataJob` com `allowTitleOverride` e `allowTypeOverride` verdadeiros quando o usuário não forneceu título manual. |

#### 2.3. Experiência Visual
- No moodboard (`PinterestBoard`) e no retorno do PWA (`PwaShareTarget`), cards com `image_url === null` exibem placeholder limpo na paleta Terracota & Areia (*"Capa sendo carregada..."* ou ícone elegante sem quebrar o layout), preservando o link clicável para o Pinterest.

---

### Fase 3 — Webhook Oficial do Mercado Pago Assíncrono (`202 Accepted`)

#### 3.1. `App\Jobs\ProcessMercadoPagoWebhookJob` *(novo)*
- **Fila:** `payments`
- **Contrato:** `implements ShouldQueue, ShouldBeUnique`
- **Configuração:**
  - `public int $tries = 5;`
  - `public int $timeout = 30;`
  - `public int $uniqueFor = 30;`
  - `backoff(): array` → `[5, 15, 60, 180, 600]`
  - `uniqueId(): string` → `"mp-webhook:{$this->paymentId}"`
- **Construtor:** `public function __construct(public readonly string $paymentId)`
- **`handle(MercadoPagoPaymentGateway $gateway, GiftWalletService $giftWalletService, VendorVerificationService $vendorVerificationService): void`:**
  - Chama `$result = $gateway->fetchPaymentStatus($this->paymentId)`.
  - Se lançar `PaymentGatewayException` (falha transitória 5xx/rede), deixa propagar para que o worker realize retentativa com backoff exponencial.
  - Localiza primeiro `VendorVerificationOrder` (por `parseExternalReference($result->externalReference)` ou `gateway_transaction_id`). Se encontrado, aplica `$vendorVerificationService->applyPaymentResult($order, $result)` e encerra.
  - Caso contrário, localiza `GiftPurchase` (por `gateway_transaction_id` ou `externalReference` numérico). Se não encontrado, registra log `warning` e encerra sem retentativa infinita.
  - Aplica `$giftWalletService->applyPaymentResult($purchase, $result)`.
  - Se lançar `GiftQuotaExhaustedException` (regra de domínio definitiva — cota esgotada), registra log `warning` estruturado (para análise/estorno operacional) e **não** relança a exceção (evita retry inútil).
- **`failed(?Throwable $exception): void`:** registra log `error` estruturado com `payment_id` e mensagem de erro para alerta operacional.

#### 3.2. Alteração em `PaymentWebhookController::handleOfficialMercadoPagoWebhook()`
- Mantém síncrono apenas o caminho rápido e de segurança:
  1. Validação do provedor (`404`).
  2. Validação da assinatura HMAC `x-signature` / secret (`401`).
  3. Extração e validação do `$paymentId` (`400`).
- Despacha `ProcessMercadoPagoWebhookJob::dispatch($paymentId)`.
- Responde imediatamente **`202 Accepted`**:
  ```json
  {
      "message": "Evento recebido e enfileirado para processamento.",
      "data": {
          "payment_id": "1234567890",
          "queued": true
      }
  }
  ```
- O fluxo de **fallback simulado / Asaas** no mesmo controller permanece preservado sem quebra de compatibilidade.

---

### Fase 4 — Rotinas Agendadas de Confiabilidade, Renovação e Higiene

#### 4.1. `App\Jobs\ReconcilePendingPaymentsJob` *(novo)*
- **Fila:** `default` | **Agendamento:** `everyFifteenMinutes()->withoutOverlapping()`
- **Configuração:** `public int $tries = 2; public int $timeout = 60;`
- **Responsabilidades:**
  1. **Reconciliação de `VendorVerificationOrder` pendentes:** busca pedidos com `status = pending`, `gateway_provider = mercadopago`, `gateway_transaction_id` preenchido e criados há entre 10 min e 24h (`chunkById(50)`). Se `services.payments.mercadopago.access_token` estiver configurado, chama `VendorVerificationService::refreshOrderStatus($order)` (com `try/catch` isolado por pedido).
  2. **Reconciliação de `GiftPurchase` pendentes:** mesmo recorte (`status = pending`, `gateway_provider = mercadopago`, `gateway_transaction_id` preenchido, criados há entre 10 min e 24h). Se `access_token` estiver configurado, chama `MercadoPagoPaymentGateway::fetchPaymentStatus()` + `GiftWalletService::applyPaymentResult()`.
  3. **Expiração de Pix vencidos:**
     - `VendorVerificationOrder` Pix ainda `pending` com `pix_expires_at <= now()` (após tentativa de reconciliação acima caso real) → `markOrderFailed($order, 'expired', 'pix_expired')`.
     - `GiftPurchase` Pix ainda `pending` criado há mais de 24h (após tentativa de reconciliação acima caso real) → `markPurchaseFailed($purchase, 'expired', 'pix_expired')`.

#### 4.2. `App\Jobs\RefreshInstagramTokensJob` *(novo)* + `InstagramSyncService::refreshLongLivedToken()`
- **Fila:** `integrations` | **Agendamento:** `dailyAt('03:00')->withoutOverlapping()`
- **Configuração:** `public int $tries = 2; public int $timeout = 60;`
- **Novo método `InstagramSyncService::refreshLongLivedToken(VendorProfile $profile): VendorProfile`:**
  - Em modo `meta`, executa `GET {graph_base_url}/refresh_access_token` com `grant_type=ig_refresh_token` e `access_token`, atualizando `instagram_access_token` e `instagram_token_expires_at`.
  - Em modo `simulated`, estende `instagram_token_expires_at` por `+60` dias sem chamada HTTP.
- **Execução do Job:** seleciona perfis com `withActivePaidPortfolio()`, `instagram_access_token` não nulo e `instagram_token_expires_at` entre `now()` e `now()->addDays(10)` via `chunkById(50)`. Renova cada perfil isoladamente, registrando `warning` em caso de falha sem interromper o lote (e preservando o selo Verificado, conforme [Spec 17](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md)).

#### 4.3. `App\Jobs\ExpireBannerCyclesJob` *(novo)*
- **Fila:** `default` | **Agendamento:** `dailyAt('00:15')->withoutOverlapping()`
- **Configuração:** `public int $tries = 2; public int $timeout = 30;`
- **Execução:**
  ```php
  BannerCycle::query()
      ->where('is_active', true)
      ->whereNotNull('ends_at')
      ->where('ends_at', '<', now())
      ->update(['is_active' => false]);
  ```

#### 4.4. Agenda Consolidada em `routes/console.php`

| Nome / Comando | Frequência | Fila | Proteção |
| :--- | :--- | :---: | :--- |
| `SyncVendorInstagramPortfoliosJob` (`vendor-instagram-portfolio-sync`) | A cada 6 horas | `integrations` | `withoutOverlapping()` |
| `ReconcilePendingPaymentsJob` (`payments-reconcile-pending`) | A cada 15 min | `default` | `withoutOverlapping()` |
| `RefreshInstagramTokensJob` (`vendor-instagram-token-refresh`) | Diário às `03:00` | `integrations` | `withoutOverlapping()` |
| `ExpireBannerCyclesJob` (`banner-cycles-expire`) | Diário às `00:15` | `default` | `withoutOverlapping()` |
| `queue:prune-failed --hours=168` | Diário às `04:00` | — | Comando nativo Laravel |
| `queue:prune-batches --hours=48` | Diário às `04:15` | — | Comando nativo Laravel |

---

## 6. Organização dos Testes Automatizados (Por Módulo, 100% Docker)

Seguindo `AGENTS.md`, **não** criar arquivo de teste por spec — evoluir os testes organizados por módulo de domínio:

| Arquivo de Teste (Módulo) | Cobertura Adicionada na Spec 20 |
| :--- | :--- |
| `tests/Feature/Vendor/VendorPortfolioTest.php` | Fan-out de `SyncVendorInstagramPortfoliosJob` despachando 1 `SyncVendorInstagramPortfolioJob` por perfil elegível; idempotência e falha isolada do job individual; callback OAuth validando `connectAccountFromCode` síncrono + `Queue::assertPushed(SyncVendorInstagramPortfolioJob::class)` sem HTTP de mídia; botão manual `syncInstagramFeed()` enfileirando job + toast + marcador de pendência + polling apenas ativo durante sync (`DB::listen()`); `RefreshInstagramTokensJob` renovando apenas tokens prestes a vencer. |
| `tests/Feature/Wedding/PinterestInspirationsTest.php` | Salvamento via `InspirationFormModal`, `ExtensionInspirationController`, `InspirationClipController` e `PwaShareTarget` sem executar HTTP síncrono (`Http::assertNothingSent()` + `Queue::assertPushed(EnrichPinterestInspirationMetadataJob::class)`); execução do job preenchendo `image_url`, ignorando quando já preenchida e **não** sobrescrevendo título customizado pelo casal. |
| `tests/Feature/Gifts/PublicGiftCheckoutTest.php` & `tests/Feature/Vendor/VendorVerificationCheckoutTest.php` | Webhook oficial Mercado Pago validando assinatura HMAC e retornando `202 Accepted` sem chamada HTTP síncrona (`Http::assertNothingSent()` + `Queue::assertPushed(ProcessMercadoPagoWebhookJob::class)`); fallback simulado/Asaas preservado; execução idempotente de `ProcessMercadoPagoWebhookJob` para `GiftPurchase` e `VendorVerificationOrder`; tratamento de `PaymentGatewayException` (rethrow para retry) vs `GiftQuotaExhaustedException` (log sem retry infinito); `ReconcilePendingPaymentsJob` reconciliando pendentes reais e expirando Pix vencidos. |
| `tests/Feature/Vendor/BannerCyclesAndMonetizationTest.php` | `ExpireBannerCyclesJob` marcando `is_active = false` apenas para ciclos com `ends_at < now()`, preservando ciclos futuros e em andamento. |
| `tests/Feature/Runtime/OctaneIsolationTest.php` *(criado na Spec 19)* | Invariantes de configuração de filas: conexão `redis.queue` usando DB `3` distinto de `0`/`1`/`2`; `after_commit === true` em `redis` e `database`; `retry_after > timeout`; entradas esperadas registradas no `Schedule`. |

### Comandos de Verificação (100% Docker)

```bash
# 1. Subir ambiente com worker Redis e conferir scheduler
docker compose up -d
docker compose exec -T app php artisan schedule:list

# 2. Suíte automatizada, estilo de código e build frontend
docker compose exec -T app php artisan test
docker compose exec -T app ./vendor/bin/pint --test
docker compose exec -T vite npm run build

# 3. Smoke test do worker Redis (consumindo filas na ordem de prioridade)
docker compose exec -T app php artisan queue:work redis --queue=payments,integrations,default --once

# 4. Smoke test de isolamento Redis (cache:clear no DB 1 não remove chaves de fila no DB 3)
docker compose exec -T redis redis-cli -n 3 DBSIZE
docker compose exec -T app php artisan cache:clear
docker compose exec -T redis redis-cli -n 3 DBSIZE

# 5. Smoke test da imagem Fly.io Modo 2 (All-in-One 512 MB com supervisord)
docker build --target fly -f docker/php/Dockerfile -t nossovoto:fly-test .
docker run -d --name nossovoto_fly_smoke --memory=512m --memory-swap=1g -p 8080:8000 \
    -e APP_KEY="base64:$(openssl rand -base64 32)" \
    -e APP_ENV=production \
    -e DB_CONNECTION=sqlite \
    -e DB_DATABASE=:memory: \
    -e OCTANE_WORKERS=2 \
    -e OCTANE_MAX_REQUESTS=500 \
    -e SESSION_DRIVER=redis \
    -e SESSION_CONNECTION=session \
    -e CACHE_STORE=redis \
    -e REDIS_CACHE_CONNECTION=cache \
    -e REDIS_CACHE_LOCK_CONNECTION=default \
    -e QUEUE_CONNECTION=redis \
    -e REDIS_QUEUE_CONNECTION=queue \
    -e REDIS_HOST=127.0.0.1 \
    -e REDIS_PORT=6379 \
    -e REDIS_DB=0 -e REDIS_CACHE_DB=1 -e REDIS_SESSION_DB=2 -e REDIS_QUEUE_DB=3 \
    nossovoto:fly-test
docker exec nossovoto_fly_smoke supervisorctl status
docker exec nossovoto_fly_smoke redis-cli -h 127.0.0.1 -p 6379 ping
docker exec nossovoto_fly_smoke crontab -l
curl -fsS http://127.0.0.1:8080/up
docker rm -f nossovoto_fly_smoke
# Simular release_command do Fly.io (Machine efêmera sem redis-server local)
docker run --rm -e APP_ENV=production -e DB_CONNECTION=sqlite -e DB_DATABASE=/tmp/smoke.sqlite \
    nossovoto:fly-test php artisan migrate --force
```

---

## 7. Critérios de Aceite

- [ ] [Spec 19](../arquivadas/19-migracao-laravel-octane-frankenphp-redis.md) concluída e Redis 7 operacional com DBs segregados (`0` default/locks, `1` cache, `2` session, `3` queue).
- [ ] `config/database.php` define conexão `redis.queue` (`REDIS_QUEUE_DB=3`) e `config/queue.php` define `default => env('QUEUE_CONNECTION', 'redis')`, `REDIS_QUEUE_CONNECTION=queue`, `after_commit => true` (`redis` e `database`) e `retry_after (120) > timeout (90)`.
- [ ] `docker-compose.yml` (dev) e `docker-compose.prod.yml` (multi-container, `target: prod`) executam `queue:work redis --queue=payments,integrations,default --sleep=1 --tries=3 --timeout=90 --max-time=3600` e `.env.example` documenta as novas variáveis.
- [ ] Stage `fly` (`FROM prod AS fly`) no `docker/php/Dockerfile` instala `supervisor` e `redis`, cria `/data/redis` e configura `docker/fly/supervisord.conf` e `docker/fly/crontab` (`crond` executando `schedule:run` a cada 1 min), preservando `target: prod` enxuto para `docker-compose.prod.yml`.
- [ ] `docker/php/entrypoint.sh` cria `/data/redis`, aquece caches de produção para `*supervisord*` e mantém `release_command` (`php artisan migrate --force`) independente de Redis local.
- [ ] `docker/fly/supervisord.conf` gerencia os 4 processos dentro do orçamento de 512 MB (FrankenPHP `--workers=2` com OPcache `96M`, Redis local `127.0.0.1` `--maxmemory 48mb --maxmemory-policy volatile-lru --appendonly yes --dir /data/redis --save ""`, `queue:work redis --queue=payments,integrations,default --sleep=2 --tries=3 --timeout=90 --max-time=3600 --memory=96` e `crond -f -l 8`).
- [ ] `fly.toml` configurado para o **Modo 2 All-in-One** (`build-target = "fly"`, `kill_signal = "SIGTERM"`, `kill_timeout = "30s"`, `min_machines_running = 1`, `memory = "512mb"`, `swap_size_mb = 512`, `SESSION_DRIVER="redis"`, `CACHE_STORE="redis"`, `QUEUE_CONNECTION="redis"`, `REDIS_HOST="127.0.0.1"`, DBs `0`–`3`, sem `REDIS_PASSWORD="null"`, e bloco `[[mounts]]` opcional em `/data/redis` documentado) e `.env.production.example` promovido para Modo 2 como padrão.
- [ ] Smoke test da imagem `target: fly` (limite `512m` + `memory-swap=1g`) sobe com os 4 processos ativos no `supervisorctl status`, `redis-cli ping` e `/up` saudáveis, `crontab -l` configurado e `php artisan migrate --force` executando sem Redis local.
- [ ] Todos os Jobs implementam o contrato Octane-safe da Seção 4 (payload mínimo, `$tries`, `backoff()`, `$timeout`, `failed()` sem segredos/PII, idempotência, `ShouldBeUnique` onde aplicável e zero propriedades estáticas mutáveis).
- [ ] `SyncVendorInstagramPortfoliosJob` opera como fan-out leve despachando `SyncVendorInstagramPortfolioJob` individual; `InstagramOAuthController::callback()` e `VendorPortfolioTab::syncInstagramFeed()` enfileiram o sync (com toast de andamento, trava anti-duplicação e polling temporário apenas enquanto pendente).
- [ ] Os 4 pontos de entrada do Pinterest não chamam `PinterestMetadataResolver::resolve()` no request HTTP; `EnrichPinterestInspirationMetadataJob` preenche capa em background sem sobrescrever título customizado pelo casal e com placeholder Terracota & Areia na UI.
- [ ] Webhook oficial do Mercado Pago valida HMAC, enfileira `ProcessMercadoPagoWebhookJob` na fila `payments` e responde `202 Accepted` imediatamente; fallback simulado/Asaas permanece íntegro.
- [ ] `ReconcilePendingPaymentsJob`, `RefreshInstagramTokensJob`, `ExpireBannerCyclesJob`, `queue:prune-failed` e `queue:prune-batches` estão registrados em `routes/console.php`.
- [ ] Testes por módulo (incluindo `Queue::fake()`, `Http::fake()`, idempotência e regressão de queries com `DB::listen()`), `pint --test`, `npm run build` e smoke tests Redis/worker passam sem erros no Docker.
