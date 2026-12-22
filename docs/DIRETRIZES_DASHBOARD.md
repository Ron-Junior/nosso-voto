# Diretrizes do Projeto & Boas Práticas de Dashboard — **Nosso Voto**

Este documento define os padrões obrigatórios de interface, arquitetura e qualidade para todas as telas e módulos do **Nosso Voto**.

---

## 1. Separação Estrita de Contextos (Landing vs. Guest vs. Dashboard)

1. **Página Inicial (`/`):**
   - Deve ser uma **Landing Page dedicada** (`resources/views/welcome.blade.php`), voltada à apresentação do produto e conversão.
   - Nunca renderiza sidebar lateral nem barra inferior fixa de aplicativo.
2. **Telas de Autenticação (`/login`, `/cadastro`):**
   - Utilizam exclusivamente o layout `layouts::guest` (`resources/views/layouts/guest.blade.php`).
   - Foco limpo no formulário centralizado, sem estrutura de dashboard.
3. **Painéis Autenticados (`/painel`, `/fornecedor/painel`, `/admin/configuracoes` e próximos módulos):**
   - Utilizam o layout `layouts::app` (`resources/views/layouts/app.blade.php`), com sidebar fixa no desktop (`lg:w-72`) e barra inferior fixa no mobile (`lg:hidden`).

---

## 2. Boas Práticas para o Dashboard (UI/UX)

1. **Sem Menções Promocionais de "100% Gratuito" no Dashboard:**
   - **Não há necessidade de exibir selos, badges ou textos dizendo que o plano é *"100% Gratuito"*, *"Acesso 100% Gratuito"* ou *"Sem mensalidades"* dentro do painel logado.**
   - A gratuidade para o casal faz parte da comunicação externa (Landing Page e página de cadastro). Dentro do dashboard, o usuário já está trabalhando no planejamento do casamento e a interface deve priorizar apenas informações funcionais e operacionais.
2. **Identidade Visual (Paleta Terracota & Areia):**
   - **Canvas / Fundo:** `#FBF9F7`
   - **Superfícies / Cards:** `#FFFFFF` com bordas sutis `#EAE0DA` e cantos arredondados (`rounded-2xl`)
   - **Ação Primária / Destaque:** `#C25E38` (hover `#A84D2B`, fundo suave `#F9EBE6`)
   - **Tipografia Principal / Secundária:** `#2C2523` / `#6E625F` (títulos com `font-serif` e interface/valores com `font-sans`)
   - **Status Positivo / Saldo Disponível:** `#5A8F7B` (fundo suave `#EBF3F0`)
   - Evitar fundos escuros pesados ou cores neon que quebrem o tom acolhedor do sistema.
3. **Design Mobile-First e Escaneabilidade:**
   - Todo botão, link de navegação e item interativo deve ter altura mínima de toque de `44px` (`min-h-[44px]` ou `min-h-[48px]`).
   - Em viewports móveis (`375px`), substituir tabelas largas por cards empilhados com rótulos concisos e status claros.
   - Valores financeiros (orçamento, contratos, pagamentos, presentes) devem usar `tabular-nums` para facilitar leitura comparativa.
   - Manter espaçamento inferior no conteúdo (`pb-24 lg:pb-10`) para que a barra de navegação móvel fixa nunca cubra ações da página.
4. **Clareza Funcional por Perfil:**
   - **Noivos / Casal:** foco direto em métricas financeiras (previsto vs. fechado vs. pago), fornecedores, checklist e progresso dos itens do grande dia, calendário de compromissos, inspirações do Pinterest e lista de presentes/carteira Pix.
   - **Fornecedor:** foco na agenda em lista e calendário mensal (com bloqueio de datas indisponíveis) de próximos casamentos, vitrine regional e gestão do perfil/portfólio — exigindo no cadastro e no perfil a seleção de uma ou **múltiplas áreas de atuação** para exibição nas listagens filtradas por tipo de fornecedor.
   - **Admin:** foco operacional em feature flags, taxas globais e gestão de ciclos/vagas.
5. **Privacidade e Segurança entre Perfis:**
   - Cerimonialistas e profissionais convidados via `invite_token` nunca acessam dados financeiros sensíveis da carteira de presentes Pix do casal.
   - Tokens de acesso e API (`api_token`, `invite_token`) devem ser exibidos em áreas dedicadas, com ação explícita de regeneração quando aplicável. Na interface exibida ao usuário, rotule esses itens em linguagem simples (ex.: *"Código de conexão"* e *"Link de convite"*), nunca usando termos técnicos.
6. **Feedback de Ações via Toast (Sem Badges de Confirmação):**
   - Quando o usuário completa uma ação (ex.: salvar configurações, regenerar token, cadastrar/editar fornecedor, marcar item do checklist), o sistema deve exibir um **Toast** flutuante temporário (com auto-dismiss e posicionado de forma a não obstruir a barra de navegação móvel inferior) em vez de renderizar um badge ou banner estático na página ou no card.
7. **Linguagem Simples e Sem Termos Técnicos para o Usuário Final:**
   - **Regra obrigatória:** nenhum texto lido pelo usuário final — incluindo títulos, rótulos de campos, placeholders, botões, badges, textos auxiliares, mensagens de erro/validação, toasts, alertas, telas públicas, áreas logadas (Noivos, Fornecedores, Cerimonialistas e **Admin**) e extensão do Google Chrome — pode conter termos técnicos de programação, infraestrutura ou jargões de produto em inglês.
   - **Substituições obrigatórias (exemplos de referência):**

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
     | `Landing Page` / `Modal de Detalhes` / `Sync do Feed` / `em segundo plano` / `Modo Simulado (Dev/Testes)` | `página inicial` / `detalhes do fornecedor` / `importação de fotos` / `automaticamente` / `modo de teste` |
     | `Service Worker` / `HTTP 4xx/5xx` / `sessão web` / mensagens de exceção (`$exception->getMessage()`) | mensagens amigáveis em português cotidiano (detalhes técnicos ficam apenas nos logs do servidor) |

   - **Vocabulário cotidiano permitido (exceções naturais):** nomes próprios populares no Brasil (`Pix`, `WhatsApp`, `Instagram`, `Pinterest`, `Google Chrome`, `Mercado Pago`), além de `QR Code` e `link`.
   - **Fronteira técnica:** esta regra vale apenas para textos exibidos ao usuário; código-fonte, rotas, tabelas, colunas, classes, eventos, logs e documentação técnica interna continuam usando nomenclatura técnica normalmente.

---

## 3. Boas Práticas de Engenharia e Testes

1. **Ambiente 100% Docker:**
   - Executar comandos PHP, Composer, Artisan, Pint e PHPUnit exclusivamente dentro do container `app` (`docker compose exec -T app ...`) e Vite/NPM no container `vite` (`docker compose exec -T vite ...`).
2. **Testes Organizados por Módulo de Domínio:**
   - **Nunca** criar um arquivo de teste por spec (ex.: evitar `Spec01...Test.php`).
   - Organizar os testes em `tests/Feature/<Modulo>/...Test.php` (ex.: `Auth/AuthenticationTest.php`, `Dashboard/UserPanelTest.php`, `Admin/PlatformSettingsTest.php`, `Wedding/BudgetTest.php`, `Wedding/ChecklistTest.php`, `Gifts/WalletTest.php`).
3. **Qualidade de Código:**
   - Rodar `./vendor/bin/pint --test` e `php artisan test` após alterações antes de concluir qualquer entrega.
4. **Compatibilidade com Laravel Octane (Stateless & Scoped):**
   - **Nunca** declarar propriedades estáticas mutáveis (`static $...`) para guardar flags, caches locais ou estado de requisição entre requests.
   - Manter métodos estáticos estritamente puros/stateless (ex.: labels, constantes e cálculos sem estado).
   - Para estado compartilhado dentro de uma única requisição, registrar serviços com `$this->app->scoped(...)`, usar `Context` ou `Cache::memo()`.
   - Não reter `Request`, `Auth::user()`, configurações mutáveis ou instâncias de `Application` em `singleton()`.
5. **Arquitetura & Performance em Livewire 4:**
   - **Estado mínimo em `public`:** guardar em propriedades públicas apenas entradas de formulário, filtros, flags de exibição, IDs e parâmetros `#[Locked]`; nunca guardar `Model`, `Collection`, payloads grandes (ex.: Base64 de QR Code) ou `$statusMessage` em `public`.
   - **Modais em Blade + Livewire sob demanda (`<x-ui.modal>` + `ModalHost`):** usar `<x-ui.modal>` como shell visual único e montar o conteúdo do modal como componente Livewire dedicado somente quando aberto (via `<livewire:ui.modal-host />` com allowlist estrita `ALLOWED_MODALS`, ou `@if ($open)` em fluxos SSR com deep-link — nunca apenas `x-show`). Validar posse de registros server-side via `Auth::user()` ou `InviteTokenAccessResolver`.
   - **`#[Computed]` + `render()` puro:** usar `#[Computed]` para memoização por request e carregamento lazy; não mutar propriedades públicas durante `render()` nem executar `Schema::hasTable()` em runtime.
   - **Alpine.js & dados estáticos:** usar Alpine.js no lugar de `wire:model.live` para cálculos instantâneos, seleção em coleções já carregadas e abertura de modais; nunca serializar tabelas estáticas grandes (como cidades brasileiras) via `@js(...)` em views Livewire — mantê-las em módulo JS estático (`resources/js/`).
   - **Isolamento com `@island` e subcomponentes:** usar `@island` + `#[Computed]` para isolar widgets/seções independentes, quebrar domínios distintos em subcomponentes + Services (nunca herança entre componentes Livewire), paginar listagens crescentes e cobrir otimizações/modais com testes `DB::listen()`.

   | Necessidade | Mecanismo Obrigatório | Exemplo |
   |---|---|---|
   | Shell visual reutilizável sem estado de servidor | Componente Blade (`<x-ui.*>`, `<x-calendar.*>`, `<x-wedding.*>`, `<x-vendor.*>`) | `<x-ui.modal>`, `<x-ui.stat-card>`, `<x-ui.badge>`, `<x-ui.input>`, `<x-ui.copy-button>` |
   | Conteúdo de modal com formulário/queries | Livewire dedicado via `ModalHost` (`$dispatch('open-modal', ...)`) | `CalendarEventModal`, `VendorFormModal`, `ScheduleEntryModal`, `GiftItemModal` |
   | Seção independente que não deve re-rodar em ações de outra | `@island` + `#[Computed]` + `$this->renderIsland(...)` | KPIs executivos, carrossel de banners, lista de saques |
   | Preview, filtro em memória ou clipboard | Alpine.js + helpers em `resources/js/app.js` | Troca de dia no mês carregado, cálculo de taxa, cópia de token |

   - **Catálogo `<x-ui.*>` e contrato do `ModalHost`:**
     - `resources/views/components/ui/`: `modal`, `stat-card`, `badge`, `empty-state`, `button`, `field`, `input`, `select`, `textarea`, `copy-button`, `countdown-badge`.
     - `ModalHost` (`app/Livewire/Ui/ModalHost.php`): montado em `layouts/app.blade.php` e `layouts/public.blade.php`, aceita apenas aliases mapeados em `ALLOWED_MODALS`, isola cada abertura com `key(...)` único por `instanceId` e desmonta o filho ao receber `close-modal`.
     - Feedback ao usuário: sempre via `$this->dispatch('toast', message: ...)` atendido pelo `<x-toast :listen="true" />` global do layout.

