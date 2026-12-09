<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Post;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

class Seo
{
    private const NON_INDEXABLE_PATHS = [
        'back-office',
        'back-office/*',
        'member-registration',
        'member-registration/*',
        'honorary-members',
        'privacy-policy',
        'posts/*',
        'login',
        'register',
        'forgot-password',
        'reset-password',
        'reset-password/*',
        'verify-email',
        'verify-email/*',
        'confirm-password',
        'api/*',
        'docs/*',
        '_scramble/*',
        '_boost/*',
    ];

    private const NO_HERO_PATHS = [
        'back-office',
        'back-office/*',
        'member-registration',
        'member-registration/*',
        'honorary-members',
        'privacy-policy',
        'login',
        'register',
        'forgot-password',
        'reset-password',
        'reset-password/*',
        'verify-email',
        'verify-email/*',
        'confirm-password',
        'api/*',
        'docs/*',
        '_scramble/*',
        '_boost/*',
    ];

    public static function title(?string $title): string
    {
        $title = trim((string) $title);
        $brand = self::brand();
        $separator = (string) config('seo.separator', ' - ');

        if ($title === '') {
            return $brand;
        }

        if (Str::contains(Str::lower($title), Str::lower($brand))) {
            return $title;
        }

        return "{$title}{$separator}{$brand}";
    }

    public static function brand(): string
    {
        return (string) config('seo.title', config('app.name'));
    }

    public static function robots(): string
    {
        if (! app()->isProduction() || request()->is(self::NON_INDEXABLE_PATHS)) {
            return 'noindex,nofollow';
        }

        return 'index,follow';
    }

    public static function canonical(): string
    {
        return url()->current();
    }

    public static function heroPreload(): string
    {
        if (request()->is(self::NO_HERO_PATHS)) {
            return '';
        }

        return ResponsiveImage::preload('/images/hero.webp');
    }

    public static function ogLocale(): string
    {
        $locale = app()->getLocale();

        return $locale === 'fr' ? 'fr_CH' : str_replace('-', '_', $locale);
    }

    public static function inLanguage(): string
    {
        return str_replace('_', '-', self::ogLocale());
    }

    /**
     * @param  array<string, mixed>  $og
     * @param  array<int, array<string, mixed>>  $jsonLd
     * @param  array<int, array{title: string, href?: string}>  $breadcrumbs
     * @return array<int, string>
     */
    public static function head(
        array $og = [],
        array $jsonLd = [],
        array $breadcrumbs = [],
        ?string $title = null,
        bool $noindex = false,
        bool $includeCanonical = true,
    ): array {
        $tags = [];
        $tags[] = '<title>'.e(self::title($title ?? $og['title'] ?? null)).'</title>';

        $description = $og['description'] ?? null;

        if (is_string($description) && $description !== '') {
            $tags[] = '<meta name="description" content="'.e($description).'">';
        }

        $tags[] = '<meta name="robots" content="'.($noindex ? 'noindex,nofollow' : self::robots()).'">';

        if ($includeCanonical) {
            $tags[] = '<link rel="canonical" href="'.e(self::canonical()).'">';
        }

        if ($og !== []) {
            $ogTitle = (string) ($og['title'] ?? self::brand());
            $ogDescription = (string) ($og['description'] ?? '');
            $ogImage = (string) ($og['image'] ?? asset('/images/og-front-drone.webp'));
            $ogImageWidth = (int) ($og['image_width'] ?? 1200);
            $ogImageHeight = (int) ($og['image_height'] ?? 630);
            $ogImageAlt = (string) ($og['image_alt'] ?? self::brand());
            $ogType = (string) ($og['type'] ?? 'website');

            $tags[] = '<meta property="og:title" content="'.e($ogTitle).'">';
            $tags[] = '<meta property="og:description" content="'.e($ogDescription).'">';
            $tags[] = '<meta property="og:image" content="'.e($ogImage).'">';
            $tags[] = '<meta property="og:image:width" content="'.$ogImageWidth.'">';
            $tags[] = '<meta property="og:image:height" content="'.$ogImageHeight.'">';
            $tags[] = '<meta property="og:image:alt" content="'.e($ogImageAlt).'">';
            $tags[] = '<meta property="og:type" content="'.e($ogType).'">';
            $tags[] = '<meta property="og:url" content="'.e(url()->current()).'">';
            $tags[] = '<meta property="og:locale" content="'.e(self::ogLocale()).'">';
            $tags[] = '<meta property="og:site_name" content="'.e(self::brand()).'">';

            if ($ogType === 'article') {
                $publishedTime = self::iso8601($og['published_time'] ?? null);
                $modifiedTime = self::iso8601($og['modified_time'] ?? null) ?? $publishedTime;

                if ($publishedTime !== null) {
                    $tags[] = '<meta property="article:published_time" content="'.e($publishedTime).'">';
                }

                if ($modifiedTime !== null) {
                    $tags[] = '<meta property="article:modified_time" content="'.e($modifiedTime).'">';
                }
            }

            $tags[] = '<meta name="twitter:card" content="summary_large_image">';
            $tags[] = '<meta name="twitter:title" content="'.e($ogTitle).'">';
            $tags[] = '<meta name="twitter:description" content="'.e($ogDescription).'">';
            $tags[] = '<meta name="twitter:image" content="'.e($ogImage).'">';
            $tags[] = '<meta name="twitter:image:alt" content="'.e($ogImageAlt).'">';
        }

        $structuredData = array_merge([self::organization(), self::website()], $jsonLd);

        if ($breadcrumbs !== []) {
            $structuredData[] = self::breadcrumbs($breadcrumbs);
        }

        foreach ($structuredData as $data) {
            $tags[] = self::jsonLd($data);
        }

        return array_map(
            fn (string $tag, int $index): string => self::withHeadKey($tag, $index),
            $tags,
            array_keys($tags),
        );
    }

    /**
     * @return array<int, string>
     */
    public static function defaultHead(): array
    {
        return self::head();
    }

    /**
     * @return array<int, string>
     */
    public static function errorHead(int $status): array
    {
        return self::head(
            title: "Erreur {$status}",
            noindex: true,
            includeCanonical: false,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function organization(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'SportsOrganization',
            '@id' => url('/').'#organization',
            'name' => self::brand(),
            'url' => url('/'),
            'logo' => asset('favicon-32x32.png'),
            'image' => asset('images/og-front-drone.webp'),
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => 'GC2C+J3',
                'postalCode' => '1175',
                'addressLocality' => 'Lavigny',
                'addressCountry' => 'CH',
            ],
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => 46.501453,
                'longitude' => 6.419919,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function website(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            '@id' => url('/').'#website',
            'name' => self::brand(),
            'url' => url('/'),
            'inLanguage' => self::inLanguage(),
            'publisher' => [
                '@id' => url('/').'#organization',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function event(Event $event, ?string $description = null): array
    {
        $event->loadMissing('location');

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $event->title,
            'url' => route('events.show', $event),
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'image' => asset('images/og-front-drone.webp'),
            'organizer' => [
                '@id' => url('/').'#organization',
            ],
        ];

        $data['startDate'] = $event->start_datetime->toIso8601String();

        if ($event->end_datetime) {
            $data['endDate'] = $event->end_datetime->toIso8601String();
        }

        if ($description) {
            $data['description'] = $description;
        }

        if ($event->location) {
            $data['location'] = [
                '@type' => 'Place',
                'name' => $event->location->name,
                'address' => $event->location->address,
                'geo' => [
                    '@type' => 'GeoCoordinates',
                    'latitude' => $event->location->latitude,
                    'longitude' => $event->location->longitude,
                ],
            ];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function post(Post $post, ?string $description = null): array
    {
        $url = route('posts.show', $post->public_id);

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => $post->title,
            'url' => $url,
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $url,
            ],
            'image' => asset('images/og-front-drone.webp'),
            'inLanguage' => self::inLanguage(),
            'author' => [
                '@type' => 'Organization',
                'name' => self::brand(),
                'url' => url('/'),
            ],
            'publisher' => [
                '@id' => url('/').'#organization',
            ],
        ];

        $data['datePublished'] = $post->publish_at->toIso8601String();

        if ($post->updated_at) {
            $data['dateModified'] = $post->updated_at->toIso8601String();
        }

        if ($description) {
            $data['description'] = $description;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function article(string $title, string $url, ?string $description = null, ?string $publishedAt = null, ?string $modifiedAt = null): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $title,
            'url' => $url,
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $url,
            ],
            'image' => asset('images/og-front-drone.webp'),
            'inLanguage' => self::inLanguage(),
            'author' => [
                '@type' => 'Organization',
                'name' => self::brand(),
                'url' => url('/'),
            ],
            'publisher' => [
                '@id' => url('/').'#organization',
            ],
        ];

        if ($description) {
            $data['description'] = $description;
        }

        $publishedAt = self::iso8601($publishedAt);
        $modifiedAt = self::iso8601($modifiedAt) ?? $publishedAt;

        if ($publishedAt !== null) {
            $data['datePublished'] = $publishedAt;
        }

        if ($modifiedAt !== null) {
            $data['dateModified'] = $modifiedAt;
        }

        return $data;
    }

    private static function iso8601(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $date = CarbonImmutable::parse($value, config('app.timezone'));

            return (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $date->startOfDay() : $date)->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, array{title: string, href?: string}>  $breadcrumbs
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $breadcrumbs): array
    {
        $items = [];

        foreach (array_values($breadcrumbs) as $index => $breadcrumb) {
            $item = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $breadcrumb['title'],
            ];

            if (! empty($breadcrumb['href'])) {
                $item['item'] = $breadcrumb['href'];
            }

            $items[] = $item;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function jsonLd(array $data): string
    {
        $json = json_encode(
            $data,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        if ($json === false) {
            return '';
        }

        return '<script type="application/ld+json">'.$json.'</script>';
    }

    private static function withHeadKey(string $tag, int $index): string
    {
        return preg_replace(
            '/^<([a-z][^\s\/>]*)/i',
            '<$1 data-inertia="server-head-'.$index.'"',
            $tag,
            1
        ) ?? $tag;
    }
}
