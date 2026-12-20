<?php

namespace App\Livewire\Wedding\Modals;

use App\Models\PinterestInspiration;
use App\Models\User;
use App\Models\Wedding;
use App\Services\PinterestMetadataResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class InspirationFormModal extends Component
{
    #[Locked]
    public ?int $inspirationId = null;

    /**
     * @var list<string>
     */
    public array $categories = [];

    public string $type = PinterestInspiration::TYPE_PIN;

    public string $title = '';

    public string $pinterest_url = '';

    public ?string $image_url = null;

    public ?string $bride_notes = null;

    public function mount(?int $inspirationId = null, ?string $presetCategory = null): void
    {
        $this->authorizeCoupleAccess();

        if ($inspirationId !== null) {
            $wedding = $this->wedding;
            abort_if($wedding === null, 404);

            $inspiration = $wedding->pinterestInspirations()->findOrFail($inspirationId);

            $this->inspirationId = $inspiration->id;
            $this->categories = $inspiration->allCategories();
            $this->type = $inspiration->type;
            $this->title = $inspiration->title;
            $this->pinterest_url = $inspiration->pinterest_url;
            $this->image_url = $inspiration->image_url;
            $this->bride_notes = $inspiration->bride_notes;

            return;
        }

        if (filled($presetCategory) && in_array($presetCategory, PinterestInspiration::CATEGORIES, true)) {
            $this->categories = [$presetCategory];
        }
    }

    #[Computed]
    public function wedding(): ?Wedding
    {
        return $this->authorizeCoupleAccess()->wedding()->first();
    }

    public function save(): void
    {
        $user = $this->authorizeCoupleAccess();

        $this->categories = PinterestInspiration::normalizeCategoriesInput($this->categories);

        $validated = $this->validate([
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['required', 'string', Rule::in(PinterestInspiration::CATEGORIES)],
            'type' => ['required', Rule::in(PinterestInspiration::TYPES)],
            'pinterest_url' => ['required', 'url', 'max:2048'],
            'title' => ['nullable', 'string', 'max:255'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'bride_notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'categories.required' => 'Selecione pelo menos uma categoria para a inspiração.',
            'categories.array' => 'Selecione pelo menos uma categoria válida.',
            'categories.min' => 'Selecione pelo menos uma categoria para a inspiração.',
            'categories.*.in' => 'Selecione apenas categorias válidas ('.implode(', ', PinterestInspiration::categoryLabels()).').',
            'type.in' => 'Selecione se a referência é um Pin ou uma Pasta.',
            'pinterest_url.required' => 'Cole o link do Pin ou da Pasta do Pinterest.',
            'pinterest_url.url' => 'Informe uma URL válida do Pinterest (ex.: https://br.pinterest.com/pin/...).',
            'image_url.url' => 'Informe uma URL de imagem válida ou deixe em branco.',
        ]);

        $selectedCategories = PinterestInspiration::sanitizeCategories($validated['categories']);
        $hadWedding = $this->wedding !== null;
        $wedding = $user->resolveOrCreateWedding();
        unset($this->wedding);

        $pinterestUrl = trim($validated['pinterest_url']);
        $imageUrl = filled($validated['image_url'] ?? null) ? trim((string) $validated['image_url']) : null;
        $rawTitle = $validated['title'] ?? null;

        if ($imageUrl === null) {
            $resolvedMeta = app(PinterestMetadataResolver::class)->resolve($pinterestUrl);
            $imageUrl = $resolvedMeta['image_url'];

            if (blank($rawTitle) && filled($resolvedMeta['title'])) {
                $rawTitle = Str::limit($resolvedMeta['title'], 255, '');
            }
        }

        $payload = [
            'category' => $selectedCategories[0],
            'categories' => $selectedCategories,
            'type' => $validated['type'],
            'title' => PinterestInspiration::fallbackTitle(
                $rawTitle,
                $selectedCategories,
                $validated['type'],
            ),
            'pinterest_url' => $pinterestUrl,
            'image_url' => $imageUrl,
            'bride_notes' => filled($validated['bride_notes'] ?? null) ? trim((string) $validated['bride_notes']) : null,
        ];

        if ($this->inspirationId !== null) {
            $inspiration = $wedding->pinterestInspirations()->findOrFail($this->inspirationId);
            $inspiration->update($payload);
            $message = 'Inspiração atualizada com sucesso.';
        } else {
            $wedding->pinterestInspirations()->create([
                ...$payload,
                'source' => PinterestInspiration::SOURCE_WEB,
            ]);
            $message = 'Inspiração salva no moodboard com sucesso.';
        }

        $this->dispatch('inspirations-updated', weddingAutoCreated: ! $hadWedding);
        $this->dispatch('toast', message: $message);
        $this->dispatch('close-modal');
    }

    public function render(): View
    {
        return view('livewire.wedding.modals.inspiration-form-modal', [
            'categoryLabels' => PinterestInspiration::categoryLabels(),
            'typeLabels' => PinterestInspiration::typeLabels(),
        ]);
    }

    private function authorizeCoupleAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user;
    }
}
