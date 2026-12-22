<?php

namespace App\Services\Payments;

use App\Exceptions\PaymentGatewayException;
use App\Models\GiftPurchase;
use App\Models\PlatformSetting;
use App\Models\VendorVerificationOrder;
use App\Services\Payments\Data\InstallmentOption;
use App\Services\Payments\Data\PaymentResult;
use App\Support\CpfValidator;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

class MercadoPagoPaymentGateway implements PaymentGatewayInterface, VendorBillingGatewayInterface
{
    public function driver(): string
    {
        return 'mercadopago';
    }

    public function provider(): string
    {
        return GiftPurchase::PROVIDER_MERCADOPAGO;
    }

    /**
     * @return list<InstallmentOption>
     */
    public function calculateInstallments(float $basePrice, ?string $bin = null): array
    {
        $accessToken = trim((string) config('services.payments.mercadopago.access_token', ''));
        $sanitizedBin = preg_replace('/\D/', '', (string) $bin) ?? '';

        if ($accessToken === '' || strlen($sanitizedBin) < 6) {
            return InstallmentCalculator::calculate($basePrice);
        }

        $settings = PlatformSetting::current();
        $maxInstallments = max(1, min(12, (int) $settings->gift_card_max_installments));
        $minInstallmentAmount = max(0.01, (float) $settings->gift_card_min_installment_amount);

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout($this->timeout())
                ->get($this->baseUrl().'/v1/payment_methods/installments', [
                    'amount' => round(max(0.0, $basePrice), 2),
                    'bin' => Str::substr($sanitizedBin, 0, 6),
                ]);

            if (! $response->successful()) {
                return InstallmentCalculator::calculate($basePrice, $settings);
            }

            $payerCosts = data_get($response->json(), '0.payer_costs', []);

            if (! is_array($payerCosts) || $payerCosts === []) {
                return InstallmentCalculator::calculate($basePrice, $settings);
            }

            $options = [];
            $normalizedBase = round(max(0.0, $basePrice), 2);

            foreach ($payerCosts as $cost) {
                $count = (int) ($cost['installments'] ?? 0);

                if ($count < 1 || $count > $maxInstallments) {
                    continue;
                }

                $installmentAmount = round((float) ($cost['installment_amount'] ?? 0), 2);

                if ($count > 1 && $installmentAmount < $minInstallmentAmount) {
                    continue;
                }

                $totalAmount = $count === 1
                    ? $normalizedBase
                    : round((float) ($cost['total_amount'] ?? ($installmentAmount * $count)), 2);

                $interestAmount = $count === 1
                    ? 0.0
                    : round(max(0.0, $totalAmount - $normalizedBase), 2);

                $hasInterest = $interestAmount > 0.0;
                $rate = (float) ($cost['installment_rate'] ?? 0.0);

                $label = $hasInterest
                    ? "{$count}x de R$ ".number_format($installmentAmount, 2, ',', '.').' (total R$ '.number_format($totalAmount, 2, ',', '.').')'
                    : "{$count}x de R$ ".number_format($installmentAmount, 2, ',', '.').' sem juros';

                $options[] = new InstallmentOption(
                    installments: $count,
                    installmentAmount: $count === 1 ? $normalizedBase : $installmentAmount,
                    totalAmount: $totalAmount,
                    interestAmount: $interestAmount,
                    monthlyInterestRate: $hasInterest ? $rate : 0.0,
                    hasInterest: $hasInterest,
                    label: $label,
                );
            }

            return $options !== [] ? $options : InstallmentCalculator::calculate($basePrice, $settings);
        } catch (\Throwable) {
            return InstallmentCalculator::calculate($basePrice, $settings);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createCardPayment(GiftPurchase $purchase, array $payload): PaymentResult
    {
        $accessToken = $this->requireAccessToken();
        $cardToken = trim((string) ($payload['card_token'] ?? ''));

        if ($cardToken === '' || preg_match('/^\d{13,19}$/', $cardToken) === 1) {
            throw new InvalidArgumentException('Não foi possível validar os dados do cartão. Tente novamente.');
        }

        $installments = max(1, (int) ($payload['installments'] ?? 1));
        $option = InstallmentCalculator::forInstallmentCount((float) $purchase->gross_amount, $installments);

        if ($option === null) {
            throw new InvalidArgumentException('Quantidade de parcelas indisponível para o valor deste presente.');
        }

        $cpfDigits = CpfValidator::digits((string) ($payload['payer_cpf'] ?? ''));

        if (! CpfValidator::isValid($cpfDigits)) {
            throw new InvalidArgumentException('Informe um CPF válido do titular ou comprador.');
        }

        $payerEmail = trim((string) ($payload['payer_email'] ?? $purchase->guest_email ?? ''));

        if ($payerEmail === '' || filter_var($payerEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Informe um e-mail válido para o pagamento no cartão.');
        }

        $giftTitle = $purchase->giftItem?->title ?? 'Presente de Casamento';
        $body = [
            'transaction_amount' => round((float) $purchase->gross_amount, 2),
            'token' => $cardToken,
            'description' => Str::limit("Presente Nosso Voto: {$giftTitle}", 240, ''),
            'installments' => $installments,
            'external_reference' => (string) $purchase->id,
            'payer' => [
                'email' => $payerEmail,
                'identification' => [
                    'type' => 'CPF',
                    'number' => $cpfDigits,
                ],
            ],
        ];

        if (filled($payload['payment_method_id'] ?? null)) {
            $body['payment_method_id'] = trim((string) $payload['payment_method_id']);
        }

        if (filled($payload['issuer_id'] ?? null)) {
            $body['issuer_id'] = is_numeric($payload['issuer_id'])
                ? (int) $payload['issuer_id']
                : trim((string) $payload['issuer_id']);
        }

        $notificationUrl = $this->resolveNotificationUrl();

        if ($notificationUrl !== null) {
            $body['notification_url'] = $notificationUrl;
        }

        $response = Http::withToken($accessToken)
            ->withHeaders([
                'X-Idempotency-Key' => "nossovoto-gift-card-{$purchase->id}",
            ])
            ->acceptJson()
            ->timeout($this->timeout())
            ->post($this->baseUrl().'/v1/payments', $body);

        return $this->parsePaymentResponse($response, (float) $purchase->gross_amount, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createPixPayment(GiftPurchase $purchase, array $payload = []): PaymentResult
    {
        $accessToken = $this->requireAccessToken();
        $payerEmail = trim((string) ($payload['payer_email'] ?? $purchase->guest_email ?? ''));

        if ($payerEmail === '' || filter_var($payerEmail, FILTER_VALIDATE_EMAIL) === false) {
            $payerEmail = "convidado-{$purchase->id}@nossovoto.com.br";
        }

        $payer = [
            'email' => $payerEmail,
            'first_name' => Str::before(trim($purchase->guest_name), ' ') ?: 'Convidado',
        ];

        $cpfDigits = CpfValidator::digits((string) ($payload['payer_cpf'] ?? ''));

        if ($cpfDigits !== '' && CpfValidator::isValid($cpfDigits)) {
            $payer['identification'] = [
                'type' => 'CPF',
                'number' => $cpfDigits,
            ];
        }

        $giftTitle = $purchase->giftItem?->title ?? 'Presente de Casamento';
        $body = [
            'transaction_amount' => round((float) $purchase->gross_amount, 2),
            'description' => Str::limit("Presente Nosso Voto: {$giftTitle}", 240, ''),
            'payment_method_id' => 'pix',
            'external_reference' => (string) $purchase->id,
            'payer' => $payer,
        ];

        $notificationUrl = $this->resolveNotificationUrl();

        if ($notificationUrl !== null) {
            $body['notification_url'] = $notificationUrl;
        }

        $response = Http::withToken($accessToken)
            ->withHeaders([
                'X-Idempotency-Key' => "nossovoto-gift-pix-{$purchase->id}",
            ])
            ->acceptJson()
            ->timeout($this->timeout())
            ->post($this->baseUrl().'/v1/payments', $body);

        return $this->parsePaymentResponse($response, (float) $purchase->gross_amount);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createVendorVerificationPixPayment(VendorVerificationOrder $order, array $payload = []): PaymentResult
    {
        $accessToken = $this->requireAccessToken();
        $payerEmail = trim((string) ($payload['payer_email'] ?? $order->payer_email ?? ''));

        if ($payerEmail === '' || filter_var($payerEmail, FILTER_VALIDATE_EMAIL) === false) {
            $payerEmail = "fornecedor-{$order->vendor_profile_id}@nossovoto.com.br";
        }

        $payer = [
            'email' => $payerEmail,
        ];

        $cpfDigits = CpfValidator::digits((string) ($payload['payer_cpf'] ?? ''));

        if ($cpfDigits !== '' && CpfValidator::isValid($cpfDigits)) {
            $payer['identification'] = [
                'type' => 'CPF',
                'number' => $cpfDigits,
            ];
        }

        $amount = round((float) $order->amount, 2);
        $body = [
            'transaction_amount' => $amount,
            'description' => Str::limit("Perfil Verificado Nosso Voto ({$order->plan_days} dias)", 240, ''),
            'payment_method_id' => 'pix',
            'external_reference' => $order->externalReference(),
            'payer' => $payer,
        ];

        $notificationUrl = $this->resolveNotificationUrl();

        if ($notificationUrl !== null) {
            $body['notification_url'] = $notificationUrl;
        }

        $response = Http::withToken($accessToken)
            ->withHeaders([
                'X-Idempotency-Key' => "nossovoto-vendor-verif-pix-{$order->id}",
            ])
            ->acceptJson()
            ->timeout($this->timeout())
            ->post($this->baseUrl().'/v1/payments', $body);

        return $this->parsePaymentResponse($response, $amount);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createVendorVerificationCardPayment(VendorVerificationOrder $order, array $payload): PaymentResult
    {
        $accessToken = $this->requireAccessToken();
        $cardToken = trim((string) ($payload['card_token'] ?? ''));

        if ($cardToken === '' || preg_match('/^\d{13,19}$/', $cardToken) === 1) {
            throw new InvalidArgumentException('Não foi possível validar os dados do cartão. Tente novamente.');
        }

        $cpfDigits = CpfValidator::digits((string) ($payload['payer_cpf'] ?? ''));

        if (! CpfValidator::isValid($cpfDigits)) {
            throw new InvalidArgumentException('Informe um CPF válido para o pagamento no cartão.');
        }

        $payerEmail = trim((string) ($payload['payer_email'] ?? $order->payer_email ?? ''));

        if ($payerEmail === '' || filter_var($payerEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Informe um e-mail válido para o pagamento no cartão.');
        }

        $amount = round((float) $order->amount, 2);
        $body = [
            'transaction_amount' => $amount,
            'token' => $cardToken,
            'description' => Str::limit("Perfil Verificado Nosso Voto ({$order->plan_days} dias)", 240, ''),
            'installments' => 1,
            'external_reference' => $order->externalReference(),
            'payer' => [
                'email' => $payerEmail,
                'identification' => [
                    'type' => 'CPF',
                    'number' => $cpfDigits,
                ],
            ],
        ];

        if (filled($payload['payment_method_id'] ?? null)) {
            $body['payment_method_id'] = trim((string) $payload['payment_method_id']);
        }

        if (filled($payload['issuer_id'] ?? null)) {
            $body['issuer_id'] = is_numeric($payload['issuer_id'])
                ? (int) $payload['issuer_id']
                : trim((string) $payload['issuer_id']);
        }

        $notificationUrl = $this->resolveNotificationUrl();

        if ($notificationUrl !== null) {
            $body['notification_url'] = $notificationUrl;
        }

        $response = Http::withToken($accessToken)
            ->withHeaders([
                'X-Idempotency-Key' => "nossovoto-vendor-verif-card-{$order->id}",
            ])
            ->acceptJson()
            ->timeout($this->timeout())
            ->post($this->baseUrl().'/v1/payments', $body);

        return $this->parsePaymentResponse($response, $amount, [...$payload, 'installments' => 1]);
    }

    public function fetchPaymentStatus(string $transactionId): PaymentResult
    {
        $accessToken = $this->requireAccessToken();
        $cleanId = trim($transactionId);

        if ($cleanId === '') {
            throw new InvalidArgumentException('ID da transação do Mercado Pago não informado.');
        }

        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout($this->timeout())
            ->get($this->baseUrl().'/v1/payments/'.urlencode($cleanId));

        return $this->parsePaymentResponse($response);
    }

    public static function validateWebhookSignature(Request $request, string $secret): bool
    {
        $signatureHeader = trim((string) $request->header('x-signature', ''));

        if ($signatureHeader === '' || trim($secret) === '') {
            return false;
        }

        $ts = '';
        $v1 = '';

        foreach (explode(',', $signatureHeader) as $part) {
            $segments = explode('=', trim($part), 2);

            if (count($segments) !== 2) {
                continue;
            }

            if ($segments[0] === 'ts') {
                $ts = trim($segments[1]);
            } elseif ($segments[0] === 'v1') {
                $v1 = strtolower(trim($segments[1]));
            }
        }

        if ($ts === '' || $v1 === '') {
            return false;
        }

        $dataId = (string) (
            $request->query('data_id')
            ?? $request->query('data.id')
            ?? $request->input('data.id')
            ?? $request->input('id')
            ?? ''
        );

        $requestId = trim((string) $request->header('x-request-id', ''));
        $manifest = '';

        if ($dataId !== '') {
            $manifest .= 'id:'.strtolower($dataId).';';
        }

        if ($requestId !== '') {
            $manifest .= 'request-id:'.$requestId.';';
        }

        $manifest .= 'ts:'.$ts.';';

        $expectedHash = strtolower(hash_hmac('sha256', $manifest, $secret));

        return hash_equals($expectedHash, $v1);
    }

    /**
     * @param  array<string, mixed>  $fallbackPayload
     */
    private function parsePaymentResponse(
        Response $response,
        ?float $fallbackGrossAmount = null,
        array $fallbackPayload = [],
    ): PaymentResult {
        $data = $response->json();

        if (! $response->successful() || ! is_array($data)) {
            $errorMessage = is_array($data)
                ? (string) ($data['message'] ?? $data['error'] ?? 'Erro ao comunicar com o Mercado Pago.')
                : 'Erro ao comunicar com o Mercado Pago.';

            throw new PaymentGatewayException($errorMessage, $response->status());
        }

        $transactionId = (string) ($data['id'] ?? '');

        if ($transactionId === '') {
            throw new PaymentGatewayException('Resposta do Mercado Pago sem identificador da transação.');
        }

        $grossAmount = round(
            (float) ($data['transaction_amount'] ?? $fallbackGrossAmount ?? 0.0),
            2,
        );
        $installments = max(1, (int) ($data['installments'] ?? $fallbackPayload['installments'] ?? 1));

        $rawInstallmentAmount = data_get($data, 'transaction_details.installment_amount');
        $rawTotalPaid = data_get($data, 'transaction_details.total_paid_amount');

        if ($installments === 1) {
            $buyerTotalAmount = $grossAmount;
            $installmentAmount = $grossAmount;
            $interestAmount = 0.0;
        } else {
            $installmentAmount = $rawInstallmentAmount !== null
                ? round((float) $rawInstallmentAmount, 2)
                : round((($rawTotalPaid !== null ? (float) $rawTotalPaid : $grossAmount) / $installments), 2);

            $buyerTotalAmount = $rawTotalPaid !== null
                ? round((float) $rawTotalPaid, 2)
                : round($installmentAmount * $installments, 2);

            $interestAmount = round(max(0.0, $buyerTotalAmount - $grossAmount), 2);
        }

        $brand = (string) ($data['payment_method_id'] ?? $fallbackPayload['card_brand'] ?? $fallbackPayload['payment_method_id'] ?? '');
        $brand = $brand !== '' && $brand !== 'pix' ? Str::substr(strtolower($brand), 0, 32) : null;

        $lastFourRaw = (string) (data_get($data, 'card.last_four_digits') ?? $fallbackPayload['card_last_four'] ?? '');
        $lastFourDigits = preg_replace('/\D/', '', $lastFourRaw) ?? '';
        $lastFour = strlen($lastFourDigits) === 4 ? $lastFourDigits : null;

        $qrCode = data_get($data, 'point_of_interaction.transaction_data.qr_code');
        $qrCodeBase64 = data_get($data, 'point_of_interaction.transaction_data.qr_code_base64');

        return new PaymentResult(
            provider: $this->provider(),
            transactionId: $transactionId,
            status: strtolower((string) ($data['status'] ?? 'pending')),
            statusDetail: filled($data['status_detail'] ?? null) ? (string) $data['status_detail'] : null,
            installments: $installments,
            installmentAmount: $installmentAmount,
            interestAmount: $interestAmount,
            buyerTotalAmount: $buyerTotalAmount,
            cardBrand: $brand,
            cardLastFour: $lastFour,
            pixQrCode: filled($qrCode) ? (string) $qrCode : null,
            pixQrCodeBase64: filled($qrCodeBase64) ? (string) $qrCodeBase64 : null,
            externalReference: filled($data['external_reference'] ?? null) ? (string) $data['external_reference'] : null,
        );
    }

    private function requireAccessToken(): string
    {
        $token = trim((string) config('services.payments.mercadopago.access_token', ''));

        if ($token === '') {
            throw new PaymentGatewayException('Credencial MERCADOPAGO_ACCESS_TOKEN não configurada.');
        }

        return $token;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.payments.mercadopago.base_url', 'https://api.mercadopago.com'), '/');
    }

    private function timeout(): int
    {
        return max(3, (int) config('services.payments.mercadopago.timeout', 15));
    }

    private function resolveNotificationUrl(): ?string
    {
        try {
            $url = route('api.webhooks.payments', ['provider' => GiftPurchase::PROVIDER_MERCADOPAGO]);

            return str_starts_with($url, 'https://') ? $url : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
