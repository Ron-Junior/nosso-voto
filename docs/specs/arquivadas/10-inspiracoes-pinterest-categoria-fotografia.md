# Spec 10 — Inspirações do Pinterest: Novas Categorias e Compartilhamento por Especialidade

- **Status:** Concluída
- **Dependências:** [05-inspiracoes-pinterest-extensao-chrome-e-pwa](05-inspiracoes-pinterest-extensao-chrome-e-pwa.md)

## 1. Objetivo
Expandir o módulo de **Inspirações do Pinterest** de 3 para **10 categorias fixas curadas**, acrescentando 7 novas frentes do casamento (**Fotografia**, **Vestido & Trajes**, **Convites & Papelaria**, **Buquê & Flores**, **Lembrancinhas & Mimos**, **Cerimônia & Espaço** e **Alianças & Acessórios**) às já existentes (**Decoração**, **Maquiagem** e **Penteado**). O casal mantém captura rápida pelos 3 canais (Painel Web, Extensão Chrome MV3 e PWA Web Share Target) e compartilha cada moodboard de forma segmentada por especialidade em `/acesso/profissional/{token}`, incluindo visão consolidada das inspirações para a **Cerimonialista**.

## 2. Modelagem de Banco (PostgreSQL 18)
### Tabela `pinterest_inspirations` (sem alteração estrutural)
- Nenhuma migration estrutural é necessária, pois a coluna `category` (`string`, index) já suporta livremente os novos identificadores fixos.
- Catálogo completo das **10 categorias fixas curadas**:

| Chave (`category`) | Rótulo | Escopo | Origem |
| :--- | :--- | :--- | :--- |
| `decoracao` | Decoração | Arranjos, mesas, paleta e ambientação geral | Spec 05 |
| `maquiagem` | Maquiagem | Referências de make da noiva | Spec 05 |
| `penteado` | Penteado | Referências de cabelo e penteado | Spec 05 |
| `fotografia` | Fotografia | Poses, enquadramentos, *making of* e ensaios pré-wedding/casamento | **Spec 10** |
| `vestido_trajes` | Vestido & Trajes | Vestido da noiva, traje do noivo, madrinhas e padrinhos | **Spec 10** |
| `convites_papelaria` | Convites & Papelaria | Convites, menus, placas e *Save the Date* | **Spec 10** |
| `buque_flores` | Buquê & Flores | Buquê da noiva, lapelas e arranjos florais | **Spec 10** |
| `lembrancinhas_mimos` | Lembrancinhas & Mimos | Caixas de padrinhos, lembrancinhas dos convidados e kit toalete | **Spec 10** |
| `cerimonia_espaco` | Cerimônia & Espaço | Altar, layout, iluminação e ambientação do local | **Spec 10** |
| `aliancas_acessorios` | Alianças & Acessórios | Alianças, véu, grinalda, joias e sapatos | **Spec 10** |

- Atualizar as constantes e helpers em `App\Models\PinterestInspiration` (`CATEGORY_*`, `CATEGORIES`, `categoryLabels()`), mantendo todos os métodos e constantes **100% puros/stateless** (sem propriedades estáticas mutáveis, em conformidade com **Laravel Octane**), além dos estados correspondentes em `PinterestInspirationFactory`.

## 3. Regras de Negócio, Canais de Captura e Compartilhamento por Especialidade
1. **Catálogo Fixo Curado (sem categorias livres):**
   - As categorias são fechadas e padronizadas pelo sistema para garantir agilidade e interface enxuta na extensão Chrome, no PWA e no mapeamento automático com fornecedores.
2. **Captura nos 3 Canais:**
   - **Canal 1 (Painel Web `/inspiracoes` — `PinterestBoard`):**
     - Exibir pills/abas mobile-first (`min-h-[44px]`, com rolagem horizontal ou grade responsiva compacta) para filtrar entre *Todas* e as **10 categorias**, exibindo a contagem individual (`tabular-nums`), filtros por tipo/busca e cadastro/edição manual de Pins e Pastas.
     - O formulário de cadastro/edição e sua validação (`Rule::in(PinterestInspiration::CATEGORIES)`) passam a aceitar dinamicamente todas as 10 categorias, sem mensagens de erro engessadas apenas às 3 iniciais.
     - A seção de compartilhamento lista todos os fornecedores vinculados que possuam moodboard mapeado (`supportsPinterestMoodboard()`), com controle individual de autorização (`is_pinterest_authorized`).
   - **Canal 2 (API REST `POST /api/v1/inspirations/clip` & Extensão Chrome MV3):**
     - `Api\InspirationClipController` passa a validar todas as 10 categorias via `PinterestInspiration::CATEGORIES` (com mensagem de erro dinâmica).
     - Atualizar `chrome-extension/content.js` (popover seletor compacto/rolável com as 10 categorias) e `chrome-extension/popup.html` (`<select>` de categoria padrão) para oferecer todo o catálogo. *(Nota de alinhamento com a Spec 13: ao implementar a Spec 13, `/api/extension/session` passará a enviar dinamicamente essas 10 categorias via `PinterestInspiration::categoryLabels()`.)*
   - **Canal 3 (PWA Web Share Target `/compartilhar-pin` — `PwaShareTarget`):**
     - Atualizar o `<select>` completo e os botões rápidos mobile-first (`min-h-[44px]`) de 1 toque para salvar diretamente em qualquer uma das 10 categorias.
3. **Mapeamento Segmentado por Especialidade (`WeddingVendor::pinterestCategories()`):**
   - Em `/acesso/profissional/{token}` (`VendorWeddingAccess`), cada especialidade visualiza apenas as categorias correspondentes ao seu trabalho:

   | Especialidade (`wedding_vendors.category`) | Categorias de Inspiração Visíveis em `/acesso/profissional/{token}` |
   | :--- | :--- |
   | `decoracao` (*Decoração*) | `decoracao`, `buque_flores`, `cerimonia_espaco` |
   | `maquiagem` (*Maquiagem*) | `maquiagem`, `penteado` |
   | `penteado` (*Penteado*) | `maquiagem`, `penteado` |
   | `fotografia` (*Fotografia & Vídeo*) | `fotografia` |
   | `espaco` (*Espaço & Recepção*) | `cerimonia_espaco`, `decoracao` |
   | `cerimonialista` (*Cerimonialista*) | **Todas as 10 categorias** (`PinterestInspiration::CATEGORIES`) — visão geral das inspirações do casal |
   | `buffet`, `musica`, `outros` | `[]` (sem moodboard Pinterest vinculado) |

   - Categorias sem fornecedor dedicado (`vestido_trajes`, `convites_papelaria`, `lembrancinhas_mimos`, `aliancas_acessorios`) ficam disponíveis para o casal em `/inspiracoes` e visíveis na visão consolidada da **Cerimonialista**.
   - Para a **Cerimonialista**, o moodboard consolidado com filtro por categoria deve ser exibido em uma aba/seção dedicada de **Inspirações** dentro de `/acesso/profissional/{token}` (sem interferir nos filtros da aba de fornecedores nem expor dados da carteira Pix).
4. **Autorização e Feature Flag Liga/Desliga:**
   - Todos os profissionais mapeados (incluindo `fotografia`, `espaco` e `cerimonialista`) respeitam `is_pinterest_authorized` e a feature flag global `PlatformSetting::current()->paywall_pinterest_inspirations_enabled`:
     - Quando **`false` (padrão MVP):** acesso liberado diretamente se `is_pinterest_authorized = true`.
     - Quando **`true`:** exige `has_paid_pinterest_unlock = true` no `WeddingVendor` (exibindo preview com contagem de referências e botão de desbloqueio caso ainda não pago).

## 4. Interface & Rotas
- `/inspiracoes` (`PinterestBoard`): pills/abas mobile-first para todas as 10 categorias, cadastro/edição manual, filtros e controle de compartilhamento com os fornecedores mapeados.
- `/compartilhar-pin` (`PwaShareTarget`): seletor completo e botões rápidos de 1 toque (`min-h-[44px]`) para todas as 10 categorias.
- `POST /api/v1/inspirations/clip` (`Api\InspirationClipController`) e `chrome-extension/`: suporte completo às 10 categorias no backend, popover (`content.js`) e popup (`popup.html`).
- `/acesso/profissional/{token}` (`VendorWeddingAccess`): exibição segmentada com filtro por categoria quando o profissional possuir múltiplas categorias (ex.: `decoracao`, `maquiagem`/`penteado`, `espaco`) e aba dedicada de **Inspirações** para a **Cerimonialista**, respeitando paywall quando ativado pelo Admin e mantendo sigilo total da carteira Pix.

## 5. Critérios de Aceite & Testes
- **Organização dos Testes:** atualizar a suíte existente em `tests/Feature/Wedding/PinterestInspirationsTest.php` (e incluir referências demo das novas categorias no `DatabaseSeeder`).
- [x] Casal salva pins e pastas nas 10 categorias fixas pelo painel web (`/inspiracoes`), via API `POST /api/v1/inspirations/clip` e via PWA Share Target (`/compartilhar-pin`).
- [x] Extensão Chrome (Manifest V3) disponibiliza todas as 10 categorias no popover (`content.js`) e no popup (`popup.html`).
- [x] Em `/acesso/profissional/{token}`, a segmentação por especialidade exibe apenas as categorias mapeadas (`fotografia` vê somente `fotografia`; `decoracao` vê `decoracao`, `buque_flores` e `cerimonia_espaco`; `espaco` vê `cerimonia_espaco` e `decoracao`; `maquiagem`/`penteado` veem `maquiagem` e `penteado`) sem vazar categorias fora do escopo.
- [x] Em `/acesso/profissional/{token}`, a **Cerimonialista** visualiza e filtra todas as 10 categorias de inspiração do casamento em aba dedicada, sem interferir nos filtros de fornecedores e sem expor dados da carteira Pix.
- [x] Acesso de todos os profissionais mapeados respeita `is_pinterest_authorized` e a feature flag global `paywall_pinterest_inspirations_enabled` (`false` liberado / `true` exige `has_paid_pinterest_unlock = true`).
