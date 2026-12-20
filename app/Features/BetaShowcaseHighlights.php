<?php

namespace App\Features;

use Laravel\Pennant\Feature;

class BetaShowcaseHighlights
{
    public string $name = 'beta.showcase-highlights';

    /**
     * Resolve the feature's initial value from configuration.
     */
    public function resolve(mixed $scope): bool
    {
        return (bool) config('features.beta.showcase_highlights', false);
    }

    /**
     * Determine whether the global beta feature flag is active.
     */
    public static function isEnabled(): bool
    {
        return Feature::for(null)->active(self::class);
    }

    /**
     * Activate the global beta feature flag for all visitors and users.
     */
    public static function activate(): void
    {
        Feature::for(null)->activate(self::class);
    }

    /**
     * Deactivate the global beta feature flag for all visitors and users.
     */
    public static function deactivate(): void
    {
        Feature::for(null)->deactivate(self::class);
    }
}
