<?php

namespace App\Services\Payments;

use App\Exceptions\PaymentGatewayException;
use App\Models\VendorSubscription;
use App\Services\Payments\Data\SubscriptionCheckoutResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class AsaasSubscriptionGateway implements VendorSubscriptionGatewayInterface
{
    public function driver(): string
    {
        return VendorSubscription::PROVIDER_ASAAS;
    }

    public function provider(): string
    {
        return VendorSubscription::PROVIDER_ASAAS;
    }

    /**
     * @param  array<string, mixed>  $customerData
     * @param  array{success_url: string, cancel_url: string, expired_url: string}  $callbacks
     */
    public function createRecurringCardCheckout(
        VendorSubscription $subscription,
        array $customerData,
        array $callbacks,
    ): SubscriptionCheckoutResult {
        $nextDueDate = $subscription->next_billing_date?->toDateString() ?? now()->toDateString();

        $payload = [
            'billingTypes' => ['CREDIT_CARD'],
            'chargeTypes' => ['RECURRENT'],
            'minutesToExpire' => 60,
            'externalReference' => $subscription->externalReference(),
            'callback' => [
                'successUrl' => $callbacks['success_url'],
                'cancelUrl' => $callbacks['cancel_url'],
                'expiredUrl' => $callbacks['expired_url'],
            ],
            'items' => [
                [
                    'name' => 'Perfil Verificado Nosso Voto',
                    'description' => 'Assinatura mensal automática no cartão de crédito',
                    'quantity' => 1,
                    'value' => round((float) $subscription->amount, 2),
                ],
            ],
            'subscription' => [
                'cycle' => 'MONTHLY',
                'nextDueDate' => $nextDueDate,
            ],
        ];

        // Asaas requires either `customer` OR `customerData`, never both in the same request.
        if (filled($subscription->gateway_customer_id)) {
            $payload['customer'] = (string) $subscription->gateway_customer_id;
        } else {
            $payload['customerData'] = array_filter([
                'name' => isset($customerData['name']) ? trim((string) $customerData['name']) : null,
                'email' => isset($customerData['email']) ? trim((string) $customerData['email']) : null,
                'cpfCnpj' => isset($customerData['cpfCnpj']) ? preg_replace('/\D/', '', (string) $customerData['cpfCnpj']) : null,
            ], static fn (mixed $value): bool => filled($value));
        }

        $response = $this->send('post', '/checkouts', $payload);
        $data = $response->json();

        if (! $response->successful() || ! is_array($data)) {
            throw new PaymentGatewayException($this->extractErrorMessage($data, $response->status()));
        }

        $checkoutId = trim((string) ($data['id'] ?? ''));

        if ($checkoutId === '') {
            throw new PaymentGatewayException('O Asaas não retornou o identificador do checkout.');
        }

        $returnedLink = trim((string) ($data['link'] ?? $data['url'] ?? ''));
        $checkoutUrl = $returnedLink !== ''
            ? $returnedLink
            : rtrim($this->checkoutBaseUrl(), '/').'/c/'.$checkoutId;

        return new SubscriptionCheckoutResult(
            provider: VendorSubscription::PROVIDER_ASAAS,
            checkoutId: $checkoutId,
            checkoutUrl: $checkoutUrl,
            status: strtoupper(trim((string) ($data['status'] ?? 'ACTIVE'))),
            raw: $data,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchCheckout(string $checkoutId): array
    {
        $response = $this->send('get', '/checkouts/'.urlencode($checkoutId));
        $data = $response->json();

        if (! $response->successful() || ! is_array($data)) {
            throw new PaymentGatewayException($this->extractErrorMessage($data, $response->status()));
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchSubscription(string $subscriptionId): array
    {
        $response = $this->send('get', '/subscriptions/'.urlencode($subscriptionId));
        $data = $response->json();

        if (! $response->successful() || ! is_array($data)) {
            throw new PaymentGatewayException($this->extractErrorMessage($data, $response->status()));
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchSubscriptionPayments(string $subscriptionId): array
    {
        $response = $this->send('get', '/subscriptions/'.urlencode($subscriptionId).'/payments');
        $data = $response->json();

        if (! $response->successful() || ! is_array($data)) {
            throw new PaymentGatewayException($this->extractErrorMessage($data, $response->status()));
        }

        return $data;
    }

    public function cancelSubscription(string $subscriptionId): void
    {
        $response = $this->send('delete', '/subscriptions/'.urlencode($subscriptionId));

        if ($response->status() === 404) {
            return;
        }

        if (! $response->successful()) {
            throw new PaymentGatewayException($this->extractErrorMessage($response->json(), $response->status()));
        }
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function send(string $method, string $path, ?array $payload = null): Response
    {
        $url = rtrim($this->baseUrl(), '/').'/'.ltrim($path, '/');

        try {
            $request = $this->client();

            return match ($method) {
                'post' => $request->post($url, $payload ?? []),
                'delete' => $request->delete($url),
                default => $request->get($url),
            };
        } catch (ConnectionException $exception) {
            throw new PaymentGatewayException('Falha de conexão com o Asaas.', previous: $exception);
        }
    }

    private function client(): PendingRequest
    {
        $apiKey = trim((string) config('services.payments.asaas.api_key', ''));

        if ($apiKey === '') {
            throw new PaymentGatewayException('Credencial ASAAS_API_KEY não configurada.');
        }

        return Http::withHeaders([
            'access_token' => $apiKey,
            'Accept' => 'application/json',
        ])
            ->asJson()
            ->timeout($this->timeout());
    }

    private function baseUrl(): string
    {
        return (string) config('services.payments.asaas.base_url', 'https://api-sandbox.asaas.com/v3');
    }

    private function checkoutBaseUrl(): string
    {
        return (string) config('services.payments.asaas.checkout_base_url', 'https://sandbox.asaas.com');
    }

    private function timeout(): int
    {
        return max(3, (int) config('services.payments.asaas.timeout', 15));
    }

    private function extractErrorMessage(mixed $data, int $status): string
    {
        if (is_array($data)) {
            if (isset($data['errors'][0]['description']) && is_string($data['errors'][0]['description'])) {
                return $data['errors'][0]['description'];
            }

            if (isset($data['message']) && is_string($data['message'])) {
                return $data['message'];
            }
        }

        return "Asaas retornou erro inesperado (status {$status}).";
    }
}
