<?php

namespace App\Services;

use App\Models\PlatformSetting;
use App\Models\VendorFeeExemption;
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
                ->with(['serviceRegions', 'activeFeeExemptions'])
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
            $exemption = $lockedProfile->activeFeeExemption(VendorFeeExemption::TYPE_REGIONAL_HIGHLIGHT, $now);

            if ($exemption !== null) {
                $thirtyDaysCap = $now->copy()->addDays(30);
                $targetExpiresAt = ($exemption->expires_at !== null && $exemption->expires_at->lessThan($thirtyDaysCap))
                    ? $exemption->expires_at->copy()
                    : $thirtyDaysCap;

                if ($existing !== null && $existing->isActive($now)) {
                    $alreadyAtCap = $existing->expires_at->greaterThanOrEqualTo($targetExpiresAt)
                        || (
                            ($exemption->expires_at === null || $exemption->expires_at->greaterThan($thirtyDaysCap))
                            && $existing->expires_at->greaterThanOrEqualTo($thirtyDaysCap->copy()->subMinutes(5))
                        );

                    if ($alreadyAtCap) {
                        throw new InvalidArgumentException('Seu destaque isento já está ativo até o limite atual.');
                    }

                    $existing->update([
                        'expires_at' => $targetExpiresAt,
                        'price_paid' => 0.00,
                    ]);

                    return $existing->fresh();
                }

                if ($existing !== null) {
                    $existing->update([
                        'starts_at' => $now,
                        'expires_at' => $targetExpiresAt,
                        'price_paid' => 0.00,
                    ]);

                    return $existing->fresh();
                }

                return VendorRegionalHighlight::query()->create([
                    'vendor_profile_id' => $lockedProfile->id,
                    'region_slug' => $normalizedSlug,
                    'starts_at' => $now,
                    'expires_at' => $targetExpiresAt,
                    'price_paid' => 0.00,
                ]);
            }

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
