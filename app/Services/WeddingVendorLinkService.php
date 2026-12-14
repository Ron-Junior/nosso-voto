<?php

namespace App\Services;

use App\Models\User;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;

class WeddingVendorLinkService
{
    /**
     * Link a showcase vendor profile to the authenticated couple's wedding budget idempotently.
     *
     * @return array{linked: bool, weddingVendor: WeddingVendor, message: string}
     */
    public function linkVendorProfileToCouple(
        User $user,
        VendorProfile $vendorProfile,
        string $preferredCategory = '',
    ): array {
        $vendorProfile->loadMissing('user');
        $wedding = $user->resolveOrCreateWedding();

        $existing = $wedding->vendors()
            ->where('vendor_profile_id', $vendorProfile->id)
            ->first();

        if ($existing !== null) {
            return [
                'linked' => false,
                'weddingVendor' => $existing,
                'message' => "{$vendorProfile->business_name} já está vinculado ao seu casamento.",
            ];
        }

        $resolvedCategory = $preferredCategory !== '' && $vendorProfile->hasCategory($preferredCategory)
            ? $preferredCategory
            : $vendorProfile->category;

        $weddingVendor = WeddingVendor::query()->create([
            'wedding_id' => $wedding->id,
            'vendor_profile_id' => $vendorProfile->id,
            'created_by_side' => WeddingVendor::SIDE_COUPLE,
            'vendor_name' => $vendorProfile->business_name,
            'couple_names' => $wedding->coupleTitle(),
            'event_date' => $wedding->wedding_date,
            'event_city' => trim("{$wedding->city} - {$wedding->state}"),
            'event_venue' => $wedding->venue_name,
            'category' => $resolvedCategory,
            'contact_name' => $vendorProfile->user?->name ?? $vendorProfile->business_name,
            'contact_phone' => filled($vendorProfile->whatsapp) ? $vendorProfile->whatsapp : null,
            'contact_email' => $vendorProfile->user?->email,
            'estimated_amount' => $vendorProfile->price_from ?? 0,
            'contracted_amount' => 0,
            'paid_amount' => 0,
            'status' => WeddingVendor::STATUS_QUOTING,
            'notes' => "Importado da Vitrine Regional ({$vendorProfile->city} - {$vendorProfile->state}).",
        ]);

        return [
            'linked' => true,
            'weddingVendor' => $weddingVendor,
            'message' => "{$vendorProfile->business_name} vinculado ao orçamento do seu casamento!",
        ];
    }
}

