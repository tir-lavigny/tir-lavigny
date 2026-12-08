<?php

namespace Tests\Feature;

use App\Support\NewcomerGuide;
use Tests\TestCase;

class NewcomerGuideTest extends TestCase
{
    public function test_guide_index_renders_the_french_guide(): void
    {
        $root = app(NewcomerGuide::class)->find('');

        $this->get('/guide')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Newcomers/Show')
                ->where('document.title', $root['title'])
                ->where('path', '')
                ->has('documents')
                ->has('root')
            )
            ->assertSee('<title data-inertia="server-head-0">'.e($root['title']).config('seo.separator').config('seo.title').'</title>', false)
            ->assertSee('name="description"', false);
    }

    public function test_guide_breadcrumbs_skip_the_hero(): void
    {
        $guide = app(NewcomerGuide::class);
        $document = collect($guide->all())->firstWhere('slug', 'becoming-independent/competitions/rankings');
        $breadcrumbs = array_slice($guide->breadcrumbs($document), 1);

        $this->assertNotEmpty($breadcrumbs);

        foreach ($breadcrumbs as $breadcrumb) {
            $this->assertStringEndsWith('#guide-content', $breadcrumb['href']);
        }
    }

    public function test_nested_guide_document_renders_metadata_and_breadcrumbs(): void
    {
        $guide = app(NewcomerGuide::class);
        $document = collect($guide->all())->firstWhere('slug', 'first-session')
            ?? collect($guide->all())->first(fn (array $document): bool => $document['slug'] !== '');
        $neighbours = $guide->neighbours($document['slug']);

        $this->get($guide->url($document['slug']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Newcomers/Show')
                ->where('document.title', $document['title'])
                ->where('previous', $neighbours['previous'])
                ->where('next', $neighbours['next'])
                ->where('breadcrumbs', $guide->breadcrumbs($document))
            )
            ->assertSee('"@type":"Article"', false)
            ->assertSee('"datePublished":"2026-12-04T00:00:00+00:00"', false)
            ->assertSee('"dateModified":"2026-12-04T00:00:00+00:00"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('"name":"'.e($document['title']).'"', false)
            ->assertSee('property="article:published_time" content="2026-12-04T00:00:00+00:00"', false)
            ->assertSee('property="article:modified_time" content="2026-12-04T00:00:00+00:00"', false);
    }

    public function test_unknown_guide_document_returns_a_not_found_response(): void
    {
        $this->get('/guide/does-not-exist')
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page
                ->component('Newcomers/Show')
                ->where('document', null)
                ->has('documents')
            );
    }
}
