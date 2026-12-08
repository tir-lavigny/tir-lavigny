<?php

namespace App\Support;

/**
 * @phpstan-type ResponsiveImageVariant array{
 *     path: string,
 *     width: int,
 *     height: int,
 *     generated: bool
 * }
 * @phpstan-type ResponsiveImageEntry array{
 *     width: int,
 *     height: int,
 *     source_hash: string,
 *     source_url: string,
 *     variants: array<int, ResponsiveImageVariant>
 * }
 * @phpstan-type ResponsiveImageManifest array{
 *     version: int,
 *     images: array<string, ResponsiveImageEntry>
 * }
 */
final class ResponsiveImage
{
    /**
     * @var ResponsiveImageManifest|null
     */
    private static ?array $manifest = null;

    /**
     * @return ResponsiveImageManifest
     */
    public static function manifest(): array
    {
        if (self::$manifest !== null) {
            return self::$manifest;
        }

        $path = (string) config('images.manifest');
        $decoded = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (self::isManifest($decoded)) {
            return self::$manifest = $decoded;
        }

        return self::$manifest = ['version' => 2, 'images' => []];
    }

    /**
     * @return ResponsiveImageEntry|null
     */
    public static function entry(string $src): ?array
    {
        return self::manifest()['images'][$src] ?? null;
    }

    public static function preload(string $src, string $sizes = '100vw'): string
    {
        $entry = self::entry($src);

        if ($entry === null) {
            return '';
        }

        $variants = $entry['variants'];
        $href = $variants === [] ? asset(ltrim($src, '/')) : asset($variants[array_key_last($variants)]['path']);

        $attributes = [
            'rel' => 'preload',
            'as' => 'image',
            'href' => $href,
        ];

        if ($variants !== []) {
            $attributes['imagesrcset'] = implode(', ', array_map(
                fn (array $variant): string => asset($variant['path']).' '.$variant['width'].'w',
                $variants,
            ));
            $attributes['imagesizes'] = $sizes;
        }

        $attributes['fetchpriority'] = 'high';

        $html = '<link';

        foreach ($attributes as $name => $value) {
            $html .= ' '.$name.'="'.e($value).'"';
        }

        return $html.'>';
    }

    /**
     * @phpstan-assert-if-true ResponsiveImageManifest $value
     */
    private static function isManifest(mixed $value): bool
    {
        if (! is_array($value) || ! is_int($value['version'] ?? null) || ! is_array($value['images'] ?? null)) {
            return false;
        }

        foreach ($value['images'] as $src => $entry) {
            if (! is_string($src) || ! self::isEntry($entry)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @phpstan-assert-if-true ResponsiveImageEntry $value
     */
    private static function isEntry(mixed $value): bool
    {
        if (! is_array($value)
            || ! is_int($value['width'] ?? null)
            || ! is_int($value['height'] ?? null)
            || ! is_string($value['source_hash'] ?? null)
            || ! is_string($value['source_url'] ?? null)
            || ! is_array($value['variants'] ?? null)) {
            return false;
        }

        foreach ($value['variants'] as $variant) {
            if (! self::isVariant($variant)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @phpstan-assert-if-true ResponsiveImageVariant $value
     */
    private static function isVariant(mixed $value): bool
    {
        return is_array($value)
            && is_string($value['path'] ?? null)
            && is_int($value['width'] ?? null)
            && is_int($value['height'] ?? null)
            && is_bool($value['generated'] ?? null);
    }
}
