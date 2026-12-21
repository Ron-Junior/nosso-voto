<?php

namespace App\Jobs;

use App\Models\BannerCycle;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExpireBannerCyclesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct()
    {
        $this->onQueue('default');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [15, 60];
    }

    public function handle(): void
    {
        BannerCycle::query()
            ->where('is_active', true)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<', now())
            ->update(['is_active' => false]);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Falha definitiva ao encerrar ciclos de banner vencidos.', [
            'error' => $exception?->getMessage(),
        ]);
    }
}
