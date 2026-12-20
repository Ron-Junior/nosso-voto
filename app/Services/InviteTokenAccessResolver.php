<?php

namespace App\Services;

use App\Models\WeddingVendor;

class InviteTokenAccessResolver
{
    /**
     * Request-scoped cache keyed by invite token (cleared automatically by Octane).
     *
     * @var array<string, WeddingVendor>
     */
    private array $resolved = [];

    public function resolve(string $token): WeddingVendor
    {
        if (! array_key_exists($token, $this->resolved)) {
            $vendor = WeddingVendor::query()
                ->with(['wedding', 'vendorProfile.activeFeeExemptions'])
                ->where('invite_token', $token)
                ->firstOrFail();

            abort_if($vendor->wedding === null, 404);

            $this->resolved[$token] = $vendor;
        }

        return $this->resolved[$token];
    }

    public function forget(?string $token = null): void
    {
        if ($token === null) {
            $this->resolved = [];

            return;
        }

        unset($this->resolved[$token]);
    }
}
