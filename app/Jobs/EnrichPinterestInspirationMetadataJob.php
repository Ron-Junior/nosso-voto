<?php

namespace App\Jobs;

use App\Models\PinterestInspiration;
use App\Services\PinterestMetadataResolver;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class EnrichPinterestInspirationMetadataJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public int $uniqueFor = 120;

    public function __construct(
        public readonly int $inspirationId,
        public readonly bool $allowTitleOverride = false,
        public readonly bool $allowTypeOverride = false,
    ) {
        $this->onQueue('integrations');
    }

    public function uniqueId(): string
    {
        return "pinterest-meta:{$this->inspirationId}";
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 120];
    }

    public function handle(PinterestMetadataResolver $resolver): void
    {
        $inspiration = PinterestInspiration::query()->find($this->inspirationId);

        if ($inspiration === null || filled($inspiration->image_url)) {
            return;
        }

        $resolved = $resolver->resolve($inspiration->pinterest_url);
        $updates = [];

        if (filled($resolved['image_url'] ?? null)) {
            $updates['image_url'] = trim((string) $resolved['image_url']);
        }

        if ($this->allowTitleOverride && filled($resolved['title'] ?? null)) {
            $expectedFallbackTitle = PinterestInspiration::fallbackTitle(
                null,
                $inspiration->allCategories(),
                $inspiration->type,
            );

            if ($inspiration->title === $expectedFallbackTitle) {
                $updates['title'] = Str::limit(trim((string) $resolved['title']), 255, '');
            }
        }

        if ($this->allowTypeOverride && filled($resolved['canonical_url'] ?? null)) {
            $inferredType = PinterestInspiration::inferTypeFromUrl((string) $resolved['canonical_url']);

            if ($inferredType !== $inspiration->type) {
                $updates['type'] = $inferredType;
            }
        }

        if ($updates !== []) {
            $inspiration->update($updates);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Falha definitiva ao enriquecer metadados de inspiração do Pinterest.', [
            'inspiration_id' => $this->inspirationId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
