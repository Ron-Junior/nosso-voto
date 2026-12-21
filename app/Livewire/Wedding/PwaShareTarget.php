<?php

namespace App\Livewire\Wedding;

use App\Jobs\EnrichPinterestInspirationMetadataJob;
use App\Models\PinterestInspiration;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Salvar Pin Compartilhado — Nosso Voto')]
class PwaShareTarget extends Component
{
    public string $title = '';

    public string $text = '';

    public string $url = '';

    public string $pinterest_url = '';

    /**
     * @var list<string>
     */
    public array $categories = [];

    public string $type = PinterestInspiration::TYPE_PIN;

    public ?string $image_url = null;

    public ?string $bride_notes = null;

    #[Locked]
    public ?int $savedInspirationId = null;

    public function mount(?string $title = null, ?string $text = null, ?string $url = null, ?string $image_url = null): void
    {
        $this->authorizeCoupleAccess();

        $this->title = trim((string) ($title ?? request()->query('title', '')));
        $this->text = trim((string) ($text ?? request()->query('text', '')));
        $this->url = trim((string) ($url ?? request()->query('url', '')));

        $incomingImageUrl = trim((string) ($image_url ?? request()->query('image_url', '')));
        if ($incomingImageUrl !== '' && filter_var($incomingImageUrl, FILTER_VALIDATE_URL) !== false) {
            $this->image_url = $incomingImageUrl;
        }

        $this->syncUrlFromIncomingShare();
    }

    public function updatedUrl(): void
    {
        $this->syncUrlFromIncomingShare();
    }

    public function updatedText(): void
    {
        $this->syncUrlFromIncomingShare();
    }

    public function updatedPinterestUrl(string $value): void
    {
        $trimmed = trim($value);

        if ($trimmed !== '') {
            $this->type = PinterestInspiration::inferTypeFromUrl($trimmed);
        }
    }

    public function saveToCategory(string $category): void
    {
        $this->quickSave($category);
    }

    public function quickSave(string $category): void
    {
        $this->authorizeCoupleAccess();

        abort_unless(in_array($category, PinterestInspiration::CATEGORIES, true), 422);

        $this->categories = [$category];
        $this->saveInspiration();
    }

    public function save(): void
    {
        $this->saveInspiration();
    }

    public function saveInspiration(): void
    {
        $user = $this->authorizeCoupleAccess();

        if (blank($this->pinterest_url)) {
            $this->syncUrlFromIncomingShare();
        }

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
            'categories.required' => 'Escolha pelo menos uma categoria para salvar a inspiração.',
            'categories.array' => 'Escolha pelo menos uma categoria válida.',
            'categories.min' => 'Escolha pelo menos uma categoria para salvar a inspiração.',
            'categories.*.in' => 'Categoria inválida. Escolha entre: '.implode(', ', PinterestInspiration::categoryLabels()).'.',
            'type.in' => 'Selecione se a referência é Pin ou Pasta.',
            'pinterest_url.required' => 'Nenhuma URL válida foi identificada no compartilhamento. Cole o link do Pinterest abaixo.',
            'pinterest_url.url' => 'Informe uma URL válida do Pinterest.',
            'image_url.url' => 'Informe uma URL válida de imagem.',
        ]);

        $selectedCategories = PinterestInspiration::sanitizeCategories($validated['categories']);
        $wedding = $user->resolveOrCreateWedding();
        $pinterestUrl = trim($validated['pinterest_url']);
        $imageUrl = filled($validated['image_url'] ?? null) ? trim((string) $validated['image_url']) : null;
        $rawTitle = trim((string) ($validated['title'] ?? ''));
        $hasManualTitle = $rawTitle !== '' && $rawTitle !== $pinterestUrl;

        $inspiration = $wedding->pinterestInspirations()->create([
            'category' => $selectedCategories[0],
            'categories' => $selectedCategories,
            'type' => $validated['type'],
            'title' => PinterestInspiration::fallbackTitle(
                $hasManualTitle ? $rawTitle : null,
                $selectedCategories,
                $validated['type'],
            ),
            'pinterest_url' => $pinterestUrl,
            'image_url' => $imageUrl,
            'bride_notes' => filled($validated['bride_notes'] ?? null) ? trim((string) $validated['bride_notes']) : null,
            'source' => PinterestInspiration::SOURCE_PWA_SHARE,
        ]);

        if ($imageUrl === null) {
            EnrichPinterestInspirationMetadataJob::dispatch(
                $inspiration->id,
                allowTitleOverride: ! $hasManualTitle,
                allowTypeOverride: true,
            );
        }

        $this->savedInspirationId = $inspiration->id;
        unset($this->savedInspiration);
        $this->dispatch('toast', message: "Inspiração salva em {$inspiration->categoriesSummaryLabel()} com sucesso!");
    }

    #[Computed]
    public function savedInspiration(): ?PinterestInspiration
    {
        if ($this->savedInspirationId === null) {
            return null;
        }

        $wedding = $this->authorizeCoupleAccess()->wedding()->first();

        if ($wedding === null) {
            return null;
        }

        return $wedding->pinterestInspirations()->find($this->savedInspirationId);
    }

    public function render(): View
    {
        $this->authorizeCoupleAccess();

        return view('livewire.wedding.pwa-share-target', [
            'categoryLabels' => PinterestInspiration::categoryLabels(),
            'typeLabels' => PinterestInspiration::typeLabels(),
            'savedInspiration' => $this->savedInspiration,
        ]);
    }

    private function authorizeCoupleAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user;
    }

    private function syncUrlFromIncomingShare(): void
    {
        $extracted = PinterestInspiration::extractFirstUrl($this->url, $this->text, $this->title);

        if ($extracted !== null) {
            $this->pinterest_url = $extracted;
            $this->type = PinterestInspiration::inferTypeFromUrl($extracted);
        }

        if (blank($this->image_url)) {
            $embeddedImage = PinterestInspiration::extractImageUrl($this->url, $this->text, $this->title);
            if ($embeddedImage !== null) {
                $this->image_url = $embeddedImage;
            }
        }
    }
}
