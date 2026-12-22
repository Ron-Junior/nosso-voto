<?php

namespace App\Models;

use Database\Factories\PinterestInspirationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'wedding_id',
    'category',
    'categories',
    'type',
    'title',
    'pinterest_url',
    'image_url',
    'bride_notes',
    'source',
])]
class PinterestInspiration extends Model
{
    /** @use HasFactory<PinterestInspirationFactory> */
    use HasFactory;

    public const CATEGORY_DECORACAO = 'decoracao';

    public const CATEGORY_MAQUIAGEM = 'maquiagem';

    public const CATEGORY_PENTEADO = 'penteado';

    public const CATEGORY_FOTOGRAFIA = 'fotografia';

    public const CATEGORY_VESTIDO_TRAJES = 'vestido_trajes';

    public const CATEGORY_CONVITES_PAPELARIA = 'convites_papelaria';

    public const CATEGORY_BUQUE_FLORES = 'buque_flores';

    public const CATEGORY_LEMBRANCINHAS_MIMOS = 'lembrancinhas_mimos';

    public const CATEGORY_CERIMONIA_ESPACO = 'cerimonia_espaco';

    public const CATEGORY_ALIANCAS_ACESSORIOS = 'aliancas_acessorios';

    public const CATEGORIES = [
        self::CATEGORY_DECORACAO,
        self::CATEGORY_MAQUIAGEM,
        self::CATEGORY_PENTEADO,
        self::CATEGORY_FOTOGRAFIA,
        self::CATEGORY_VESTIDO_TRAJES,
        self::CATEGORY_CONVITES_PAPELARIA,
        self::CATEGORY_BUQUE_FLORES,
        self::CATEGORY_LEMBRANCINHAS_MIMOS,
        self::CATEGORY_CERIMONIA_ESPACO,
        self::CATEGORY_ALIANCAS_ACESSORIOS,
    ];

    public const TYPE_PIN = 'pin';

    public const TYPE_BOARD = 'board';

    public const TYPES = [
        self::TYPE_PIN,
        self::TYPE_BOARD,
    ];

    public const SOURCE_WEB = 'web';

    public const SOURCE_CHROME_EXTENSION = 'chrome_extension';

    public const SOURCE_PWA_SHARE = 'pwa_share';

    public const SOURCES = [
        self::SOURCE_WEB,
        self::SOURCE_CHROME_EXTENSION,
        self::SOURCE_PWA_SHARE,
    ];

    public const RESERVED_BOARD_SEGMENTS = [
        'pin',
        'search',
        'ideas',
        'today',
        'explore',
        'settings',
        'business',
        'login',
        'logout',
        'signup',
        'join',
        'about',
        'categories',
        'topics',
        'videos',
        'watch',
        'homefeed',
        'notifications',
        'messages',
        'resource',
        '_',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'categories' => 'array',
        ];
    }

    /**
     * Bootstrap defaults for inspiration type, capture source, and category sync.
     */
    protected static function booted(): void
    {
        static::creating(function (PinterestInspiration $inspiration): void {
            $inspiration->type = $inspiration->type ?: self::TYPE_PIN;
            $inspiration->source = $inspiration->source ?: self::SOURCE_WEB;

            $normalizedCategories = self::sanitizeCategories($inspiration->categories);
            $explicitCategory = filled($inspiration->category) && in_array($inspiration->category, self::CATEGORIES, true)
                ? $inspiration->category
                : null;

            if ($normalizedCategories !== []) {
                $inspiration->categories = $normalizedCategories;

                if ($explicitCategory === null || ! in_array($explicitCategory, $normalizedCategories, true)) {
                    $inspiration->category = $normalizedCategories[0];
                }
            } elseif ($explicitCategory !== null) {
                $inspiration->category = $explicitCategory;
                $inspiration->categories = [$explicitCategory];
            } else {
                $inspiration->category = self::CATEGORY_DECORACAO;
                $inspiration->categories = [self::CATEGORY_DECORACAO];
            }
        });

        static::updating(function (PinterestInspiration $inspiration): void {
            if ($inspiration->isDirty('categories')) {
                $normalizedCategories = self::sanitizeCategories($inspiration->categories);

                if ($normalizedCategories === []) {
                    $fallback = filled($inspiration->category) && in_array($inspiration->category, self::CATEGORIES, true)
                        ? $inspiration->category
                        : self::CATEGORY_DECORACAO;
                    $normalizedCategories = [$fallback];
                }

                $inspiration->categories = $normalizedCategories;

                if (! in_array($inspiration->category, $normalizedCategories, true)) {
                    $inspiration->category = $normalizedCategories[0];
                }
            } elseif ($inspiration->isDirty('category')) {
                $primary = filled($inspiration->category) && in_array($inspiration->category, self::CATEGORIES, true)
                    ? $inspiration->category
                    : self::CATEGORY_DECORACAO;
                $originalPrimary = $inspiration->getOriginal('category');
                $current = self::sanitizeCategories($inspiration->categories);

                if ($current === [] || $current === [$originalPrimary]) {
                    $current = [$primary];
                } elseif (! in_array($primary, $current, true)) {
                    $current = array_values(array_unique([$primary, ...$current]));
                }

                $inspiration->category = $primary;
                $inspiration->categories = $current;
            }
        });
    }

    /**
     * Filter and deduplicate a list of category slugs against valid inspiration categories.
     *
     * @return list<string>
     */
    public static function sanitizeCategories(mixed $categories): array
    {
        if (! is_array($categories)) {
            return [];
        }

        $clean = [];

        foreach ($categories as $item) {
            if (! is_string($item)) {
                continue;
            }

            $normalized = trim($item);

            if (in_array($normalized, self::CATEGORIES, true) && ! in_array($normalized, $clean, true)) {
                $clean[] = $normalized;
            }
        }

        return $clean;
    }

    /**
     * Normalize incoming category selection from forms/APIs without stripping invalid slugs
     * so Laravel validation rules can report 422/field errors accurately.
     *
     * @return list<string>
     */
    public static function normalizeCategoriesInput(mixed $categories = null, mixed $category = null): array
    {
        $rawList = [];

        if ($categories !== null) {
            $rawList = is_array($categories) ? $categories : [$categories];
        } elseif ($category !== null) {
            $rawList = [$category];
        }

        $normalized = [];

        foreach ($rawList as $item) {
            if (! is_scalar($item)) {
                continue;
            }

            $trimmed = trim((string) $item);

            if ($trimmed !== '' && ! in_array($trimmed, $normalized, true)) {
                $normalized[] = $trimmed;
            }
        }

        return $normalized;
    }

    /**
     * Human-readable labels for inspiration categories.
     *
     * @return array<string, string>
     */
    public static function categoryLabels(): array
    {
        return [
            self::CATEGORY_DECORACAO => 'Decoração',
            self::CATEGORY_MAQUIAGEM => 'Maquiagem',
            self::CATEGORY_PENTEADO => 'Penteado',
            self::CATEGORY_FOTOGRAFIA => 'Fotografia',
            self::CATEGORY_VESTIDO_TRAJES => 'Vestido & Trajes',
            self::CATEGORY_CONVITES_PAPELARIA => 'Convites & Papelaria',
            self::CATEGORY_BUQUE_FLORES => 'Buquê & Flores',
            self::CATEGORY_LEMBRANCINHAS_MIMOS => 'Lembrancinhas & Mimos',
            self::CATEGORY_CERIMONIA_ESPACO => 'Cerimônia & Espaço',
            self::CATEGORY_ALIANCAS_ACESSORIOS => 'Alianças & Acessórios',
        ];
    }

    /**
     * Human-readable labels for inspiration types.
     *
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_PIN => 'Pin',
            self::TYPE_BOARD => 'Pasta',
        ];
    }

    /**
     * Human-readable labels for capture sources.
     *
     * @return array<string, string>
     */
    public static function sourceLabels(): array
    {
        return [
            self::SOURCE_WEB => 'Painel Web',
            self::SOURCE_CHROME_EXTENSION => 'Extensão Chrome',
            self::SOURCE_PWA_SHARE => 'Atalho no Celular',
        ];
    }

    /**
     * Extract the first HTTP/HTTPS URL found across the given inputs.
     */
    public static function extractFirstUrl(?string ...$inputs): ?string
    {
        foreach ($inputs as $input) {
            if (blank($input)) {
                continue;
            }

            if (preg_match('/https?:\/\/[^\s<>"\'\]]+/i', (string) $input, $matches) === 1) {
                $url = rtrim($matches[0], ".,;:!?)]}'\"");

                if (filter_var($url, FILTER_VALIDATE_URL) !== false) {
                    return $url;
                }
            }
        }

        return null;
    }

    /**
     * Extract the first direct image URL (such as i.pinimg.com or image file URLs) from inputs.
     */
    public static function extractImageUrl(?string ...$inputs): ?string
    {
        foreach ($inputs as $input) {
            if (blank($input)) {
                continue;
            }

            if (preg_match_all('/https?:\/\/[^\s<>"\'\]]+/i', (string) $input, $matches) < 1) {
                continue;
            }

            foreach ($matches[0] as $rawMatch) {
                $url = rtrim($rawMatch, ".,;:!?)]}'\"");

                if (filter_var($url, FILTER_VALIDATE_URL) === false) {
                    continue;
                }

                $host = Str::lower((string) parse_url($url, PHP_URL_HOST));
                $path = Str::lower((string) parse_url($url, PHP_URL_PATH));

                if ($host === 'i.pinimg.com') {
                    return $url;
                }

                if ($host !== 's.pinimg.com' && preg_match('/\.(?:jpe?g|png|webp|gif)$/i', $path) === 1) {
                    return $url;
                }
            }
        }

        return null;
    }

    /**
     * Infer whether a Pinterest URL points to a board (pasta) or a single pin.
     */
    public static function inferTypeFromUrl(?string $url): string
    {
        if (blank($url)) {
            return self::TYPE_PIN;
        }

        $parsed = parse_url((string) $url);
        $host = Str::lower((string) ($parsed['host'] ?? ''));
        $path = trim((string) ($parsed['path'] ?? ''), '/');

        if ($host === '' || str_contains($host, 'pin.it')) {
            return self::TYPE_PIN;
        }

        if (str_contains($host, 'pinterest.') && ! preg_match('#(^|/)pin(/|$)#i', $path) && str_contains($path, '/')) {
            return self::TYPE_BOARD;
        }

        return self::TYPE_PIN;
    }

    /**
     * Normalize a Pinterest URL into a canonical comparison key.
     */
    public static function normalizeKey(?string $url): ?string
    {
        $trimmed = trim((string) $url);

        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parsed = parse_url($trimmed);

        if (! is_array($parsed)) {
            return null;
        }

        $scheme = Str::lower((string) ($parsed['scheme'] ?? ''));
        $host = Str::lower((string) ($parsed['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        $path = (string) ($parsed['path'] ?? '/');

        if (preg_match('#(?:^|/)pin/(\d+)(?:/|$)#i', $path, $matches) === 1) {
            return 'pin:'.$matches[1];
        }

        if (preg_match('/^(?:[a-z0-9-]+\.)*pinterest\.[a-z]{2,}(?:\.[a-z]{2})?$/i', $host) === 1) {
            $segments = array_values(array_filter(
                explode('/', trim($path, '/')),
                static fn (string $segment): bool => $segment !== '',
            ));

            if (count($segments) === 2) {
                $first = Str::lower($segments[0]);
                $second = Str::lower($segments[1]);

                if (! in_array($first, self::RESERVED_BOARD_SEGMENTS, true)) {
                    return "board:{$first}/{$second}";
                }
            }
        }

        $cleanPath = rtrim($path, '/');

        return 'url:'.Str::lower($host.$cleanPath);
    }

    /**
     * Return a sanitized title or a sensible fallback based on category and type.
     *
     * @param  string|array<int, mixed>  $category
     */
    public static function fallbackTitle(?string $title, string|array $category, string $type = self::TYPE_PIN): string
    {
        $clean = trim((string) $title);

        if ($clean !== '') {
            return Str::limit($clean, 255, '');
        }

        if (is_array($category)) {
            $sanitized = self::sanitizeCategories($category);
            $primaryCategory = $sanitized[0] ?? (
                isset($category[0]) && is_string($category[0])
                    ? trim($category[0])
                    : self::CATEGORY_DECORACAO
            );
        } else {
            $primaryCategory = $category;
        }

        $typeLabel = self::typeLabels()[$type] ?? 'Pin';
        $categoryLabel = self::categoryLabels()[$primaryCategory] ?? 'Inspiração';

        return "{$typeLabel} de {$categoryLabel}";
    }

    public function scopeForCategory(Builder $query, string $category): Builder
    {
        return $query->where(function (Builder $builder) use ($category): void {
            $builder->where('pinterest_inspirations.category', $category)
                ->orWhereRaw('pinterest_inspirations.categories @> ?::jsonb', [json_encode([$category])]);
        });
    }

    /**
     * @param  array<int, mixed>  $categories
     */
    public function scopeForAnyCategory(Builder $query, array $categories): Builder
    {
        $clean = self::sanitizeCategories($categories);

        if ($clean === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $builder) use ($clean): void {
            $builder->whereIn('pinterest_inspirations.category', $clean);

            foreach ($clean as $category) {
                $builder->orWhereRaw('pinterest_inspirations.categories @> ?::jsonb', [json_encode([$category])]);
            }
        });
    }

    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    /**
     * Return all categories assigned to this inspiration, preserving order.
     *
     * @return list<string>
     */
    public function allCategories(): array
    {
        $categories = self::sanitizeCategories($this->categories);
        $primary = filled($this->category) ? $this->category : null;

        if ($primary !== null && in_array($primary, self::CATEGORIES, true) && ! in_array($primary, $categories, true)) {
            $categories = [$primary, ...$categories];
        }

        return $categories !== [] ? $categories : [self::CATEGORY_DECORACAO];
    }

    /**
     * Return human-readable labels indexed by category slug.
     *
     * @return array<string, string>
     */
    public function categoryLabelsList(): array
    {
        $allLabels = self::categoryLabels();
        $result = [];

        foreach ($this->allCategories() as $slug) {
            $result[$slug] = $allLabels[$slug] ?? ucfirst($slug);
        }

        return $result;
    }

    public function categoriesSummaryLabel(): string
    {
        $labels = array_values($this->categoryLabelsList());
        $count = count($labels);

        if ($count === 0) {
            return $this->categoryLabel();
        }

        if ($count === 1) {
            return $labels[0];
        }

        $last = array_pop($labels);

        return implode(', ', $labels).' e '.$last;
    }

    public function hasCategory(string $category): bool
    {
        return in_array($category, $this->allCategories(), true);
    }

    public function categoryLabel(): string
    {
        return self::categoryLabels()[$this->category] ?? ucfirst($this->category);
    }

    public function typeLabel(): string
    {
        return self::typeLabels()[$this->type] ?? ucfirst($this->type);
    }

    public function sourceLabel(): string
    {
        return self::sourceLabels()[$this->source] ?? ucfirst($this->source);
    }

    public function isBoard(): bool
    {
        return $this->type === self::TYPE_BOARD;
    }

    public function isPin(): bool
    {
        return $this->type === self::TYPE_PIN;
    }

    public function normalizedKey(): ?string
    {
        return self::normalizeKey($this->pinterest_url);
    }
}
