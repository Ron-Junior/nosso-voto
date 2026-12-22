<?php

namespace App\Livewire\Vendor;

use App\Models\User;
use App\Models\VendorContactClick;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;
use App\Services\VendorContactService;
use App\Support\BrazilLocations;
use App\Support\BrazilRegions;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class VendorProfileModal extends Component
{
    public bool $showProfileModal = false;

    public string $business_name = '';

    public string $profile_category = 'fotografia';

    /**
     * @var list<string>
     */
    public array $profile_categories = ['fotografia'];

    public string $state = '';

    public string $city = '';

    /**
     * @var list<string>
     */
    public array $service_regions = [];

    public bool $serves_nationwide = false;

    public ?string $whatsapp = null;

    public ?string $instagram = null;

    public ?string $preferred_contact_channel = null;

    public ?string $description = null;

    public ?string $cover_image_url = null;

    #[On('open-vendor-profile-modal')]
    public function openProfileModal(): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile !== null) {
            $this->fillProfileForm($profile);
        } else {
            $this->prefillProfileFormFromUser($user);
        }

        $this->resetValidation();
        $this->showProfileModal = true;
    }

    public function closeProfileModal(): void
    {
        $this->showProfileModal = false;
        $this->resetFormFields();
        $this->resetValidation();
    }

    public function updatedState(): void
    {
        $this->state = Str::upper(trim($this->state));

        if (! BrazilLocations::isValidCityForState($this->state, $this->city)) {
            $this->city = '';
        }
    }

    public function updatedCity(): void
    {
        $this->city = trim($this->city);

        if ($this->vendorProfile === null && $this->service_regions === [] && $this->city !== '') {
            $resolved = BrazilRegions::resolveRegion($this->city, $this->state);

            if ($resolved !== null) {
                $this->service_regions = [$resolved];
            }
        }
    }

    public function addServiceRegion(string $slug): void
    {
        $normalized = Str::lower(trim($slug));

        if (! BrazilRegions::isValid($normalized)) {
            return;
        }

        $sanitized = BrazilRegions::sanitizeSlugs($this->service_regions);

        if (! in_array($normalized, $sanitized, true)) {
            $sanitized[] = $normalized;
            $this->service_regions = $sanitized;
        }

        $this->resetErrorBag('service_regions');
    }

    public function removeServiceRegion(string $slug): void
    {
        $normalized = Str::lower(trim($slug));
        $this->service_regions = array_values(array_filter(
            BrazilRegions::sanitizeSlugs($this->service_regions),
            fn (string $item): bool => $item !== $normalized,
        ));
    }

    public function updatedProfileCategory(string $value): void
    {
        if (! in_array($value, WeddingVendor::CATEGORIES, true)) {
            return;
        }

        $sanitized = VendorProfile::sanitizeCategories($this->profile_categories);

        if (count($sanitized) <= 1) {
            $this->profile_categories = [$value];

            return;
        }

        if (! in_array($value, $sanitized, true)) {
            $this->profile_categories = [$value, ...$sanitized];
        }
    }

    public function updatedProfileCategories(): void
    {
        $sanitized = VendorProfile::sanitizeCategories($this->profile_categories);
        $this->profile_categories = $sanitized;

        if ($sanitized !== [] && ! in_array($this->profile_category, $sanitized, true)) {
            $this->profile_category = $sanitized[0];
        }
    }

    public function saveProfile(): void
    {
        $this->saveVendorProfile();
    }

    public function saveVendorProfile(): void
    {
        $user = $this->authorizeVendorAccess();

        $this->state = Str::upper(trim($this->state));
        $this->city = trim($this->city);
        $this->service_regions = BrazilRegions::sanitizeSlugs($this->service_regions);
        $this->whatsapp = filled($this->whatsapp) ? trim((string) $this->whatsapp) : null;
        $this->instagram = filled($this->instagram) ? trim((string) $this->instagram) : null;
        $this->preferred_contact_channel = filled($this->preferred_contact_channel)
            ? Str::lower(trim((string) $this->preferred_contact_channel))
            : null;

        $validated = $this->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'profile_category' => ['nullable', Rule::in(WeddingVendor::CATEGORIES)],
            'profile_categories' => ['required', 'array', 'min:1'],
            'profile_categories.*' => ['required', 'string', Rule::in(WeddingVendor::CATEGORIES)],
            'state' => ['required', 'string', Rule::in(BrazilLocations::stateCodes())],
            'city' => ['required', 'string', Rule::in(BrazilLocations::citiesForState($this->state))],
            'service_regions' => ['array'],
            'service_regions.*' => ['string', Rule::in(BrazilRegions::slugs())],
            'serves_nationwide' => ['boolean'],
            'whatsapp' => ['nullable', 'string', 'max:50'],
            'instagram' => ['nullable', 'string', 'max:120'],
            'preferred_contact_channel' => ['nullable', 'string', Rule::in(VendorContactClick::CHANNELS)],
            'description' => ['nullable', 'string', 'max:2000'],
            'cover_image_url' => ['nullable', 'url', 'max:2048'],
        ], [
            'business_name.required' => 'Informe o nome comercial ou fantasia do seu negócio.',
            'profile_category.in' => 'Selecione uma categoria válida.',
            'profile_categories.required' => 'Selecione ao menos uma área de atuação.',
            'profile_categories.min' => 'Selecione ao menos uma área de atuação.',
            'profile_categories.*.in' => 'Selecione apenas áreas de atuação válidas.',
            'state.required' => 'Selecione o estado (UF) da cidade-base.',
            'state.in' => 'Selecione um estado (UF) válido.',
            'city.required' => 'Selecione a cidade-base (sede).',
            'city.in' => 'Selecione uma cidade válida para o estado escolhido.',
            'service_regions.*.in' => 'Selecione apenas regiões de atendimento válidas.',
            'preferred_contact_channel.in' => 'Selecione um canal preferido válido.',
            'cover_image_url.url' => 'Informe uma URL válida para a imagem de capa.',
        ]);

        $sanitizedRegions = BrazilRegions::sanitizeSlugs($validated['service_regions'] ?? []);
        $servesNationwide = (bool) ($validated['serves_nationwide'] ?? false);

        if ($sanitizedRegions === [] && ! $servesNationwide) {
            $this->addError('service_regions', 'Selecione ao menos uma região de atendimento ou ative "Atendo em todo o Brasil".');
        }

        $existingProfile = $this->vendorProfile;
        $rawWhatsapp = filled($validated['whatsapp'] ?? null) ? trim((string) $validated['whatsapp']) : null;
        $whatsappDigits = WeddingVendor::extractPhoneDigits($rawWhatsapp);
        $hasWhatsapp = strlen($whatsappDigits) >= 10;

        if ($rawWhatsapp !== null && ! $hasWhatsapp) {
            $this->addError('whatsapp', 'Informe um número de WhatsApp válido com DDD (mínimo 10 dígitos).');
        }

        $rawInstagram = filled($validated['instagram'] ?? null) ? trim((string) $validated['instagram']) : null;
        $normalizedInstagram = VendorContactService::normalizeInstagramHandle($rawInstagram);

        if ($rawInstagram !== null && $normalizedInstagram === null) {
            $this->addError('instagram', 'Informe um @usuario válido do Instagram (letras, números, ponto ou underline).');
        }

        $hasOfficialInstagram = $existingProfile?->officialInstagramHandle() !== null;
        $hasInstagram = $normalizedInstagram !== null || $hasOfficialInstagram;

        if (! $hasWhatsapp && ! $hasInstagram) {
            $this->addError('whatsapp', 'Informe pelo menos um canal de contato válido (WhatsApp ou Instagram).');
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $preferredChannel = $validated['preferred_contact_channel'] ?? null;

        if ($hasWhatsapp && $hasInstagram) {
            $resolvedPreferredChannel = in_array($preferredChannel, VendorContactClick::CHANNELS, true)
                ? $preferredChannel
                : VendorContactClick::CHANNEL_WHATSAPP;
        } elseif ($hasWhatsapp) {
            $resolvedPreferredChannel = VendorContactClick::CHANNEL_WHATSAPP;
        } else {
            $resolvedPreferredChannel = VendorContactClick::CHANNEL_INSTAGRAM;
        }

        $categories = VendorProfile::sanitizeCategories($validated['profile_categories']);
        $primaryCategory = filled($validated['profile_category'] ?? null) && in_array($validated['profile_category'], $categories, true)
            ? $validated['profile_category']
            : $categories[0];

        $payload = [
            'business_name' => trim($validated['business_name']),
            'category' => $primaryCategory,
            'categories' => $categories,
            'state' => Str::upper(trim($validated['state'])),
            'city' => trim($validated['city']),
            'serves_nationwide' => $servesNationwide,
            'whatsapp' => $hasWhatsapp ? $rawWhatsapp : null,
            'instagram' => $normalizedInstagram,
            'preferred_contact_channel' => $resolvedPreferredChannel,
            'description' => filled($validated['description']) ? trim((string) $validated['description']) : null,
            'cover_image_url' => filled($validated['cover_image_url']) ? trim((string) $validated['cover_image_url']) : null,
        ];

        $isUpdating = $existingProfile !== null;

        $profile = DB::transaction(function () use ($existingProfile, $user, $payload, $sanitizedRegions): VendorProfile {
            if ($existingProfile !== null) {
                $existingProfile->update($payload);
                $savedProfile = $existingProfile;
            } else {
                $savedProfile = VendorProfile::query()->create([
                    'user_id' => $user->id,
                    ...$payload,
                ]);
            }

            $savedProfile->syncServiceRegions($sanitizedRegions);

            return $savedProfile;
        });

        $freshProfile = $profile->fresh(['serviceRegions']);
        $user->setRelation('vendorProfile', $freshProfile);
        unset($this->vendorProfile);

        $this->showProfileModal = false;
        $this->resetFormFields();

        $this->dispatch('vendor-profile-updated');
        $this->dispatch('toast', message: $isUpdating
            ? 'Perfil profissional atualizado com sucesso.'
            : 'Perfil profissional criado com sucesso!');
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        $user = Auth::user();

        if ($user === null || ! ($user->isVendor() || $user->isAdmin())) {
            return null;
        }

        return $user->vendorProfile()->with('serviceRegions')->first();
    }

    public function render(): View
    {
        $selectedRegionLabels = [];

        if ($this->showProfileModal) {
            foreach (BrazilRegions::sanitizeSlugs($this->service_regions) as $slug) {
                $selectedRegionLabels[$slug] = BrazilRegions::name($slug) ?? $slug;
            }
        }

        return view('livewire.vendor.vendor-profile-modal', [
            'categoryLabels' => $this->showProfileModal ? WeddingVendor::categoryLabels() : [],
            'states' => $this->showProfileModal ? BrazilLocations::states() : [],
            'citiesForSelectedState' => $this->showProfileModal ? BrazilLocations::citiesForState($this->state) : [],
            'selectedRegionLabels' => $selectedRegionLabels,
            'officialInstagramHandle' => $this->showProfileModal ? $this->vendorProfile?->officialInstagramHandle() : null,
        ]);
    }

    private function authorizeVendorAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isVendor() || $user->isAdmin()), 403);

        return $user;
    }

    private function fillProfileForm(VendorProfile $profile): void
    {
        $this->business_name = $profile->business_name;
        $this->profile_category = $profile->category;
        $this->profile_categories = $profile->allCategories();
        $this->state = $profile->state;
        $this->city = $profile->city;
        $this->service_regions = $profile->serviceRegionSlugs();
        $this->serves_nationwide = (bool) $profile->serves_nationwide;
        $this->whatsapp = $profile->whatsapp;
        $this->instagram = $profile->instagram;
        $this->preferred_contact_channel = $profile->resolvedPreferredContactChannel();
        $this->description = $profile->description;
        $this->cover_image_url = $profile->cover_image_url;
    }

    private function prefillProfileFormFromUser(User $user): void
    {
        $userState = filled($user->state) ? Str::upper(trim((string) $user->state)) : '';
        $hasValidState = in_array($userState, BrazilLocations::stateCodes(), true);

        $this->business_name = $user->name;
        $this->profile_category = 'fotografia';
        $this->profile_categories = ['fotografia'];
        $this->state = $hasValidState ? $userState : 'SP';
        $this->city = $hasValidState && BrazilLocations::isValidCityForState($this->state, $user->city)
            ? trim((string) $user->city)
            : '';
        $initialRegion = $this->city !== '' ? BrazilRegions::resolveRegion($this->city, $this->state) : null;
        $this->service_regions = $initialRegion !== null ? [$initialRegion] : [];
        $this->serves_nationwide = false;
        $this->whatsapp = null;
        $this->instagram = null;
        $this->preferred_contact_channel = null;
        $this->description = null;
        $this->cover_image_url = null;
    }

    private function resetFormFields(): void
    {
        $this->reset([
            'business_name',
            'profile_category',
            'profile_categories',
            'state',
            'city',
            'service_regions',
            'serves_nationwide',
            'whatsapp',
            'instagram',
            'preferred_contact_channel',
            'description',
            'cover_image_url',
        ]);
    }
}
