<?php

namespace App\Jobs;

use App\Models\VendorProfile;
use App\Services\InstagramSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncVendorInstagramPortfoliosJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly ?int $vendorProfileId = null,
    ) {}

    public function handle(InstagramSyncService $instagramSyncService): void
    {
        if ($this->vendorProfileId !== null) {
            $profile = VendorProfile::query()
                ->eligibleForInstagramAutoSync()
                ->find($this->vendorProfileId);

            if ($profile !== null) {
                $this->syncSingleProfile($profile, $instagramSyncService);
            }

            return;
        }

        VendorProfile::query()
            ->eligibleForInstagramAutoSync()
            ->orderBy('id')
            ->chunkById(50, function ($profiles) use ($instagramSyncService): void {
                foreach ($profiles as $profile) {
                    $this->syncSingleProfile($profile, $instagramSyncService);
                }
            });
    }

    private function syncSingleProfile(VendorProfile $profile, InstagramSyncService $instagramSyncService): void
    {
        try {
            $instagramSyncService->syncProfile($profile);
        } catch (Throwable $exception) {
            Log::warning('Falha na sincronização agendada do portfólio Instagram do fornecedor.', [
                'vendor_profile_id' => $profile->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}

