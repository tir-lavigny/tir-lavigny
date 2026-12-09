<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Support\Feature;
use App\Support\NewcomerGuide;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class SitemapController extends Controller
{
    public function __invoke(NewcomerGuide $guide, Feature $features): Response
    {
        $eventsUpdatedAt = Event::max('updated_at');

        $urls = [
            $this->url(route('home')),
            $this->url(route('events'), $eventsUpdatedAt),
            $this->url(route('shootings'), $eventsUpdatedAt),
            $this->url(route('shootings.field'), $eventsUpdatedAt),
            $this->url(route('shooting-initiation')),
            $this->url(route('become-member')),
            $this->url(route('honorary-members')),
            $this->url(route('committee')),
        ];

        if ($features->enabled('guide')) {
            $urls[] = $this->url(route('guide.show'));

            foreach ($guide->all() as $document) {
                if ($document['slug'] !== '') {
                    $urls[] = $this->url($guide->url($document['slug']));
                }
            }
        }

        Event::query()
            ->notEnded()
            ->orderBy('start_datetime')
            ->get(['id', 'updated_at'])
            ->each(function (Event $event) use (&$urls) {
                $urls[] = $this->url(route('events.show', $event), $event->updated_at);
            });

        return response()
            ->view('sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * @return array{loc: string, lastmod: string|null}
     */
    private function url(string $loc, mixed $lastmod = null): array
    {
        return [
            'loc' => $loc,
            'lastmod' => $lastmod === null ? null : Carbon::parse($lastmod)->toAtomString(),
        ];
    }
}
