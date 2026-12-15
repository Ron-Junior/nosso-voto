<?php

namespace App\Livewire\Vendor;

use App\Models\User;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;
use App\Support\BrazilLocations;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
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

    public string $whatsapp = '';

    public ?string $instagram = null;

    public ?string $description = null;

    public ?string $cover_image_url = null;

    public ?string $price_from = null;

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

        $validated = $this->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'profile_category' => ['nullable', Rule::in(WeddingVendor::CATEGORIES)],
            'profile_categories' => ['required', 'array', 'min:1'],
            'profile_categories.*' => ['required', 'string', Rule::in(WeddingVendor::CATEGORIES)],
            'state' => ['required', 'string', Rule::in(BrazilLocations::stateCodes())],
            'city' => ['required', 'string', Rule::in(BrazilLocations::citiesForState($this->state))],
            'whatsapp' => ['required', 'string', 'max:50'],
            'instagram' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'cover_image_url' => ['nullable', 'url', 'max:2048'],
            'price_from' => ['nullable', 'numeric', 'min:0'],
        ], [
            'business_name.required' => 'Informe o nome comercial ou fantasia do seu negócio.',
            'profile_category.in' => 'Selecione uma categoria válida.',
            'profile_categories.required' => 'Selecione ao menos uma área de atuação.',
            'profile_categories.min' => 'Selecione ao menos uma área de atuação.',
            'profile_categories.*.in' => 'Selecione apenas áreas de atuação válidas.',
            'state.required' => 'Selecione o estado (UF) de atuação.',
            'state.in' => 'Selecione um estado (UF) válido.',
            'city.required' => 'Selecione a cidade de atuação.',
            'city.in' => 'Selecione uma cidade válida para o estado escolhido.',
            'whatsapp.required' => 'Informe o WhatsApp comercial para atendimento.',
            'cover_image_url.url' => 'Informe uma URL válida para a imagem de capa.',
            'price_from.numeric' => 'O valor inicial deve ser numérico.',
            'price_from.min' => 'O valor inicial não pode ser negativo.',
        ]);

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
            'whatsapp' => trim($validated['whatsapp']),
            'instagram' => filled($validated['instagram']) ? trim((string) $validated['instagram']) : null,
            'description' => filled($validated['description']) ? trim((string) $validated['description']) : null,
            'cover_image_url' => filled($validated['cover_image_url']) ? trim((string) $validated['cover_image_url']) : null,
            'price_from' => filled($validated['price_from']) ? $validated['price_from'] : null,
        ];

        $profile = $this->vendorProfile;

        if ($profile !== null) {
            $profile->update($payload);
            $message = 'Perfil profissional atualizado com sucesso.';
        } else {
            $profile = VendorProfile::query()->create([
                'user_id' => $user->id,
                ...$payload,
            ]);
            $message = 'Perfil profissional criado com sucesso!';
        }

        $freshProfile = $profile->fresh();
        $user->setRelation('vendorProfile', $freshProfile);
        unset($this->vendorProfile);

        $this->showProfileModal = false;
        $this->resetFormFields();

        $this->dispatch('vendor-profile-updated');
        $this->dispatch('toast', message: $message);
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        $user = Auth::user();

        if ($user === null || ! ($user->isVendor() || $user->isAdmin())) {
            return null;
        }

        return $user->vendorProfile()->first();
    }

    public function render(): View
    {
        return view('livewire.vendor.vendor-profile-modal', [
            'categoryLabels' => $this->showProfileModal ? WeddingVendor::categoryLabels() : [],
            'states' => $this->showProfileModal ? BrazilLocations::states() : [],
            'citiesForSelectedState' => $this->showProfileModal ? BrazilLocations::citiesForState($this->state) : [],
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
        $this->whatsapp = $profile->whatsapp;
        $this->instagram = $profile->instagram;
        $this->description = $profile->description;
        $this->cover_image_url = $profile->cover_image_url;
        $this->price_from = $profile->price_from !== null
            ? number_format((float) $profile->price_from, 2, '.', '')
            : null;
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
        $this->whatsapp = '';
        $this->instagram = null;
        $this->description = null;
        $this->cover_image_url = null;
        $this->price_from = null;
    }

    private function resetFormFields(): void
    {
        $this->reset([
            'business_name',
            'profile_category',
            'profile_categories',
            'state',
            'city',
            'whatsapp',
            'instagram',
            'description',
            'cover_image_url',
            'price_from',
        ]);
    }
}
