# Spec 29 — PWA Instalado: Pular Landing Page e Abrir Direto no App

- **Status:** Implementada (`arquivadas`)
- **Dependências:** [00-setup-inicial-docker-stack](../arquivadas/00-setup-inicial-docker-stack.md), [01-autenticacao-perfis-e-design-system](../arquivadas/01-autenticacao-perfis-e-design-system.md), [22-isolamento-modulo-admin-e-navegacao](../arquivadas/22-isolamento-modulo-admin-e-navegacao.md), [23-linguagem-simples-sem-termos-tecnicos](../arquivadas/23-linguagem-simples-sem-termos-tecnicos.md)

## 1. Objetivo & Contexto

Quando o usuário instala o **Nosso Voto** como aplicativo no celular ou computador (**PWA** — Android, iOS Safari ou Desktop) e toca no ícone da tela inicial, ele não deve ver a **Landing Page (`/`)**. O aplicativo deve abrir diretamente:

- No **painel inicial do usuário** (`Auth::user()->homeRoute()`: `/painel` para Noivos, `/fornecedor/painel` para Fornecedores ou `/admin/configuracoes` para Admin) quando já estiver autenticado; ou
- Em **`/login`** quando estiver deslogado.

Ao mesmo tempo, a Landing Page (`/`) deve permanecer **100% intacta** para visitantes comuns em navegadores web, motores de busca (SEO) e verificadores da Meta (`facebook-domain-verification` e rodapé institucional).

```mermaid
flowchart TD
    A["Abrir ícone do PWA"] --> B["start_url: GET /app"]
    B --> C{"Usuário autenticado?"}
    C -- "Sim" --> D["Redirect 302 → homeRoute() (/painel, /fornecedor/painel ou /admin/configuracoes)"]
    C -- "Não" --> E["Redirect 302 → /login"]

    F["PWA antigo / iOS salvo em /"] --> G["GET / (script síncrono no head)"]
    G --> H{"display-mode: standalone ou navigator.standalone?"}
    H -- "Sim" --> I["Oculta pintura + location.replace(homeRoute ou /login)"]
    H -- "Não (navegador comum / SEO / Meta)" --> J["Renderiza Landing Page normalmente"]
```

---

## 2. Modelagem de Banco de Dados

**Zero migrations e zero alterações de schema.**

---

## 3. Entrada Dedicada do PWA

### `routes/web.php`
Registrar uma rota leve e *stateless* (`GET /app`, nome `pwa.entry`), fora dos grupos `guest` e `auth`:

```php
Route::get('/app', function () {
    return Auth::check()
        ? redirect(Auth::user()->homeRoute())
        : redirect()->route('login');
})->name('pwa.entry');
```

- **Octane-safe:** zero estado em memória e zero queries extras.

### `public/manifest.json`
- Alterar `"start_url"` de `"/"` para `"/app"`.
- **Manter `"id": "/"` e `"scope": "/"` intactos** para preservar a identidade do aplicativo e evitar duplicação em instalações existentes.

### `public/sw.js`
- Incrementar `CACHE_NAME` de `v1` para `v2` para invalidar o `/manifest.json` antigo pré-cacheado nos dispositivos que já instalaram o app.

---

## 4. Proteção Anti-Flash para Instalações Antigas e iOS Safari

### `resources/views/welcome.blade.php`
Adicionar um script síncrono mínimo no `<head>` (antes do `<body>`) para cobrir instalações antigas ou atalhos do iOS Safari que tenham salvo `/`:

```blade
<script>
    (function () {
        var isStandalone =
            (window.matchMedia && (
                window.matchMedia('(display-mode: standalone)').matches ||
                window.matchMedia('(display-mode: fullscreen)').matches ||
                window.matchMedia('(display-mode: minimal-ui)').matches
            )) ||
            window.navigator.standalone === true;

        if (isStandalone) {
            document.documentElement.style.visibility = 'hidden';
            window.location.replace(@js(auth()->check() ? auth()->user()->homeRoute() : route('login')));
        }
    })();
</script>
```

- `visibility = 'hidden'` evita qualquer piscada (*flash*) da Landing Page.
- `window.location.replace(...)` impede que `/` fique empilhada no histórico do botão voltar.
- Em navegadores comuns, robôs de busca e verificadores da Meta, `isStandalone` é `false` e a Landing Page abre normalmente.

---

## 5. Navegação Interna & Logout no Modo PWA

### `resources/views/partials/pwa-head.blade.php`
Aplicar uma classe `is-pwa-standalone` no `<html>` (de forma síncrona e leve) quando `display-mode: standalone`/`fullscreen`/`minimal-ui` ou `navigator.standalone === true`, permitindo estilização consistente inclusive no iOS Safari.

### `resources/views/layouts/app.blade.php`
- **Logo "Nosso Voto" (sidebar desktop e cabeçalho mobile):** quando `$user` estiver autenticado, apontar o link do logo para **`$user->homeRoute()`** em vez de `route('home')` (tanto na PWA quanto na web — comportamento natural para quem já está logado).
- **Formulários de `POST /logout` (desktop e mobile):** incluir campo oculto `<input type="hidden" name="pwa_standalone" value="0">` preenchido automaticamente para `"1"` via Alpine/JS quando estiver em modo standalone.

### `routes/web.php` (`POST /logout`)
Após `Auth::logout()`, `$request->session()->invalidate()` e `$request->session()->regenerateToken()`:
- Se `$request->boolean('pwa_standalone')` for verdadeiro → `return redirect()->route('login');`
- Caso contrário → manter `return redirect()->route('home');`

### `resources/views/layouts/guest.blade.php` (`/login` e `/cadastro`)
- Quando em modo standalone (`@media (display-mode: standalone)` e `.is-pwa-standalone`), **ocultar** os links *"Voltar para a página inicial"* e *"Página inicial"* (evitando um botão que apenas recarregaria `/login` em loop).
- No logo do cabeçalho de `/login` e `/cadastro`, evitar loop para `/` quando em modo standalone (apontar para `route('login')` ou desabilitar navegação para `/` em modo standalone).

### `resources/views/layouts/legal.blade.php` (`/privacidade`, `/termos` e `/exclusao-de-dados`)
- No modo standalone, o botão superior de retorno deve voltar para **`route('pwa.entry')`** em vez de cair na Landing Page (`/`).

---

## 6. Conformidade (Privacidade, Octane, Fly.io 512 MB & Spec 23)

- **Privacidade e Documentos Públicos (`AGENTS.md`):** não altera coleta de dados, integrações externas nem regras comerciais — **sem** necessidade de atualizar `/privacidade`, `/termos` ou `/exclusao-de-dados`.
- **Linguagem Simples (Spec 23):** zero termos técnicos expostos ao usuário (nenhum texto mencionando `PWA`, `standalone` ou `Service Worker`).
- **Octane & Fly.io (512 MB):** zero estado estático mutável, zero queries adicionais e zero impacto no orçamento de memória.

---

## 7. Plano de Testes Automatizados (por Módulo de Domínio)

### `tests/Feature/Auth/AuthenticationTest.php`
1. `GET /app` redireciona visitante (`guest`) para `route('login')` com zero queries extras.
2. `GET /app` redireciona:
   - `couple` → `/painel`;
   - `vendor` → `/fornecedor/painel`;
   - `admin` → `/admin/configuracoes`.
3. `public/manifest.json` contém `"id": "/"` e `"start_url": "/app"`.
4. `public/sw.js` contém `CACHE_NAME` atualizado (`v2`).
5. `GET /` continua retornando `200 OK` com a Landing Page completa para visitantes comuns e inclui o script anti-flash standalone apontando para `route('login')` (visitante) ou `homeRoute()` (usuário autenticado).
6. `POST /logout` com `pwa_standalone=1` redireciona para `route('login')`, enquanto sem o parâmetro continua redirecionando para `route('home')`.
7. `layouts/app.blade.php` renderiza o logo apontando para `$user->homeRoute()` para Noivos, Fornecedores e Admin.

### `tests/Feature/Ui/UserFacingLanguageTest.php`
- Confirmar que nenhuma view alterada introduz termos técnicos proibidos pela Spec 23.

---

## 8. Critérios de Aceite

- [x] Rota `GET /app` (`pwa.entry`) criada e redirecionando para `homeRoute()` (auth) ou `route('login')` (guest).
- [x] `public/manifest.json` atualizado com `"start_url": "/app"` mantendo `"id": "/"` e `"scope": "/"`.
- [x] `public/sw.js` com `CACHE_NAME` incrementado para `v2`.
- [x] Script síncrono anti-flash adicionado no `<head>` de `resources/views/welcome.blade.php` (Android/iOS/Desktop).
- [x] Classe `is-pwa-standalone` aplicada em `resources/views/partials/pwa-head.blade.php`.
- [x] Logo em `resources/views/layouts/app.blade.php` apontando para `$user->homeRoute()` para usuários logados.
- [x] `POST /logout` redirecionando para `route('login')` quando `pwa_standalone=1` (mantendo `route('home')` na web normal).
- [x] `layouts/guest.blade.php` ocultando links de *"Página inicial"* em modo standalone e `layouts/legal.blade.php` retornando para `route('pwa.entry')` em modo standalone.
- [x] Testes em `AuthenticationTest`, `PwaManifestAndAssetsTest` e `UserFacingLanguageTest` atualizados e passando.
- [x] `docker compose exec -T vite npm run build`, `docker compose exec -T app php artisan test` e `docker compose exec -T app ./vendor/bin/pint --test` passando sem falhas.
- [x] Spec movida de `docs/specs/ativas/` para `docs/specs/arquivadas/` e status atualizado em `docs/specs/README.md`.
