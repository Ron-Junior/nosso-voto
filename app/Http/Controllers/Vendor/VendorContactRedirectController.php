<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\VendorContactClick;
use App\Models\VendorProfile;
use App\Services\VendorContactService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class VendorContactRedirectController extends Controller
{
    /**
     * Track a direct contact click and redirect safely to WhatsApp or Instagram Direct.
     */
    public function __invoke(
        Request $request,
        string $slug,
        string $channel,
        VendorContactService $contactService,
    ): RedirectResponse {
        $categoryContext = Str::lower(trim((string) $request->query('categoria', '')));
        $regionContext = Str::lower(trim((string) $request->query('regiao', '')));
        $rawSource = Str::lower(trim((string) $request->query('origem', VendorContactClick::SOURCE_CARD)));
        $source = in_array($rawSource, VendorContactClick::SOURCES, true)
            ? $rawSource
            : VendorContactClick::SOURCE_CARD;

        $vendor = VendorProfile::query()->where('slug', $slug)->firstOrFail();

        $user = $request->user();
        $wedding = ($user !== null && ($user->isCouple() || $user->isAdmin()))
            ? $user->wedding()->first()
            : null;

        $destinationUrl = $contactService->resolveDestinationUrl(
            $vendor,
            $channel,
            $wedding,
            $categoryContext !== '' ? $categoryContext : null,
            $regionContext !== '' ? $regionContext : null,
        );

        abort_if($destinationUrl === null, 404);

        $contactService->recordContactClick(
            vendor: $vendor,
            channel: $channel,
            source: $source,
            user: $user,
            wedding: $wedding,
            categoryContext: $categoryContext !== '' ? $categoryContext : null,
            regionContext: $regionContext !== '' ? $regionContext : null,
            sessionId: $request->hasSession() ? $request->session()->getId() : '',
            ip: (string) $request->ip(),
            userAgent: (string) $request->userAgent(),
        );

        return redirect()->away($destinationUrl);
    }
}
