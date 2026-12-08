<?php

namespace App\Http\Controllers;

use App\Support\NewcomerGuide;
use App\Support\Seo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class NewcomerGuideController extends Controller
{
    public function __construct(private NewcomerGuide $guide) {}

    public function __invoke(Request $request, ?string $path = null): Response
    {
        $slug = trim((string) $path, '/');
        $document = $this->guide->find($slug);
        $root = $this->guide->find('');

        if (! $document) {
            return Inertia::render('Newcomers/Show', [
                'path' => $slug,
                'document' => null,
                'documents' => $this->guide->tree(),
                'root' => $root,
                'previous' => null,
                'next' => null,
                'head' => Seo::head(title: 'Document introuvable', noindex: true, includeCanonical: false),
            ])
                ->toResponse($request)
                ->setStatusCode(Response::HTTP_NOT_FOUND);
        }

        $url = $this->guide->url($document['slug']);
        $description = $document['description'] ?? $root['description'] ?? null;
        $neighbours = $this->guide->neighbours($document['slug']);

        return $this->renderInertia('Newcomers/Show', [
            'path' => $slug,
            'document' => $document,
            'documents' => $this->guide->tree(),
            'root' => $root,
            'previous' => $neighbours['previous'],
            'next' => $neighbours['next'],
            'og' => [
                'title' => $document['title'].config('seo.separator').config('seo.title'),
                'description' => $description,
                'image' => asset('/images/og-front-drone.webp'),
                'type' => 'article',
                'published_time' => $document['published_at'],
                'modified_time' => $document['updated_at'] ?? $document['published_at'],
            ],
            'json_ld' => [
                Seo::article(
                    $document['title'],
                    $url,
                    $description,
                    $document['published_at'],
                    $document['updated_at'] ?? $document['published_at'],
                ),
            ],
            'breadcrumbs' => $this->guide->breadcrumbs($document),
        ])->toResponse($request);
    }
}
