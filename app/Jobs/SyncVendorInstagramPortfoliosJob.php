<?php

namespace App\Jobs;

use App\Models\VendorProfile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncVendorInstagramPortfoliosJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(
        public readonly ?int $vendorProfileId = null,
    ) {
        $this->onQueue('integrations');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(): void
    {
        if ($this->vendorProfileId !== null) {
            $isEligible = VendorProfile::query()
                ->eligibleForInstagramAutoSync()
                ->whereKey($this->vendorProfileId)
                ->exists();

            if ($isEligible) {
                SyncVendorInstagramPortfolioJob::dispatch($this->vendorProfileId);
            }

            return;
        }

        VendorProfile::query()
            ->eligibleForInstagramAutoSync()
            ->select(['vendor_profiles.id'])
            ->orderBy('vendor_profiles.id')
            ->chunkById(100, function ($profiles): void {
                foreach ($profiles as $profile) {
                    SyncVendorInstagramPortfolioJob::dispatch((int) $profile->id);
                }
            }, 'vendor_profiles.id', 'id');
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Falha no dispatcher de sincronização de portfólios Instagram.', [
            'vendor_profile_id' => $this->vendorProfileId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
