{{-- Mercado Pago Card Payment Brick (PCI-DSS client-side tokenization) --}}
<div class="space-y-3"
     x-data="{
         brickMounted: false,
         brickError: '',
         publicKey: @js($mercadoPagoPublicKey),
         amount: {{ (float) $selectedGift->base_price }},
         maxInstallments: {{ (int) $maxEligibleInstallments }},
         async initBrick() {
             if (this.brickMounted) return;
             if (!this.publicKey) {
                 this.brickError = 'Pagamento no cartão indisponível no momento. Tente via Pix.';
                 return;
             }
             try {
                 if (!window.MercadoPago) {
                     await new Promise((resolve, reject) => {
                         const script = document.createElement('script');
                         script.src = 'https://sdk.mercadopago.com/js/v2';
                         script.async = true;
                         script.onload = resolve;
                         script.onerror = reject;
                         document.head.appendChild(script);
                     });
                 }
                 const mp = new window.MercadoPago(this.publicKey, { locale: 'pt-BR' });
                 const bricksBuilder = mp.bricks();
                 await bricksBuilder.create('cardPayment', 'mp-card-payment-brick', {
                     initialization: {
                         amount: this.amount,
                         payer: {
                             email: $wire.guest_email || '',
                         },
                     },
                     customization: {
                         visual: {
                             style: {
                                 theme: 'default',
                                 customVariables: {
                                     baseColor: '#C25E38',
                                     baseColorFirstVariant: '#A84D2B',
                                     formBackgroundColor: '#FBF9F7',
                                     textPrimaryColor: '#2C2523',
                                     textSecondaryColor: '#6E625F',
                                     outlinePrimaryColor: '#EAE0DA',
                                 },
                             },
                         },
                         paymentMethods: {
                             maxInstallments: this.maxInstallments,
                         },
                     },
                     callbacks: {
                         onReady: () => {
                             this.brickMounted = true;
                         },
                         onSubmit: (cardFormData) => {
                             return $wire.submitCardPayment({
                                 card_token: cardFormData.token,
                                 installments: Number(cardFormData.installments || 1),
                                 payment_method_id: cardFormData.payment_method_id || null,
                                 issuer_id: cardFormData.issuer_id ? String(cardFormData.issuer_id) : null,
                                 payer_email: cardFormData.payer?.email || $wire.guest_email,
                                 payer_cpf: cardFormData.payer?.identification?.number || $wire.payer_cpf,
                                 card_brand: cardFormData.payment_method_id || null,
                             });
                         },
                         onError: (error) => {
                             console.error('Mercado Pago Brick error', error);
                             this.brickError = 'Não foi possível carregar o formulário seguro do cartão.';
                         },
                     },
                 });
             } catch (e) {
                 this.brickError = 'Não foi possível inicializar o pagamento seguro no cartão.';
             }
         }
     }"
     x-init="initBrick()">
    <template x-if="brickError">
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700" x-text="brickError"></div>
    </template>

    <div id="mp-card-payment-brick" wire:ignore class="min-h-[260px]"></div>
</div>

