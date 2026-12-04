<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class NewcomerGuide
{
    /**
     * @var array<int, array{slug: string, title: string, description: string|null, order: int, published_at: string|null, updated_at: string|null}>|null
     */
    private ?array $documents = null;

    /**
     * @return array<int, array{slug: string, title: string, description: string|null, order: int, published_at: string|null, updated_at: string|null}>
     */
    public function all(): array
    {
        if ($this->documents !== null) {
            return $this->documents;
        }

        $directory = resource_path('js/contents/newcomers');

        if (! File::isDirectory($directory)) {
            return $this->documents = [];
        }

        $documents = [];

        foreach (File::allFiles($directory) as $file) {
            if ($file->getExtension() !== 'md') {
                continue;
            }

            $relativePath = str_replace('\\', '/', $file->getRelativePathname());
            $slug = trim((string) preg_replace('#(^|/)index\.md$#', '', $relativePath), '/');
            $slug = (string) preg_replace('/\.md$/', '', $slug);

            $metadata = $this->parseFrontmatter(File::get($file->getPathname()));

            $documents[] = [
                'slug' => $slug,
                'title' => $metadata['title'] ?? $this->fallbackTitle($slug),
                'description' => $metadata['description'] ?? null,
                'order' => (int) ($metadata['order'] ?? 999),
                'published_at' => $metadata['published_at'] ?? null,
                'updated_at' => $metadata['updated_at'] ?? null,
            ];
        }

        usort(
            $documents,
            fn (array $left, array $right): int => [$left['order'], $left['title']] <=> [$right['order'], $right['title']],
        );

        return $this->documents = $documents;
    }

    /**
     * @return array{slug: string, title: string, description: string|null, order: int, published_at: string|null, updated_at: string|null}|null
     */
    public function find(string $slug): ?array
    {
        foreach ($this->all() as $document) {
            if ($document['slug'] === $slug) {
                return $document;
            }
        }

        return null;
    }

    /**
     * @return array{previous: array{slug: string, title: string, description: string|null, order: int, published_at: string|null, updated_at: string|null}|null, next: array{slug: string, title: string, description: string|null, order: int, published_at: string|null, updated_at: string|null}|null}
     */
    public function neighbours(string $slug): array
    {
        foreach ($this->all() as $index => $document) {
            if ($document['slug'] !== $slug) {
                continue;
            }

            return [
                'previous' => $this->all()[$index - 1] ?? null,
                'next' => $this->all()[$index + 1] ?? null,
            ];
        }

        return ['previous' => null, 'next' => null];
    }

    /**
     * @return array<int, array{slug: string, title: string, description: string|null, order: int, published_at: string|null, updated_at: string|null, children: array<int, mixed>}>
     */
    public function tree(): array
    {
        return $this->childrenOf('', $this->all());
    }

    /**
     * @param  array{slug: string, title: string, description: string|null, order: int, published_at: string|null, updated_at: string|null}  $document
     * @return array<int, array{title: string, href: string}>
     */
    public function breadcrumbs(array $document): array
    {
        $bySlug = collect($this->all())->keyBy('slug');
        $breadcrumbs = [['title' => 'Accueil', 'href' => route('home')]];
        $guideHref = fn (string $slug): string => $this->url($slug).'#guide-content';

        if ($root = $bySlug->get('')) {
            $breadcrumbs[] = ['title' => $root['title'], 'href' => $guideHref('')];
        }

        if ($document['slug'] === '') {
            return $breadcrumbs;
        }

        $current = '';

        foreach (explode('/', $document['slug']) as $segment) {
            $current = $current === '' ? $segment : "{$current}/{$segment}";

            if ($ancestor = $bySlug->get($current)) {
                $breadcrumbs[] = ['title' => $ancestor['title'], 'href' => $guideHref($ancestor['slug'])];
            }
        }

        return $breadcrumbs;
    }

    public function url(string $slug): string
    {
        return $slug === '' ? route('guide.show') : route('guide.show', ['path' => $slug]);
    }

    /**
     * @param  array<int, array{slug: string, title: string, description: string|null, order: int, published_at: string|null, updated_at: string|null}>  $documents
     * @return array<int, array{slug: string, title: string, description: string|null, order: int, published_at: string|null, updated_at: string|null, children: array<int, mixed>}>
     */
    private function childrenOf(string $parent, array $documents): array
    {
        return collect($documents)
            ->filter(fn (array $document): bool => $document['slug'] !== '' && $this->parentOf($document['slug']) === $parent)
            ->map(fn (array $document): array => [
                ...$document,
                'children' => $this->childrenOf($document['slug'], $documents),
            ])
            ->values()
            ->all();
    }

    private function parentOf(string $slug): string
    {
        $position = strrpos($slug, '/');

        return $position === false ? '' : substr($slug, 0, $position);
    }

    /**
     * @return array<string, string>
     */
    private function parseFrontmatter(string $source): array
    {
        if (! preg_match('/^---\s*\R(.*?)\R---(?:\s*\R|$)/s', $source, $matches)) {
            return [];
        }

        $metadata = [];

        foreach (preg_split('/\R/', $matches[1]) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, ':')) {
                continue;
            }

            [$key, $value] = explode(':', $line, 2);
            $value = trim($value);

            if (strlen($value) >= 2 && in_array($value[0], ['"', "'"], true) && str_ends_with($value, $value[0])) {
                $value = substr($value, 1, -1);
            }

            $metadata[trim($key)] = $value;
        }

        return $metadata;
    }

    private function fallbackTitle(string $slug): string
    {
        if ($slug === '') {
            return 'Guide du nouveau tireur';
        }

        return Str::headline(basename($slug));
    }
}
