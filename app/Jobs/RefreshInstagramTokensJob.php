<?php

namespace App\Jobs;

use App\Models\VendorProfile;
use App\Services\InstagramSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class RefreshInstagramTokensJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct()
    {
        $this->onQueue('integrations');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(InstagramSyncService $instagramSyncService): void
    {
        $now = now();
        $threshold = $now->copy()->addDays(10);

        VendorProfile::query()
            ->withActivePaidPortfolio($now)
            ->whereNotNull('vendor_profiles.instagram_access_token')
            ->whereNotNull('vendor_profiles.instagram_token_expires_at')
            ->whereBetween('vendor_profiles.instagram_token_expires_at', [$now, $threshold])
            ->orderBy('vendor_profiles.id')
            ->chunkById(50, function ($profiles) use ($instagramSyncService): void {
                foreach ($profiles as $profile) {
                    try {
                        $instagramSyncService->refreshLongLivedToken($profile);
                    } catch (Throwable $exception) {
                        Log::warning('Falha ao renovar token long-lived do Instagram do fornecedor.', [
                            'vendor_profile_id' => $profile->id,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            }, 'vendor_profiles.id', 'id');
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Falha definitiva na rotina de renovação de tokens do Instagram.', [
            'error' => $exception?->getMessage(),
        ]);
    }
}
