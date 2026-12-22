<?php

namespace App\Services;

use App\Models\User;
use App\Models\VendorBlockedDate;
use App\Models\VendorContactClick;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;
use App\Support\BrazilLocations;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class VendorScheduleService
{
    /**
     * Compute counts and financial totals across all schedule entries for this vendor profile.
     *
     * @return array{
     *     totalEntriesCount: int,
     *     upcomingCount: int,
     *     pastCount: int,
     *     totalContracted: float,
     *     totalPaid: float,
     *     remainingToReceive: float,
     * }
     */
    public function buildSummary(?VendorProfile $profile): array
    {
        if ($profile === null) {
            return [
                'totalEntriesCount' => 0,
                'upcomingCount' => 0,
                'pastCount' => 0,
                'totalContracted' => 0.0,
                'totalPaid' => 0.0,
                'remainingToReceive' => 0.0,
            ];
        }

        $today = now()->toDateString();

        $row = WeddingVendor::query()
            ->leftJoin('weddings', 'weddings.id', '=', 'wedding_vendors.wedding_id')
            ->where('wedding_vendors.vendor_profile_id', $profile->id)
            ->selectRaw('
                COUNT(*) as total_count,
                COALESCE(SUM(wedding_vendors.contracted_amount), 0) as total_contracted,
                COALESCE(SUM(wedding_vendors.paid_amount), 0) as total_paid,
                COALESCE(SUM(CASE WHEN COALESCE(wedding_vendors.event_date, weddings.wedding_date) >= ? OR COALESCE(wedding_vendors.event_date, weddings.wedding_date) IS NULL THEN 1 ELSE 0 END), 0) as upcoming_count,
                COALESCE(SUM(CASE WHEN COALESCE(wedding_vendors.event_date, weddings.wedding_date) < ? THEN 1 ELSE 0 END), 0) as past_count
            ', [$today, $today])
            ->first();

        $totalContracted = round((float) ($row->total_contracted ?? 0), 2);
        $totalPaid = round((float) ($row->total_paid ?? 0), 2);

        return [
            'totalEntriesCount' => (int) ($row->total_count ?? 0),
            'upcomingCount' => (int) ($row->upcoming_count ?? 0),
            'pastCount' => (int) ($row->past_count ?? 0),
            'totalContracted' => $totalContracted,
            'totalPaid' => $totalPaid,
            'remainingToReceive' => round($totalContracted - $totalPaid, 2),
        ];
    }

    /**
     * Load unified chronological agenda entries combining platform couples and manual entries.
     *
     * @return Collection<int, WeddingVendor>
     */
    public function listEntries(
        VendorProfile $profile,
        string $periodFilter = 'upcoming',
        string $statusFilter = 'all',
        string $search = '',
    ): Collection {
        return $this->listEntriesQuery($profile, $periodFilter, $statusFilter, $search)->get();
    }

    /**
     * Paginate unified chronological agenda entries for the vendor list view.
     */
    public function paginateEntries(
        VendorProfile $profile,
        string $periodFilter = 'upcoming',
        string $statusFilter = 'all',
        string $search = '',
        int $perPage = 15,
        string $pageName = 'schedulePage',
    ): LengthAwarePaginator {
        return $this->listEntriesQuery($profile, $periodFilter, $statusFilter, $search)
            ->paginate($perPage, ['*'], $pageName);
    }

    /**
     * @return Builder<WeddingVendor>
     */
    private function listEntriesQuery(
        VendorProfile $profile,
        string $periodFilter = 'upcoming',
        string $statusFilter = 'all',
        string $search = '',
    ): Builder {
        $today = now()->toDateString();

        $query = WeddingVendor::query()
            ->select('wedding_vendors.*')
            ->with('wedding')
            ->leftJoin('weddings', 'weddings.id', '=', 'wedding_vendors.wedding_id')
            ->where('wedding_vendors.vendor_profile_id', $profile->id);

        if ($periodFilter === 'upcoming') {
            $query->where(function ($builder) use ($today): void {
                $builder->whereRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) >= ?', [$today])
                    ->orWhereRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) IS NULL');
            })
                ->orderByRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) ASC NULLS LAST')
                ->orderBy('wedding_vendors.id');
        } elseif ($periodFilter === 'past') {
            $query->whereRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) < ?', [$today])
                ->orderByRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) DESC NULLS LAST')
                ->orderByDesc('wedding_vendors.id');
        } else {
            $query->orderByRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) ASC NULLS LAST')
                ->orderBy('wedding_vendors.id');
        }

        $this->applyScheduleFilters($query, $statusFilter, $search);

        return $query;
    }

    /**
     * @return Collection<int, WeddingVendor>
     */
    public function calendarRangeEntries(
        VendorProfile $profile,
        string $rangeStart,
        string $rangeEnd,
        string $statusFilter = 'all',
        string $search = '',
    ): Collection {
        $query = WeddingVendor::query()
            ->select('wedding_vendors.*')
            ->with('wedding')
            ->leftJoin('weddings', 'weddings.id', '=', 'wedding_vendors.wedding_id')
            ->where('wedding_vendors.vendor_profile_id', $profile->id)
            ->whereRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) BETWEEN ? AND ?', [$rangeStart, $rangeEnd])
            ->orderByRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) ASC')
            ->orderBy('wedding_vendors.id');

        $this->applyScheduleFilters($query, $statusFilter, $search);

        return $query->get();
    }

    /**
     * @return Collection<int, WeddingVendor>
     */
    public function undatedEntries(
        VendorProfile $profile,
        string $statusFilter = 'all',
        string $search = '',
    ): Collection {
        $query = WeddingVendor::query()
            ->select('wedding_vendors.*')
            ->with('wedding')
            ->leftJoin('weddings', 'weddings.id', '=', 'wedding_vendors.wedding_id')
            ->where('wedding_vendors.vendor_profile_id', $profile->id)
            ->whereRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) IS NULL')
            ->orderBy('wedding_vendors.id');

        $this->applyScheduleFilters($query, $statusFilter, $search);

        return $query->get();
    }

    /**
     * Check blocked-date and same-day wedding conflicts for a given date.
     *
     * @return array{blockedDateConflict: ?VendorBlockedDate, sameDayWeddingsCount: int}
     */
    public function dateConflictInfo(
        VendorProfile $profile,
        string $eventDate,
        ?int $ignoreEntryId = null,
    ): array {
        $targetDate = CarbonImmutable::parse($eventDate)->toDateString();

        $blockedDateConflict = $profile->blockedDates()
            ->whereDate('blocked_date', $targetDate)
            ->first();

        $sameDayQuery = WeddingVendor::query()
            ->leftJoin('weddings', 'weddings.id', '=', 'wedding_vendors.wedding_id')
            ->where('wedding_vendors.vendor_profile_id', $profile->id)
            ->whereRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) = ?', [$targetDate]);

        if ($ignoreEntryId !== null) {
            $sameDayQuery->where('wedding_vendors.id', '!=', $ignoreEntryId);
        }

        return [
            'blockedDateConflict' => $blockedDateConflict,
            'sameDayWeddingsCount' => $sameDayQuery->count(),
        ];
    }

    /**
     * Resolve an existing VendorProfile or provision a minimal default profile for the vendor user.
     *
     * @param  array<string, mixed>  $fallback
     */
    public function resolveOrCreateProfileForUser(User $user, array $fallback = []): VendorProfile
    {
        $existing = $user->vendorProfile()->first();

        if ($existing !== null) {
            return $existing;
        }

        $rawState = (string) ($fallback['state'] ?? $user->state ?? '');
        $normalizedState = Str::upper(trim($rawState));
        $defaultState = in_array($normalizedState, BrazilLocations::stateCodes(), true)
            ? $normalizedState
            : 'SP';

        $cities = BrazilLocations::citiesForState($defaultState);
        $rawCity = (string) ($fallback['city'] ?? $user->city ?? '');
        $defaultCity = BrazilLocations::isValidCityForState($defaultState, $rawCity)
            ? trim($rawCity)
            : ($cities[0] ?? 'São Paulo');

        $sanitizedCategories = VendorProfile::sanitizeCategories($fallback['profile_categories'] ?? ['fotografia']);
        $candidatePrimary = (string) ($fallback['profile_category'] ?? '');
        $primaryCategory = in_array($candidatePrimary, WeddingVendor::CATEGORIES, true)
            ? $candidatePrimary
            : ($sanitizedCategories[0] ?? 'outros');
        $resolvedCategories = $sanitizedCategories !== []
            ? array_values(array_unique([$primaryCategory, ...$sanitizedCategories]))
            : [$primaryCategory];

        $rawWhatsapp = filled($fallback['whatsapp'] ?? null)
            ? trim((string) $fallback['whatsapp'])
            : (filled($fallback['contact_phone'] ?? null) ? trim((string) $fallback['contact_phone']) : null);
        $instagram = VendorContactService::normalizeInstagramHandle($fallback['instagram'] ?? null);

        if ($rawWhatsapp === null && $instagram === null) {
            $rawWhatsapp = '(11) 99999-0000';
        }

        $preferredChannel = $rawWhatsapp !== null
            ? VendorContactClick::CHANNEL_WHATSAPP
            : VendorContactClick::CHANNEL_INSTAGRAM;

        $profile = VendorProfile::query()->create([
            'user_id' => $user->id,
            'business_name' => filled($fallback['business_name'] ?? null) ? trim((string) $fallback['business_name']) : $user->name,
            'category' => $primaryCategory,
            'categories' => $resolvedCategories,
            'state' => $defaultState,
            'city' => $defaultCity,
            'whatsapp' => $rawWhatsapp,
            'instagram' => $instagram,
            'preferred_contact_channel' => $preferredChannel,
            'description' => filled($fallback['description'] ?? null) ? trim((string) $fallback['description']) : null,
            'cover_image_url' => filled($fallback['cover_image_url'] ?? null) ? trim((string) $fallback['cover_image_url']) : null,
        ]);

        $freshProfile = $profile->fresh();
        $user->setRelation('vendorProfile', $freshProfile);

        return $freshProfile;
    }

    /**
     * Apply shared status and search filters across list and calendar queries.
     *
     * @param  Builder<WeddingVendor>  $query
     */
    private function applyScheduleFilters(Builder $query, string $statusFilter, string $search): void
    {
        if ($statusFilter !== 'all' && in_array($statusFilter, WeddingVendor::STATUSES, true)) {
            $query->where('wedding_vendors.status', $statusFilter);
        }

        if (filled($search)) {
            $term = '%'.trim($search).'%';
            $query->where(function (Builder $builder) use ($term): void {
                $builder->whereLike('wedding_vendors.couple_names', $term, caseSensitive: false)
                    ->orWhereLike('wedding_vendors.event_city', $term, caseSensitive: false)
                    ->orWhereLike('wedding_vendors.event_venue', $term, caseSensitive: false)
                    ->orWhereLike('wedding_vendors.contact_name', $term, caseSensitive: false)
                    ->orWhereLike('wedding_vendors.notes', $term, caseSensitive: false)
                    ->orWhereLike('weddings.partner_1_name', $term, caseSensitive: false)
                    ->orWhereLike('weddings.partner_2_name', $term, caseSensitive: false)
                    ->orWhereLike('weddings.city', $term, caseSensitive: false)
                    ->orWhereLike('weddings.venue_name', $term, caseSensitive: false)
                    ->orWhereRaw("(COALESCE(weddings.partner_1_name, '') || ' & ' || COALESCE(weddings.partner_2_name, '')) ILIKE ?", [$term]);
            });
        }
    }
}
