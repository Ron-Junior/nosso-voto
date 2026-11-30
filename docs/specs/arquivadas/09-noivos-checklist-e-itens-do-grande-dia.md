# Spec 09 — Noivos: Checklist e Lista do Grande Dia

- **Status:** Concluída
- **Dependências:** [02-noivos-orcamento-e-contratos-autonomos](02-noivos-orcamento-e-contratos-autonomos.md)

## 1. Objetivo
Entregar aos noivos uma central prática, cronológica e mobile-first para organizar tudo o que precisam para o casamento e para o Grande Dia — unindo **itens físicos/enxoval**, **preparativos e tarefas**, **contratação de fornecedores** e **pagamento/quitação de cada fornecedor**. A lista é subdividida por **linha do tempo ("o que fazer faltando X tempo para o casamento")** seguindo os marcos tradicionais de planejamento, além da classificação entre **itens indispensáveis** (ex.: *votos de casamento*, *alianças*, *documentação*, *contratação e pagamento de fornecedores essenciais*) e **itens opcionais / não obrigatórios** (ex.: *mimos de pista / chinelos*, *kit toalete*). Os noivos têm total liberdade para adicionar novos itens ou remover qualquer item que não faça sentido para o casamento deles, marcar com 1 toque o que **já têm / está quitado (`concluido`)**, o que estão **completando / pagando aos poucos (`em_andamento`)** e o que **ainda precisam (`pendente`)**, com suporte a controle de quantidades (ex.: *12 de 20 lembrancinhas*) e barra de progresso geral.

## 2. Modelagem de Banco (PostgreSQL 18)
### Tabela `wedding_checklist_items`
- `id` (`bigIncrements`)
- `wedding_id` (FK `weddings`, cascade on delete)
- `wedding_vendor_id` (`nullable` FK `wedding_vendors`, null on delete) — vincula o item a um fornecedor cadastrado no orçamento (Spec 02) para acompanhamento de contratação e pagamento
- `task_type` (`string`, default `'geral'`) — `'geral' | 'contratacao_fornecedor' | 'pagamento_fornecedor'`
- `title` (`string`) — ex.: *"Fechar contrato: Buffet"*, *"Quitar pagamento: Fotografia"*, *"Alianças gravadas"*, *"Kit toalete para os banheiros"*
- `category` (`string`, default `'itens_grande_dia'`) — categorias:
  - `'fornecedores_contratos'` (*Fornecedores & Contratações*)
  - `'pagamentos_fornecedores'` (*Pagamentos & Quitação de Fornecedores*)
  - `'documentos_cerimonia'` (*Cerimônia & Documentos*)
  - `'trajes_beleza'` (*Trajes, Alianças & Beleza*)
  - `'recepcao_festa'` (*Festa, Recepção & Decoração*)
  - `'itens_grande_dia'` (*Itens Físicos para Levar no Grande Dia*)
  - `'convidados_convites'` (*Convidados, Padrinhos & Convites*)
  - `'outros'` (*Outros Preparativos*)
- `timeline_phase` (`string`, default `'1_mes'`) — subdivisão cronológica por tempo restante até `wedding_date`:
  - `'12_meses'` — *12+ meses antes (1 ano antes)*
  - `'9_meses'` — *9 a 10 meses antes*
  - `'6_meses'` — *6 meses antes*
  - `'3_meses'` — *3 a 4 meses antes*
  - `'1_mes'` — *1 mês antes (30 dias)*
  - `'semana_grande_dia'` — *Semana do Casamento & Grande Dia*
- `is_essential` (`boolean`, default `true`) — define se o item é **Indispensável** (`true`, ex.: *Votos de casamento*, *Alianças*, *Documentação*, *Buffet*) ou **Opcional / Não obrigatório** (`false`, ex.: *Mimos de pista / chinelos*, *Kit toalete*, *Lembrancinhas*)
- `status` (`string`, default `'pendente'`) — `'pendente' | 'em_andamento' | 'concluido'`
  - `'pendente'`: *Precisa / Falta providenciar (ou falta pagar)*
  - `'em_andamento'`: *Completando / Em andamento (ou pagando/cotando)*
  - `'concluido'`: *Já temos / Concluído (ou contratado/quitado)*
- `quantity_needed` (`integer`, default `1`) — quantidade total necessária (ex.: `1` para item único ou `50` para lembrancinhas/garrafas)
- `quantity_acquired` (`integer`, default `0`) — quantidade que os noivos já têm/completaram
- `assigned_to` (`string`, default `'ambos'`) — `'partner_1' | 'partner_2' | 'ambos' | 'cerimonialista'`
- `due_date` (`date`, `nullable`) — prazo opcional
- `notes` (`text`, `nullable`) — observações (ex.: *"Já compramos metade, guardado na casa da mãe"*)
- `display_order` (`integer`, default `0`)
- `completed_at` (`timestamp`, `nullable`)
- `timestamps`

## 3. Regras de Negócio
1. **Divisão entre Indispensáveis e Opcionais + Liberdade de Adição/Remoção:**
   - Os itens da lista são classificados entre **Indispensáveis** (`is_essential = true`) e **Opcionais / Não Obrigatórios** (`is_essential = false`).
   - Os noivos têm total liberdade para **adicionar novos itens** (escolhendo fase do cronograma, categoria e se é indispensável ou opcional), **editar** a classificação de um item existente e **remover qualquer item** da lista (inclusive itens sugeridos que não queiram ter no casamento, como *mimos de pista / chinelos* ou categorias de fornecedores não contratados), exibindo feedback de confirmação via toast flutuante.
2. **Subdivisão por Linha do Tempo do Casamento (Padrões Consagrados de Organização):**
   - Toda a lista é organizada por `timeline_phase`, orientando o casal sobre o que buscar e resolver faltando X tempo para a data do casamento (`wedding_date`):
     - **`12_meses` (12+ meses antes / 1 ano antes):** Definir orçamento e estilo do casamento, montar lista preliminar de convidados, escolher a data e **fechar os fornecedores principais de agenda disputada**: **Espaço/Local**, **Cerimonialista/Assessoria**, **Buffet** e **Fotografia & Filmagem**.
     - **`9_meses` (9 a 10 meses antes):** Pesquisar e fechar **Decoração & Flores**, **Música / Banda / DJ** da cerimônia e festa, escolher **Vestido da Noiva**, definir padrinhos e madrinhas e iniciar levantamento da documentação civil/religiosa.
     - **`6_meses` (6 meses antes):** Encomendar e **enviar Save the Date / produzir Convites**, fechar **Dia da Noiva (Maquiagem e Penteado)**, **Bolo, Doces Finos e Bem-casados**, escolher **Traje do Noivo** e entregar convites/caixas dos padrinhos.
     - **`3_meses` (3 a 4 meses antes):** **Entregar/enviar convites oficiais** aos convidados, comprar e gravar **Alianças**, dar entrada oficial na **Documentação do Cartório e Religioso**, realizar degustação final/cardápio e encomendar lembrancinhas e mimos de pista (chinelos).
     - **`1_mes` (1 mês antes / 30 dias):** Confirmar **RSVP final** e enviar número exato de convidados ao Buffet, **escrever os Votos de Casamento**, fazer prova final do vestido/traje, montar **Kit Toalete** e alinhar roteiro/cronograma do dia com a Cerimonialista.
     - **`semana_grande_dia` (Semana do Casamento & Grande Dia):** **Quitar todos os fornecedores pendentes** (pagamento final), buscar vestido/traje e separar itens físicos para levar ao local (alianças, votos impressos, topo de bolo, lembrancinhas, kit toalete, chinelos).
   - **Fase Atual Recomendada:** com base na contagem regressiva entre `now()` e `wedding_date`, o sistema destaca a fase atual recomendada para o casal e sinaliza alertas discretos caso existam itens **indispensáveis** de fases anteriores ainda pendentes.
3. **Fornecedores e Pagamentos Integrados à Lista (Sincronização com `wedding_vendors` — Spec 02):**
   - Cada fornecedor do casamento faz parte do checklist em duas frentes complementares: **Contratação/Fechamento** (`task_type = 'contratacao_fornecedor'`) e **Pagamento/Quitação** (`task_type = 'pagamento_fornecedor'`).
   - Sempre que o casal cadastra, edita ou atualiza um fornecedor em `wedding_vendors` (Spec 02), o sistema cria ou sincroniza automaticamente seus dois itens vinculados via `wedding_vendor_id`:
     - **Item de Contratação (`contratacao_fornecedor`):**
       - Fornecedor com `status = 'cotando'` -> item em `'em_andamento'` (*Cotando / Em andamento*).
       - Fornecedor com `status = 'contratado'` ou `'quitado'` -> item em `'concluido'` (*Contratado*), com `completed_at`.
     - **Item de Pagamento (`pagamento_fornecedor`):** reflete automaticamente o progresso financeiro (`paid_amount` vs. `contracted_amount`):
       - `paid_amount <= 0` -> `'pendente'` (*Falta pagar*).
       - `0 < paid_amount < contracted_amount` -> `'em_andamento'` (*Pagando / Completando*, exibindo valor já pago vs. valor contratado com `tabular-nums`).
       - `paid_amount >= contracted_amount` (quando `contracted_amount > 0` ou `status = 'quitado'`) -> `'concluido'` (*Fornecedor Quitado*), com `completed_at`.
   - Ao editar/marcar um pagamento ou status de fornecedor no checklist ou no painel financeiro, os dados permanecem consistentes (ou redirecionam/abrem ação rápida para registrar pagamento no fornecedor vinculado), evitando divergência entre `/painel` e `/checklist`.
   - Caso um fornecedor seja excluído de `wedding_vendors`, os itens vinculados podem ser removidos ou desvinculados conforme regra limpa de integridade, e o casal continua podendo remover manualmente qualquer item de fornecedor sugerido que não vá contratar.
4. **Estados Claros ("Precisa", "Completando" e "Já Tem"):**
   - Os noivos podem alternar o status diretamente com 1 toque ou atualizar a quantidade adquirida (`quantity_acquired` de `quantity_needed`).
   - Sincronização inteligente entre quantidade e status:
     - Se `quantity_acquired <= 0` ao atualizar quantidade -> `status = 'pendente'`, `completed_at = null`.
     - Se `0 < quantity_acquired < quantity_needed` -> `status = 'em_andamento'` (*Completando*), `completed_at = null`.
     - Se `quantity_acquired >= quantity_needed` (ou ao marcar o checkbox rápido *"Já temos"*) -> `status = 'concluido'`, `quantity_acquired = quantity_needed`, `completed_at = now()`.
     - Ao clicar em *"Marcar como Completando"* em um item unitário (`quantity_needed = 1`), `status` passa para `'em_andamento'`.
5. **Lista Sugerida Inicial (1-Clique / Seed Inteligente):**
   - Caso a lista do casamento esteja vazia, exibir botão *"Carregar sugestões do Grande Dia"* que popula uma lista inicial curada e distribuída nas fases do cronograma (`timeline_phase`), já contemplando fornecedores principais (contratação e pagamento) e já pré-classificada entre indispensáveis e opcionais:
     - **Indispensáveis (`is_essential = true`):** Contratação e quitação de fornecedores essenciais (*Espaço/Local*, *Cerimonialista*, *Buffet*, *Fotografia*, *Música/DJ*), *Votos de casamento escritos*, *Alianças gravadas*, *Documentação do cartório/religioso*, *Vestido e sapato da noiva*, *Traje do noivo*, *Envio dos convites oficiais* e *RSVP final*.
     - **Opcionais / Não obrigatórios (`is_essential = false`):** *Mimos de pista / chinelos*, *Kit toalete para os banheiros*, *Lembrancinhas*, *Caixas/mimos dos padrinhos*, *Topo de bolo personalizado*, *Save the Date* e fornecedores opcionais (ex.: *Doces finos / Bem-casados* ou itens extras de festa).
   - Se o casal já tiver fornecedores cadastrados em `wedding_vendors` antes de carregar a sugestão inicial, os itens desses fornecedores são vinculados/sincronizados sem duplicar tarefas para a mesma categoria quando aplicável.
6. **Indicadores de Progresso do Grande Dia:**
   - Cálculo em tempo real:
     - `total_items`: total de itens da lista
     - `completed_items`: contagem com `status = 'concluido'`
     - `in_progress_items`: contagem com `status = 'em_andamento'`
     - `pending_items`: contagem com `status = 'pendente'`
     - `essential_total_items` / `essential_completed_items`: progresso específico dos itens indispensáveis (quantos itens indispensáveis já estão prontos vs. total de indispensáveis), dando clareza ao casal sobre o que é crítico para o Grande Dia.
     - `vendor_tasks_total` / `vendor_tasks_completed`: resumo rápido de fornecedores contratados/quitados no checklist.
     - `completion_percentage`: `round((completed_items / max(total_items, 1)) * 100)` (ou ponderado pelo progresso dos itens).
7. **Apoio do Cerimonialista (Integração com Spec 03):**
   - Quando o Cerimonialista acessa o casamento via `/acesso/profissional/{token}` (`category = 'cerimonialista'`), pode visualizar o checklist do Grande Dia (por fase e prioridade) e ajudar o casal a marcar itens conferidos/recebidos para o evento, mantendo proteção aos dados financeiros sensíveis da carteira Pix.

## 4. Interface & Rotas (Livewire 4)
- `/checklist` (`CoupleChecklist`) dentro do layout autenticado `layouts::app` (com resumo rápido também no `/painel` dos noivos):
  - **Cabeçalho de Progresso:** barra de progresso em Terracota (`#C25E38`) e Verde Sálvia (`#5A8F7B` para concluídos), destaque da **Fase Atual Recomendada** conforme `wedding_date`, indicador do progresso dos **Indispensáveis** (`X de Y indispensáveis prontos`) + 3 cards compactos (`tabular-nums`): *"Falta Providenciar"*, *"Completando"* e *"Já Temos / Pronto"*.
  - **Filtros Rápidos e Agrupamento (Pills Mobile-First `min-h-[44px]`):**
    - Alternador/filtro por **Linha do Tempo (Cronograma)**: *Todas as Fases*, *12+ meses*, *9 meses*, *6 meses*, *3 meses*, *1 mês*, *Semana do Casamento*, exibindo as tarefas agrupadas por marco temporal (com destaque para a fase atual e badge de atraso se houver itens indispensáveis de fases anteriores pendentes).
    - Filtro de relevância: *Todos*, *Indispensáveis*, *Opcionais (Não obrigatórios)* — com separação visual clara entre **Indispensáveis** e **Opcionais**.
    - Filtro de status: *Todos*, *Falta (`pendente`)*, *Completando (`em_andamento`)*, *Já Temos (`concluido`)* e filtro por categoria (incluindo *Fornecedores & Contratações* e *Pagamentos & Quitação*).
    - Botão de ação principal claro para **Adicionar item**.
  - **Cards Escaneáveis de Itens:**
    - Badges discretos identificando a **Fase do Cronograma** (ex.: *6 meses antes*), classificação (*Indispensável* ou *Opcional*) e tipo quando for fornecedor (*Fornecedor* / *Pagamento*, exibindo `paid_amount / contracted_amount` em `tabular-nums` quando vinculado a `wedding_vendors`), além de botões claros para editar, registrar pagamento/atualizar ou **remover** o item.
    - Checkbox rápido (`min-h-[44px] min-w-[44px]`) para marcar *"Já temos / Concluído"*.
    - Seletor/botão rápido de status (*Precisa* -> *Completando* -> *Já Tem*) e controles `+` / `-` (`tabular-nums`) quando `quantity_needed > 1` (ex.: `12 / 20`).
    - Modal/drawer ou formulário inline para criar/editar item (título, fase do cronograma `timeline_phase`, categoria, classificação Indispensável/Opcional, vínculo opcional com fornecedor, quantidade necessária, quantidade já adquirida, responsável, prazo e observações).

## 5. Critérios de Aceite & Testes
- **Organização dos Testes:** manter a suíte automatizada deste módulo em `tests/Feature/Wedding/ChecklistTest.php`.
- [x] A lista subdivide os itens pelas fases consagradas do cronograma de casamento (`12_meses`, `9_meses`, `6_meses`, `3_meses`, `1_mes`, `semana_grande_dia`) e destaca a fase atual recomendada conforme `wedding_date`.
- [x] A lista separa e classifica itens entre **indispensáveis** (ex.: *votos de casamento*, *contratação/pagamento de fornecedores essenciais*) e **opcionais / não obrigatórios** (ex.: *mimos de pista / chinelos*), inclusive na lista inicial sugerida.
- [x] Cada fornecedor cadastrado em `wedding_vendors` possui itens integrados no checklist para **contratação** e **pagamento/quitação**, sincronizando automaticamente seu status conforme `status`, `paid_amount` e `contracted_amount`.
- [x] Casal consegue cadastrar novos itens (escolhendo fase do cronograma, categoria e se é indispensável ou opcional), editar itens existentes e remover qualquer item (incluindo os carregados pela sugestão inicial) com feedback via toast.
- [x] Casal consegue carregar com 1 clique a lista inicial sugerida de itens distribuída pelas fases de tempo quando o checklist estiver vazio.
- [x] Atualização de quantidade (`+` / `-`) transiciona automaticamente entre `pendente`, `em_andamento` (*Completando*) e `concluido` (*Já temos*).
- [x] Marcar checkbox rápido de *"Já temos"* preenche `quantity_acquired = quantity_needed`, define `status = 'concluido'` e registra `completed_at`.
- [x] Indicadores e barra de progresso (geral e de itens indispensáveis) atualizam reativamente conforme os itens são adicionados, removidos, marcados, completados ou pagos.
- [x] Cerimonialista com token válido visualiza e consegue conferir/atualizar status de itens do checklist sem acessar dados da carteira Pix.

