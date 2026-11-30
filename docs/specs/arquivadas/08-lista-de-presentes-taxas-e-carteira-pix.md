# Spec 08 — Lista de Presentes em Dinheiro, Taxas e Carteira Pix

- **Status:** Concluída / Arquivada
- **Dependências:** [02-noivos-orcamento-e-contratos-autonomos](../arquivadas/02-noivos-orcamento-e-contratos-autonomos.md)

## 1. Objetivo
Implementar o motor principal de receita rápida do **Nosso Voto**: a **Lista de Presentes convertida em dinheiro**, com taxa da plataforma descontada automaticamente dos noivos (sem repasse e totalmente invisível ao convidado), comunicação transparente e ciência explícita dos noivos sobre a taxa, checkout elegante para os convidados (Pix e Cartão) e carteira virtual para resgate via **Chave Pix**.

## 2. Modelagem de Banco (PostgreSQL 18)
### Alterações em `weddings`
- `gift_fee_mode` (`string`, default `'absorb'`) — modo fixo `'absorb'` (taxa sempre descontada automaticamente, sem repasse ao convidado)
- `gift_fee_acknowledged_at` (`timestamp`, `nullable`) — registro de ciência explícita dos noivos sobre a taxa automática
- `pix_key_type` (`string`, default `'cpf'`) — `'cpf' | 'email' | 'phone' | 'random'`
- `pix_key` (`string`, `nullable`)
- `wallet_balance_available` (`decimal(12,2)`, default `0`)
- `wallet_total_received` (`decimal(12,2)`, default `0`)
- `wallet_total_withdrawn` (`decimal(12,2)`, default `0`)

### Tabela `gift_items`
- `id`, `wedding_id` (FK `weddings`, cascade)
- `title` (`string`), `description` (`text`, `nullable`), `category` (`string`, `nullable`), `image_url` (`text`, `nullable`)
- `base_price` (`decimal(10,2)`)
- `quota_total` (`integer`, default `1`), `quota_sold` (`integer`, default `0`)
- `is_active` (`boolean`, default `true`)

### Tabela `gift_purchases`
- `id`, `wedding_id` (FK), `gift_item_id` (FK)
- `guest_name`, `guest_email` (`nullable`), `guest_message` (`text`, `nullable`)
- `payment_method` (`string` — `'pix' | 'credit_card'`)
- `gross_amount`, `platform_fee_amount`, `net_couple_amount` (`decimal(10,2)`)
- `fee_percent_snapshot` (`decimal(5,2)`), `fee_mode_snapshot` (`string`, default `'absorb'`)
- `gateway_provider` (`string`, default `'asaas'`) — `'asaas' | 'mercadopago'`
- `gateway_transaction_id` (`string`, `nullable`)
- `status` (`string`, default `'pending'`) — `'pending' | 'paid'`
- `paid_at` (`timestamp`, `nullable`)

### Tabela `wallet_withdrawals`
- `id`, `wedding_id` (FK)
- `amount` (`decimal(12,2)`), `pix_key_type` (`string`), `pix_key` (`string`)
- `status` (`string`, default `'requested'`) — `'requested' | 'approved_paid'`
- `requested_at` (`timestamp`), `processed_at` (`timestamp`, `nullable`)

## 3. Regras de Negócio
1. **Cálculo Exato da Taxa Automática (`platform_gift_fee_percent`, ex: `4.99%`):**
   - Regra única de absorção automática (`absorb`), sem opção de repasse ao convidado:
     - `gross_amount = round(base_price, 2)` (único valor exibido e cobrado do convidado, sem qualquer menção ou linha de taxa no checkout)
     - `platform_fee_amount = round(gross_amount * (fee_percent / 100), 2)` (retido automaticamente pela plataforma)
     - `net_couple_amount = round(gross_amount - platform_fee_amount, 2)` (creditado na carteira Pix dos noivos)
     - Cada compra registra `fee_percent_snapshot` e `fee_mode_snapshot = 'absorb'` para auditoria histórica da taxa aplicada.
2. **Invisibilidade ao Convidado & Ciência Explícita dos Noivos:**
   - O convidado (`/casamento/{slug}`) nunca vê taxa, percentual ou repasse em nenhuma etapa (vitrine, checkout Pix/Cartão ou confirmação de pagamento).
   - Os noivos (`/presentes`) devem estar cientes da taxa vigente via card fixo de transparência, aceite único registrado em `gift_fee_acknowledged_at` antes do primeiro cadastro de presente, simulação ao vivo do valor líquido ao criar/editar cada presente e detalhamento bruto/taxa/líquido no extrato de recebimentos. No mural do casal, exibem-se apenas o valor recebido e a mensagem deixada pelos convidados (nunca a forma de pagamento ou número de parcelas).
3. **Transação Segura (PostgreSQL Locks):**
   - Confirmação de compra (via checkout / webhook do gateway) executa em `DB::transaction` com `lockForUpdate()` no `Wedding`, no `GiftItem` e na `GiftPurchase`, impedindo venda acima de `quota_total` e creditando `wallet_balance_available` e `wallet_total_received` de forma idempotente.
4. **Resgate via Chave Pix:**
   - Casal cadastra sua chave Pix e solicita saque de até `wallet_balance_available`, decrementando saldo disponível e criando registro em `wallet_withdrawals` para liquidação/auditoria.

## 4. Interface & Rotas (Livewire 4)
- `/` (`resources/views/welcome.blade.php` — Landing Page): atualizar os blocos de **Presentes em Dinheiro** e **Para Noivos & Casais**, removendo menções antigas a *"escolha quem paga a taxa"* e *"opção de repassar ou absorver a taxa em 1 clique"*, deixando claro que os convidados pagam o valor exato do presente sem taxas exibidas no checkout e os noivos recebem o valor líquido com resgate via Chave Pix.
- `/presentes` (`CoupleGiftsWallet`): aviso claro e aceite de ciência da taxa automática (`gift_fee_acknowledged_at`), CRUD de presentes/cotas com simulação ao vivo do valor líquido na carteira, mural de recados dos convidados com extrato transparente (bruto, taxa automática e líquido) e formulário de saque Pix.
- `/casamento/{slug}` (`PublicWeddingGifts`): página pública elegante para convidados comprarem presentes com Pix ou Cartão pelo valor exato anunciado (`base_price`, sem exibir taxa) e deixarem mensagem aos noivos.
- Webhook endpoint `/api/v1/webhooks/payments/{provider}` preparado para Asaas / Mercado Pago.

## 5. Critérios de Aceite
- [x] Simulação em `/presentes` e checkout calculam corretamente `gross_amount = base_price`, `platform_fee_amount` e `net_couple_amount` sempre com desconto automático (`absorb`), sem opção de repasse ao convidado.
- [x] Página pública `/casamento/{slug}` (vitrine, checkout e confirmação) nunca exibe taxa, percentual ou repasse ao convidado, enquanto `/presentes` informa claramente a taxa vigente, registra a ciência dos noivos (`gift_fee_acknowledged_at`) e exibe o valor líquido ao vivo.
- [x] Landing Page (`resources/views/welcome.blade.php`) atualizada sem menções a escolha/repasse de taxa ao convidado, alinhada à regra de desconto automático transparente para os noivos.
- [x] Compra confirmada incrementa `quota_sold` e credita exatamente `net_couple_amount` na carteira dos noivos.
- [x] Não é permitido comprar presente esgotado (`quota_sold >= quota_total`) nem solicitar saque maior que `wallet_balance_available`.
- [x] Mensagens deixadas pelos convidados no checkout aparecem no mural do casal em `/presentes`.

