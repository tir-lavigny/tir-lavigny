<?php

namespace App\Support;

class Feature
{
    public function enabled(string $feature): bool
    {
        return (bool) config("features.{$feature}", false);
    }

    /**
     * @return array<string, bool>
     */
    public function all(): array
    {
        $features = config('features', []);

        if (! is_array($features)) {
            return [];
        }

        return array_map(fn (mixed $enabled): bool => (bool) $enabled, $features);
    }
}
