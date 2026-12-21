<?php

namespace App\Jobs;

use App\Models\VendorProfile;
use App\Services\InstagramSyncService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncVendorInstagramPortfolioJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const PENDING_TTL_SECONDS = 120;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 120;

    public function __construct(
        public readonly int $vendorProfileId,
        public readonly ?int $limit = null,
    ) {
        $this->onQueue('integrations');
    }

    public static function pendingCacheKey(int $vendorProfileId): string
    {
        return "vendor:ig-sync-pending:{$vendorProfileId}";
    }

    public function uniqueId(): string
    {
        return "instagram-portfolio:{$this->vendorProfileId}";
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300];
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("instagram-sync:{$this->vendorProfileId}"))
                ->releaseAfter(15)
                ->expireAfter(90),
        ];
    }

    public function handle(InstagramSyncService $instagramSyncService): void
    {
        $profile = VendorProfile::query()
            ->eligibleForInstagramAutoSync()
            ->find($this->vendorProfileId);

        if ($profile === null) {
            Cache::forget(self::pendingCacheKey($this->vendorProfileId));

            return;
        }

        $instagramSyncService->syncProfile($profile, $this->limit);

        Cache::forget(self::pendingCacheKey($this->vendorProfileId));
    }

    public function failed(?Throwable $exception): void
    {
        Cache::forget(self::pendingCacheKey($this->vendorProfileId));

        Log::warning('Falha definitiva ao sincronizar portfólio Instagram do fornecedor.', [
            'vendor_profile_id' => $this->vendorProfileId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
