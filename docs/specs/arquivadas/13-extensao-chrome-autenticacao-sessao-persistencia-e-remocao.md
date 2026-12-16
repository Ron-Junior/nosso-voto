# Spec 13 — Extensão Chrome: Autenticação por Sessão, Persistência e Remoção de Pins

- **Status:** Concluída
- **Dependências:** [05-inspiracoes-pinterest-extensao-chrome-e-pwa](05-inspiracoes-pinterest-extensao-chrome-e-pwa.md)

## 1. Objetivo
Migrar a extensão do Google Chrome (Manifest V3) em `chrome-extension/` do modelo manual de `api_token` para **autenticação integrada via sessão web da plataforma Nosso Voto** (por meio de um Background Service Worker MV3), garantir a **persistência e sincronização em tempo real dos itens salvos do Pinterest** (tendo o banco como fonte de verdade espelhado em `chrome.storage.local`) e substituir a ação de adicionar por **remoção direta em 1 clique** nos pins/pastas já salvos, além de **remover completamente o bloco de `api_token` da tela `/inspiracoes`**.

## 2. Modelagem de Banco e Normalização de Chaves (PostgreSQL 18)
- **Sem alteração estrutural na tabela `pinterest_inspirations`:** os campos existentes (`id`, `wedding_id`, `category`, `type`, `title`, `pinterest_url`, `image_url`, `bride_notes`, `source`, `timestamps`) suportam todo o fluxo.
- **Chave Canônica Compartilhada (`normalizeKey` / `normalizePinterestKey`):**
  - Implementar `PinterestInspiration::normalizeKey(?string $url): ?string` (e método de instância `$inspiration->normalizedKey(): ?string`) no backend, espelhado de forma idêntica em `chrome-extension/shared.js`:
    - Qualquer URL contendo `/pin/<digitos>` (independente de subdomínio `www.`, `br.`, `.com.br`, sufixo `/sent/` ou query strings) → `pin:<digitos>`.
    - URLs de pasta em domínios `pinterest.*` com dois segmentos `/{usuario}/{pasta}` (excluindo rotas reservadas como `pin`, `search`, `ideas`, `today`, `explore`, `settings`, `business`) → `board:<usuario>/<pasta>` em minúsculas.
    - Fallback para demais URLs válidas (ex.: `pin.it/...`) → `url:<host><path_sem_barra_final>` em minúsculas.

## 3. Regras de Negócio e Arquitetura de Segurança
1. **Autenticação via Sessão Web (Service Worker MV3 + CSRF):**
   - Todas as chamadas HTTP da extensão para o Nosso Voto partem exclusivamente do Background Service Worker (`chrome-extension/background.js`) utilizando `credentials: 'include'` (cookie `HttpOnly` da sessão Laravel) e cabeçalho `X-CSRF-TOKEN` (sem `fetch` direto do `content.js` no domínio do Pinterest e sem abrir `Access-Control-Allow-Origin: *` com credenciais).
   - Quando não há sessão ativa na plataforma, a extensão exibe o estado desconectado com botão **"Entrar no Nosso Voto"** (que abre `/login` em nova aba) e ressincroniza automaticamente assim que o login é concluído (`chrome.tabs.onUpdated`).
   - Apenas usuários com perfil `couple` ou `admin` podem salvar/remover inspirações (`can_use_extension: true`); contas `vendor` recebem `authenticated: true, can_use_extension: false` na sessão e `403` em mutações, exibindo aviso amigável na extensão.
   - Em caso de HTTP `419` (token CSRF expirado/rotacionado), o Service Worker executa retry automático uma única vez após recarregar `/api/extension/session`.
2. **Persistência, Sincronização e Prevenção de Duplicatas:**
   - A tabela `pinterest_inspirations` é a fonte de verdade, espelhada em `chrome.storage.local` (`authState` + mapa `savedItems[normalizedKey]`).
   - Alterações em `chrome.storage.local` propagam instantaneamente via `chrome.storage.onChanged` entre o popup e todas as abas do Pinterest abertas.
   - O `content.js` revalida a `pinKey` no `MutationObserver` (agendado via `requestAnimationFrame`) para lidar com reciclagem de nós DOM no feed virtualizado do Pinterest, além de ressincronizar ao focar/voltar à aba (`visibilitychange` com intervalo mínimo de 5s) e via `chrome.tabs.onUpdated` na origem da plataforma.
   - `POST /api/extension/inspirations` é idempotente por `normalizeKey()`: caso já exista inspiração no casamento com a mesma chave normalizada, retorna `200 OK` com `already_saved: true` e os dados do registro existente, sem criar duplicatas.
3. **Remoção Direta em 1 Clique:**
   - Em pins já salvos no Pinterest, o botão flutuante exibe estado salvo (`.is-saved`, cor `#5A8F7B` com hover `#B91C1C`, texto **`✓ Salvo • Remover`** e tooltip indicando a categoria salva) e, ao ser clicado, **não abre popover de adição**: envia diretamente `DELETE /api/extension/inspirations/{id}`, remove do `savedItems`, reverte o botão para `"Salvar no Nosso Voto"` e exibe toast flutuante (`.nv-toast`).
   - Caso `DELETE` retorne `404` (item já removido manualmente no painel `/inspiracoes`), a extensão limpa o registro do cache local sem erro.
   - No popup da extensão, quando a aba ativa do Pinterest corresponder a um item já salvo, a ação contextual exibe a categoria em que está salvo e troca o botão principal de **"Salvar Página Atual do Pinterest"** para **"Remover Página Atual do Nosso Voto"**.
4. **Remoção da Seção de `api_token` em `/inspiracoes` (e Compatibilidade de Backend):**
   - Remover completamente a exibição de `$user->api_token`, o botão **"Copiar Token"** e o botão/ações **"Gerar Novo Token"** (`regenerateToken()` e `notifyTokenCopied()`) da página `/inspiracoes` (`PinterestBoard` e `pinterest-board.blade.php`), mantendo apenas as instruções atualizadas da extensão autenticada por sessão.
   - Preservar `users.api_token`, `POST /painel/api-token` e o endpoint legado `POST /api/v1/inspirations/clip` (`Api\InspirationClipController`) para manter compatibilidade com os testes e módulos existentes (`AuthenticationTest` e `UserPanelTest`).

## 4. Interface, Rotas e Arquivos da Extensão
- **Rotas Web da Extensão (`routes/web.php`, grupo `web`, prefixo `/api/extension`, nome `extension.*`, sem middleware `auth` redirecionando HTML):**
  - `GET /api/extension/session` (`ExtensionInspirationController@session`): resposta JSON `200` com `Cache-Control: no-store`, contendo `authenticated`, `can_use_extension`, `user`, `csrf_token`, `login_url`, `inspirations_url`, `categories` e `items` (cada item com `id`, `key`, `category`, `category_label`, `type`, `title`, `pinterest_url`, `image_url`).
  - `POST /api/extension/inspirations` (`ExtensionInspirationController@store`): valida payload, resolve metadados via `PinterestMetadataResolver` quando `image_url` vier vazio, persiste com `source = 'chrome_extension'` e retorna `201` (ou `200` com `already_saved: true`, `401` se convidado, `403` se fornecedor, `422` se inválido).
  - `DELETE /api/extension/inspirations/{inspiration}` (`ExtensionInspirationController@destroy`): garante isolamento estrito por `wedding_id` (`404` se pertencer a outro casal ou não existir), exclui e retorna `200` com `{ deleted: true, id, key, message }`.
- **Extensão Chrome MV3 (`chrome-extension/`):**
  - `manifest.json`: versão `2.0.0`, permissão `"tabs"` + `"storage"`, `"background": { "service_worker": "background.js" }`, e `content_scripts` carregando `shared.js` antes de `content.js`.
  - `shared.js` *(novo)*: constantes (`APP_URL` fixo), `cleanBaseUrl()`, `normalizePinterestKey()`, `inferTypeFromUrl()` e `isPinterestUrl()`.
  - `background.js` *(novo)*: Service Worker com `syncSession()`, `saveInspiration()`, `removeInspiration()`, limpeza de chaves legadas (`apiToken`, `baseUrl`, `defaultCategory`) em `onInstalled`, retry automático em `419`, listener de `chrome.tabs.onUpdated` usando `APP_URL` e mensageria (`NV_SYNC_SESSION`, `NV_SAVE_INSPIRATION`, `NV_REMOVE_INSPIRATION`, `NV_OPEN_URL`).
  - `content.js` & `content.css`: estado salvo persistente nos pins, remoção em 1 clique, popover dinâmico exigindo escolha explícita de categoria a cada salvamento (sem categoria padrão pré-selecionada, ou CTA **"Entrar no Nosso Voto"** quando desconectado) e toast flutuante `.nv-toast`.
  - `popup.html` & `popup.js`: remoção total do campo `api_token`, de configurações avançadas de URL e de categoria padrão; exibição do usuário conectado, contagem sincronizada (`tabular-nums`) e ação contextual salvar (exigindo escolha da categoria) / remover para a aba atual do Pinterest.
- **Painel Web (`/inspiracoes` — `PinterestBoard` & `pinterest-board.blade.php`):** instruções atualizadas da extensão sem bloco/ações de `api_token`.

## 5. Critérios de Aceite & Testes
- **Organização dos Testes:** atualizar a suíte existente em `tests/Feature/Wedding/PinterestInspirationsTest.php` (nunca criar um arquivo de teste separado por spec).
- [x] `PinterestInspiration::normalizeKey()` normaliza de forma consistente URLs de Pin (`www.pinterest.com`, `br.pinterest.com`, `pinterest.com.br`, `/sent/?...`), Pastas e links `pin.it`.
- [x] `GET /api/extension/session` retorna JSON `200` para convidado (`authenticated: false`, `items: []`), fornecedor (`can_use_extension: false`) e casal (`can_use_extension: true`, `csrf_token`, `categories`, `items` com `key` normalizada).
- [x] `POST /api/extension/inspirations` exige sessão de casal/admin (`401`/`403`), salva com `source = 'chrome_extension'` (`201`) e é idempotente por chave normalizada (`200` com `already_saved: true` sem duplicar no banco).
- [x] `DELETE /api/extension/inspirations/{inspiration}` remove apenas inspirações do próprio casamento (isolamento entre casais retorna `404`).
- [x] Página `/inspiracoes` não exibe `$user->api_token` nem botões de cópia/regeneração de token, apresentando as instruções atualizadas de login integrado da extensão.
- [x] Arquivos da extensão MV3 (`manifest.json`, `shared.js`, `background.js`, `content.js`, `content.css`, `popup.html`, `popup.js`) não contêm referências a `api_token` / `X-Api-Token`, passam em `node --check` e implementam persistência, autenticação via sessão e remoção em 1 clique.
