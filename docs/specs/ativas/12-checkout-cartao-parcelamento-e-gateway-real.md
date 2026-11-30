# Spec 12 — Checkout de Cartão com Parcelamento (Juros ao Comprador) e Gateway Real

- **Status:** Ativa
- **Dependências:** [08-lista-de-presentes-taxas-e-carteira-pix](../arquivadas/08-lista-de-presentes-taxas-e-carteira-pix.md)

## 1. Objetivo
Implementar o checkout completo de **Cartão de Crédito com parcelamento (1x a 12x, juros repassados ao comprador a partir de 2x)** e a integração real com o **Mercado Pago (Checkout Bricks + Payments API)** para Cartão e Pix na página pública `/casamento/{slug}`, mantendo o driver `simulated` para testes locais, garantindo conformidade **PCI-DSS** (tokenização no navegador) e preservando a **privacidade no painel dos noivos** (que exibe apenas o valor recebido e a mensagem do convidado, nunca forma de pagamento ou número de parcelas).

## 2. Modelagem de Banco (PostgreSQL 18)

### Alterações em `gift_purchases`
- `installments` (`unsignedTinyInteger`, default `1`) — quantidade de parcelas escolhida (`1` a `12`)
- `installment_amount` (`decimal(10,2)`, `nullable`) — valor unitário de cada parcela paga pelo convidado
- `installment_interest_amount` (`decimal(10,2)`, default `0`) — juros do parcelamento pagos pelo convidado (`0` em Pix e `1x`)
- `buyer_total_amount` (`decimal(10,2)`) — valor total efetivamente pago pelo convidado (`gross_amount + installment_interest_amount`)
- `card_brand` (`string(32)`, `nullable`) — bandeira retornada pelo gateway (`visa`, `master`, `elo`, etc.)
- `card_last_four` (`string(4)`, `nullable`) — últimos 4 dígitos para recibo do convidado (PCI-safe)
- `gateway_status` (`string(40)`, `nullable`) — status bruto do gateway (`approved`, `in_process`, `rejected`, `pending`)
- `gateway_status_detail` (`string(100)`, `nullable`) — detalhe/motivo de recusa para tradução amigável ao convidado
- `pix_qr_code` (`text`, `nullable`) — código Pix Copia e Cola gerado pelo gateway
- `pix_qr_code_base64` (`text`, `nullable`) — imagem do QR Code Pix em base64 para exibição direta
- `status` (`string(20)`, default `'pending'`) — passar a aceitar `'pending' | 'paid' | 'failed'` (compras recusadas não consomem cota nem creditam carteira)

### Alterações em `platform_settings`
- `gift_card_max_installments` (`unsignedTinyInteger`, default `12`) — teto global de parcelas (`1` a `12`)
- `gift_card_min_installment_amount` (`decimal(10,2)`, default `20.00`) — valor mínimo por parcela
- `gift_card_simulated_monthly_interest_percent` (`decimal(5,2)`, default `2.99`) — taxa de juros mensal para simulação local no driver `simulated`

## 3. Regras de Negócio
1. **Parcelamento com Juros Repassados ao Comprador:**
   - **Pix e Cartão em 1x:** sempre sem juros (`installments = 1`, `installment_interest_amount = 0`, `buyer_total_amount = gross_amount = base_price`).
   - **Cartão em 2x até `gift_card_max_installments`:** respeita o valor mínimo de parcela (`gift_card_min_installment_amount`), aplicando os juros do parcelamento integralmente ao convidado (`buyer_total_amount > gross_amount`).
   - **Proteção da Margem e Taxa da Plataforma:** `platform_fee_amount` e `net_couple_amount` continuam calculados exclusivamente sobre `base_price` (`gross_amount`). Os juros do parcelamento ficam com a operadora/gateway e nunca reduzem o valor líquido dos noivos nem exibem qualquer referência à taxa da plataforma para o convidado.
2. **Invisibilidade da Taxa da Plataforma para o Convidado:**
   - Em `/casamento/{slug}` (vitrine, seletor de parcelas, Brick de cartão e recibo de confirmação), o convidado nunca vê a taxa da plataforma (`platform_gift_fee_percent`), apenas o valor do presente e, quando escolher `2x+`, as parcelas e o total do cartão.
3. **Privacidade no Painel dos Noivos (`/presentes`):**
   - No mural de recados e presentes recebidos em `/presentes`, o casal visualiza **apenas** quem enviou, o presente escolhido, o valor recebido (com a transparência da taxa automática) e a mensagem deixada pelos convidados.
   - **Nunca** exibir para os noivos a forma de pagamento (`Pix` ou `Cartão de Crédito`), quantidade de parcelas, bandeira ou últimos dígitos do cartão.
4. **Segurança PCI-DSS (Tokenização Client-Side):**
   - Número completo do cartão, validade e CVV nunca são enviados via `wire:model` nem armazenados no backend Laravel ou no PostgreSQL.
   - O navegador tokeniza os dados direto com o SDK do gateway (**Mercado Pago Card Payment Brick** em produção, ou token efêmero client-side no modo `simulated`) e envia ao servidor apenas `card_token`, `installments`, `payment_method_id`, `issuer_id` e identificação (`email`, `cpf` do pagador para antifraude).
5. **Ciclo de Vida e Idempotência:**
   - Pagamento aprovado imediatamente (`approved`) confirma a compra na hora via `GiftWalletService::confirmPurchase()` (com `lockForUpdate()`).
   - Pagamento em análise (`in_process`) permanece `pending` aguardando confirmação assíncrona via webhook.
   - Pagamento recusado (`rejected`) marca a tentativa como `failed`, grava `gateway_status` e `gateway_status_detail`, exibe mensagem traduzida ao convidado e permite tentar novamente ou trocar para Pix sem perder nome e recado preenchidos.

## 4. Arquitetura de Gateway (`App\Services\Payments`)
- Contrato `PaymentGatewayInterface` com métodos para cálculo/consulta de parcelas, criação de pagamento por cartão tokenizado, criação de pagamento Pix (QR Code + Copia e Cola) e consulta oficial de status por ID no webhook.
- Implementação **`MercadoPagoPaymentGateway`** (`GIFTS_GATEWAY_DRIVER=mercadopago`):
  - Integração HTTP via `Http::withToken(...)` com `/v1/payments` e header `X-Idempotency-Key`.
  - Envio de `transaction_amount = base_price` e `installments` para cobrança com juros ao comprador configurada na conta Mercado Pago.
  - Consulta oficial `GET /v1/payments/{id}` no `PaymentWebhookController` e validação de assinatura `x-signature` quando `MERCADOPAGO_WEBHOOK_SECRET` estiver configurado.
- Implementação **`SimulatedPaymentGateway`** (`GIFTS_GATEWAY_DRIVER=simulated`):
  - Calcula parcelas de `1x` até o máximo elegível usando Tabela Price com `gift_card_simulated_monthly_interest_percent` a partir de `2x`.
  - Permite simular cenários de **Aprovado**, **Em análise (`in_process`)** e **Recusado (`rejected`)** em testes e ambiente local.
- Variáveis em `config/services.php` e `.env.example`: `GIFTS_GATEWAY_DRIVER`, `MERCADOPAGO_PUBLIC_KEY`, `MERCADOPAGO_ACCESS_TOKEN`, `MERCADOPAGO_WEBHOOK_SECRET`.

## 5. Interface & Rotas (Livewire 4)
- `/casamento/{slug}` (`PublicWeddingGifts`):
  - Para pagamento em **Cartão de Crédito**, solicita e-mail e CPF do comprador (para antifraude) e carrega o **Mercado Pago Card Payment Brick** (no driver `mercadopago`) ou o seletor de parcelas + cartão de demonstração client-side (no driver `simulated`), com tema alinhado à paleta Terracota & Areia (`#C25E38`, `#FBF9F7`, `#2C2523`).
  - Para pagamento em **Pix**, exibe QR Code visual (`pix_qr_code_base64` ou fallback) e botão **Copiar Código Pix** (`pix_qr_code`).
- `/admin/configuracoes` (`PlatformSettings`): novos campos para configurar `gift_card_max_installments`, `gift_card_min_installment_amount` e `gift_card_simulated_monthly_interest_percent`.

## 6. Critérios de Aceite
- [ ] Pix e Cartão `1x` cobram exatamente `base_price` (`installment_interest_amount = 0`, `buyer_total_amount = gross_amount`), sem exibir taxa da plataforma ao convidado.
- [ ] Cartão em `2x` a `12x` respeita o limite máximo e parcela mínima configurados, aplica juros do parcelamento ao convidado (`buyer_total_amount > gross_amount`) e mantém `platform_fee_amount` e `net_couple_amount` calculados sobre `base_price`.
- [ ] Nenhum dado completo de cartão (PAN, CVV, validade) trafega ao backend ou é salvo no banco (apenas token, bandeira e últimos 4 dígitos).
- [ ] `MercadoPagoPaymentGateway` coberto por testes com `Http::fake()` para aprovação imediata, análise assíncrona (`in_process` → webhook `approved`), recusa (`rejected` → `failed` sem consumir cota) e Pix com QR Code.
- [ ] Painel `/presentes` exibe apenas valor recebido e mensagem dos convidados, sem expor forma de pagamento nem número de parcelas.
