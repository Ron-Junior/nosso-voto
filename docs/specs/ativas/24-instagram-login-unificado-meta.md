# Spec 24 — Instagram: Migração para API com Login Unificado (Meta Graph API)

- **Status:** Pronta para implementação (`ativas`)
- **Dependências:** [07-fornecedor-portfolio-pago-e-sync-instagram](../arquivadas/07-fornecedor-portfolio-pago-e-sync-instagram.md), [17-fornecedor-verificado-instagram-e-checkout](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md), [19-migracao-laravel-octane-frankenphp-redis](../arquivadas/19-migracao-laravel-octane-frankenphp-redis.md), [20-jobs-assincronos-filas-e-rotinas-agendadas](../arquivadas/20-jobs-assincronos-filas-e-rotinas-agendadas.md), [23-linguagem-simples-sem-termos-tecnicos](../arquivadas/23-linguagem-simples-sem-termos-tecnicos.md)

## 1. Objetivo & Contexto

A Meta descontinuou a opção antiga **API do Instagram com login do Instagram** (`www.instagram.com/oauth/authorize`, `api.instagram.com/oauth/access_token`, `graph.instagram.com/v21.0/me/media` e escopo `instagram_business_basic`) para novos aplicativos, substituindo-a pela **API do Instagram com Login Unificado** (*Facebook Login for Business* com `config_id` e endpoints em `graph.facebook.com`).

O objetivo desta spec é migrar o driver real (`meta`) da integração de Instagram do **Nosso Voto** para o **Login Unificado**, mantendo o ambiente enxuto, compatível com **Laravel Octane** e dentro do orçamento rígido de **512 MB** no Fly.io:

- **Substituição limpa do driver `meta` em `app/Services/InstagramSyncService.php`:** migrar para `www.facebook.com/{version}/dialog/oauth` com `config_id` e `graph.facebook.com/{version}/*`, preservando integralmente o driver `simulated` para desenvolvimento local e testes automatizados.
- **Modo `auto` estrito:** ativar `DRIVER_META` automaticamente somente quando `INSTAGRAM_CLIENT_ID`, `INSTAGRAM_CLIENT_SECRET` **e** `INSTAGRAM_CONFIG_ID` estiverem configurados.
- **Conta única por fornecedor:** cada fornecedor vincula uma única conta profissional do Instagram ao seu perfil (sem tela de seleção multi-conta). Caso o portfólio empresarial retorne mais de uma conta em `/me/assigned_instagram_accounts`, priorizar o *match* *case-insensitive* com `vendor_profiles.instagram` já informado; não havendo correspondência, selecionar a primeira conta retornada.
- **Remoção do job diário de refresh legado:** eliminar `RefreshInstagramTokensJob`, seu agendamento diário em `routes/console.php` e `InstagramSyncService::refreshLongLivedToken()`, pois o endpoint `graph.instagram.com/refresh_access_token?grant_type=ig_refresh_token` não existe no Login Unificado. Recomenda-se configurar o `config_id` na Meta com **Expiração: Nunca** (dispensando a permissão `business_management` no App Review), persistir `instagram_token_expires_at = null` quando `expires_in` não for retornado e detectar revogações/expirações via erro Meta `code: 190` durante a sincronização.
- **Correção da URL de callback documentada:** corrigir `/vendor/instagram/callback` para `/fornecedor/instagram/callback` em `.env.production.example` (a rota real em `routes/web.php` é `vendor.instagram.callback` → `/fornecedor/instagram/callback`).

```mermaid
sequenceDiagram
    actor Fornecedor
    participant Ctrl as InstagramOAuthController
    participant Svc as InstagramSyncService
    participant Meta as Meta Login Unificado (facebook.com / graph.facebook.com)
    participant Queue as SyncVendorInstagramPortfolioJob (Redis DB 3)

    Fornecedor->>Ctrl: GET /fornecedor/instagram/conectar
    Ctrl->>Svc: getAuthorizationUrl(state, callbackUrl)
    Ctrl-->>Fornecedor: Redirect facebook.com/{v}/dialog/oauth?client_id&config_id&redirect_uri&response_type=code&override_default_response_type=true&state
    Fornecedor->>Meta: Login (Instagram ou Facebook) + seleção da conta profissional
    Meta-->>Ctrl: GET /fornecedor/instagram/callback?code=...&state=...
    Ctrl->>Svc: connectAccountFromCode(profile, code, callbackUrl)
    Svc->>Meta: GET graph.facebook.com/{v}/oauth/access_token (client_id, client_secret, redirect_uri, code)
    Meta-->>Svc: access_token (BISU) + expires_in (opcional)
    Svc->>Meta: GET graph.facebook.com/{v}/me?fields=id,client_business_id (Bearer)
    Svc->>Meta: GET graph.facebook.com/{v}/me/assigned_instagram_accounts?fields=id,username (Bearer)
    Meta-->>Svc: data: [{ id, username }, ...]
    alt 1 ou mais contas retornadas
        Svc-->>Ctrl: Seleciona conta única + salva instagram_user_id, client_business_id, token criptografado e verified_at
        Ctrl->>Queue: Dispatch SyncVendorInstagramPortfolioJob
        Queue->>Meta: GET graph.facebook.com/{v}/{instagram_user_id}/media?fields=... (Bearer)
        Ctrl-->>Fornecedor: Redirect /fornecedor/painel?aba=portfolio (toast de sucesso)
    else 0 contas retornadas
        Svc-->>Ctrl: Lança InstagramAccountNotFoundException
        Ctrl-->>Fornecedor: Redirect /fornecedor/painel?aba=portfolio com aviso amigável (Spec 23)
    end
```

---

## 2. Modelagem de Banco de Dados (PostgreSQL 18)

### Migration — `add_instagram_client_business_id_to_vendor_profiles_table`
- Adicionar coluna opcional `instagram_client_business_id` (`string(64)`, `nullable`, `after('instagram_user_id')`) na tabela `vendor_profiles` para armazenar o `client_business_id` retornado por `GET /me?fields=id,client_business_id` no Login Unificado.
- A migration deve ser puramente estrutural e compatível com `release_command = "php artisan migrate --force"` no Fly.io (sem dependência de Redis).

### Colunas Preservadas em `vendor_profiles`
- `instagram_user_id` — mantendo o índice único parcial `vendor_profiles_instagram_user_id_unique` (Spec 17).
- `instagram_access_token` — armazenado criptografado (`cast => 'encrypted'`) e oculto na serialização (`#[Hidden]`).
- `instagram_token_expires_at` (`nullable`) — `null` representa token sem expiração (ex.: configuração *Never expires* do Login Unificado).
- `instagram_verified_at` e `instagram_verified_username` — preservados integralmente (regra da Spec 17: revogação/expiração do token mantém selo Verificado até o fim da assinatura paga).
- `instagram_last_synced_at` — timestamp da última importação concluída.

### Model & Factory
- **`app/Models/VendorProfile.php`:** adicionar `'instagram_client_business_id'` à lista `#[Fillable([...])]`.
- **`database/factories/VendorProfileFactory.php`:** incluir `'instagram_client_business_id' => null` nos defaults.
- **Compatibilidade já existente:** confirmar nos testes que `VendorProfile::hasConnectedInstagram()` e `VendorProfile::scopeEligibleForInstagramAutoSync()` já tratam `instagram_token_expires_at === null` como conectado e elegível para sincronização.

---

## 3. Configuração & Variáveis de Ambiente

### `config/services.php` (bloco `instagram`)
```php
'instagram' => [
    'driver' => env('INSTAGRAM_DRIVER', 'auto'),
    'client_id' => env('INSTAGRAM_CLIENT_ID'),
    'client_secret' => env('INSTAGRAM_CLIENT_SECRET'),
    'config_id' => env('INSTAGRAM_CONFIG_ID'),
    'redirect_uri' => env('INSTAGRAM_REDIRECT_URI'),
    'oauth_base_url' => env('INSTAGRAM_OAUTH_BASE_URL', 'https://www.facebook.com'),
    'graph_base_url' => env('INSTAGRAM_GRAPH_BASE_URL', 'https://graph.facebook.com'),
    'graph_version' => env('INSTAGRAM_GRAPH_VERSION', 'v22.0'),
    'timeout' => (int) env('INSTAGRAM_API_TIMEOUT', 10),
    'media_limit' => (int) env('INSTAGRAM_SYNC_MEDIA_LIMIT', 25),
],
```
- **Remover** as chaves `api_base_url` (`https://api.instagram.com`) e `scopes` (`instagram_business_basic`), pois no Login Unificado as permissões são definidas diretamente no `config_id` no painel da Meta.

### Arquivos de Ambiente e Documentação
- **`.env.example`:** adicionar `INSTAGRAM_CONFIG_ID=`.
- **`.env.production.example`:**
  - Adicionar `INSTAGRAM_CONFIG_ID=` e `INSTAGRAM_GRAPH_VERSION=v22.0`.
  - Remover `INSTAGRAM_SCOPES=instagram_business_basic`.
  - Corrigir `INSTAGRAM_REDIRECT_URI` de `https://nosso-voto.fly.dev/vendor/instagram/callback` para **`https://nosso-voto.fly.dev/fornecedor/instagram/callback`**.
- **`fly.toml`:** remover `INSTAGRAM_SCOPES = "instagram_business_basic"` e adicionar `INSTAGRAM_GRAPH_VERSION = "v22.0"` (mantendo `INSTAGRAM_DRIVER = "simulated"` até que os segredos reais sejam definidos via `fly secrets set`).
- **`docs/DOCUMENTACAO_GERAL.md`:** atualizar eventuais referências ao fluxo antigo do Instagram (`INSTAGRAM_CONFIG_ID`, `graph.facebook.com`, callback `/fornecedor/instagram/callback`).

---

## 4. Fluxo Técnico do Login Unificado (`InstagramSyncService` & `InstagramOAuthController`)

### 4.1. Resolução de Driver (`driver()`)
- `simulated` → retorna `DRIVER_SIMULATED`.
- `meta` → retorna `DRIVER_META`.
- `auto` (padrão) → retorna `DRIVER_META` **somente** quando `client_id`, `client_secret` e `config_id` estiverem preenchidos; caso contrário, retorna `DRIVER_SIMULATED`.

### 4.2. URL de Autorização (`getAuthorizationUrl`)
- Em modo `simulated`: preserva redirecionamento local com `code=simulated_oauth_code&state=...`.
- Em modo `meta`:
  - Validar preenchimento de `client_id` e `config_id` (lançar `RuntimeException` caso faltem).
  - Montar `{$oauthBaseUrl}/{$graphVersion}/dialog/oauth` com query params:
    - `client_id`
    - `config_id`
    - `redirect_uri`
    - `response_type=code`
    - `override_default_response_type=true`
    - `state`

### 4.3. Troca do Código por Token (`connectAccountFromCode`)
- Validar `client_id`, `client_secret` e `config_id`.
- Executar `GET {$graphBaseUrl}/{$graphVersion}/oauth/access_token` com `client_id`, `client_secret`, `redirect_uri` e `code`.
- Extrair `access_token` (*Business Integration System User Access Token*) e `expires_in` (opcional):
  - Se `expires_in > 0` → `instagram_token_expires_at = now()->addSeconds($expiresIn)`.
  - Se ausente ou `<= 0` → `instagram_token_expires_at = null`.

### 4.4. Identificação do Portfólio e Conta Profissional do Instagram
- Autenticar **todas** as chamadas à Graph API via header **`Authorization: Bearer {$accessToken}`** (`Http::withToken($accessToken)`), evitando expor tokens em query strings ou logs.
- Consultar `GET {$graphBaseUrl}/{$graphVersion}/me?fields=id,client_business_id`:
  - Chamada resiliente: em caso de falha ou ausência do campo, prosseguir normalmente gravando `instagram_client_business_id = null`.
- Consultar `GET {$graphBaseUrl}/{$graphVersion}/me/assigned_instagram_accounts?fields=id,username`.
- **Lista vazia (`data: []`):** lançar nova exceção de domínio **`App\Exceptions\InstagramAccountNotFoundException`** com mensagem amigável em linguagem simples (Spec 23):
  > `"Nenhuma conta profissional do Instagram foi encontrada. Verifique se sua conta é Profissional (Comercial ou Criador) e selecione-a ao conectar."`
- **Seleção determinística de conta única:**
  1. Se `data` contiver exatamente 1 conta válida, usar essa conta.
  2. Se `data` contiver mais de 1 conta válida, tentar *match* *case-insensitive* do `username` retornado (sem `@`) com `ltrim(trim((string) $profile->instagram), '@')`.
  3. Não havendo correspondência (ou estando `profile->instagram` vazio), selecionar a primeira conta válida retornada.
- **Unicidade & persistência:** validar `assertUniqueInstagramAccount($profile, $instagramUserId)` (lançando `InstagramAccountAlreadyVerifiedException` em duplicidade) e persistir:
  - `instagram_user_id`
  - `instagram_client_business_id`
  - `instagram_access_token` (criptografado via cast)
  - `instagram_token_expires_at` (`Carbon` ou `null`)
  - `instagram_verified_at` (`now()`)
  - `instagram_verified_username` (normalizado com `@`, limite 100 caracteres)
  - `instagram` (preenchido com o `@` verificado apenas se ainda estiver vazio)

### 4.5. Importação de Mídias (`fetchRecentMedia`)
- Exigir `instagram_user_id` e `instagram_access_token` preenchidos.
- Consultar **`GET {$graphBaseUrl}/{$graphVersion}/{$instagramUserId}/media`** (em vez de `/me/media`) usando `Http::withToken($accessToken)` e parâmetros:
  - `fields=id,caption,media_type,media_url,thumbnail_url,permalink,timestamp`
  - `limit` (`INSTAGRAM_SYNC_MEDIA_LIMIT`, padrão `25`)
- **Fallback para Reels/Vídeos sem `media_url`:** quando `media_url` vier vazio (ex.: áudio licenciado ou restrição de download) e `thumbnail_url` estiver preenchido, usar `thumbnail_url` como `media_url` para não descartar publicações válidas do portfólio.
- **Detecção de token revogado/expirado (`error.code === 190`):** se a Meta responder HTTP `400` ou `401` com `error.code === 190`, atualizar:
  ```php
  $profile->forceFill([
      'instagram_token_expires_at' => now()->subMinute(),
  ])->save();
  ```
  preservando `instagram_verified_at` e o selo **Verificado** até o fim da assinatura paga (Spec 17), e lançar `RuntimeException` para registro em log e exibição do estado de reconexão na UI.

### 4.6. Desconexão (`disconnectProfile`)
- Limpar também `'instagram_client_business_id' => null`, além dos campos já limpos (`instagram_user_id`, `instagram_access_token`, `instagram_token_expires_at`, `instagram_verified_at`, `instagram_verified_username`).

### 4.7. Controller (`app/Http/Controllers/Vendor/InstagramOAuthController.php`)
- Capturar `InstagramAccountNotFoundException` (junto de `InstagramAccountAlreadyVerifiedException`) e redirecionar para `route('vendor.dashboard', ['aba' => 'portfolio'])` com `with('status', $exception->getMessage())`.
- Manter a blindagem contra vazamento de exceções genéricas (`Log::warning` com detalhes técnicos + mensagem simples em português conforme Spec 23).
- Preservar o disparo assíncrono de `SyncVendorInstagramPortfolioJob` na fila `integrations` sem executar chamada HTTP de `/media` dentro do request do callback.

---

## 5. Limpeza de Jobs & Scheduler (Octane + Fly.io 512 MB)

- **Remover** `app/Jobs/RefreshInstagramTokensJob.php`.
- **Remover** o agendamento `vendor-instagram-token-refresh` em `routes/console.php`, mantendo `vendor-instagram-portfolio-sync` a cada 6 horas na fila `integrations`.
- **Remover** `InstagramSyncService::refreshLongLivedToken()`.
- **Octane & Recursos:**
  - Zero propriedades estáticas mutáveis e zero estado retido entre requisições.
  - Preservar `connectTimeout(min(3, $timeout))` e `timeout($timeout)` em todas as chamadas HTTP externas.
  - Menos um job diário residente/agendado no `crond` e no worker de filas da Machine de `512 MB` no Fly.io.

---

## 6. Conformidade com Linguagem Simples (Spec 23)

Todos os textos visíveis ao usuário (retorno de erro de conta não encontrada, reconexão expirada, sucesso de conexão e erros inesperados) devem obedecer integralmente à [Spec 23](../arquivadas/23-linguagem-simples-sem-termos-tecnicos.md):
- **Proibido na UI:** `OAuth`, `Token`, `Graph API`, `config_id`, `System User`, `BISU`, `Business Portfolio`, `HTTP 4xx/5xx`, `code 190` e mensagens cruas de exceção (`$exception->getMessage()` de classes genéricas).
- **Aceito:** termos cotidianos (`Instagram`, `Facebook`, `conta profissional`, `conexão`, `link`, `atualizar fotos`, `reconectar`).

---

## 7. Guia Prático de Configuração no Meta for Developers

1. Criar ou vincular o aplicativo a um **Portfólio Empresarial** (*Business Portfolio*) em [developers.facebook.com](https://developers.facebook.com/).
2. Abrir **Casos de uso → Gerenciar mensagens e conteúdo no Instagram → Personalizar → Configuração da API com login unificado**.
3. Clicar em **Criar nova configuração**:
   - Selecionar a permissão **`instagram_basic`** (evitar permissões extras como mensagens ou `business_management` para simplificar a aprovação).
   - Definir **Expiração do token: Nunca** (*Never expires*).
   - Salvar e copiar o **ID da configuração (`config_id`)**.
4. Cadastrar a **URI de redirecionamento OAuth válida**:
   - Produção: `https://nosso-voto.fly.dev/fornecedor/instagram/callback` *(ou domínio próprio em HTTPS)*.
   - Local (com túnel HTTPS): `https://<seu-tunel>/fornecedor/instagram/callback`.
5. Em **Configurações do app → Básico**, copiar **ID do aplicativo** (`INSTAGRAM_CLIENT_ID`) e **Chave secreta do aplicativo** (`INSTAGRAM_CLIENT_SECRET`).
6. Configurar as variáveis de ambiente:
   - **Local (`.env` com túnel HTTPS):**
     ```env
     APP_URL=https://seu-tunel-https.ngrok-free.app
     INSTAGRAM_DRIVER=meta
     INSTAGRAM_CLIENT_ID=SEU_META_APP_ID
     INSTAGRAM_CLIENT_SECRET=SUA_META_APP_SECRET
     INSTAGRAM_CONFIG_ID=SEU_CONFIG_ID
     INSTAGRAM_REDIRECT_URI=https://seu-tunel-https.ngrok-free.app/fornecedor/instagram/callback
     INSTAGRAM_GRAPH_VERSION=v22.0
     ```
   - **Produção (Fly.io):** ajustar `INSTAGRAM_DRIVER = "meta"` no `fly.toml`, rodar `fly secrets set` e fazer deploy:
     ```bash
     fly secrets set \
       INSTAGRAM_CLIENT_ID="SEU_META_APP_ID" \
       INSTAGRAM_CLIENT_SECRET="SUA_META_APP_SECRET" \
       INSTAGRAM_CONFIG_ID="SEU_CONFIG_ID" \
       INSTAGRAM_REDIRECT_URI="https://nosso-voto.fly.dev/fornecedor/instagram/callback"
     ```

---

## 8. Plano de Testes Automatizados (por Módulo de Domínio)

### `tests/Feature/Vendor/VendorPortfolioTest.php`
1. `getAuthorizationUrl` gera `https://www.facebook.com/v22.0/dialog/oauth?...` contendo `client_id`, `config_id`, `redirect_uri`, `response_type=code`, `override_default_response_type=true` e `state`.
2. `driver()` em modo `auto` retorna `meta` somente quando `client_id`, `client_secret` e `config_id` estão preenchidos; faltando qualquer um, retorna `simulated`.
3. Fluxo completo com `Http::fake()`:
   - `GET https://graph.facebook.com/v22.0/oauth/access_token?...`
   - `GET https://graph.facebook.com/v22.0/me?fields=id,client_business_id` (header `Authorization: Bearer ...`)
   - `GET https://graph.facebook.com/v22.0/me/assigned_instagram_accounts?fields=id,username` (header `Authorization: Bearer ...`)
   - `GET https://graph.facebook.com/v22.0/{instagram_user_id}/media?...` (header `Authorization: Bearer ...`)
4. Token retornado **sem** `expires_in` salva `instagram_token_expires_at = null` e continua elegível em `hasConnectedInstagram()` e `scopeEligibleForInstagramAutoSync()`.
5. Retorno `data: []` em `/me/assigned_instagram_accounts` lança `InstagramAccountNotFoundException` no serviço e redireciona com aviso amigável no callback.
6. Múltiplas contas em `/me/assigned_instagram_accounts` seleciona deterministicamente a conta correspondente a `profile->instagram` (*case-insensitive*) ou, sem correspondência, a primeira retornada.
7. Item `VIDEO` sem `media_url` mas com `thumbnail_url` utiliza `thumbnail_url` como fallback sem descartar a mídia.
8. Erro Meta `code: 190` (HTTP 400/401) em `/{instagram_user_id}/media` marca `instagram_token_expires_at` no passado preservando `instagram_verified_at` e `isVerified() === true`.
9. `disconnectProfile()` limpa `instagram_client_business_id` junto das demais credenciais.
10. Remover os testes antigos de `RefreshInstagramTokensJob` e validar que o `Schedule` não agenda mais `vendor-instagram-token-refresh` (mantendo `vendor-instagram-portfolio-sync`).
11. Preservar todos os testes existentes de modo `simulated`, unicidade de `instagram_user_id`, callback assíncrono (sem chamada `/media` no request) e isenção administrativa.

### `tests/Feature/Ui/UserFacingLanguageTest.php`
- Validar que a mensagem de `InstagramAccountNotFoundException` e o fluxo de erro do callback não contêm termos técnicos proibidos pela Spec 23.

---

## 9. Critérios de Aceite

- [ ] Migration `add_instagram_client_business_id_to_vendor_profiles_table` criada e executada via Docker (`migrate --force`).
- [ ] `VendorProfile` e `VendorProfileFactory` atualizados com `instagram_client_business_id`.
- [ ] `config/services.php`, `.env.example`, `.env.production.example` (incluindo correção `/fornecedor/instagram/callback`), `fly.toml` e `docs/DOCUMENTACAO_GERAL.md` atualizados para Login Unificado.
- [ ] `InstagramAccountNotFoundException` criada com mensagem em linguagem simples (Spec 23).
- [ ] `InstagramSyncService` migrado para Login Unificado (`dialog/oauth` com `config_id`, `oauth/access_token`, `/me?fields=id,client_business_id`, `/me/assigned_instagram_accounts`, `/{ig_id}/media` com Bearer header, fallback de `thumbnail_url`, detecção de erro `code: 190`, seleção determinística de conta única e limpeza de `instagram_client_business_id` no disconnect).
- [ ] `InstagramOAuthController` tratando `InstagramAccountNotFoundException` sem vazamento de erros técnicos.
- [ ] `RefreshInstagramTokensJob`, agendamento `vendor-instagram-token-refresh` em `routes/console.php` e `refreshLongLivedToken()` removidos.
- [ ] `tests/Feature/Vendor/VendorPortfolioTest.php` e `tests/Feature/Ui/UserFacingLanguageTest.php` atualizados e passando.
- [ ] `docker compose exec -T app php artisan test` e `docker compose exec -T app ./vendor/bin/pint --test` passando sem falhas.
- [ ] Spec movida de `docs/specs/ativas/` para `docs/specs/arquivadas/` e status atualizado em `docs/specs/README.md`.
