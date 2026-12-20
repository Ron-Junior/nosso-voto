<?php

namespace App\Http\Controllers\Extension;

use App\Http\Controllers\Controller;
use App\Models\PinterestInspiration;
use App\Models\User;
use App\Services\PinterestMetadataResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ExtensionInspirationController extends Controller
{
    /**
     * Return current web session state, CSRF token, categories, and saved inspirations.
     */
    public function session(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return $this->noStoreJson([
                'authenticated' => false,
                'can_use_extension' => false,
                'user' => null,
                'app_url' => rtrim((string) config('app.url'), '/'),
                'csrf_token' => csrf_token(),
                'login_url' => route('login'),
                'inspirations_url' => route('inspirations.index'),
                'categories' => $this->categoriesPayload(),
                'items' => [],
            ]);
        }

        $canUseExtension = $this->canUseExtension($user);
        $items = [];

        if ($canUseExtension) {
            $wedding = $user->wedding()->first();

            if ($wedding !== null) {
                $items = $wedding->pinterestInspirations()
                    ->latest('id')
                    ->get(['id', 'category', 'categories', 'type', 'title', 'pinterest_url', 'image_url'])
                    ->map(fn (PinterestInspiration $inspiration): array => $this->serializeItem($inspiration))
                    ->values()
                    ->all();
            }
        }

        return $this->noStoreJson([
            'authenticated' => true,
            'can_use_extension' => $canUseExtension,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'role_label' => $user->roleLabel(),
            ],
            'app_url' => rtrim((string) config('app.url'), '/'),
            'csrf_token' => csrf_token(),
            'login_url' => route('login'),
            'inspirations_url' => route('inspirations.index'),
            'categories' => $this->categoriesPayload(),
            'items' => $items,
        ]);
    }

    /**
     * Save a Pinterest pin or board using the authenticated couple/admin web session.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return $this->noStoreJson([
                'message' => 'Faça login no Nosso Voto para salvar inspirações.',
                'login_url' => route('login'),
            ], 401);
        }

        if (! $this->canUseExtension($user)) {
            return $this->noStoreJson([
                'message' => 'Apenas contas de noivos podem salvar inspirações pela extensão.',
            ], 403);
        }

        $rawUrl = trim((string) ($request->input('pinterest_url') ?? $request->input('url') ?? ''));
        $rawNotes = $request->input('bride_notes') ?? $request->input('notes');
        $rawType = $request->input('type');
        $resolvedType = filled($rawType)
            ? (string) $rawType
            : PinterestInspiration::inferTypeFromUrl($rawUrl);

        $rawCategories = PinterestInspiration::normalizeCategoriesInput(
            $request->input('categories'),
            $request->input('category'),
        );

        $validator = Validator::make([
            'categories' => $rawCategories,
            'type' => $resolvedType,
            'pinterest_url' => $rawUrl,
            'title' => $request->input('title'),
            'image_url' => $request->input('image_url'),
            'bride_notes' => $rawNotes,
        ], [
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['required', 'string', Rule::in(PinterestInspiration::CATEGORIES)],
            'type' => ['required', Rule::in(PinterestInspiration::TYPES)],
            'pinterest_url' => ['required', 'url', 'max:2048'],
            'title' => ['nullable', 'string', 'max:255'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'bride_notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'categories.required' => 'Escolha pelo menos uma categoria para a inspiração.',
            'categories.array' => 'Escolha pelo menos uma categoria válida.',
            'categories.min' => 'Escolha pelo menos uma categoria para a inspiração.',
            'categories.*.in' => 'Categoria inválida. Use uma das opções: '.implode(', ', PinterestInspiration::CATEGORIES).'.',
            'type.in' => 'Tipo inválido. Use pin ou board.',
            'pinterest_url.required' => 'Informe a URL do Pin ou Pasta do Pinterest.',
            'pinterest_url.url' => 'Informe uma URL válida do Pinterest.',
            'image_url.url' => 'Informe uma URL de imagem válida.',
        ]);

        if ($validator->fails()) {
            return $this->noStoreJson([
                'message' => 'Dados inválidos para salvar inspiração.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $validated = $validator->validated();
        $selectedCategories = PinterestInspiration::sanitizeCategories($validated['categories']);
        $wedding = $user->resolveOrCreateWedding();
        $pinterestUrl = trim($validated['pinterest_url']);
        $normalizedKey = PinterestInspiration::normalizeKey($pinterestUrl);

        if ($normalizedKey !== null) {
            $existing = $wedding->pinterestInspirations()
                ->latest('id')
                ->get(['id', 'wedding_id', 'category', 'categories', 'type', 'title', 'pinterest_url', 'image_url', 'bride_notes', 'source'])
                ->first(fn (PinterestInspiration $item): bool => $item->normalizedKey() === $normalizedKey);

            if ($existing !== null) {
                return $this->noStoreJson([
                    'already_saved' => true,
                    'message' => "Este item já estava salvo em {$existing->categoriesSummaryLabel()}.",
                    'data' => $this->serializeItem($existing, true),
                ]);
            }
        }

        $imageUrl = filled($validated['image_url'] ?? null) ? trim((string) $validated['image_url']) : null;
        $rawTitle = $validated['title'] ?? null;

        if ($imageUrl === null) {
            $resolvedMeta = app(PinterestMetadataResolver::class)->resolve($pinterestUrl);
            $imageUrl = $resolvedMeta['image_url'];

            if (blank($rawTitle) && filled($resolvedMeta['title'])) {
                $rawTitle = Str::limit($resolvedMeta['title'], 255, '');
            }
        }

        $inspiration = $wedding->pinterestInspirations()->create([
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
            'source' => PinterestInspiration::SOURCE_CHROME_EXTENSION,
        ]);

        return $this->noStoreJson([
            'already_saved' => false,
            'message' => 'Inspiração salva com sucesso no Nosso Voto.',
            'data' => $this->serializeItem($inspiration, true),
        ], 201);
    }

    /**
     * Update categories of a saved inspiration belonging strictly to the authenticated couple's wedding.
     */
    public function update(Request $request, int $inspiration): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return $this->noStoreJson([
                'updated' => false,
                'message' => 'Faça login no Nosso Voto para atualizar inspirações.',
                'login_url' => route('login'),
            ], 401);
        }

        if (! $this->canUseExtension($user)) {
            return $this->noStoreJson([
                'updated' => false,
                'message' => 'Apenas contas de noivos podem atualizar inspirações pela extensão.',
            ], 403);
        }

        $wedding = $user->wedding()->first();
        $item = $wedding?->pinterestInspirations()->whereKey($inspiration)->first();

        if ($item === null) {
            return $this->noStoreJson([
                'updated' => false,
                'message' => 'Inspiração não encontrada.',
            ], 404);
        }

        $rawCategories = PinterestInspiration::normalizeCategoriesInput(
            $request->input('categories'),
            $request->input('category'),
        );

        $validator = Validator::make([
            'categories' => $rawCategories,
        ], [
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['required', 'string', Rule::in(PinterestInspiration::CATEGORIES)],
        ], [
            'categories.required' => 'Escolha pelo menos uma categoria para a inspiração.',
            'categories.array' => 'Escolha pelo menos uma categoria válida.',
            'categories.min' => 'Escolha pelo menos uma categoria para a inspiração.',
            'categories.*.in' => 'Categoria inválida. Use uma das opções: '.implode(', ', PinterestInspiration::CATEGORIES).'.',
        ]);

        if ($validator->fails()) {
            return $this->noStoreJson([
                'updated' => false,
                'message' => 'Dados inválidos para atualizar categorias.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $selectedCategories = PinterestInspiration::sanitizeCategories($validator->validated()['categories']);

        $item->update([
            'category' => $selectedCategories[0],
            'categories' => $selectedCategories,
        ]);

        $fresh = $item->fresh();

        return $this->noStoreJson([
            'updated' => true,
            'message' => "Categorias atualizadas para {$fresh->categoriesSummaryLabel()}.",
            'data' => $this->serializeItem($fresh, true),
        ]);
    }

    /**
     * Remove a saved inspiration belonging strictly to the authenticated couple's wedding.
     */
    public function destroy(Request $request, int $inspiration): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return $this->noStoreJson([
                'deleted' => false,
                'message' => 'Faça login no Nosso Voto para remover inspirações.',
                'login_url' => route('login'),
            ], 401);
        }

        if (! $this->canUseExtension($user)) {
            return $this->noStoreJson([
                'deleted' => false,
                'message' => 'Apenas contas de noivos podem remover inspirações pela extensão.',
            ], 403);
        }

        $wedding = $user->wedding()->first();
        $item = $wedding?->pinterestInspirations()->whereKey($inspiration)->first();

        if ($item === null) {
            return $this->noStoreJson([
                'deleted' => false,
                'message' => 'Inspiração não encontrada.',
            ], 404);
        }

        $id = $item->id;
        $key = $item->normalizedKey();
        $item->delete();

        return $this->noStoreJson([
            'deleted' => true,
            'id' => $id,
            'key' => $key,
            'message' => 'Inspiração removida do Nosso Voto.',
        ]);
    }

    private function canUseExtension(User $user): bool
    {
        return $user->isCouple() || $user->isAdmin();
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function categoriesPayload(): array
    {
        $categories = [];

        foreach (PinterestInspiration::categoryLabels() as $key => $label) {
            $categories[] = [
                'key' => $key,
                'label' => $label,
            ];
        }

        return $categories;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeItem(PinterestInspiration $inspiration, bool $includeMeta = false): array
    {
        $payload = [
            'id' => $inspiration->id,
            'key' => $inspiration->normalizedKey(),
            'category' => $inspiration->category,
            'category_label' => $inspiration->categoryLabel(),
            'categories' => $inspiration->allCategories(),
            'category_labels' => array_values($inspiration->categoryLabelsList()),
            'categories_label' => $inspiration->categoriesSummaryLabel(),
            'type' => $inspiration->type,
            'title' => $inspiration->title,
            'pinterest_url' => $inspiration->pinterest_url,
            'image_url' => $inspiration->image_url,
        ];

        if ($includeMeta) {
            $payload['bride_notes'] = $inspiration->bride_notes;
            $payload['source'] = $inspiration->source;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function noStoreJson(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)->header('Cache-Control', 'no-store');
    }
}
