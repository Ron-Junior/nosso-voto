<?php

namespace App\Services;

use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class VendorFeeExemptionService
{
    /**
     * Synchronize active fee exemptions for a vendor profile inside a locked transaction.
     *
     * @param  list<string>  $feeTypes
     */
    public function syncExemptions(
        VendorProfile $profile,
        array $feeTypes,
        ?CarbonInterface $expiresAt,
        ?string $reason,
        User $admin,
    ): void {
        $normalizedTypes = [];

        foreach ($feeTypes as $feeType) {
            if (! is_string($feeType) || ! in_array($feeType, VendorFeeExemption::FEE_TYPES, true)) {
                throw new InvalidArgumentException('Tipo de taxa inválido informado para isenção.');
            }

            if (! in_array($feeType, $normalizedTypes, true)) {
                $normalizedTypes[] = $feeType;
            }
        }

        $normalizedReason = filled($reason)
            ? Str::limit(trim((string) $reason), 255, '')
            : null;

        DB::transaction(function () use ($profile, $normalizedTypes, $expiresAt, $normalizedReason, $admin): void {
            $lockedProfile = VendorProfile::query()
                ->whereKey($profile->id)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now();

            $openRows = VendorFeeExemption::query()
                ->where('vendor_profile_id', $lockedProfile->id)
                ->whereNull('revoked_at')
                ->lockForUpdate()
                ->get();

            $activeByType = [];

            foreach ($openRows as $row) {
                if ($row->isExpired($now)) {
                    $row->forceFill([
                        'revoked_at' => $now,
                        'revoked_by_user_id' => null,
                    ])->save();

                    continue;
                }

                $activeByType[$row->fee_type] = $row;
            }

            foreach ($activeByType as $feeType => $activeRow) {
                if (! in_array($feeType, $normalizedTypes, true)) {
                    $activeRow->forceFill([
                        'revoked_at' => $now,
                        'revoked_by_user_id' => $admin->id,
                    ])->save();

                    continue;
                }

                $activeRow->forceFill([
                    'expires_at' => $expiresAt,
                    'reason' => $normalizedReason,
                    'granted_by_user_id' => $admin->id,
                    'granted_at' => $now,
                ])->save();
            }

            foreach ($normalizedTypes as $feeType) {
                if (array_key_exists($feeType, $activeByType)) {
                    continue;
                }

                VendorFeeExemption::query()->create([
                    'vendor_profile_id' => $lockedProfile->id,
                    'fee_type' => $feeType,
                    'expires_at' => $expiresAt,
                    'reason' => $normalizedReason,
                    'granted_by_user_id' => $admin->id,
                    'granted_at' => $now,
                ]);
            }
        });

        $profile->unsetRelation('activeFeeExemptions');
        $profile->unsetRelation('feeExemptions');
    }

    /**
     * Revoke all open fee exemptions for a vendor profile, preserving audit history.
     */
    public function revokeAll(VendorProfile $profile, User $admin): int
    {
        $revokedCount = DB::transaction(function () use ($profile, $admin): int {
            $lockedProfile = VendorProfile::query()
                ->whereKey($profile->id)
                ->lockForUpdate()
                ->firstOrFail();

            return VendorFeeExemption::query()
                ->where('vendor_profile_id', $lockedProfile->id)
                ->whereNull('revoked_at')
                ->update([
                    'revoked_at' => now(),
                    'revoked_by_user_id' => $admin->id,
                    'updated_at' => now(),
                ]);
        });

        $profile->unsetRelation('activeFeeExemptions');
        $profile->unsetRelation('feeExemptions');

        return $revokedCount;
    }
}
