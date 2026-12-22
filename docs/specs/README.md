# Especificações Evolutivas (Specs) — **Nosso Voto**

Esta pasta organiza todo o escopo do **Nosso Voto** em especificações técnicas menores para serem implementadas **gradualmente**, uma etapa por vez, mantendo foco de desenvolvedor solo e validação rápida.

## Estrutura de Pastas
- **`ativas/`** — Especificações prontas ou em andamento para as próximas entregas do MVP.
- **`arquivadas/`** — Especificações já implementadas, testadas e entregues no código.

## Fluxo de Trabalho
1. Escolha a próxima spec em `ativas/` respeitando a ordem de dependências abaixo.
2. Implemente as migrations, models, componentes Livewire, rotas e testes automatizados no ambiente Docker (`docker compose exec app ...`).
   - **Organização dos Testes:** os testes automatizados devem ser criados e mantidos **por módulo de domínio** (ex.: `tests/Feature/Auth/AuthenticationTest.php`, `tests/Feature/Dashboard/UserPanelTest.php`, `tests/Feature/Admin/PlatformSettingsTest.php`), e **nunca** com um arquivo de teste separado para cada spec.
3. Ao concluir todos os critérios de aceite da spec, atualize o status no cabeçalho e **mova o arquivo de `ativas/` para `arquivadas/`**.

---

## Mapa de Specs e Dependências

| Ordem | Spec | Pasta | Dependências | Foco Principal |
| :---: | :--- | :--- | :--- | :--- |
| `00` | [Setup Inicial Docker & Stack](arquivadas/00-setup-inicial-docker-stack.md) | `arquivadas` | — | PHP 8.5, Laravel 13, Livewire 4, PostgreSQL 18, Tailwind e PWA base |
| `01` | [Autenticação, Perfis e Design System](arquivadas/01-autenticacao-perfis-e-design-system.md) | `arquivadas` | `00` | `users`, `platform_settings`, auth multi-perfil e layout Terracota & Areia |
| `02` | [Noivos: Orçamento e Contratos Autônomos](arquivadas/02-noivos-orcamento-e-contratos-autonomos.md) | `arquivadas` | `01` | `weddings`, `wedding_vendors` (visão casal), orçamento vs. gasto e convites |
| `03` | [Cerimonialista: Visão Consolidada Colaborativa](arquivadas/03-cerimonialista-visao-consolidada-colaborativa.md) | `arquivadas` | `02` | Acesso por `invite_token` e colaboração nos fornecedores do casamento |
| `04` | [Fornecedor: Agenda e Noivos Autônomos](arquivadas/04-fornecedor-agenda-e-noivos-autonomos.md) | `arquivadas` | `02` | `vendor_profiles`, agenda de próximos noivos e cadastro sem depender do casal |
| `05` | [Inspirações Pinterest: Web, Chrome e PWA](arquivadas/05-inspiracoes-pinterest-extensao-chrome-e-pwa.md) | `arquivadas` | `02` | `pinterest_inspirations`, API + Extensão Chrome MV3 + PWA Share Target + Feature Flag |
| `06` | [Vitrine Regional, Destaque Randômico e Banner](arquivadas/06-vitrine-regional-destaque-randomico-e-banner-ciclos.md) | `arquivadas` | `04` | Busca por Cidade/UF, ordem randômica e Banner (máx. 5 vagas / ciclos de 2 meses) |
| `07` | [Fornecedor: Portfólio Pago e Sync Instagram](arquivadas/07-fornecedor-portfolio-pago-e-sync-instagram.md) | `arquivadas` | `06` | `vendor_portfolio_items`, paywall de portfólio e importação via Instagram API |
| `08` | [Lista de Presentes, Taxas e Carteira Pix](arquivadas/08-lista-de-presentes-taxas-e-carteira-pix.md) | `arquivadas` | `02` | `gift_items`, `gift_purchases`, `wallet_withdrawals`, taxa automática (sem repasse ao convidado), ciência dos noivos e saque Pix |
| `09` | [Noivos: Checklist e Lista do Grande Dia](arquivadas/09-noivos-checklist-e-itens-do-grande-dia.md) | `arquivadas` | `02` | `wedding_checklist_items`, controle do que precisa, está completando e já tem |
| `10` | [Inspirações Pinterest: Novas Categorias e Especialidades](arquivadas/10-inspiracoes-pinterest-categoria-fotografia.md) | `arquivadas` | `05` | Expansão para 10 categorias fixas (fotografia, trajes, convites, buquê, lembrancinhas, cerimônia/espaço, alianças) e moodboard segmentado por especialidade + Cerimonialista |
| `11` | [Calendário: Agenda do Fornecedor e Planejamento dos Noivos](arquivadas/11-visualizacao-calendario-agenda-e-compromissos.md) | `arquivadas` | `02`, `03`, `04` | Grade mensal mobile-first, `vendor_blocked_dates`, `wedding_events`, alertas de conflito e colaboração do Cerimonialista |
| `12` | [Checkout de Cartão, Parcelamento e Gateway Real](arquivadas/12-checkout-cartao-parcelamento-e-gateway-real.md) | `arquivadas` | `08` | Cartão 1x–12x com juros ao comprador, Mercado Pago Checkout Bricks + Pix QR Code, PCI-safe e privacidade no mural do casal |
| `13` | [Extensão Chrome: Autenticação por Sessão, Persistência e Remoção](arquivadas/13-extensao-chrome-autenticacao-sessao-persistencia-e-remocao.md) | `arquivadas` | `05` | Service Worker MV3 com sessão web + CSRF, persistência normalizada de pins, remoção em 1 clique e remoção do bloco `api_token` em `/inspiracoes` |
| `14` | [Vitrine por Regiões/Polos, Multi-Atuação e Destaque por Praça](arquivadas/14-vitrine-por-regioes-multiplas-e-destaque-por-praca.md) | `arquivadas` | `06`, `07` | Busca unificada sem UF por regiões/cidades, atendimento multi-região + Todo o Brasil, destaque pago por praça (3 camadas) e Banner por região |
| `15` | [Inspirações Pinterest: Múltiplas Categorias por Referência](arquivadas/15-inspiracoes-pinterest-multiplas-categorias.md) | `arquivadas` | `10`, `13` | Coluna `categories` JSONB + GIN, seleção múltipla no Painel Web, PWA Celular, Extensão Chrome MV3 e APIs, contadores distintos e visão segmentada sem duplicidade |
| `16` | [Flag Beta: Banner Principal e Destaque Regional da Vitrine (Laravel Pennant)](arquivadas/16-feature-flag-beta-banner-e-destaque-vitrine.md) | `arquivadas` | `06`, `14` | Instalação do `laravel/pennant`, flag global `beta.showcase-highlights` desligada por padrão em produção (`.env` + toggle no Admin), ocultação de Banner Principal e Destaque Regional com 0 queries extras e vitrine orgânica preservada |
| `17` | [Fornecedor Verificado: Instagram OAuth, Portfólio Exclusivo e Checkout Mensal](arquivadas/17-fornecedor-verificado-instagram-e-checkout.md) | `arquivadas` | `07`, `12` | Unificação do Portfólio Pago em Perfil Verificado (selo + `@` oficial + portfólio exclusivo), unicidade `instagram_user_id`, permanência do selo se token IG expirar, checkout mensal Mercado Pago (Pix + Cartão 1x) com driver simulado e webhook unificado |
| `18` | [Isenção de Taxas para Fornecedores pelo Administrador](arquivadas/18-isencao-taxas-fornecedores-admin.md) | `arquivadas` | `05`, `06`, `07`, `14`, `16`, `17` | Tabela `vendor_fee_exemptions` com auditoria e validade opcional, isenção granular por módulo (+ atalho todas), OAuth obrigatório preservado na Spec 17, trava anti-abuso em destaque/banner e gestão dedicada em `/admin/fornecedores` via `ModalHost` |
| `19` | [Migração para Laravel Octane (FrankenPHP) + Redis & Padronização Docker](arquivadas/19-migracao-laravel-octane-frankenphp-redis.md) | `arquivadas` | `00` | Instalação do `laravel/octane` com FrankenPHP (`PHP 8.5`), Dockerfile multi-stage (dev/prod) removendo `Anybuild`/`RuntimeConfigCache`, Redis 7 (`phpredis`) com bancos isolados para cache/sessão, correção do `Server-Timing` e `PDO::ATTR_PERSISTENT`, `trustProxies` e testes de isolamento Octane |
| `20` | [Jobs Assíncronos, Filas (Redis DB 3) e Rotinas Agendadas](arquivadas/20-jobs-assincronos-filas-e-rotinas-agendadas.md) | `arquivadas` | `05`, `06`, `07`, `08`, `12`, `17`, `19` | Auditoria de fluxos síncronos vs. assíncronos, fila Redis isolada (DB 3) com `after_commit`, fan-out e sync assíncrono do Instagram (OAuth + botão manual), scraping assíncrono do Pinterest, webhook Mercado Pago `202 Accepted` em fila `payments`, reconciliação de pagamentos/Pix vencidos, renovação proativa de tokens IG e encerramento de ciclos de banner |
| `21` | [Contato Direto sem Preço (WhatsApp & Instagram), Perfil dos Noivos e Métricas de Conversas](arquivadas/21-contato-direto-sem-preco-whatsapp-instagram-e-leads.md) | `arquivadas` | `02`, `04`, `06`, `14`, `17` | Remoção de `price_from`, pelo menos 1 canal obrigatório (WhatsApp/Instagram) com canal preferido, Perfil Público dos Noivos (`/noivos/{slug}`), CTAs diretos com link do perfil na mensagem inicial, atalho opcional "Em orçamento" e KPIs de conversas no painel do fornecedor |
| `22` | [Isolamento do Módulo Admin e Navegação](arquivadas/22-isolamento-modulo-admin-e-navegacao.md) | `arquivadas` | `01`, `02`, `04`, `05`, `06`, `08`, `09`, `11`, `13`, `17`, `18` | Remoção de telas de Noivos e Fornecedores do menu Admin (desktop/mobile), bloqueio `403` com `EnsureUserIsCouple` e `EnsureUserIsVendor` em rotas/componentes/modais/APIs e Vitrine Regional em modo somente leitura |
| `23` | [Linguagem Simples: Zero Termos Técnicos para o Usuário](arquivadas/23-linguagem-simples-sem-termos-tecnicos.md) | `arquivadas` | `01`–`22` | Auditoria e remoção de termos técnicos em todos os textos lidos por usuários (Noivos, Fornecedor, Cerimonialista, Admin, Público e Extensão Chrome), blindagem de erros e teste de guarda lexical |

