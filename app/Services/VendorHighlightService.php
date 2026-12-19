<?php

namespace App\Services;

use App\Models\PlatformSetting;
use App\Models\VendorProfile;
use App\Models\VendorRegionalHighlight;
use App\Support\BrazilRegions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class VendorHighlightService
{
    /**
     * Activate or renew a paid regional highlight for a specific wedding region/hub.
     */
    public function activateForRegion(
        VendorProfile $profile,
        string $regionSlug,
        int $months = 1,
    ): VendorRegionalHighlight {
        $normalizedSlug = Str::lower(trim($regionSlug));

        if (! BrazilRegions::isValid($normalizedSlug)) {
            throw new InvalidArgumentException('Selecione uma região válida para ativar o destaque.');
        }

        $safeMonths = max(1, $months);
        $monthlyPrice = (float) PlatformSetting::current()->regional_highlight_monthly_price;
        $totalPrice = round($monthlyPrice * $safeMonths, 2);
        $daysToAdd = 30 * $safeMonths;

        return DB::transaction(function () use ($profile, $normalizedSlug, $totalPrice, $daysToAdd): VendorRegionalHighlight {
            $lockedProfile = VendorProfile::query()
                ->with('serviceRegions')
                ->whereKey($profile->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedProfile->servesRegion($normalizedSlug)) {
                $regionName = BrazilRegions::name($normalizedSlug) ?? $normalizedSlug;
                throw new InvalidArgumentException("Você precisa atender a região {$regionName} antes de ativar destaque nela.");
            }

            $existing = VendorRegionalHighlight::query()
                ->where('vendor_profile_id', $lockedProfile->id)
                ->where('region_slug', $normalizedSlug)
                ->lockForUpdate()
                ->first();

            $now = now();

            if ($existing !== null && $existing->isActive($now)) {
                $existing->update([
                    'expires_at' => $existing->expires_at->copy()->addDays($daysToAdd),
                    'price_paid' => $totalPrice,
                ]);

                return $existing->fresh();
            }

            if ($existing !== null) {
                $existing->update([
                    'starts_at' => $now,
                    'expires_at' => $now->copy()->addDays($daysToAdd),
                    'price_paid' => $totalPrice,
                ]);

                return $existing->fresh();
            }

            return VendorRegionalHighlight::query()->create([
                'vendor_profile_id' => $lockedProfile->id,
                'region_slug' => $normalizedSlug,
                'starts_at' => $now,
                'expires_at' => $now->copy()->addDays($daysToAdd),
                'price_paid' => $totalPrice,
            ]);
        });
    }
}
