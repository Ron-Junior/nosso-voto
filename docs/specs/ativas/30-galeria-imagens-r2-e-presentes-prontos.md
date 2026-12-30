# Spec 30 — Lista de Presentes: Galeria Oficial de 100 Imagens (R2) e Catálogo de Presentes Prontos

- **Status:** Pendente (`ativas`)
- **Dependências:** [08-lista-de-presentes-taxas-e-carteira-pix](../arquivadas/08-lista-de-presentes-taxas-e-carteira-pix.md), [12-checkout-cartao-parcelamento-e-gateway-real](../arquivadas/12-checkout-cartao-parcelamento-e-gateway-real.md), [19-migracao-laravel-octane-frankenphp-redis](../arquivadas/19-migracao-laravel-octane-frankenphp-redis.md), [22-isolamento-modulo-admin-e-navegacao](../arquivadas/22-isolamento-modulo-admin-e-navegacao.md), [23-linguagem-simples-sem-termos-tecnicos](../arquivadas/23-linguagem-simples-sem-termos-tecnicos.md), [25-paginas-publicas-privacidade-termos-exclusao](../arquivadas/25-paginas-publicas-privacidade-termos-exclusao.md)

## 1. Objetivo & Contexto

A plataforma **Nosso Voto** disponibilizará **100 imagens próprias em formato WebP** hospedadas no servidor de mídia oficial (**Cloudflare R2**). Essas 100 imagens cumprem **papel duplo** na Lista de Presentes dos noivos:

1. **Catálogo de Presentes Prontos (montagem rápida em lote):** o casal pesquisa por palavra-chave ou filtra por tipo visual, seleciona vários presentes sugeridos (podendo ajustar valor e quantidade de cotas) e adiciona todos à lista de uma só vez.
2. **Galeria Oficial de Fotos (criar/editar presente):** ao cadastrar ou editar um presente manualmente, o casal escolhe uma foto da galeria pesquisável por tipo e palavra-chave — com atalho opcional para aproveitar título, categoria, descrição e valor sugeridos sem sobrescrever o que já foi digitado.

### Restrições de Segurança, Direitos Autorais e Privacidade

- **Proibido upload de arquivos pelo usuário:** nenhum arquivo de imagem é enviado para a Machine do Fly.io (preserva o disco efêmero e o orçamento de `512 MB` de RAM).
- **Proibido colar links externos livres de imagem:** o campo aberto de `URL` externa é **removido** do formulário. Somente imagens pertencentes à galeria oficial do R2 (ou ausência de foto) são aceitas e validadas no backend por *allowlist* estrita. Isso elimina riscos de violação de direito autoral e de imagem em uma página pública comercial, evita links quebrados (*hotlinking*) e impede que servidores de terceiros recebam o IP dos convidados ao abrir a lista.
- **Foto continua opcional:** quando o presente não possui foto, é exibido o espaço visual padrão com ícone da paleta Terracota & Areia.

```mermaid
flowchart TD
    A["Painel dos Noivos (/presentes)"] --> B["Botão: Presentes Prontos"]
    A --> C["Botão: + Novo Presente / Editar"]

    B --> D["ModalHost: gifts.catalog-picker"]
    D --> E["Busca + 8 tipos visuais (Alpine.js)"]
    E --> F["Seleção múltipla + ajuste de valor e cotas"]
    F --> G{"Ciência da taxa confirmada?"}
    G -- "Sim" --> H["Salva lote em DB::transaction com image_url oficial do R2"]
    G -- "Não" --> I["Solicita confirmação inline antes de salvar"]

    C --> J["ModalHost: gifts.item-form"]
    J --> K["Seletor da Galeria Oficial (sem link externo e sem upload)"]
    K --> L["Aplica foto; atalho opcional preenche sugestão se título vazio"]
    L --> M["Validação allowlist server-side (null ou URL oficial do R2)"]
    M --> H
```

---

## 2. Modelagem de Banco de Dados

**Zero migrations e zero alterações de schema.**

- A coluna existente `gift_items.image_url` (`text`, `nullable`) continua armazenando diretamente o endereço completo (`https://...`) da imagem oficial no R2 (ou `null` quando o presente estiver sem foto).
- Não é criada tabela adicional para o catálogo das 100 imagens nem nova coluna de identificador de arquivo.

---

## 3. Hospedagem R2, Configuração de Ambiente & Guia de Preparo das Imagens

### Variável de ambiente e configuração

Adicionar ao `.env.example` (e configurar no `.env` local e nos segredos de produção no Fly.io):

```dotenv
GIFT_GALLERY_BASE_URL=https://midia.nossovoto.com.br/presentes
```

Criar o arquivo `config/gifts.php`:

```php
<?php

return [
    'gallery_base_url' => rtrim((string) env('GIFT_GALLERY_BASE_URL', ''), '/'),
];
```

- Compatível com `php artisan config:cache` e workers persistentes do Laravel Octane (nenhuma leitura direta de `env()` fora de `config/`).
- Quando `GIFT_GALLERY_BASE_URL` estiver vazio em ambiente de desenvolvimento/teste sem R2 configurado, os fallbacks visuais exibem o card padrão sem quebrar a tela. Para testes automatizados, configurar um domínio fake em `config(['gifts.gallery_base_url' => 'https://midia.exemplo.test/presentes'])`.

### Guia prático para preparar e subir as 100 imagens no R2

- **Formato:** `.webp`
- **Proporção:** `16:10` (compatível com o recorte `aspect-[16/10]` já utilizado em `resources/views/livewire/gifts/public-wedding-gifts.blade.php`)
- **Resolução sugerida:** `800×500px`
- **Qualidade de compressão:** `80–85` (peso esperado entre `25 KB` e `60 KB` por arquivo)
- **Nomeação exata:** `{slug}.webp` em *kebab-case* ASCII, sem acentos, espaços ou maiúsculas, conforme a tabela completa da **Seção 9**
- **Cabeçalho HTTP no upload ao R2:** `Cache-Control: public, max-age=31536000, immutable` e `Content-Type: image/webp`
- **Licenciamento e identidade visual:** utilizar exclusivamente arte própria ou imagens com licença comercial livre confirmada, sem logotipos, marcas registradas, embalagens comerciais identificáveis ou rostos de terceiros, mantendo harmonia visual com a paleta **Terracota & Areia** (`#FBF9F7`, `#EAE0DA`, `#C25E38`, `#2C2523`, `#5A8F7B`).

---

## 4. Arquitetura do Catálogo Estático (Fonte Única de Verdade)

### `resources/data/gift-catalog.json`

Fonte única de verdade compartilhada entre backend (PHP) e frontend (Vite/Alpine.js), contendo exatamente os **100 objetos** da Seção 9:

```json
[
  {
    "slug": "jogo-panelas-inox",
    "title": "Jogo de Panelas em Inox",
    "description": "Para preparar as primeiras receitas a dois com praticidade e muito carinho.",
    "category": "casa_nova",
    "image_type": "cozinha",
    "suggested_price": 450.0,
    "tags": ["panelas", "cozinha", "inox", "receitas", "fogao"]
  }
]
```

Campos obrigatórios por item:
- `slug` (`string`): identificador único ASCII em *kebab-case* (arquivo no R2 = `{slug}.webp`).
- `title` (`string`): título sugerido em português brasileiro.
- `description` (`string`): descrição curta e acolhedora.
- `category` (`string`): uma das 6 categorias públicas de `GiftItem::CATEGORIES`.
- `image_type` (`string`): um dos 8 tipos visuais de busca definidos na Seção 5.
- `suggested_price` (`number`): valor sugerido realista em reais (`>= 10.00` e `<= 100000.00`).
- `tags` (`string[]`): 3 a 5 palavras-chave sem acentos para busca tolerante.

### `App\Support\GiftCatalog`

Helper PHP puro e *stateless* (**proibido usar propriedades estáticas mutáveis `static $...`**, respeitando Laravel Octane):

- `all(): array` — carrega o JSON via `config('gifts.catalog')` ou leitura direta sem cache estático mutável (mantendo os 100 itens compilados em `config:cache`/OPcache quando carregados em `config/gifts.php`).
- `findBySlug(string $slug): ?array` — localiza item pelo `slug`.
- `imageUrl(string $slug): string` — concatena `rtrim((string) config('gifts.gallery_base_url'), '/') . '/' . $slug . '.webp'`.
- `allowedImageUrls(): array` — lista exatamente as 100 URLs oficiais geradas a partir de `all()` + `gallery_base_url` (vazio se `gallery_base_url` não estiver definido).
- `isAllowedImageUrl(?string $url): bool` — valida estritamente se `$url` é `null`/vazio ou está presente em `allowedImageUrls()` (comparação estrita com `in_array(..., true)`).
- `imageTypeLabels(): array` — mapa puro dos 8 tipos visuais para seus rótulos em português simples.

> **Nota Octane / Performance:** incluir o conteúdo decodificado de `resources/data/gift-catalog.json` dentro de `config/gifts.php` (ou cache via `Cache::memo()` por requisição quando necessário) evita leitura de disco em cada request sem violar a regra de zero propriedades estáticas mutáveis.

### `resources/js/gift-catalog.js`

Seguindo o mesmo padrão de `resources/js/brazil-regions.js`:

- Importa `../data/gift-catalog.json` diretamente via Vite (bundle estático com cache no navegador — **proibido** serializar os 100 itens via `@js(...)` em views Livewire).
- Exporta e registra em `resources/js/app.js`:
  - `window.GIFT_CATALOG_ITEMS` (array dos 100 itens).
  - `window.normalizeGiftSearchText(text)` (minúsculas + remoção de acentos via `normalize('NFD').replace(/[\u0300-\u036f]/g, '')`).
  - `window.searchGiftCatalog(query, imageType = 'all')` (filtra em `title`, `image_type`, label do tipo e `tags`, com normalização de acentos e caixa).
  - `window.giftImageUrl(baseUrl, slug)` (monta `{baseUrl}/{slug}.webp` sem barra duplicada).
- A view Blade/Livewire injeta apenas a string curta da URL base (`config('gifts.gallery_base_url')`) e os rótulos dos 8 tipos visuais.

---

## 5. Categorias Públicas (6) e Tipos Visuais de Busca (8)

### Categorias públicas (`App\Models\GiftItem`)

Expandir de 5 para **6 categorias públicas**, adicionando `divertidos`:

| Constante | Valor no banco | Rótulo exibido ao usuário |
| :--- | :--- | :--- |
| `CATEGORY_LUA_DE_MEL` | `lua_de_mel` | Lua de Mel |
| `CATEGORY_CASA_NOVA` | `casa_nova` | Casa Nova |
| `CATEGORY_EXPERIENCIAS` | `experiencias` | Experiências |
| `CATEGORY_JANTAR` | `jantar` | Jantares & Brindes |
| `CATEGORY_DIVERTIDOS` | `divertidos` | **Divertidos** *(nova)* |
| `CATEGORY_OUTROS` | `outros` | Outros Presentes |

- Atualizar `GiftItem::CATEGORIES` e `GiftItem::categoryLabels()` com `CATEGORY_DIVERTIDOS => 'Divertidos'`.

### Tipos visuais de busca na galeria (8)

Utilizados exclusivamente nos chips de filtro e busca dentro da galeria de fotos e do catálogo de Presentes Prontos:

| Chave (`image_type`) | Rótulo exibido ao usuário | Qtd. de imagens |
| :--- | :--- | :---: |
| `cozinha` | Cozinha | 16 |
| `eletrodomesticos` | Eletrodomésticos | 14 |
| `casa_decoracao` | Casa & Decoração | 14 |
| `viagem_praia` | Viagem & Praia | 14 |
| `passeios_experiencias` | Passeios & Experiências | 12 |
| `jantares_bebidas` | Jantares & Bebidas | 10 |
| `spa_relax` | Spa & Relax | 8 |
| `divertidos` | Divertidos | 12 |
| **Total** | | **100** |

---

## 6. Fluxo A — Catálogo "Presentes Prontos" (Montar Lista Rápida em Lote)

### Componente e registro no `ModalHost`

- **Classe:** `App\Livewire\Gifts\Modals\GiftCatalogModal`
- **View:** `resources/views/livewire/gifts/modals/gift-catalog-modal.blade.php`
- **Alias em `ModalHost::ALLOWED_MODALS`:** `'gifts.catalog-picker' => GiftCatalogModal::class`
- **Autorização:** exclusiva para Noivos (`Auth::user()?->isCouple()`, retornando `403` para Fornecedor, Admin e visitantes). O `Wedding` é resolvido server-side via `Auth::user()->resolveOrCreateWedding()`.

### Interface e experiência mobile-first

- **Barra de busca no topo (Alpine.js, sem `wire:model.live`):** busca instantânea por palavra-chave (tolerante a acentos — ex.: `"cafe"` encontra `"Cafeteira Expresso"` e `"Jantar"` encontra itens de jantar).
- **Chips horizontais / responsivos dos 8 tipos visuais:** opção `"Todos"` + os 8 tipos com alvos de toque `min-h-[44px]`.
- **Grade de cards (`1` col no celular, `2` no `sm`, `3` no `lg`):**
  - Imagem `aspect-[16/10]` com `loading="lazy"` e fallback visual elegante (`onerror`) caso a imagem não carregue.
  - Botão **"Mostrar mais"** carregando **12 itens por vez** no Alpine.js (evita disparar download simultâneo das 100 imagens).
  - Título, descrição curta, categoria pública e valor sugerido (`tabular-nums`).
  - Selo informativo **"Já na sua lista"** quando já existir no casamento um presente com a mesma `image_url` oficial ou mesmo `title` normalizado (apenas aviso visual para evitar duplicidade acidental).
- **Seleção múltipla em lote:**
  - Marcar/desmarcar um item adiciona/remove o item do estado de seleção no cliente (`selectedItems`), permitindo ajustar opcionalmente o **valor** (`base_price`, `min: 10`, `max: 100000`) e a **quantidade de cotas** (`quota_total`, `min: 1`, `max: 500`, padrão `1`) de cada item selecionado.
  - Barra fixa/rodapé do modal exibindo resumo (`X presente(s) selecionado(s)`) e botão principal **"Adicionar à minha lista"**.
- **Ciência da taxa automática:**
  - Se `! $wedding->hasAcknowledgedGiftFee()`, exibir o mesmo checkbox obrigatório de ciência (`feeAcknowledgedCheckbox`) antes de concluir o salvamento em lote.
  - Ao confirmar, grava `gift_fee_mode = Wedding::GIFT_FEE_MODE_ABSORB` e `gift_fee_acknowledged_at = now()`.

### Persistência server-side (`saveSelected(array $items)`)

1. Valida autorização de casal e ciência da taxa.
2. Valida que pelo menos 1 item foi enviado e aplica limite de lote seguro (ex.: máx. `50` itens por envio).
3. Para cada item enviado:
   - Valida que `slug` existe em `GiftCatalog::findBySlug($slug)` (rejeita slugs inventados).
   - Valida `base_price` (`numeric`, `min:10`, `max:100000`) e `quota_total` (`integer`, `min:1`, `max:500`).
   - Obtém `title`, `description`, `category` e `image_url` oficial (`GiftCatalog::imageUrl($slug)`) diretamente da fonte confiável no servidor.
4. Executa todas as inserções dentro de `DB::transaction(...)` com `quota_sold = 0` e `is_active = true`.
5. Dispara `$this->dispatch('gifts-updated')`, `$this->dispatch('toast', message: ...)` (com contagem em português natural) e `$this->dispatch('close-modal')`.

---

## 7. Fluxo B — Seletor de Fotos no Formulário `GiftItemModal`

### Arquivos atualizados na implementação

- `app/Livewire/Gifts/Modals/GiftItemModal.php`
- `resources/views/livewire/gifts/modals/gift-item-modal.blade.php`

### Mudanças de interface

- **Remover** o campo de texto/link livre `<x-ui.input id="gift_image_url" ... />`.
- Inserir o bloco **"Foto do Presente (opcional)"** com:
  - **Preview da foto selecionada** (`aspect-[16/10]`, `max-h-48`) + botão **"Remover foto"** (limpa `image_url` para `null`) quando houver imagem selecionada.
  - **Galeria Oficial pesquisável** (100% Alpine.js, sem `wire:model.live`):
    - Campo de busca por palavra-chave (tolerante a acentos).
    - Chips de filtro para os 8 tipos visuais (`Todos` + 8 tipos).
    - Grade mobile-first com `loading="lazy"`, destaque visual Terracota (`border-[#C25E38] ring-2 ring-[#C25E38]/30`) na foto selecionada e botão **"Mostrar mais"** de **12 em 12**.
  - **Preenchimento assistido não destrutivo:**
    - Ao clicar em uma foto da galeria, apenas `image_url` é atualizado.
    - Se o campo **Título do Presente** estiver vazio, exibir um atalho discreto **"Preencher com sugestão deste presente"** abaixo do preview. Ao clicar, preenche `title`, `category`, `description` e `base_price` com os dados sugeridos daquele item — nunca sobrescreve texto já digitado sem ação explícita do usuário.

### Validação estrita no backend (`GiftItemModal::save()`)

- Substituir `'image_url' => ['nullable', 'url', 'max:2048']` por validação estrita de allowlist:
  - Aceita `null` ou string vazia (normalizada para `null`).
  - Se preenchida, deve corresponder **exatamente** a uma das URLs retornadas por `GiftCatalog::allowedImageUrls()`.
  - Qualquer endereço externo arbitrário é rejeitado com mensagem amigável: *"Escolha uma foto da galeria oficial ou deixe o presente sem foto."*
  - Se `GIFT_GALLERY_BASE_URL` não estiver configurado e `image_url` vier preenchido, a validação também rejeita com mensagem simples.

### Compatibilidade com presentes legados

- Se um presente salvo anteriormente no banco possuir uma `image_url` fora da galeria oficial:
  - Na tela pública e no painel do casal, a imagem continua sendo exibida com fallback visual seguro (`onerror`) caso falhe.
  - Ao abrir o presente para edição no `GiftItemModal`, exibir um aviso discreto: *"A foto anterior não faz mais parte da galeria oficial. Escolha uma nova foto abaixo ou deixe o presente sem foto."*
  - Ao clicar em **Salvar Alterações**, somente uma foto oficial da galeria ou `null` (sem foto) é aceita pelo backend.

---

## 8. Painel do Casal (`CoupleGiftsWallet`) & Página Pública (`PublicWeddingGifts`)

### `resources/views/livewire/gifts/couple-gifts-wallet.blade.php`

- **Botão "Presentes Prontos":**
  - Adicionar no cabeçalho da seção *"Presentes e Cotas Cadastradas"* (ao lado de `+ Adicionar Presente`).
  - Adicionar também no estado vazio (*"Sua lista de presentes ainda está vazia"*), ao lado de *"Cadastrar Primeiro Presente"*.
  - Ambos disparam `$dispatch('open-modal', { modal: 'gifts.catalog-picker', title: 'Presentes Prontos', maxWidth: '4xl' })`.
- **Miniatura da foto nos cards de presentes cadastrados:**
  - Exibir a imagem (`aspect-[16/10]` ou thumbnail compacto harmonioso com `loading="lazy"` e `rounded-xl`) no topo/lateral de cada card.
  - Fallback visual elegante (via Alpine.js `x-data="{ failed: false }"` e `x-on:error="failed = true"`) com fundo suave `#F9EBE6`/`#FBF9F7` e ícone de presente quando `image_url` for nulo ou falhar ao carregar.

### `resources/views/livewire/gifts/public-wedding-gifts.blade.php`

- Suporte automático à 6ª categoria (`Divertidos`) nos chips de filtro (já utiliza `GiftItem::categoryLabels()` e `$this->availableCategories`).
- Adicionar fallback visual elegante (`x-data="{ failed: false }"` + `x-on:error="failed = true"`) nas imagens dos cards para nunca exibir ícone nativo de imagem quebrada ao convidado.

---

## 9. Catálogo Completo dos 100 Presentes & Nomes de Arquivo `.webp`

A tabela abaixo define **exatamente os 100 arquivos `.webp`** que deverão existir no bucket do R2 em `{GIFT_GALLERY_BASE_URL}/{slug}.webp`, bem como os textos e valores sugeridos para `resources/data/gift-catalog.json`.

### 9.1 Cozinha (16 itens — `image_type: cozinha`)

| # | Arquivo `.webp` | Título sugerido | Categoria pública | Valor (R$) | Descrição sugerida | Tags de busca |
| :---: | :--- | :--- | :--- | :---: | :--- | :--- |
| 001 | `jogo-panelas-inox.webp` | Jogo de Panelas em Inox | `casa_nova` | 450,00 | Para preparar as primeiras receitas a dois com praticidade e muito carinho. | panelas, inox, cozinha, fogao, receitas |
| 002 | `aparelho-jantar-ceramica.webp` | Aparelho de Jantar em Cerâmica | `casa_nova` | 380,00 | Para deixar os jantares em casa ainda mais bonitos e acolhedores. | pratos, jantar, ceramica, mesa, louca |
| 003 | `faqueiro-aco-inox.webp` | Faqueiro Completo em Aço Inox | `casa_nova` | 290,00 | Talheres elegantes para receber a família e celebrar momentos especiais. | talheres, faqueiro, inox, mesa, jantar |
| 004 | `jogo-tacas-cristal.webp` | Jogo de Taças de Cristal | `casa_nova` | 220,00 | Para brindar cada conquista da nova vida a dois. | tacas, cristal, vinho, brinde, mesa |
| 005 | `jogo-copos-diarios.webp` | Conjunto de Copos do Dia a Dia | `casa_nova` | 120,00 | Copos leves e resistentes para acompanhar o café da manhã ao jantar. | copos, vidro, mesa, agua, suco |
| 006 | `tabua-corte-madeira.webp` | Tábua de Corte em Madeira | `casa_nova` | 150,00 | Perfeita para preparar petiscos, queijos e tábuas de domingo. | tabua, madeira, corte, queijos, petiscos |
| 007 | `conjunto-facas-chef.webp` | Conjunto de Facas do Chef | `casa_nova` | 260,00 | Mais precisão e conforto na hora de cozinhar nossas receitas favoritas. | facas, chef, corte, cozinha, preparo |
| 008 | `boleira-ceramica-com-tampa.webp` | Boleira de Cerâmica com Tampa | `casa_nova` | 160,00 | Para guardar aquele bolo quentinho do café da tarde. | boleira, bolo, cafe, ceramica, mesa |
| 009 | `kit-assadeiras-vidro.webp` | Kit de Assadeiras de Vidro | `casa_nova` | 190,00 | Da lasanha de domingo à sobremesa de sexta à noite. | assadeira, forno, vidro, travessa, receitas |
| 010 | `jogo-potes-hermeticos.webp` | Jogo de Potes Herméticos | `casa_nova` | 170,00 | Para manter a despensa sempre organizada e os alimentos fresquinhos. | potes, organizacao, despensa, vidro, cozinha |
| 011 | `panela-pressao-inox.webp` | Panela de Pressão em Inox | `casa_nova` | 310,00 | Indispensável para o feijão caseiro e as receitas de família. | panela, pressao, feijao, inox, cozinha |
| 012 | `frigideira-antiaderente-ceramica.webp` | Frigideira Antiaderente de Cerâmica | `casa_nova` | 180,00 | Para cafés da manhã rápidos e jantares práticos sem grudar nada. | frigideira, ceramica, panqueca, omelete, cozinha |
| 013 | `chaleira-esmalte-bico-ganso.webp` | Chaleira de Café Artesanal | `casa_nova` | 210,00 | Para aquele café passado com calma nas manhãs de fim de semana. | chaleira, cafe, cha, artesanal, bule |
| 014 | `jogo-xicaras-cafe.webp` | Jogo de Xícaras de Café | `casa_nova` | 140,00 | Xícaras charmosas para receber visitas com um cafezinho fresco. | xicaras, cafe, mesa, porcelana, visita |
| 015 | `kit-churrasco-completo.webp` | Kit Churrasco Completo | `casa_nova` | 280,00 | Utensílios completos para celebrar com amigos e família no fim de semana. | churrasco, carne, grelha, domingo, faca |
| 016 | `jogo-americano-linho.webp` | Jogo Americano em Linho | `casa_nova` | 150,00 | Um toque delicado de mesa posta para o dia a dia do casal. | mesa, posta, linho, americano, guardanapo |

### 9.2 Eletrodomésticos (14 itens — `image_type: eletrodomesticos`)

| # | Arquivo `.webp` | Título sugerido | Categoria pública | Valor (R$) | Descrição sugerida | Tags de busca |
| :---: | :--- | :--- | :--- | :---: | :--- | :--- |
| 017 | `cafeteira-expresso.webp` | Cafeteira Expresso | `casa_nova` | 550,00 | Porque toda manhã começa melhor com um café cremoso feito na hora. | cafeteira, cafe, expresso, eletro, manha |
| 018 | `air-fryer-familia.webp` | Fritadeira Sem Óleo | `casa_nova` | 420,00 | Praticidade e sabor para o dia a dia corrido do casal. | airfryer, fritadeira, eletro, pratico, cozinha |
| 019 | `liquidificador-alta-potencia.webp` | Liquidificador de Alta Potência | `casa_nova` | 280,00 | Para vitaminas, molhos, sucos frescos e receitas de sobremesa. | liquidificador, suco, vitamina, eletro, cozinha |
| 020 | `batedeira-planetaria.webp` | Batedeira Planetária | `casa_nova` | 490,00 | Para arriscar bolos, pães e doces caseiros juntos. | batedeira, bolo, massa, doce, eletro |
| 021 | `micro-ondas-moderno.webp` | Micro-ondas Moderno | `casa_nova` | 650,00 | Agilidade garantida para a rotina da nossa casa nova. | microondas, forno, eletro, cozinha, pratico |
| 022 | `aspirador-robo.webp` | Aspirador Robô Inteligente | `casa_nova` | 900,00 | Um ajudante fiel para sobrar mais tempo para ficarmos juntos. | aspirador, robo, limpeza, casa, eletro |
| 023 | `sanduicheira-grill.webp` | Sanduicheira e Grill | `casa_nova` | 180,00 | Misto-quente crocante e legumes grelhados em poucos minutos. | sanduicheira, grill, lanche, tostex, cafe |
| 024 | `torradeira-inox.webp` | Torradeira em Inox | `casa_nova` | 190,00 | Para pãezinhos dourados nos cafés da manhã preguiçosos de sábado. | torradeira, pao, cafe, manha, inox |
| 025 | `processador-alimentos.webp` | Processador de Alimentos | `casa_nova` | 350,00 | Facilita o preparo de temperos, massas e refeições da semana. | processador, alimentos, cozinha, eletro, tempero |
| 026 | `mixer-mao-completo.webp` | Mixer de Mão Completo | `casa_nova` | 210,00 | Compacto e versátil para cremes, sopas e bebidas rápidas. | mixer, sopa, creme, cozinha, eletro |
| 027 | `ferro-passar-vapor.webp` | Ferro de Passar a Vapor | `casa_nova` | 220,00 | Roupas alinhadas e prontas para todos os compromissos do casal. | ferro, vapor, roupa, lavanderia, casa |
| 028 | `adega-climatizada-pequena.webp` | Adega Climatizada | `casa_nova` | 850,00 | Para guardar nossos vinhos favoritos sempre na temperatura ideal. | adega, vinho, climatizada, sala, bebidas |
| 029 | `panela-arroz-eletrica.webp` | Panela Elétrica de Arroz | `casa_nova` | 230,00 | Arroz soltinho sem preocupação enquanto cuidamos do resto do jantar. | panela, arroz, eletrica, cozinha, jantar |
| 030 | `cota-geladeira-nova.webp` | Cota para a Geladeira Nova | `casa_nova` | 500,00 | Uma ajudinha especial para realizar o sonho da nossa geladeira nova. | geladeira, refrigerador, cota, cozinha, eletro |

### 9.3 Casa & Decoração (14 itens — `image_type: casa_decoracao`)

| # | Arquivo `.webp` | Título sugerido | Categoria pública | Valor (R$) | Descrição sugerida | Tags de busca |
| :---: | :--- | :--- | :--- | :---: | :--- | :--- |
| 031 | `jogo-cama-algodao.webp` | Jogo de Cama em Algodão | `casa_nova` | 360,00 | Maciez e aconchego para boas noites de descanso no nosso lar. | cama, lencol, algodao, quarto, enxoval |
| 032 | `edredom-casal-macio.webp` | Edredom de Casal Macio | `casa_nova` | 390,00 | Para aqueles dias chuvosos com filme e chocolate quente. | edredom, cobertor, quarto, cama, frio |
| 033 | `jogo-toalhas-banho.webp` | Jogo de Toalhas de Banho | `casa_nova` | 240,00 | Toalhas felpudas que trazem sensação de hotel para a nossa casa. | toalha, banho, banheiro, enxoval, algodao |
| 034 | `kit-travesseiros-conforto.webp` | Kit de Travesseiros Conforto | `casa_nova` | 220,00 | Porque dormir bem faz toda diferença no humor da manhã. | travesseiro, quarto, sono, cama, conforto |
| 035 | `manta-sofa-tricot.webp` | Manta de Tricô para Sofá | `casa_nova` | 180,00 | Textura acolhedora para deixar a sala com cara de lar. | manta, trico, sofa, sala, decoracao |
| 036 | `kit-almofadas-terracota.webp` | Kit de Almofadas Decorativas | `casa_nova` | 210,00 | Cores suaves para deixar nosso cantinho de descanso ainda mais charmoso. | almofada, sala, terracota, decoracao, sofa |
| 037 | `vaso-ceramica-artesanal.webp` | Vaso de Cerâmica Artesanal | `casa_nova` | 170,00 | Perfeito para receber flores frescas na mesa da sala. | vaso, ceramica, flores, decoracao, sala |
| 038 | `luminaria-abajur-quarto.webp` | Abajur com Luz Aconchegante | `casa_nova` | 230,00 | Iluminação suave para leitura e conversas antes de dormir. | abajur, luminaria, luz, quarto, decoracao |
| 039 | `espelho-redondo-parede.webp` | Espelho Redondo de Parede | `casa_nova` | 340,00 | Amplia o ambiente e traz leveza para o hall de entrada ou sala. | espelho, redondo, parede, hall, decoracao |
| 040 | `quadro-decorativo-casal.webp` | Quadro Decorativo para a Sala | `casa_nova` | 260,00 | Arte minimalista para dar personalidade às paredes do nosso lar. | quadro, arte, parede, sala, decoracao |
| 041 | `tapete-sala-algodao.webp` | Tapete de Algodão para Sala | `casa_nova` | 480,00 | Conforto sob os pés para deixar a sala sempre convidativa. | tapete, sala, algodao, decoracao, casa |
| 042 | `kit-plantas-internas.webp` | Plantas Verdes para Casa Nova | `casa_nova` | 190,00 | Um toque de natureza e vida para iluminar os cômodos. | planta, vaso, verde, jardim, decoracao |
| 043 | `bandeja-madeira-cafe.webp` | Bandeja de Madeira para Café | `casa_nova` | 140,00 | Ideal para aquele café da manhã surpresa servido na cama. | bandeja, madeira, cafe, cama, decoracao |
| 044 | `cota-sofa-novo.webp` | Cota para o Sofá Novo | `casa_nova` | 600,00 | Para receber você com muito conforto nas nossas futuras visitas. | sofa, sala, moveis, cota, casa |

### 9.4 Viagem & Praia (14 itens — `image_type: viagem_praia`)

| # | Arquivo `.webp` | Título sugerido | Categoria pública | Valor (R$) | Descrição sugerida | Tags de busca |
| :---: | :--- | :--- | :--- | :---: | :--- | :--- |
| 045 | `cota-passagens-lua-de-mel.webp` | Cota das Passagens de Lua de Mel | `lua_de_mel` | 400,00 | Ajude a nos levar para a primeira grande aventura como casados. | passagem, aviao, voo, viagem, lua de mel |
| 046 | `diaria-pousada-praia.webp` | Diária em Pousada na Praia | `lua_de_mel` | 450,00 | Acordar com o som do mar e sem pressa para nada. | praia, pousada, diaria, hotel, mar |
| 047 | `chale-nas-montanhas.webp` | Noite em Chalé nas Montanhas | `lua_de_mel` | 420,00 | Climinha de serra, lareira acesa e vista inesquecível. | chale, serra, montanha, frio, lua de mel |
| 048 | `aluguel-carro-viagem.webp` | Diária de Carro para Viajar | `lua_de_mel` | 220,00 | Liberdade para descobrir praias e vilarejos no nosso próprio ritmo. | carro, estrada, aluguel, viagem, passeio |
| 049 | `kit-malas-viagem.webp` | Cota para Malas de Viagem | `lua_de_mel` | 350,00 | Para levar nossos planos e muitas lembranças na bagagem. | mala, bagagem, viagem, aeroporto, lua de mel |
| 050 | `cafe-manha-varanda-mar.webp` | Café da Manhã de Frente pro Mar | `lua_de_mel` | 150,00 | Frutas frescas, pão quentinho e a brisa da praia pela manhã. | cafe, manha, mar, praia, hotel |
| 051 | `upgrade-quarto-lua-de-mel.webp` | Upgrade de Suíte na Lua de Mel | `lua_de_mel` | 380,00 | Um mimo extra para tornar a estadia ainda mais inesquecível. | suite, quarto, hotel, lua de mel, conforto |
| 052 | `aluguel-cadeiras-praia.webp` | Dia de Praia com Guarda-Sol | `lua_de_mel` | 120,00 | Sombra, água fresca e um dia inteiro de descanso na areia. | praia, guarda-sol, sol, areia, mar |
| 053 | `transfer-aeroporto-hotel.webp` | Traslado Aeroporto até o Hotel | `lua_de_mel` | 180,00 | Chegada tranquila e sem preocupações logo após o pouso. | traslado, aeroporto, hotel, viagem, chegada |
| 054 | `noite-hotel-fazenda.webp` | Diária em Hotel Fazenda | `lua_de_mel` | 390,00 | Contato com a natureza, ar puro e descanso de verdade. | fazenda, campo, natureza, hotel, descanso |
| 055 | `por-do-sol-veleiro.webp` | Pôr do Sol em Veleiro | `lua_de_mel` | 320,00 | Um brinde em alto-mar assistindo ao céu mudar de cor. | veleiro, barco, mar, por do sol, lua de mel |
| 056 | `dia-resort-all-inclusive.webp` | Cota de Resort à Beira-Mar | `lua_de_mel` | 500,00 | Piscina, boa comida e zero preocupações durante a viagem. | resort, piscina, praia, ferias, lua de mel |
| 057 | `lembrancinha-viagem.webp` | Fundo para Lembrancinhas de Viagem | `lua_de_mel` | 110,00 | Para trazer um pedacinho da lua de mel para nossa estante. | lembranca, souvenir, viagem, presente, lua de mel |
| 058 | `seguro-viagem-casal.webp` | Cuidado e Segurança na Viagem | `lua_de_mel` | 190,00 | Para viajarmos leves e tranquilos durante todo o roteiro. | seguranca, viagem, cuidado, aeroporto, lua de mel |

### 9.5 Passeios & Experiências (12 itens — `image_type: passeios_experiencias`)

| # | Arquivo `.webp` | Título sugerido | Categoria pública | Valor (R$) | Descrição sugerida | Tags de busca |
| :---: | :--- | :--- | :--- | :---: | :--- | :--- |
| 059 | `passeio-barco-ilhas.webp` | Passeio de Barco pelas Ilhas | `experiencias` | 280,00 | Águas cristalinas, paradas para mergulho e boas risadas. | barco, ilha, mar, passeio, mergulho |
| 060 | `mergulho-guiado-casal.webp` | Mergulho Guiado para o Casal | `experiencias` | 340,00 | Uma experiência inesquecível explorando a vida marinha. | mergulho, mar, peixes, aventura, experiencia |
| 061 | `trilha-guiada-mirante.webp` | Trilha Guiada até o Mirante | `experiencias` | 160,00 | Passos leves pela natureza até uma vista de tirar o fôlego. | trilha, natureza, mirante, caminhada, vista |
| 062 | `passeio-balao-amanhecer.webp` | Cota Passeio de Balão | `experiencias` | 450,00 | Ver o nascer do sol lá de cima em um momento mágico. | balao, voo, amanhecer, aventura, ceu |
| 063 | `visita-vinicola-degustacao.webp` | Visita à Vinícola com Degustação | `experiencias` | 290,00 | Conhecer o preparo dos vinhos e brindar entre os parreirais. | vinicola, vinho, degustacao, uva, serra |
| 064 | `piquenique-parque-tarde.webp` | Piquenique ao Ar Livre | `experiencias` | 140,00 | Cesta recheada, toalha estendida na grama e tarde tranquila. | piquenique, parque, cesta, natureza, tarde |
| 065 | `aula-culinaria-casal.webp` | Aula de Culinária para Casais | `experiencias` | 260,00 | Aprender novas receitas juntos e comemorar provando tudo depois. | aula, culinaria, cozinhar, chef, experiencia |
| 066 | `ingressos-museu-cultura.webp` | Tarde de Cultura e Museu | `experiencias` | 120,00 | Arte, história e boas conversas pelo centro cultural da cidade. | museu, arte, cultura, exposicao, ingresso |
| 067 | `show-musica-ao-vivo.webp` | Noite de Música ao Vivo | `experiencias` | 240,00 | Ingressos para curtir um show especial e cantar juntos. | show, musica, teatro, ingresso, noite |
| 068 | `ensaio-fotografico-viagem.webp` | Ensaio Fotográfico na Viagem | `experiencias` | 350,00 | Registros espontâneos para eternizar nossa primeira viagem casados. | fotos, ensaio, camera, lembranca, viagem |
| 069 | `aluguel-bicicletas-orla.webp` | Passeio de Bicicleta pela Orla | `experiencias` | 100,00 | Vento no rosto e paradas estratégicas para água de coco. | bicicleta, bike, orla, passeio, praia |
| 070 | `passeio-cachoeira-reserva.webp` | Passeio em Cachoeira | `experiencias` | 180,00 | Banho de rio renovador e energia boa no meio da mata. | cachoeira, agua, natureza, trilha, passeio |

### 9.6 Jantares & Bebidas (10 itens — `image_type: jantares_bebidas`)

| # | Arquivo `.webp` | Título sugerido | Categoria pública | Valor (R$) | Descrição sugerida | Tags de busca |
| :---: | :--- | :--- | :--- | :---: | :--- | :--- |
| 071 | `jantar-romantico-velas.webp` | Jantar Romântico à Luz de Velas | `jantar` | 300,00 | Uma noite especial com boa comida e brindes demorados. | jantar, velas, restaurante, romantico, vinho |
| 072 | `jantar-massas-italianas.webp` | Noite de Massas Italianas | `jantar` | 220,00 | Massa fresca artesanal, molho caprichado e sobremesa para dividir. | massa, italiano, macarrao, jantar, restaurante |
| 073 | `jantar-japones-casal.webp` | Jantar Japonês para o Casal | `jantar` | 260,00 | Um combinado completo para comemorar nossas conquistas. | japones, sushi, jantar, restaurante, casal |
| 074 | `garrafa-espumante-brinde.webp` | Garrafa de Espumante para Brindes | `jantar` | 150,00 | Para abrir no primeiro mês de casados e comemorar o novo ciclo. | espumante, champanhe, brinde, taca, comemoracao |
| 075 | `noite-queijos-vinhos.webp` | Noite de Queijos e Vinhos | `jantar` | 210,00 | Combinação perfeita para um encontro aconchegante em casa ou fora. | queijo, vinho, tabua, brinde, jantar |
| 076 | `noite-pizza-artesanal.webp` | Noite de Pizza Artesanal | `jantar` | 130,00 | Forno a lenha, conversa boa e aquela pizza favorita do casal. | pizza, forno, jantar, noite, queijo |
| 077 | `cafe-padaria-artesanal.webp` | Café Especial em Padaria Artesanal | `jantar` | 110,00 | Pães de fermentação natural, manteiga boa e café coado. | cafe, padaria, pao, brunch, manha |
| 078 | `degustacao-doces-sorvetes.webp` | Tarde de Sorvetes e Sobremesas | `jantar` | 90,00 | Para adoçar ainda mais os passeios da nossa lua de mel. | sorvete, doce, sobremesa, confeitaria, gelato |
| 079 | `drinks-por-do-sol.webp` | Drinks ao Pôr do Sol | `jantar` | 160,00 | Dois coquetéis especiais para celebrar o fim de uma tarde linda. | drink, coquetel, bar, por do sol, brinde |
| 080 | `almoco-frutos-do-mar.webp` | Almoço de Frutos do Mar | `jantar` | 280,00 | Prato típico beira-mar com ingredientes frescos do dia. | almoco, peixe, camarao, praia, restaurante |

### 9.7 Spa & Relax (8 itens — `image_type: spa_relax`)

| # | Arquivo `.webp` | Título sugerido | Categoria pública | Valor (R$) | Descrição sugerida | Tags de busca |
| :---: | :--- | :--- | :--- | :---: | :--- | :--- |
| 081 | `massagem-relaxante-casal.webp` | Massagem Relaxante para o Casal | `experiencias` | 360,00 | Para soltar toda a correria dos preparativos e renovar as energias. | massagem, spa, relaxar, casal, descanso |
| 082 | `day-spa-completo.webp` | Dia de Spa Completo | `experiencias` | 480,00 | Cuidados, silêncio e bem-estar em um dia inteirinho de pausa. | spa, relax, piscina, descanso, bem estar |
| 083 | `banho-ofuro-hidro.webp` | Banho de Ofurô e Hidromassagem | `experiencias` | 290,00 | Água quentinha, espuma perfumada e descanso merecido. | ofuro, banheira, hidro, relaxar, spa |
| 084 | `kit-aromaterapia-velas.webp` | Kit de Velas e Aromas | `casa_nova` | 150,00 | Perfumes suaves para deixar nossa casa sempre acolhedora. | vela, aroma, cheiro, difusor, casa |
| 085 | `kit-skincare-bem-estar.webp` | Kit de Cuidados e Bem-Estar | `experiencias` | 180,00 | Momentos de autocuidado para manter a pele e a mente leves. | skincare, cuidado, creme, relax, spa |
| 086 | `sauna-piscina-aquecida.webp` | Tarde em Piscina Aquecida | `experiencias` | 250,00 | Conforto térmico e calma em qualquer estação do ano. | piscina, aquecida, sauna, relaxar, agua |
| 087 | `cha-tarde-relaxante.webp` | Chá da Tarde Relaxante | `jantar` | 120,00 | Infusões aromáticas e quitutes delicados para desacelerar. | cha, tarde, bule, relaxar, xicara |
| 088 | `roupao-banho-casal.webp` | Par de Roupões Macios | `casa_nova` | 270,00 | Aconchego pós-banho com carinha de pousada todos os dias. | roupao, banho, algodao, conforto, casa |

### 9.8 Divertidos (12 itens — `image_type: divertidos`)

| # | Arquivo `.webp` | Título sugerido | Categoria pública | Valor (R$) | Descrição sugerida | Tags de busca |
| :---: | :--- | :--- | :--- | :---: | :--- | :--- |
| 089 | `taxa-paciencia-noiva-noivo.webp` | Reserva de Paciência para o Primeiro Ano | `divertidos` | 100,00 | Garantia de boas risadas e respirar fundo nos pequenos detalhes. | paciencia, humor, divertido, risada, brincadeira |
| 090 | `kit-sobrevivencia-cozinha.webp` | Kit Primeiros Socorros na Cozinha | `divertidos` | 85,00 | Para salvar o dia quando o arroz passar um pouquinho do ponto. | cozinha, arroz, humor, divertido, entrega |
| 091 | `cota-netflix-pipoca.webp` | Ano de Pipoca e Maratona de Séries | `divertidos` | 120,00 | Garante muitas noites de sofá, cobertor e disputa pelo controle. | pipoca, cinema, serie, filme, sofa |
| 092 | `cofrinho-viagem-futuro.webp` | Cofrinho dos Próximos Sonhos | `divertidos` | 150,00 | Um empurrãozinho carinhoso para os nossos planos de longo prazo. | cofrinho, sonho, economia, humor, futuro |
| 093 | `avental-quem-manda.webp` | Aventais de Quem Cozinha Melhor | `divertidos` | 95,00 | A disputa amigável pelo título de chef oficial da casa. | avental, chef, cozinha, divertido, disputa |
| 094 | `jogo-tabuleiro-amigos.webp` | Jogo de Tabuleiro para Receber Amigos | `divertidos` | 160,00 | Para animar as noites de pizza com a família e os padrinhos. | jogo, tabuleiro, amigos, diversao, sala |
| 095 | `vale-cafe-na-cama.webp` | Vale Café da Manhã na Cama | `divertidos` | 80,00 | Um cartão simbólico para mimar o par no domingo de manhã. | cafe, cama, vale, humor, domingo |
| 096 | `cota-controle-remoto.webp` | Direito de Escolher o Filme de Sexta | `divertidos` | 75,00 | Uma trégua oficial nas negociações noturnas do sofá. | filme, controle, sofa, sexta, divertido |
| 097 | `cota-racao-pet.webp` | Cota de Petiscos para o Pet | `divertidos` | 110,00 | Porque o membro mais peludo da família também faz parte da festa. | pet, cachorro, gato, petisco, familia |
| 098 | `vale-dia-folga-louca.webp` | Vale Dia de Folga da Louça | `divertidos` | 90,00 | Alívio garantido depois de um jantar caprichado em casa. | louca, pia, humor, divertido, folga |
| 099 | `cota-primeiro-mesversario.webp` | Brinde do Primeiro Mês de Casados | `divertidos` | 130,00 | Para comemorar oficialmente os primeiros 30 dias juntos. | mesversario, brinde, comemoracao, humor, casal |
| 100 | `kit-boas-vindas-padrinhos.webp` | Fundo do Próximo Encontro com Amigos | `divertidos` | 140,00 | Porque a melhor parte do casamento é continuar celebrando com vocês. | amigos, encontro, padrinhos, risada, festa |

---

## 10. Conformidade (Privacidade & Termos, Spec 23, Octane, Fly.io 512 MB & Livewire 4)

### Privacidade e Documentos Públicos (`AGENTS.md`)

- **Sem coleta adicional de dados pessoais:** nenhum dado pessoal novo é coletado de noivos, convidados ou fornecedores.
- **Mais privacidade para os convidados:** com a remoção de links externos livres, os navegadores dos convidados carregam imagens exclusivamente do servidor oficial do **Nosso Voto** (R2), sem vazar IP para sites de terceiros.
- **Revisão de `/termos` (`resources/views/legal/terms.blade.php`):** na implementação, conferir as seções **4** (Conteúdo dos usuários) e **5** (Lista de presentes, taxas e resgates via Pix) para deixar claro em linguagem simples que as fotos exibidas nos presentes são escolhidas a partir da galeria oficial da plataforma (sem envio de arquivos ou links externos) e atualizar a data de última atualização caso haja edição no texto.
- **Revisão de `/privacidade` (`resources/views/legal/privacy.blade.php`):** conferir consistência com o fluxo sem upload de fotos e sem carregamento de imagens de terceiros na lista de presentes.

### Linguagem Simples (Spec 23)

Todo texto visível ao usuário nas telas e modais da Lista de Presentes deve usar português simples e cotidiano. **Proibido** exibir termos técnicos como `R2`, `WebP`, `URL`, `CDN`, `Slug`, `JSON`, `Modal`, `Hotlink`, `Fallback`, `Lazy`, `HTTP 4xx/5xx` ou mensagens cruas de exceção (`$exception->getMessage()`). Exemplos adequados:
- *"Escolha uma foto da galeria oficial ou deixe o presente sem foto."*
- *"Presentes Prontos"*
- *"Mostrar mais"*
- *"Já na sua lista"*
- *"Preencher com sugestão deste presente"*

### Laravel Octane & Fly.io (`512 MB` RAM)

- Zero propriedades estáticas mutáveis (`static $...`) em `App\Support\GiftCatalog` e nos componentes Livewire.
- Zero processamento de imagens, redimensionamento ou armazenamento de arquivos na Machine.
- Zero queries extras no banco para pesquisar ou filtrar as 100 imagens.
- Imagens carregadas sob demanda (`loading="lazy"`) de 12 em 12, reduzindo banda e consumo de memória no celular.

### Livewire 4

- `GiftCatalogModal` montado exclusivamente sob demanda via `<livewire:ui.modal-host />` (`gifts.catalog-picker`).
- Zero `wire:model.live` para busca ou filtro de tipo visual (100% Alpine.js no cliente).
- Zero serialização do array dos 100 itens via `@js(...)` em views Livewire (usado módulo JS estático `resources/js/gift-catalog.js`).
- Feedbacks de ação exclusivamente via toast global (`$this->dispatch('toast', message: ...)`).

---

## 11. Plano de Testes Automatizados

Manter os testes organizados por módulo em:
- `tests/Feature/Gifts/WalletTest.php`
- `tests/Feature/Gifts/PublicGiftCheckoutTest.php`

*(Nunca criar um arquivo de teste separado por spec.)*

Cobertura obrigatória na implementação:

1. **Integridade do catálogo (`resources/data/gift-catalog.json` + `App\Support\GiftCatalog`):**
   - Contém exatamente `100` itens.
   - Todos os `slug` são únicos, em *kebab-case* ASCII sem extensão duplicada.
   - Todas as `category` pertencem a `GiftItem::CATEGORIES` e todos os `image_type` pertencem às 8 chaves válidas.
   - Todos os `suggested_price` são numéricos `>= 10` e `<= 100000`.
   - `GiftCatalog::imageUrl()` e `GiftCatalog::isAllowedImageUrl()` respeitam `config('gifts.gallery_base_url')` e rejeitam URLs fora da allowlist.
2. **Segurança e validação em `GiftItemModal`:**
   - Rejeita qualquer link externo arbitrário (ex.: `https://loja-externa.com/foto.jpg`).
   - Aceita `null` (sem foto) e aceita exatamente uma URL oficial da galeria R2.
   - Edição de presente legado que tinha URL externa no banco exige trocar por foto oficial ou limpar para `null` ao salvar.
3. **Acesso e lote em `GiftCatalogModal`:**
   - Retorna `403` para Fornecedor e Admin; acessível apenas por Noivos.
   - Bloqueia salvamento em lote se o casal ainda não confirmou ciência da taxa (`feeAcknowledgedCheckbox`).
   - Permite adicionar vários presentes prontos de uma só vez (inclusive com `base_price` e `quota_total` customizados), gravando a `image_url` oficial do R2 e ignorando qualquer título/categoria forjado pelo cliente.
   - Rejeita slugs inexistentes no catálogo.
   - Marca corretamente itens já existentes na lista do casal.
4. **Painel do casal (`CoupleGiftsWallet`) e página pública (`PublicWeddingGifts`):**
   - Exibe botão **"Presentes Prontos"** e miniatura da foto nos cards cadastrados (com fallback quando sem foto).
   - Suporta e filtra corretamente a nova 6ª categoria **`Divertidos`** (`divertidos`) na página pública dos convidados.
5. **Regressão de queries (`DB::listen()`) e guarda lexical (Spec 23):**
   - Zero queries adicionais ao carregar a tela `/presentes` por causa do catálogo estático.
   - Ausência de termos técnicos proibidos nos textos visíveis dos novos modais e telas.

---

## 12. Critérios de Aceite

- [ ] `config/gifts.php` e `.env.example` configuram `GIFT_GALLERY_BASE_URL` sem chamadas a `env()` fora de `config/`.
- [ ] `resources/data/gift-catalog.json` contém exatamente os 100 presentes brasileiros da Seção 9, com slugs únicos e metadados validados.
- [ ] `App\Support\GiftCatalog` implementado sem propriedades estáticas mutáveis (Octane-safe).
- [ ] `resources/js/gift-catalog.js` empacotado via Vite e importado em `resources/js/app.js` (sem `@js(...)` gigante nas views Livewire).
- [ ] `GiftItem::CATEGORY_DIVERTIDOS` (`'Divertidos'`) adicionado às categorias públicas (total de 6 categorias).
- [ ] `GiftCatalogModal` registrado em `ModalHost::ALLOWED_MODALS` como `'gifts.catalog-picker'`, restrito a Noivos, com busca sem acentos, filtros dos 8 tipos visuais, paginação *"Mostrar mais"* (12 em 12), selo *"Já na sua lista"*, seleção múltipla com edição de valor/cotas e trava de ciência da taxa.
- [ ] `GiftItemModal` sem campo de link externo livre e sem upload, com seletor visual da galeria oficial, preview + *Remover foto*, preenchimento assistido não destrutivo, validação allowlist server-side e tratamento amigável para registros legados.
- [ ] `CoupleGiftsWallet` exibe miniatura da foto nos cards (com fallback) e botão *"Presentes Prontos"* no cabeçalho e no estado vazio.
- [ ] `PublicWeddingGifts` exibe e filtra a categoria *"Divertidos"* e possui fallback visual elegante caso uma imagem falhe.
- [ ] `/termos` (e revisão de `/privacidade`) alinhados ao uso exclusivo da galeria oficial de imagens.
- [ ] Zero termos técnicos expostos ao usuário (Spec 23) e todos os testes de `WalletTest.php` e `PublicGiftCheckoutTest.php` passando junto com `pint --test` e `npm run build`.
- [ ] Após implementação e validação, atualizar o status no cabeçalho e mover esta spec para `docs/specs/arquivadas/`.
