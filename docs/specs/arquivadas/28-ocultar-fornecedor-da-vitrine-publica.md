# Spec 28 — Ocultar Fornecedor da Vitrine Pública (`is_hidden_from_directory`)

- **Status:** Implementada (`arquivadas`)
- **Dependências:** [06-vitrine-regional-destaque-randomico-e-banner-ciclos](../arquivadas/06-vitrine-regional-destaque-randomico-e-banner-ciclos.md), [14-vitrine-por-regioes-multiplas-e-destaque-por-praca](../arquivadas/14-vitrine-por-regioes-multiplas-e-destaque-por-praca.md), [18-isencao-taxas-fornecedores-admin](../arquivadas/18-isencao-taxas-fornecedores-admin.md), [22-isolamento-modulo-admin-e-navegacao](../arquivadas/22-isolamento-modulo-admin-e-navegacao.md), [23-linguagem-simples-sem-termos-tecnicos](../arquivadas/23-linguagem-simples-sem-termos-tecnicos.md)

## 1. Objetivo & Contexto

Permitir que o **Administrador** oculte um perfil de fornecedor da listagem pública `/vitrine` e dos banners regionais — ideal para **contas de teste/revisão** (como a conta de análise da Meta exigida por 1 ano) ou **perfis em moderação** — **sem** quebrar o acesso pelo link direto `/vitrine/{slug}` (ex.: botão *Ver Perfil na Vitrine* dentro do painel do próprio fornecedor).

---

## 2. Modelagem de Banco de Dados

### Migration `2026_12_27_000001_add_is_hidden_from_directory_to_vendor_profiles_table.php`
- Coluna `is_hidden_from_directory` (`boolean`, `default(false)`, `index()`) em `vendor_profiles`, logo após `serves_nationwide`.

### Model & Factory
- `app/Models/VendorProfile.php`:
  - `is_hidden_from_directory` em `#[Fillable]`, default `false` no evento `creating` e cast `boolean`.
  - Novo scope `scopeVisibleInDirectory(Builder $query)` filtrando `vendor_profiles.is_hidden_from_directory = false`.
- `database/factories/VendorProfileFactory.php`:
  - Default `'is_hidden_from_directory' => false` e state `hiddenFromDirectory()`.

---

## 3. Regras de Negócio

1. **Listagem e busca em `/vitrine`:** `VendorShowcase::vendors()` aplica `->visibleInDirectory()`, impedindo que perfis ocultos apareçam sem filtro, por região, por categoria ou por busca textual.
2. **Banners da Vitrine:** `VendorShowcase::activeBannerSubmissions()` filtra `whereHas('vendorProfile', fn ($q) => $q->visibleInDirectory())`.
3. **Link direto preservado:** `VendorShowcase::mount(?string $slug)` e `VendorDetailModal` **não** aplicam o filtro, mantendo `/vitrine/{slug}` acessível para revisão, visualização do próprio fornecedor e vínculos existentes.
4. **Controle exclusivo do Admin (`/admin/fornecedores`):**
   - `VendorFeeExemptions::toggleDirectoryVisibility(int $vendorProfileId)` restrito a `admin` (`403` para `couple` e `vendor`).
   - Filtro `Ocultos na Vitrine` (`statusFilter = 'hidden'`), badge `Oculto na Vitrine` e botão `Ocultar da Vitrine` / `Exibir na Vitrine` em linguagem simples (Spec 23) com `min-h-[44px]`.
   - Feedback exclusivamente via toast global (`$this->dispatch('toast', message: ...)`).

---

## 4. Conformidade com Privacidade e Termos de Uso

- `config/legal.php` e `app/Http/Controllers/LegalPageController.php`: data de última atualização revisada para `27/12/2026`.
- `resources/views/legal/terms.blade.php` (Seção 6): atualizada para mencionar em linguagem simples a possibilidade de ocultar temporariamente perfis da listagem pública da Vitrine para moderação, segurança ou contas de teste.

---

## 5. Testes Automatizados

- `tests/Feature/Showcase/VendorShowcaseTest.php`: `test_hidden_from_directory_vendor_is_excluded_from_showcase_and_banners_but_accessible_by_direct_slug`.
- `tests/Feature/Admin/VendorFeeExemptionsTest.php`: `test_admin_can_toggle_vendor_directory_visibility_and_filter_hidden_profiles`.

---

## 6. Critérios de Aceite

- [x] Migration `is_hidden_from_directory` criada e aplicada via Docker.
- [x] `VendorProfile` (fillable, cast, default, `scopeVisibleInDirectory`) e `VendorProfileFactory` (`hiddenFromDirectory`) atualizados.
- [x] `VendorShowcase` oculta perfis marcados na listagem e nos banners, preservando `/vitrine/{slug}`.
- [x] `/admin/fornecedores` permite filtrar, visualizar badge e alternar visibilidade com `403` para não-admin e linguagem simples (Spec 23).
- [x] Termos de Uso (`/termos`), `docs/DOCUMENTACAO_GERAL.md` e `docs/specs/README.md` atualizados.
- [x] Testes automatizados e Pint passando sem falhas.
