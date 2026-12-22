<?php

namespace App\Services;

use App\Models\User;
use App\Models\VendorContactClick;
use App\Models\VendorProfile;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use App\Support\BrazilRegions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VendorContactService
{
    /**
     * Normalize an Instagram handle or URL to lowercase "@username" or null when invalid.
     */
    public static function normalizeInstagramHandle(?string $raw): ?string
    {
        if (blank($raw)) {
            return null;
        }

        $value = trim((string) $raw);

        if (preg_match('~^(?:https?://)?(?:www\.)?(?:instagram\.com|ig\.me/m)/([^/?#]+)~i', $value, $matches) === 1) {
            $value = $matches[1];
        }

        $value = ltrim(rtrim($value, '/'), '@');
        $username = Str::lower(trim($value));

        if ($username === '' || preg_match('/^[a-zA-Z0-9._]{1,30}$/', $username) !== 1) {
            return null;
        }

        return '@'.$username;
    }

    /**
     * Build the contextual initial outreach message for WhatsApp or Instagram Direct.
     */
    public function buildInitialMessage(
        VendorProfile $vendor,
        ?Wedding $wedding = null,
        ?string $categoryFilter = null,
        ?string $regionSlug = null,
    ): string {
        $categoryLabel = $this->resolveCategoryLabel($vendor, $categoryFilter);

        if ($wedding !== null) {
            $dateLabel = $wedding->wedding_date?->format('d/m/Y') ?? 'data a definir';
            $cityLabel = trim("{$wedding->city} - {$wedding->state}", ' -');
            $message = "Olá, {$vendor->business_name}! Encontrei seu perfil no Nosso Voto. Somos {$wedding->coupleTitle()}, vamos casar em {$dateLabel} em {$cityLabel} e gostaríamos de conversar sobre {$categoryLabel}.";

            $profileUrl = $wedding->publicProfileUrl();
            if ($profileUrl !== null) {
                $message .= " Veja o perfil do nosso casamento com os detalhes: {$profileUrl}";
            }

            return $message;
        }

        $normalizedRegion = filled($regionSlug) ? Str::lower(trim((string) $regionSlug)) : '';
        $regionName = $normalizedRegion !== '' && BrazilRegions::isValid($normalizedRegion)
            ? BrazilRegions::name($normalizedRegion)
            : null;

        if ($regionName !== null) {
            return "Olá, {$vendor->business_name}! Encontrei seu perfil no Nosso Voto e gostaria de conversar sobre {$categoryLabel} para um casamento em {$regionName}. Podemos falar sobre disponibilidade e orçamento?";
        }

        return "Olá, {$vendor->business_name}! Encontrei seu perfil no Nosso Voto e gostaria de conversar sobre {$categoryLabel} para um casamento. Podemos falar sobre disponibilidade e orçamento?";
    }

    /**
     * Build a safe server-side WhatsApp wa.me URL with a prefilled message.
     */
    public function buildWhatsappContactUrl(
        VendorProfile $vendor,
        ?Wedding $wedding = null,
        ?string $categoryFilter = null,
        ?string $regionSlug = null,
    ): ?string {
        $baseUrl = $vendor->whatsappUrl();

        if ($baseUrl === null) {
            return null;
        }

        $message = $this->buildInitialMessage($vendor, $wedding, $categoryFilter, $regionSlug);

        return "{$baseUrl}?text=".rawurlencode($message);
    }

    /**
     * Build a safe server-side Instagram Direct URL (ig.me/m/{username}).
     */
    public function buildInstagramContactUrl(VendorProfile $vendor): ?string
    {
        return $vendor->instagramContactUrl();
    }

    /**
     * Resolve the external destination URL strictly against allowed direct contact providers.
     */
    public function resolveDestinationUrl(
        VendorProfile $vendor,
        string $channel,
        ?Wedding $wedding = null,
        ?string $categoryFilter = null,
        ?string $regionSlug = null,
    ): ?string {
        return match ($channel) {
            VendorContactClick::CHANNEL_WHATSAPP => $this->buildWhatsappContactUrl(
                $vendor,
                $wedding,
                $categoryFilter,
                $regionSlug,
            ),
            VendorContactClick::CHANNEL_INSTAGRAM => $this->buildInstagramContactUrl($vendor),
            default => null,
        };
    }

    /**
     * Hash visitor identity using HMAC-SHA256 so raw IPs are never stored (LGPD).
     */
    public function buildVisitorHash(
        ?User $user,
        string $sessionId = '',
        string $ip = '',
        string $userAgent = '',
    ): string {
        $identifier = $user !== null
            ? 'user:'.$user->id
            : 'guest:'.($sessionId !== '' ? $sessionId : $ip.'|'.$userAgent);

        return hash_hmac('sha256', $identifier, (string) config('app.key'));
    }

    /**
     * Record a contact click while excluding self-clicks and deduplicating within 10 minutes.
     *
     * @return array{recorded: bool, click: ?VendorContactClick}
     */
    public function recordContactClick(
        VendorProfile $vendor,
        string $channel,
        string $source = VendorContactClick::SOURCE_CARD,
        ?User $user = null,
        ?Wedding $wedding = null,
        ?string $categoryContext = null,
        ?string $regionContext = null,
        string $sessionId = '',
        string $ip = '',
        string $userAgent = '',
    ): array {
        if (! in_array($channel, VendorContactClick::CHANNELS, true)) {
            return ['recorded' => false, 'click' => null];
        }

        if ($user !== null && $vendor->user_id === $user->id) {
            return ['recorded' => false, 'click' => null];
        }

        $safeSource = in_array($source, VendorContactClick::SOURCES, true)
            ? $source
            : VendorContactClick::SOURCE_CARD;

        $normalizedCategory = filled($categoryContext) ? Str::lower(trim((string) $categoryContext)) : '';
        $safeCategory = in_array($normalizedCategory, WeddingVendor::CATEGORIES, true)
            ? $normalizedCategory
            : null;

        $normalizedRegion = filled($regionContext) ? Str::lower(trim((string) $regionContext)) : '';
        $safeRegion = BrazilRegions::isValid($normalizedRegion)
            ? $normalizedRegion
            : null;

        $visitorHash = $this->buildVisitorHash($user, $sessionId, $ip, $userAgent);

        $alreadyRecorded = VendorContactClick::query()
            ->where('vendor_profile_id', $vendor->id)
            ->where('channel', $channel)
            ->where('visitor_hash', $visitorHash)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->exists();

        if ($alreadyRecorded) {
            return ['recorded' => false, 'click' => null];
        }

        $click = VendorContactClick::query()->create([
            'vendor_profile_id' => $vendor->id,
            'user_id' => $user?->id,
            'wedding_id' => $wedding?->id,
            'channel' => $channel,
            'source' => $safeSource,
            'category_context' => $safeCategory,
            'region_context' => $safeRegion,
            'visitor_hash' => $visitorHash,
            'created_at' => now(),
        ]);

        return ['recorded' => true, 'click' => $click];
    }

    /**
     * Compute aggregated contact click KPIs for the vendor dashboard in a single PostgreSQL query.
     *
     * @return array{
     *     total30Days: int,
     *     whatsapp30Days: int,
     *     instagram30Days: int,
     *     total7Days: int,
     *     totalAllTime: int,
     *     whatsappSharePercent: int,
     *     instagramSharePercent: int,
     * }
     */
    public function buildVendorMetrics(?VendorProfile $profile): array
    {
        if ($profile === null) {
            return [
                'total30Days' => 0,
                'whatsapp30Days' => 0,
                'instagram30Days' => 0,
                'total7Days' => 0,
                'totalAllTime' => 0,
                'whatsappSharePercent' => 0,
                'instagramSharePercent' => 0,
            ];
        }

        $thirtyDaysAgo = now()->subDays(30)->toDateTimeString();
        $sevenDaysAgo = now()->subDays(7)->toDateTimeString();

        $row = DB::table('vendor_contact_clicks')
            ->where('vendor_profile_id', $profile->id)
            ->selectRaw(
                'COUNT(*) AS total_all_time, '
                .'COUNT(*) FILTER (WHERE created_at >= ?) AS total_30_days, '
                .'COUNT(*) FILTER (WHERE created_at >= ?) AS total_7_days, '
                .'COUNT(*) FILTER (WHERE channel = ? AND created_at >= ?) AS whatsapp_30_days, '
                .'COUNT(*) FILTER (WHERE channel = ? AND created_at >= ?) AS instagram_30_days',
                [
                    $thirtyDaysAgo,
                    $sevenDaysAgo,
                    VendorContactClick::CHANNEL_WHATSAPP,
                    $thirtyDaysAgo,
                    VendorContactClick::CHANNEL_INSTAGRAM,
                    $thirtyDaysAgo,
                ],
            )
            ->first();

        $totalAllTime = (int) ($row->total_all_time ?? 0);
        $total30Days = (int) ($row->total_30_days ?? 0);
        $total7Days = (int) ($row->total_7_days ?? 0);
        $whatsapp30Days = (int) ($row->whatsapp_30_days ?? 0);
        $instagram30Days = (int) ($row->instagram_30_days ?? 0);

        if ($total30Days > 0) {
            $whatsappSharePercent = (int) round(($whatsapp30Days / $total30Days) * 100);
            $instagramSharePercent = 100 - $whatsappSharePercent;
        } else {
            $whatsappSharePercent = 0;
            $instagramSharePercent = 0;
        }

        return [
            'total30Days' => $total30Days,
            'whatsapp30Days' => $whatsapp30Days,
            'instagram30Days' => $instagram30Days,
            'total7Days' => $total7Days,
            'totalAllTime' => $totalAllTime,
            'whatsappSharePercent' => $whatsappSharePercent,
            'instagramSharePercent' => $instagramSharePercent,
        ];
    }

    private function resolveCategoryLabel(VendorProfile $vendor, ?string $categoryFilter): string
    {
        $normalized = filled($categoryFilter) ? Str::lower(trim((string) $categoryFilter)) : '';

        if ($normalized !== '' && in_array($normalized, WeddingVendor::CATEGORIES, true) && $vendor->hasCategory($normalized)) {
            return WeddingVendor::categoryLabels()[$normalized] ?? $vendor->categoryLabel();
        }

        return $vendor->categoryLabel();
    }
}
