<?php

namespace Tests\Feature;

use App\Support\NewcomerGuide;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class NewcomerGuideLinksTest extends TestCase
{
    private const GUIDE_PREFIX = '/guide';

    /**
     * @var array<string, string>
     */
    private array $contents = [];

    /**
     * @var array<string, array<int, string>>
     */
    private array $headingIds = [];

    public function test_all_guide_markdown_links_and_sources_resolve(): void
    {
        $guide = app(NewcomerGuide::class);
        $slugs = collect($guide->all())->pluck('slug')->all();
        $failures = [];
        $this->loadContents();

        foreach ($this->guideFiles() as $file) {
            $slug = $this->slugFor($file->getRelativePathname());

            foreach ($this->references($this->contents[$slug]) as $reference) {
                $failure = $this->validateReference($reference['target'], $reference['kind'], $slug, $slugs);

                if ($failure !== null) {
                    $failures[] = "{$file->getRelativePathname()}: {$reference['target']} ({$failure})";
                }
            }
        }

        $this->assertSame([], $failures, "Broken guide links:\n".implode("\n", $failures));
    }

    public function test_relative_link_with_fragment_is_validated(): void
    {
        $this->loadContents();
        $slugs = collect(app(NewcomerGuide::class)->all())->pluck('slug')->all();
        $validate = new \ReflectionMethod($this, 'validateReference');

        $this->assertNull($validate->invoke($this, './first-visit#preparer-sa-premiere-venue', 'href', 'first-session', $slugs));
        $this->assertSame('heading not found: #lorem', $validate->invoke($this, './first-visit#lorem', 'href', 'first-session', $slugs));
    }

    public function test_every_guide_document_is_reachable(): void
    {
        foreach (app(NewcomerGuide::class)->all() as $document) {
            $this->get(app(NewcomerGuide::class)->url($document['slug']))->assertOk();
        }
    }

    public function test_every_guide_document_is_linked_from_another_page(): void
    {
        $this->loadContents();
        $slugs = collect(app(NewcomerGuide::class)->all())->pluck('slug')->all();
        $incoming = array_fill_keys($slugs, []);

        foreach ($this->contents as $sourceSlug => $content) {
            foreach ($this->references($content) as $reference) {
                if ($reference['kind'] !== 'href') {
                    continue;
                }

                $targetSlug = $this->guideSlugForTarget($reference['target'], $sourceSlug);

                if ($targetSlug === null || $targetSlug === $sourceSlug || ! in_array($targetSlug, $slugs, true)) {
                    continue;
                }

                $incoming[$targetSlug][$sourceSlug] = true;
            }
        }

        $orphans = collect($slugs)
            ->filter(fn (string $slug): bool => $slug !== '' && count($incoming[$slug] ?? []) === 0)
            ->values()
            ->all();

        $this->assertSame([], $orphans, "Orphan guide pages:\n".implode("\n", $orphans));
    }

    private function guideSlugForTarget(string $target, string $sourceSlug): ?string
    {
        $target = trim($target);

        if ($target === '' || str_starts_with($target, '//') || preg_match('/^([a-z][a-z0-9+.-]*):/i', $target)) {
            return null;
        }

        $path = (string) (parse_url($target, PHP_URL_PATH) ?? '');
        $path = rawurldecode($this->resolvePath($path, $this->documentUrl($sourceSlug)));

        return $this->isGuidePath($path) ? $this->guideSlug($path) : null;
    }

    private function loadContents(): void
    {
        foreach ($this->guideFiles() as $file) {
            $this->contents[$this->slugFor($file->getRelativePathname())] = $this->body(File::get($file->getPathname()));
        }
    }

    /**
     * @return Collection<int, SplFileInfo>
     */
    private function guideFiles(): Collection
    {
        return collect(File::allFiles(resource_path('js/contents/newcomers')))
            ->filter(fn (SplFileInfo $file): bool => $file->getExtension() === 'md')
            ->values();
    }

    /**
     * @return array<int, array{target: string, kind: 'href'|'src'}>
     */
    private function references(string $content): array
    {
        $references = [];

        preg_match_all('/!\[[^\]]*\]\(\s*([^)\s]+)(?:\s+["\'][^"\']*["\'])?\s*\)/', $content, $images);

        foreach ($images[1] as $target) {
            $references[] = ['target' => $target, 'kind' => 'src'];
        }

        preg_match_all('/(?<!!)\[[^\]]*\]\(\s*([^)\s]+)(?:\s+["\'][^"\']*["\'])?\s*\)/', $content, $links);

        foreach ($links[1] as $target) {
            $references[] = ['target' => $target, 'kind' => 'href'];
        }

        preg_match_all('/\b(href|src)\s*=\s*["\']([^"\']+)["\']/i', $content, $attributes, PREG_SET_ORDER);

        foreach ($attributes as [, $attribute, $target]) {
            $references[] = ['target' => $target, 'kind' => strtolower($attribute)];
        }

        return $references;
    }

    /**
     * @param  array<int, string>  $slugs
     */
    private function validateReference(string $target, string $kind, string $sourceSlug, array $slugs): ?string
    {
        $target = trim($target);

        if ($target === '') {
            return 'empty target';
        }

        if (str_starts_with($target, '//')) {
            return $this->validateExternalUrl('https:'.$target);
        }

        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $target, $matches)) {
            $scheme = strtolower($matches[1]);

            if (in_array($scheme, ['http', 'https'], true)) {
                return $this->validateExternalUrl($target);
            }

            if (in_array($scheme, ['mailto', 'tel'], true)) {
                return strlen($target) > strlen($scheme) + 1 ? null : "empty {$scheme} link";
            }

            if ($scheme === 'data' && $kind === 'src') {
                return null;
            }

            return "unsupported URL scheme: {$scheme}";
        }

        $path = (string) (parse_url($target, PHP_URL_PATH) ?? '');
        $fragment = parse_url($target, PHP_URL_FRAGMENT);
        $fragment = is_string($fragment) ? rawurldecode($fragment) : null;
        $path = $this->resolvePath($path, $this->documentUrl($sourceSlug));
        $path = rawurldecode($path);

        if ($kind === 'src') {
            return $this->validateSource($path);
        }

        if ($this->isGuidePath($path)) {
            $targetSlug = $this->guideSlug($path);

            if (! in_array($targetSlug, $slugs, true)) {
                return "guide document not found: {$path}";
            }

            return $this->validateFragment($fragment, $targetSlug);
        }

        try {
            Route::getRoutes()->match(Request::create($path));
        } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
            return "route not found: {$path}";
        }

        return $this->validateFragment($fragment, null);
    }

    private function validateExternalUrl(string $target): ?string
    {
        if (filter_var($target, FILTER_VALIDATE_URL) === false) {
            return 'invalid external URL';
        }

        $host = parse_url($target, PHP_URL_HOST);

        if (is_string($host) && in_array(strtolower($host), ['tir-lavigny.ch', 'www.tir-lavigny.ch'], true)) {
            return 'internal site link must be relative';
        }

        return null;
    }

    private function validateSource(string $path): ?string
    {
        if (! File::exists(public_path(ltrim($path, '/')))) {
            return "file not found: {$path}";
        }

        return null;
    }

    private function validateFragment(?string $fragment, ?string $slug): ?string
    {
        if ($fragment === null || $fragment === '') {
            return null;
        }

        if ($slug === null) {
            return null;
        }

        $ids = $this->headingIdsFor($slug);

        return in_array($fragment, $ids, true) ? null : "heading not found: #{$fragment}";
    }

    /**
     * @return array<int, string>
     */
    private function headingIdsFor(string $slug): array
    {
        if (isset($this->headingIds[$slug])) {
            return $this->headingIds[$slug];
        }

        $ids = [];
        $counts = [];
        $used = [];
        $inFence = false;

        foreach (preg_split('/\R/', $this->contents[$slug] ?? '') ?: [] as $line) {
            if (preg_match('/^\s*(```|~~~)/', $line) === 1) {
                $inFence = ! $inFence;

                continue;
            }

            if ($inFence || preg_match('/^(#{1,6})\s+(.+?)\s*$/', $line, $matches) !== 1) {
                continue;
            }

            $slugified = $this->slugify($this->headingText($matches[2]));

            if ($slugified === '') {
                continue;
            }

            $count = $counts[$slugified] ?? 0;
            $id = $count === 0 ? $slugified : "{$slugified}-{$count}";

            while (isset($used[$id])) {
                $count++;
                $id = "{$slugified}-{$count}";
            }

            $counts[$slugified] = $count + 1;
            $used[$id] = true;
            $ids[] = $id;
        }

        return $this->headingIds[$slug] = $ids;
    }

    private function headingText(string $text): string
    {
        $text = (string) preg_replace('/!\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        $text = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        $text = (string) preg_replace('/[`*_~]/', '', $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim($text);
    }

    private function slugify(string $text): string
    {
        $slug = \Normalizer::normalize($text, \Normalizer::FORM_D) ?: $text;
        $slug = strtolower(trim($slug));
        $slug = str_replace(['œ', 'æ', 'ß'], ['oe', 'ae', 'ss'], $slug);
        $slug = (string) preg_replace('/\p{M}+/u', '', $slug);
        $slug = (string) preg_replace('/\s+/u', '-', $slug);
        $slug = (string) preg_replace('/[^\p{L}\p{M}\p{Nd}\p{Nl}_-]+/u', '', $slug);
        $slug = (string) preg_replace('/-{2,}/', '-', $slug);
        $slug = (string) preg_replace('/^(?:\p{M}+|-+)+|-+$/u', '', $slug);

        return preg_match('/^[0-9]/', $slug) === 1 ? '_'.$slug : $slug;
    }

    private function body(string $content): string
    {
        $content = (string) preg_replace('/^---\s*\R.*?\R---(?:\s*\R|$)/s', '', $content, 1);
        $content = (string) preg_replace('/`[^`\n]*`/', '', $content);
        $lines = preg_split('/\R/', $content) ?: [];
        $body = [];
        $inFence = false;

        foreach ($lines as $line) {
            if (preg_match('/^\s*(```|~~~)/', $line) === 1) {
                $inFence = ! $inFence;

                continue;
            }

            if (! $inFence) {
                $body[] = $line;
            }
        }

        return implode("\n", $body);
    }

    private function documentUrl(string $slug): string
    {
        return $slug === '' ? self::GUIDE_PREFIX : self::GUIDE_PREFIX.'/'.$slug;
    }

    private function resolvePath(string $path, string $basePath): string
    {
        if ($path === '') {
            return $basePath;
        }

        if (! str_starts_with($path, '/')) {
            $directory = substr($basePath, 0, (int) strrpos($basePath, '/') + 1);
            $path = $directory.$path;
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return '/'.implode('/', $segments);
    }

    private function isGuidePath(string $path): bool
    {
        return $path === self::GUIDE_PREFIX || str_starts_with($path, self::GUIDE_PREFIX.'/');
    }

    private function guideSlug(string $path): string
    {
        return trim(substr($path, strlen(self::GUIDE_PREFIX)), '/');
    }

    private function slugFor(string $relativePath): string
    {
        $relativePath = str_replace('\\', '/', $relativePath);
        $slug = trim((string) preg_replace('#(^|/)index\.md$#', '', $relativePath), '/');

        return (string) preg_replace('/\.md$/', '', $slug);
    }
}
