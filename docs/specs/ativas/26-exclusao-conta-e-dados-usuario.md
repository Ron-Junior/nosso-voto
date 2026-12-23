# Spec 26 — Exclusão de Conta e Dados pelo Usuário (Autoatendimento)

- **Status:** Pronta para implementação (`ativas`)
- **Dependências:** [01-autenticacao-perfis-e-design-system](../arquivadas/01-autenticacao-perfis-e-design-system.md), [08-lista-de-presentes-taxas-e-carteira-pix](../arquivadas/08-lista-de-presentes-taxas-e-carteira-pix.md), [17-fornecedor-verificado-instagram-e-checkout](../arquivadas/17-fornecedor-verificado-instagram-e-checkout.md), [22-isolamento-modulo-admin-e-navegacao](../arquivadas/22-isolamento-modulo-admin-e-navegacao.md), [23-linguagem-simples-sem-termos-tecnicos](../arquivadas/23-linguagem-simples-sem-termos-tecnicos.md), [24-instagram-login-unificado-meta](../arquivadas/24-instagram-login-unificado-meta.md), [25-paginas-publicas-privacidade-termos-exclusao](../arquivadas/25-paginas-publicas-privacidade-termos-exclusao.md)

## 1. Objetivo & Contexto

Complementar a página pública de instruções ([Spec 25](../arquivadas/25-paginas-publicas-privacidade-termos-exclusao.md)) com uma **tela autenticada de autoatendimento** (`GET /conta/excluir-dados`, nome `account.data-deletion`) para que **Noivos** e **Fornecedores** possam gerenciar e excluir seus dados diretamente no **Nosso Voto**, atendendo à **LGPD** e à revisão da **Meta (App Review)**.

### Escopo por Perfil
- **Fornecedores (`vendor`):** duas opções na mesma tela:
  1. **Remover apenas dados do Instagram:** desconecta a conta do Instagram e apaga todas as fotos importadas em `vendor_portfolio_items`, preservando a conta e eventual assinatura/isenção no Nosso Voto.
  2. **Excluir permanentemente a conta e todos os dados:** remove explicitamente o `VendorProfile` (com toda a cascata associada) e o `User`, sem deixar perfil órfão na Vitrine.
- **Noivos (`couple`):** exclusão permanente da conta e de todos os dados de planejamento, protegida por **trava financeira** caso exista saldo disponível para resgate (`> R$ 0,00`) ou saque Pix pendente/em andamento na Carteira de Presentes.
- **Administradores (`admin`):** acesso bloqueado com `403 Forbidden`, prevenindo autoexclusão acidental (Spec 22).

---

## 2. Modelagem de Banco de Dados & Integridade Referencial

**Zero migrations e zero alterações de schema.**

Comportamento exato das *foreign keys* existentes que rege a implementação:
- **`vendor_profiles.user_id` (`nullOnDelete()`):** excluir apenas o registro `users` deixaria o `VendorProfile` **órfão e ainda visível na Vitrine**, mantendo `instagram_user_id` e `instagram_access_token`. Por isso, `AccountDeletionService` **deve** deletar explicitamente cada `VendorProfile` dentro da transação antes de chamar `$user->delete()`.
- **Cascata ao deletar `VendorProfile` (`cascadeOnDelete()`):** remove automaticamente `vendor_portfolio_items`, `vendor_service_regions`, `vendor_regional_highlights`, `vendor_blocked_dates`, `banner_submissions`, `vendor_fee_exemptions`, `vendor_contact_clicks` e `vendor_verification_orders`.
- **`wedding_vendors.vendor_profile_id` (`nullOnDelete()`):** excluir um fornecedor **preserva intacto** o orçamento e os contratos dos casais que tinham aquele fornecedor vinculado (apenas desvincula o ID).
- **`weddings.user_id` (`cascadeOnDelete()`):** excluir o `User` de um casal remove em cascata `weddings`, `wedding_vendors`, `pinterest_inspirations`, `wedding_checklist_items`, `wedding_events`, `gift_items`, `gift_purchases` e `wallet_withdrawals`.

---

## 3. Serviço de Domínio (`App\Services\AccountDeletionService`)

Classe *stateless* (compatível com **Laravel Octane**):

### 3.1. `blockingReason(User $user): ?string`
- Se `$user->isAdmin()` → bloqueado (`abort(403)` na camada HTTP/Livewire).
- Se `$user->isCouple()` e possuir `wedding`:
  - Verificar se existe **saldo disponível `> 0`** na Carteira de Presentes (usando a mesma regra/fonte de verdade de cálculo do módulo de Presentes) **ou** algum `WalletWithdrawal` com status pendente/em andamento (diferente de concluído, rejeitado ou cancelado).
  - Caso positivo, retornar mensagem clara em linguagem simples (Spec 23) orientando a concluir o resgate via Pix em `/presentes` antes de excluir a conta.
- Caso contrário, retornar `null`.

### 3.2. `removeVendorInstagramData(User $user): array{deleted_items: int}`
- Exige `$user->isVendor()`.
- Executar em `DB::transaction()`:
  1. Iterar sobre os perfis do fornecedor (`$user->vendorProfiles()->get()`).
  2. Chamar `InstagramSyncService::disconnectProfile($profile)` (limpando `instagram_user_id`, `instagram_client_business_id`, `instagram_access_token`, `instagram_token_expires_at`, `instagram_verified_at` e `instagram_verified_username`).
  3. Remover todas as fotos/vídeos importados (`$profile->portfolioItems()->delete()`).
  4. Limpar cache pendente de importação (`Cache::forget(SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id))`).
- Preservar `User`, `VendorProfile` e eventual assinatura/isenção do Perfil Verificado.

### 3.3. `deleteAccount(User $user): void`
- Bloquear `admin` (`AuthorizationException` / `403`).
- Validar `blockingReason($user) === null` (lançando exceção de domínio com mensagem amigável se houver saldo ou saque pendente).
- Executar em `DB::transaction()`:
  1. Carregar todos os `VendorProfile` do usuário, limpar `Cache::forget(SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id))` e executar `$profile->delete()` em cada um (garantindo zero perfis órfãos na Vitrine e liberação imediata de `instagram_user_id`).
  2. Executar `$user->delete()` (cascateando `wedding` e demais registros).

---

## 4. Rota, Componente Livewire 4 & Interface

### Rota (`routes/web.php`)
Dentro do grupo `middleware('auth')`:
```php
Route::get('/conta/excluir-dados', DeleteAccountData::class)->name('account.data-deletion');
```

### Componente Livewire (`App\Livewire\Account\DeleteAccountData`)
- `mount()` e todas as *actions* validam `abort_if($user === null || $user->isAdmin(), 403)`.
- **Propriedades `public` mínimas:**
  - `public string $password = ''`
  - `public bool $confirmDeletion = false`
  - Nunca armazenar Eloquent `Model` ou `Collection` em propriedades `public`.
- **`#[Computed]`:**
  - `summary()`: contagens resumidas do que será removido conforme o perfil (Noivos: casamento, fornecedores registrados, inspirações, itens do checklist e compromissos; Fornecedor: perfil na Vitrine, fotos importadas e se o Instagram está conectado).
  - `blockingReason()`: resultado de `AccountDeletionService::blockingReason($user)`.
- **Action `removeInstagramData()` (Fornecedor):**
  - Acionada com confirmação via `wire:confirm` na interface.
  - Chama `AccountDeletionService::removeVendorInstagramData($user)`, limpa caches computados (`unset($this->summary)`) e dispara toast global:
    > `"Sua conexão e as fotos importadas do Instagram foram removidas com sucesso."`
- **Action `deleteAccount()` (Noivos e Fornecedores):**
  - Valida:
    - `confirmDeletion` marcado (`accepted`);
    - `password` conferindo com a senha atual (`current_password`).
  - Revalida `blockingReason($user)` antes de prosseguir.
  - Chama `AccountDeletionService::deleteAccount($user)`.
  - Executa `Auth::logout()`, `session()->invalidate()` e `session()->regenerateToken()`.
  - Redireciona para `route('home')` com `with('status', 'Sua conta e seus dados foram excluídos com sucesso.')`.

### View (`resources/views/livewire/account/delete-account-data.blade.php`)
- Layout `layouts::app`, paleta **Terracota & Areia** (`#FBF9F7`, `#FFFFFF`, `#EAE0DA`, `#C25E38`, `#2C2523`, `#6E625F`), *mobile-first* com alvos de toque `min-h-[44px]`/`min-h-[48px]`.
- **Bloco 1 (apenas para Fornecedores com Instagram conectado ou fotos importadas):**
  - Card *"Remover apenas dados do Instagram"* explicando que a conexão oficial e as fotos importadas serão apagadas, mantendo a conta e a assinatura no Nosso Voto.
  - Botão com `wire:confirm` para confirmar a remoção parcial.
- **Bloco 2 (Noivos e Fornecedores):**
  - Card *"Excluir conta e todos os dados permanentemente"* com resumo claro dos dados que serão apagados.
  - Se `blockingReason` estiver presente (Noivos com saldo disponível ou saque Pix pendente): exibir alerta orientativo com atalho para `route('gifts.index')` e desabilitar a confirmação de exclusão.
  - Checkbox de ciência de que a exclusão é permanente e não pode ser desfeita.
  - Campo de senha atual + botão de exclusão definitiva.
- **Conformidade com Spec 23 (Linguagem Simples):** zero termos técnicos proibidos (`OAuth`, `Token`, `Webhook`, `API`, `URL`, `PWA`, `Moodboard`, `Paywall`, `Cascade`, `Foreign Key`, etc.).

### Navegação (`resources/views/layouts/app.blade.php`)
- Para **Noivos** e **Fornecedores** (nunca para **Admin**):
  - Adicionar link discreto **"Excluir meus dados"** (`route('account.data-deletion')`) no rodapé da *sidebar* desktop, logo acima de *Sair da Conta*.
  - No cabeçalho mobile, incluir link discreto acessível junto ao botão *Sair* (sem poluir a *bottom nav* fixa).

---

## 5. Plano de Testes Automatizados (por Módulo de Domínio)

### Novo arquivo: `tests/Feature/Account/AccountDeletionTest.php`
1. Visitante anônimo em `GET /conta/excluir-dados` é redirecionado para `/login`.
2. Usuário `admin` recebe `403 Forbidden` em `/conta/excluir-dados` e não visualiza o link no layout.
3. **Noivos (exclusão completa):** senha válida + checkbox marcado remove `user`, `wedding`, `wedding_vendors`, `pinterest_inspirations`, `wedding_checklist_items` e `wedding_events`, faz logout, invalida a sessão e redireciona para `/` com toast/status de confirmação.
4. **Trava financeira (Noivos):** casal com saldo disponível `> 0` na Carteira de Presentes **ou** com saque Pix pendente é impedido de excluir a conta, mantendo todos os dados intactos e exibindo a orientação com link para `/presentes`.
5. **Fornecedor (exclusão completa):** remove `user`, `vendor_profile`, `vendor_portfolio_items`, `instagram_user_id` e `instagram_access_token` (perfil deixa de aparecer em `/vitrine`), preservando `wedding_vendors` dos casais que tinham aquele fornecedor (`vendor_profile_id` passa a `null` e o registro no orçamento do casal permanece intacto).
6. **Fornecedor (remoção parcial do Instagram):** *Remover dados do Instagram* limpa todas as credenciais do Instagram + apaga `vendor_portfolio_items`, preservando `user`, `vendor_profile` e assinatura/isenção do Perfil Verificado.
7. **Validações de segurança:** senha incorreta ou checkbox desmarcado impedem a exclusão da conta.

### Atualização: `tests/Feature/Ui/UserFacingLanguageTest.php`
- Incluir `/conta/excluir-dados` (autenticado como **Noivos** e como **Fornecedor**) na varredura da guarda lexical da Spec 23.

---

## 6. Critérios de Aceite

- [ ] `AccountDeletionService` criado com `blockingReason()`, `removeVendorInstagramData()` e `deleteAccount()` (sem deixar `VendorProfile` órfão na Vitrine).
- [ ] Rota `account.data-deletion` (`/conta/excluir-dados`) e componente Livewire `DeleteAccountData` criados com bloqueio `403` para `admin`.
- [ ] Fornecedor consegue remover apenas os dados do Instagram (conexão + fotos) mantendo a conta e assinatura, **ou** excluir a conta inteira.
- [ ] Noivos ficam bloqueados de excluir a conta enquanto houver saldo disponível ou saque Pix pendente na Carteira de Presentes.
- [ ] Exclusão definitiva exige checkbox de ciência + senha atual válida, faz logout e invalida a sessão.
- [ ] Link discreto *"Excluir meus dados"* exibido em `layouts/app.blade.php` apenas para Noivos e Fornecedores (nunca Admin).
- [ ] 100% de conformidade com a linguagem simples da Spec 23 (validado em `UserFacingLanguageTest`).
- [ ] `tests/Feature/Account/AccountDeletionTest.php` criado e passando.
- [ ] `docker compose exec -T app php artisan test` e `docker compose exec -T app ./vendor/bin/pint --test` passando sem falhas.
- [ ] Spec movida de `docs/specs/ativas/` para `docs/specs/arquivadas/` e status atualizado em `docs/specs/README.md`.
