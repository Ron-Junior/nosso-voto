<?php

namespace App\Jobs;

use App\Services\VendorSubscriptionService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessAsaasWebhookJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public int $uniqueFor = 30;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly array $payload,
    ) {
        $this->onQueue('payments');
    }

    public function uniqueId(): string
    {
        $eventId = trim((string) ($this->payload['id'] ?? ''));

        if ($eventId !== '') {
            return "asaas-webhook:{$eventId}";
        }

        $fingerprint = implode('|', [
            (string) ($this->payload['event'] ?? ''),
            (string) (data_get($this->payload, 'payment.id') ?? ''),
            (string) (data_get($this->payload, 'subscription.id') ?? data_get($this->payload, 'payment.subscription') ?? ''),
            (string) (data_get($this->payload, 'checkout.id') ?? ''),
        ]);

        return 'asaas-webhook:'.hash('sha256', $fingerprint);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 15, 60, 180, 600];
    }

    public function handle(VendorSubscriptionService $subscriptionService): void
    {
        $subscriptionService->handleAsaasEvent($this->payload);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Falha definitiva ao processar webhook do Asaas.', [
            'event' => $this->payload['event'] ?? null,
            'event_id' => $this->payload['id'] ?? null,
            'error' => $exception?->getMessage(),
        ]);
    }
}
