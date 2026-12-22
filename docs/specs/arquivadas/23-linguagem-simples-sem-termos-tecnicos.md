# Spec 23 — Linguagem Simples: Zero Termos Técnicos para o Usuário

- **Status:** Implementada (`arquivadas`)
- **Dependências:** [01-autenticacao-perfis-e-design-system](../arquivadas/01-autenticacao-perfis-e-design-system.md), [05-inspiracoes-pinterest-extensao-chrome-e-pwa](../arquivadas/05-inspiracoes-pinterest-extensao-chrome-e-pwa.md), [06-vitrine-regional-destaque-randomico-e-banner-ciclos](../arquivadas/06-vitrine-regional-destaque-randomico-e-banner-ciclos.md), [07-fornecedor-portfolio-pago-e-sync-instagram](../arquivadas/07-fornecedor-portfolio-pago-e-sync-instagram.md), [08-lista-de-presentes-taxas-e-carteira-pix](../arquivadas/08-lista-de-presentes-taxas-e-carteira-pix.md), [12-checkout-cartao-parcelamento-e-gateway-real](../arquivadas/12-checkout-cartao-parcelamento-e-gateway-real.md), [13-extensao-chrome-autenticacao-sessao-persistencia-e-remocao](../arquivadas/13-extensao-chrome-autenticacao-sessao-persistencia-e-remocao.md), [14-vitrine-por-regioes-multiplas-e-destaque-por-praca](../arquivadas/14-vitrine-por-regioes-multiplas-e-destaque-por-praca.md), [15-inspiracoes-pinterest-multiplas-categorias](../arquivadas/15-inspiracoes-pinterest-multiplas-categorias.md), [16-feature-flag-beta-banner-e-destaque-vitrine](../arquivadas/16-feature-flag-beta-banner-e-destaque-vitrine.md), [17-fornecedor-verificado-instagram-e-checkout](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md), [18-isencao-taxas-fornecedores-admin](../arquivadas/18-isencao-taxas-fornecedores-admin.md), [20-jobs-assincronos-filas-e-rotinas-agendadas](../arquivadas/20-jobs-assincronos-filas-e-rotinas-agendadas.md), [21-contato-direto-sem-preco-whatsapp-instagram-e-leads](../arquivadas/21-contato-direto-sem-preco-whatsapp-instagram-e-leads.md), [22-isolamento-modulo-admin-e-navegacao](../arquivadas/22-isolamento-modulo-admin-e-navegacao.md)

## 1. Objetivo & Filosofia de Produto

Garantir que **nenhum texto lido pelo usuário final** no **Nosso Voto** contenha termos técnicos de programação, infraestrutura ou jargões de produto em inglês — abrangendo **todas** as áreas do sistema: telas públicas, Noivos, Fornecedores, Cerimonialistas, **painel do Administrador** e a extensão do Google Chrome.

### Problema Atual
- Ao longo das entregas anteriores, vários termos técnicos vazaram para rótulos, badges, placeholders, botões, toasts e mensagens de validação/erro:
  - **Admin:** `feature flags`, `Paywall`, `Beta • Oculto em Produção`, `Modal de Detalhes`, `Landing Page`, `OAuth`, `moodboards`.
  - **Fornecedor:** `Instagram OAuth`, `Token expirado`, `Sync do Feed`, `em segundo plano`, `Modo Simulado (Dev/Testes)`, `Tokenizado no navegador`, `URL da Imagem`.
  - **Noivos, Presentes & Acesso Colaborativo:** `PWA Web Share Target`, `Captura Rápida (PWA)`, `Moodboard`, `Paywall ativo`, `Simular Aprovação via Webhook`, `Tokenizado no navegador`, `Token de Integração (Extensão Chrome & API)`, `URL da Foto`.
  - **Extensão do Google Chrome:** `Clipper`, `Moodboard`, `Offline`, `Service Worker`, `sessão web`, `HTTP ${status}`.
- Em alguns fluxos (ex.: `InstagramOAuthController`), mensagens brutas de exceção (`$exception->getMessage()`) podem ser exibidas diretamente no aviso ao usuário.

### Comportamento Alvo
- **100% da interface visível** (incluindo o painel Admin e a extensão Chrome) comunicada em português claro, acolhedor e cotidiano.
- **Zero vazamento técnico** em erros, alertas, toasts, validações e respostas da extensão — detalhes técnicos ficam restritos aos logs do servidor.
- **Fronteira clara:** esta regra se aplica apenas aos textos lidos pelo usuário. Código-fonte, rotas, nomes de tabelas/colunas, classes, eventos, chaves de configuração, logs internos e documentação técnica continuam com nomenclatura técnica normal.

### Glossário Oficial de Substituições (Proibido → Recomendado)

| Termo Técnico (Proibido na UI) | Linguagem Simples (Recomendada) |
| :--- | :--- |
| `OAuth` / `Instagram OAuth` / `vínculo OAuth` | `conexão oficial com o Instagram` / `conectar Instagram` |
| `Paywall` / `Ligar/Desligar Paywall` | `acesso pago` / `cobrança de acesso` / `Ativar/Desativar cobrança` |
| `Feature Flag` / `Beta` / `Oculto em Produção` | `recursos opcionais` / `em preparação` / `oculto no site` |
| `Webhook` / `Simular Aprovação via Webhook` | `confirmação automática` / `Simular confirmação de pagamento` |
| `Token` / `Token de API` / `Token expirado` / `Tokenizado` / `tokenização` | `código de conexão` / `chave de acesso` / `conexão expirada` / `dados protegidos no envio` |
| `PWA` / `PWA Web Share Target` | `aplicativo no celular` / `compartilhar pelo celular` / `Atalho no Celular` |
| `URL` | `link` ou `endereço` (ex.: `Link da Foto (opcional)`, `Informe um link válido`) |
| `Moodboard` / `Clipper` | `mural de inspirações` / `pasta de inspirações` / `Salvar do Pinterest` |
| `Landing Page` / `Modal de Detalhes` | `página inicial` / `detalhes do fornecedor` |
| `Sync do Feed` / `sincronizar mídias` / `em segundo plano` | `importação de fotos` / `atualizar fotos` / `automaticamente` |
| `Modo Simulado (Dev/Testes)` / `Juros Mensal Simulado` | `modo de teste` / `juros mensal estimado no cartão` |
| `Service Worker` / `Offline` / `sessão web` / `HTTP 4xx/5xx` | mensagens amigáveis em português cotidiano (ex.: `Não foi possível falar com a extensão. Recarregue a página e tente novamente.`, `Desconectado`, `sua conta`) |

### Vocabulário Cotidiano Permitido (Exceções Naturais)
- Nomes próprios amplamente conhecidos no Brasil: `Pix`, `WhatsApp`, `Instagram`, `Pinterest`, `Google Chrome`, `Mercado Pago`.
- Termos já incorporados ao uso diário: `QR Code` e `link`.

---

## 2. Modelagem de Banco de Dados

**Zero migrations e zero alterações de schema.** A entrega trata exclusivamente de textos exibidos ao usuário, blindagem de mensagens de erro e cobertura de testes.

---

## 3. Inventário Completo de Revisão por Módulo

### 3.1. Painel Administrativo (`/admin/*`)
1. `resources/views/livewire/admin/platform-settings.blade.php`
   - Substituir `feature flags`, `Beta: Banner Principal & Destaque Regional da Vitrine`, `Beta • Oculto em Produção`, `Modal de Detalhes`, `Landing Page`, `Ocultar (Voltar para Beta)`, `Paywall das Inspirações do Pinterest`, `moodboards`, `Desligar Paywall` / `Ligar Paywall`, `Juros Mensal Simulado no Cartão` e `Beta (Oculto)`.
2. `resources/views/livewire/admin/banner-cycles-manager.blade.php`
   - Substituir `Beta (Oculto na Vitrine)`.
3. `resources/views/livewire/admin/vendor-fee-exemptions.blade.php`
   - Substituir `OAuth IG continua obrigatório` por linguagem simples (ex.: `Conexão oficial com o Instagram continua obrigatória`).
4. `resources/views/livewire/admin/modals/vendor-fee-exemption-modal.blade.php`
   - Substituir `OAuth do Instagram`, `moodboards`, `paywall global` e `via OAuth oficial`.
5. Componentes em `app/Livewire/Admin/` (`PlatformSettings.php`, `BannerCyclesManager.php`, `VendorFeeExemptions.php`, `Modals/VendorFeeExemptionModal.php`, `WithdrawalsQueue.php`)
   - Revisar todos os toasts e mensagens de validação para remover qualquer termo técnico.

### 3.2. Área do Fornecedor (`/fornecedor/*`)
6. `resources/views/livewire/vendor/vendor-portfolio-tab.blade.php`
   - Substituir `Instagram OAuth`, `Passo 2 • Instagram (OAuth)`, `Modo Simulado (Dev/Testes)`, `Token expirado`, `Identidade Oficial & Sync do Feed`, `vínculo OAuth`, `em segundo plano` e `novas sincronizações`.
7. `resources/views/livewire/vendor/modals/vendor-verification-checkout-modal.blade.php`
   - Substituir `via OAuth`, `conexão OAuth`, `Tokenizado no navegador` e textos técnicos de modo teste/simulação.
8. `resources/views/livewire/vendor/vendor-profile-modal.blade.php`
   - Substituir `Conta verificada via OAuth` e `URL da Imagem de Capa (opcional)`.
9. `resources/views/livewire/vendor/vendor-banner-cycles-section.blade.php`
   - Substituir `URL da Imagem do Banner (opcional)`.
10. `app/Livewire/Vendor/VendorPortfolioTab.php`
    - Reescrever mensagens contendo `O token do Instagram expirou...`, `sincronizar novas mídias` e `sincronizar o feed`.
11. `app/Livewire/Vendor/Modals/VendorVerificationCheckoutModal.php`
    - Reescrever erros contendo `token do cartão`, `tokenizados no navegador` e `tokenização segura`.
12. `app/Livewire/Vendor/VendorProfileModal.php` e `app/Livewire/Vendor/VendorBannerCyclesSection.php`
    - Substituir `Informe uma URL válida...` por `Informe um link válido...`.
13. `app/Http/Controllers/Vendor/InstagramOAuthController.php`
    - Substituir `sincronizado em segundo plano` por mensagem natural (ex.: `Instagram conectado com sucesso! Suas fotos estão sendo importadas automaticamente.`).
    - **Blindagem de exceção:** deixar de repassar `$exception->getMessage()` diretamente para `with('status', ...)`; registrar o detalhe técnico no log e exibir mensagem amigável em português.

### 3.3. Noivos, Inspirações, Presentes e Acesso Colaborativo
14. `resources/views/livewire/wedding/pwa-share-target.blade.php`
    - Substituir `PWA Web Share Target`, `Salvar Pin do Celular`, `moodboard`, `URL da Imagem de Capa (opcional — preenchida em segundo plano)`, `Ver Moodboard` e `Abrir Moodboard`.
15. `resources/views/livewire/wedding/pinterest-board.blade.php`
    - Substituir `Moodboard Segmentado • Pinterest`, `Captura Rápida (PWA)` e `Paywall ativo para desbloqueio`.
16. `resources/views/livewire/wedding/modals/inspiration-form-modal.blade.php`
    - Substituir `URL da Imagem de Capa (opcional)`.
17. `resources/views/livewire/wedding/access/vendor-pinterest-tab.blade.php`
    - Substituir `Moodboard Pinterest`, `Moodboard Segmentado`, `moodboard` e `links dos pins` (ex.: `links das referências`).
18. `app/Livewire/Wedding/PwaShareTarget.php`, `app/Livewire/Wedding/Modals/InspirationFormModal.php` e `app/Livewire/Wedding/PinterestBoard.php`
    - Substituir mensagens com `URL válida` e `moodboard`.
19. `resources/views/livewire/gifts/modals/gift-item-modal.blade.php` e `app/Livewire/Gifts/Modals/GiftItemModal.php`
    - Substituir `URL da Foto` e `URL de imagem válida`.
20. `resources/views/livewire/gifts/partials/checkout-status.blade.php`
    - Substituir `Simular Aprovação via Webhook` por `Simular confirmação de pagamento`.
21. `resources/views/livewire/gifts/partials/checkout-card-simulated.blade.php`
    - Substituir `Tokenizado no navegador` e textos técnicos de simulação.
22. `app/Livewire/Gifts/GiftCheckoutModal.php`
    - Reescrever mensagens contendo `token do cartão`, `tokenizados no navegador` e `tokenização segura`.

### 3.4. Componente Compartilhado (`ApiTokenCard`) & Página Inicial
23. `app/Livewire/Shared/ApiTokenCard.php` e `resources/views/livewire/shared/api-token-card.blade.php`
    - Substituir `Token de Integração (Extensão Chrome & API)`, `Utilize este token exclusivo para autenticar a extensão do Chrome e integrações externas.`, `Copiar Token`, `Token de API copiado para a área de transferência.`, `Gerar Novo Token` e `Novo token de integração gerado com sucesso.` por linguagem simples (ex.: `Código de Conexão`, `Use este código exclusivo para conectar sua conta em aplicativos autorizados.`, `Copiar Código`, `Código copiado!`, `Gerar Novo Código`, `Novo código de conexão gerado com sucesso.`).
24. `resources/views/welcome.blade.php`
    - Substituir `Funciona no celular (PWA) e desktop` e `Extensão Chrome & PWA` (ex.: `Funciona como aplicativo no celular e no computador`, `Extensão Chrome e Atalho no Celular`).

### 3.5. Extensão do Google Chrome (`chrome-extension/`)
25. `chrome-extension/manifest.json`
    - Reescrever `description` removendo `pins`, `moodboard` e `sessão web`.
26. `chrome-extension/popup.html`
    - Substituir `Clipper do Pinterest`, `Sessão ativa`, `Sessão desconectada`, `Offline`, `Abrir Moodboard`, `Sincronizar`, `Verificar Sessão` e `moodboard pessoal` (ex.: `Salvar do Pinterest`, `Conectado`, `Desconectado`, `Sem conexão`, `Abrir Inspirações`, `Atualizar`, `Verificar conta`, `pasta de inspirações pessoal`).
27. `chrome-extension/popup.js`
    - Substituir `Sessão e moodboard sincronizados.` (ex.: `Conta e inspirações atualizadas.`).
28. `chrome-extension/content.js`
    - Substituir `Sem resposta do Service Worker.` e `Sessão desconectada...`.
29. `chrome-extension/background.js`
    - Remover exposição de `HTTP ${response.status}` nas mensagens de erro mostradas ao usuário.

### 3.6. Varredura Complementar & Blindagem de Exceções
30. Auditar demais arquivos em `resources/views/`, `app/Livewire/`, `app/Http/Controllers/`, `app/Models/` (métodos `*Label()`) e `lang/` em busca de qualquer termo técnico residual (ex.: `Token de API` em respostas JSON exibidas diretamente pela extensão, `slug`, `payload`, `driver`, `gateway`, `queue`, `worker`).
31. Garantir que **nenhuma** mensagem de `Exception` (`$e->getMessage()`) de serviços externos (Instagram, Mercado Pago, cliente HTTP) chegue crua em `with('status', ...)`, `dispatch('toast', ...)` ou `addError(...)`. Registrar tecnicamente com `Log::warning(...)`/`Log::error(...)` e apresentar uma frase amigável em português.

---

## 4. Regras de Arquitetura (Octane, Livewire 4 & Compatibilidade)

- **Zero regressão funcional:** preservar regras de autorização, nomes de rotas, atributos `id`/`name`/`wire:model`/`data-*`, chaves internas e quantidade de queries (`DB::listen()`).
- **Compatibilidade com Laravel Octane:** não introduzir estado estático ou singletons mutáveis.
- **Feedback via Toast global:** manter `$this->dispatch('toast', message: ...)` atendido por `<x-toast :listen="true" />`, sem `$statusMessage` inline.
- **Design System & Mobile-First:** preservar a paleta Terracota & Areia, alvos de toque `min-h-[44px]`/`min-h-[48px]` e `tabular-nums`.

---

## 5. Plano de Testes Automatizados (por Módulo de Domínio)

### Novo Arquivo: `tests/Feature/Ui/UserFacingLanguageTest.php`
1. **Guarda lexical nas telas web:**
   - Renderizar as principais rotas públicas, de Noivos, Fornecedor, Acesso Colaborativo e Admin (`/` , `/vitrine`, `/login`, `/cadastro`, `/painel`, `/checklist`, `/calendario`, `/presentes`, `/inspiracoes`, `/compartilhar-pin`, `/fornecedor/painel`, `/fornecedor/agenda`, `/admin/configuracoes`, `/admin/fornecedores`).
   - Extrair apenas o **texto visível** (removendo `<script>`, `<style>`, tags e atributos HTML).
   - Validar ausência de termos técnicos proibidos (case-insensitive): `oauth`, `paywall`, `webhook`, `feature flag`, `pwa`, `service worker`, `tokenizado`, `token de api`, `token expirado`, `moodboard`, `clipper`, `landing page`, `http 4`, `http 5`, `url da `, `url de `, `em segundo plano`.
2. **Guarda lexical na extensão do Chrome:**
   - Inspecionar os textos visíveis de `chrome-extension/popup.html`, `chrome-extension/manifest.json` e mensagens literais voltadas ao usuário em `chrome-extension/popup.js`, `content.js` e `background.js` garantindo ausência dos mesmos termos proibidos.
3. **Blindagem de exceção:**
   - Simular falha no callback/conexão do Instagram (lançando exceção com mensagem técnica) e validar que o aviso ao usuário não expõe o texto técnico cru.

### Atualização de Testes Existentes
- Atualizar asserções de texto afetadas pelas substituições de copy em:
  - `tests/Feature/Admin/`
  - `tests/Feature/Vendor/`
  - `tests/Feature/Wedding/`
  - `tests/Feature/Gifts/`
  - `tests/Feature/Dashboard/`

---

## 6. Critérios de Aceite

- [x] Painel Admin (`/admin/configuracoes`, `/admin/fornecedores` e modais) livre de `feature flag`, `paywall`, `beta`, `OAuth`, `moodboard`, `Modal de Detalhes` e `Landing Page`.
- [x] Área do Fornecedor (incluindo aba de portfólio, checkout de verificação, perfil, ciclos de banner e controller do Instagram) livre de termos técnicos e sem vazamento de `$exception->getMessage()`.
- [x] Telas de Noivos, Presentes, Acesso Colaborativo e `ApiTokenCard` livres de `PWA`, `moodboard`, `paywall`, `webhook`, `token`, `tokenizado`, `URL` e `em segundo plano`.
- [x] Página inicial (`welcome.blade.php`) livre de `PWA`.
- [x] Extensão do Chrome (`chrome-extension/`) livre de `Clipper`, `Moodboard`, `Offline`, `Service Worker`, `sessão web` e códigos `HTTP`.
- [x] Varredura complementar concluída em `resources/views/`, `app/Livewire/`, `app/Http/Controllers/`, `app/Models/` e `lang/`.
- [x] `tests/Feature/Ui/UserFacingLanguageTest.php` criado e passando.
- [x] Testes existentes impactados pela mudança de texto atualizados.
- [x] `docker compose exec -T app php artisan test` e `docker compose exec -T app ./vendor/bin/pint --test` passando sem falhas.
- [x] Spec movida de `docs/specs/ativas/` para `docs/specs/arquivadas/`.
