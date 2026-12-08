<?php

namespace App\Support;

final class ResponsiveImage
{
    /**
     * @return array<string, mixed>
     */
    public static function manifest(): array
    {
        static $manifest = null;

        if (is_array($manifest)) {
            return $manifest;
        }

        $path = (string) config('images.manifest');
        $decoded = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return $manifest = is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array{width: int, height: int, variants: array<int, array{path: string, width: int, height: int}>}|null
     */
    public static function entry(string $src): ?array
    {
        $images = self::manifest()['images'] ?? [];
        $entry = is_array($images) ? ($images[$src] ?? null) : null;

        return is_array($entry) ? $entry : null;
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
}
