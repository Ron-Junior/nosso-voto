# Spec 25 — Páginas Públicas Institucionais: Privacidade, Termos de Uso e Exclusão de Dados

- **Status:** Implementada (`arquivadas`)
- **Dependências:** [01-autenticacao-perfis-e-design-system](../arquivadas/01-autenticacao-perfis-e-design-system.md), [17-fornecedor-verificado-instagram-e-checkout](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md), [23-linguagem-simples-sem-termos-tecnicos](../arquivadas/23-linguagem-simples-sem-termos-tecnicos.md), [24-instagram-login-unificado-meta](../arquivadas/24-instagram-login-unificado-meta.md)

## 1. Objetivo & Contexto

Para habilitar o modo **Ao Vivo** do aplicativo do **Instagram (Login Unificado — Spec 24)** na Meta e atender à **LGPD (Lei Geral de Proteção de Dados)** no Brasil, o **Nosso Voto** precisa expor 3 páginas públicas acessíveis sem login em HTTPS:

| Página | Rota | Nome da Rota | Finalidade |
| :--- | :--- | :--- | :--- |
| **Política de Privacidade** | `GET /privacidade` | `legal.privacy` | Informar quais dados são coletados, como são usados (incluindo conexão com o Instagram e pagamentos via Mercado Pago) e direitos do titular |
| **Termos de Uso** | `GET /termos` | `legal.terms` | Estabelecer regras de uso para Noivos, Fornecedores, Cerimonialistas e Convidados |
| **Exclusão de Dados** | `GET /exclusao-de-dados` | `legal.data-deletion` | Página pública de instruções de exclusão de dados do usuário (oficialmente aceita pela Meta no App Review, dispensando endpoint `POST` de callback e migrations) |

Princípios desta entrega:
- **Zero queries ao banco de dados:** conteúdo inteiramente estático em Blade, alimentado apenas por `config/legal.php`.
- **Compatível com Laravel Octane & Fly.io (512 MB):** controller *stateless*, sem Livewire e sem estado em memória.
- **Linguagem simples (Spec 23):** textos escritos em português claro, acolhedor e cotidiano, sem nenhum termo técnico proibido.

---

## 2. Modelagem de Banco de Dados

**Zero migrations e zero alterações de schema.** As 3 páginas são puramente SSR em Blade com parâmetros lidos de configuração.

---

## 3. Configuração & Variáveis de Ambiente

### Novo arquivo: `config/legal.php`
```php
<?php

return [
    'contact_email' => env('LEGAL_CONTACT_EMAIL', env('MAIL_FROM_ADDRESS', 'contato@nossovoto.com.br')),
    'entity_name' => env('LEGAL_ENTITY_NAME', env('APP_NAME', 'Nosso Voto')),
    'last_updated' => '23/12/2026',
];
```

### Arquivos de Ambiente
Documentar as variáveis em `.env.example`, `.env.production.example` e `fly.toml`:
```env
LEGAL_CONTACT_EMAIL=contato@nossovoto.com.br
LEGAL_ENTITY_NAME="Nosso Voto"
```

---

## 4. Rotas, Controller & Arquitetura

### `routes/web.php`
Registrar as 3 rotas públicas `GET` **fora** dos grupos `guest` e `auth`, garantindo acesso `200 OK` para visitantes anônimos, usuários autenticados de qualquer perfil (Noivos, Fornecedor e Admin) e validadores automáticos da Meta:

```php
use App\Http\Controllers\LegalPageController;

Route::get('/privacidade', [LegalPageController::class, 'privacy'])->name('legal.privacy');
Route::get('/termos', [LegalPageController::class, 'terms'])->name('legal.terms');
Route::get('/exclusao-de-dados', [LegalPageController::class, 'dataDeletion'])->name('legal.data-deletion');
```

### Novo controller: `app/Http/Controllers/LegalPageController.php`
- Controller *stateless* (compatível com **Laravel Octane**) com 3 métodos: `privacy()`, `terms()` e `dataDeletion()`.
- Compartilha apenas `contactEmail`, `entityName` e `lastUpdated` lidos de `config('legal.*')`.
- **Proibido** consultar banco de dados, sessão autenticada ou serviços externos durante a renderização.

---

## 5. Layout, Conteúdo & Rodapés

### Layout Dedicado: `resources/views/layouts/legal.blade.php`
- Seguir a paleta **Terracota & Areia**:
  - Fundo `#FBF9F7`, card principal de leitura `#FFFFFF`, bordas `#EAE0DA`, links/ações `#C25E38` (`#A84D2B` no hover), texto principal `#2C2523` e texto secundário `#6E625F`.
- **Cabeçalho simples:** marca **Nosso Voto**, navegação rápida entre as 3 páginas (*Privacidade*, *Termos de Uso*, *Exclusão de Dados*) e link de retorno à página inicial (`/`).
- **Área de leitura:** coluna central confortável (`max-w-3xl`), responsiva *mobile-first* com alvos de toque `min-h-[44px]`.
- **Sem Livewire** e **sem estrutura de dashboard** (não usar `layouts::app`).
- **Sem menções promocionais de "Plano 100% Gratuito"** fora do contexto descritivo dos termos de uso.

### Conteúdo das 3 Views Blade (`resources/views/legal/`)

1. **`resources/views/legal/privacy.blade.php` — Política de Privacidade**
   - Quem somos (`$entityName`) e escopo desta política, exibindo `$lastUpdated`.
   - Quais dados são coletados por perfil:
     - **Noivos:** nome, e-mail, cidade/UF, dados de planejamento do casamento, lista de presentes e chave Pix para resgate.
     - **Fornecedores:** nome comercial, e-mail, cidade/UF, regiões e áreas de atuação, canais de contato (WhatsApp/Instagram), agenda e fotos importadas do portfólio.
     - **Cerimonialistas:** acesso colaborativo pelo link exclusivo enviado pelos noivos.
     - **Convidados:** nome, e-mail e mensagem enviada ao presentear o casal.
   - **Uso específico da conexão oficial com o Instagram:** leitura apenas do nome de usuário oficial e das fotos/vídeos publicados para exibição na galeria do portfólio na Vitrine — sem publicação automática, sem alteração de conta e sem acesso a mensagens privadas.
   - **Pagamentos via Mercado Pago:** processamento de Pix e cartão diretamente pelo Mercado Pago, sem armazenamento de número ou código de segurança do cartão no Nosso Voto.
   - Compartilhamento, segurança e armazenamento dos dados.
   - Direitos do titular conforme a LGPD (acesso, correção, desconexão e exclusão) — destacando que o usuário pode excluir sua conta e dados diretamente dentro do aplicativo (`/conta/excluir-dados`, conforme [Spec 26](../ativas/26-exclusao-conta-e-dados-usuario.md)) ou pelo canal oficial de contato (`$contactEmail`).

2. **`resources/views/legal/terms.blade.php` — Termos de Uso**
   - Cadastro, elegibilidade e responsabilidade pelas credenciais de acesso.
   - Regras de uso para **Noivos** (planejamento gratuito do casamento) e para **Fornecedores** (Vitrine gratuita e assinatura mensal opcional do Perfil Verificado).
   - Responsabilidade pelo conteúdo publicado (informações do perfil, fotos importadas do Instagram e mensagens na lista de presentes).
   - Pagamentos, taxas aplicáveis na lista de presentes e resgates via Pix.
   - Suspensão, cancelamento de conta e atualização destes termos.

3. **`resources/views/legal/data-deletion.blade.php` — Exclusão de Dados do Usuário**
   - Integrada à tela de autoatendimento da [Spec 26](../ativas/26-exclusao-conta-e-dados-usuario.md), apresentando o caminho imediato dentro do app como opção principal (sem criar dependência circular: se a rota `account.data-deletion` já estiver registrada via `Route::has('account.data-deletion')`, exibir botão direto para ela):
   - **Opção 1 — Excluir diretamente pela sua conta (imediato):**
     - Acessar a tela de exclusão de dados (`route('account.data-deletion')`, com botão *"Acessar exclusão de dados na minha conta"* que direciona ao login se necessário).
     - Explicar que, por lá, **Fornecedores** podem escolher entre remover apenas a conexão e as fotos do Instagram ou excluir permanentemente a conta inteira, e **Noivos** podem excluir permanentemente a conta e todos os dados de planejamento (desde que não haja saldo ou saque pendente na carteira de presentes).
   - **Opção 2 — Remover acesso pelo Instagram ou Facebook:**
     - Nas configurações de *Aplicativos e sites* da conta do Instagram ou do Facebook, remover o acesso do **Nosso Voto**.
   - **Opção 3 — Se você não consegue acessar sua conta (alternativa por e-mail):**
     - Enviar e-mail para `$contactEmail` informando o e-mail cadastrado no **Nosso Voto** (e, se for fornecedor, o `@` do Instagram conectado).
     - Detalhar o que é removido (dados cadastrais, conexão com o Instagram, fotos importadas do portfólio e informações de planejamento) e o que pode ser retido apenas pelo prazo legal (registros financeiros e fiscais exigidos por lei).
     - Prazo claro de atendimento (até **15 dias corridos**, conforme a LGPD).

### Links nos Rodapés
- **`resources/views/welcome.blade.php`:** adicionar links para `route('legal.privacy')` (*Privacidade*), `route('legal.terms')` (*Termos de Uso*) e `route('legal.data-deletion')` (*Exclusão de Dados*) no rodapé da página inicial.
- **`resources/views/layouts/guest.blade.php`:** adicionar links discretos para as 3 páginas no rodapé de `/login` e `/cadastro`.

### Conformidade Estrita com a Spec 23 (Linguagem Simples)
- **Proibido** em qualquer texto visível das 3 páginas: `OAuth`, `Token`, `Webhook`, `API`, `Graph API`, `URL`, `PWA`, `Moodboard`, `Paywall`, `Feature Flag`, `Slug`, `HTTP 4xx/5xx`, `Beta`, `em segundo plano`, etc.
- **Permitido:** termos cotidianos (`Instagram`, `Facebook`, `Mercado Pago`, `Pix`, `WhatsApp`, `Google Chrome`, `QR Code`, `link`).

---

## 6. Configuração no Meta for Developers

Após o deploy em HTTPS, preencher em **Configurações do app → Básico**:

| Campo na Meta | Valor |
| :--- | :--- |
| **URL da Política de Privacidade** | `https://<seu-dominio>/privacidade` |
| **URL dos Termos de Serviço** | `https://<seu-dominio>/termos` |
| **Exclusão de dados do usuário → URL de instruções de exclusão de dados** | `https://<seu-dominio>/exclusao-de-dados` |

*(No Fly.io padrão: `https://nosso-voto.fly.dev/privacidade`, `https://nosso-voto.fly.dev/termos` e `https://nosso-voto.fly.dev/exclusao-de-dados`.)*

---

## 7. Plano de Testes Automatizados (por Módulo de Domínio)

### Novo arquivo: `tests/Feature/Legal/LegalPagesTest.php`
1. `GET /privacidade`, `GET /termos` e `GET /exclusao-de-dados` retornam `200 OK` para visitantes anônimos e para usuários autenticados (`couple`, `vendor` e `admin`).
2. As 3 páginas exibem `config('legal.contact_email')` e `config('legal.entity_name')` (e o passo a passo de desconexão do Instagram em `/exclusao-de-dados`).
3. **Regressão de queries (`DB::listen()`):** garantir **0 queries** ao banco em cada uma das 3 rotas.
4. Confirmar presença dos links para `/privacidade`, `/termos` e `/exclusao-de-dados` nos rodapés de `/`, `/login` e `/cadastro`.

### Atualização: `tests/Feature/Ui/UserFacingLanguageTest.php`
- Incluir `/privacidade`, `/termos` e `/exclusao-de-dados` na varredura da guarda lexical da Spec 23.

---

## 8. Critérios de Aceite

- [x] `config/legal.php` criado e variáveis `LEGAL_CONTACT_EMAIL` / `LEGAL_ENTITY_NAME` documentadas em `.env.example`, `.env.production.example` e `fly.toml`.
- [x] Rotas públicas `legal.privacy` (`/privacidade`), `legal.terms` (`/termos`) e `legal.data-deletion` (`/exclusao-de-dados`) registradas fora de `auth`/`guest`.
- [x] `LegalPageController` *stateless* criado com **0 queries** ao banco.
- [x] Layout `resources/views/layouts/legal.blade.php` e 3 views em `resources/views/legal/` criadas na paleta Terracota & Areia, *mobile-first* e sem Livewire.
- [x] Links adicionados aos rodapés de `resources/views/welcome.blade.php` e `resources/views/layouts/guest.blade.php`.
- [x] 100% de conformidade com a linguagem simples da Spec 23 (validado em `UserFacingLanguageTest`).
- [x] `tests/Feature/Legal/LegalPagesTest.php` criado e passando (incluindo asserção de 0 queries).
- [x] `docker compose exec -T app php artisan test` e `docker compose exec -T app ./vendor/bin/pint --test` passando sem falhas.
- [x] Spec movida de `docs/specs/ativas/` para `docs/specs/arquivadas/` e status atualizado em `docs/specs/README.md`.
