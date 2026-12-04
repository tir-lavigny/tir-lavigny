<?php

namespace Tests\Feature;

use Tests\TestCase;

class NewcomerGuideTest extends TestCase
{
    public function test_guide_index_renders_the_french_guide(): void
    {
        $this->get('/guide')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Newcomers/Show')
                ->where('document.title', 'Guide du nouveau tireur')
                ->where('path', '')
                ->has('documents', 1)
                ->has('documents.0.children', 2)
                ->has('root')
            )
            ->assertSee('<title data-inertia="server-head-0">Guide du nouveau tireur'.config('seo.separator').config('seo.title').'</title>', false)
            ->assertSee('name="description"', false);
    }

    public function test_nested_guide_document_renders_metadata_and_breadcrumbs(): void
    {
        $this->get('/guide/safety/four-rules')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Newcomers/Show')
                ->where('document.title', 'Les quatre règles de sécurité')
                ->where('breadcrumbs.0.title', 'Accueil')
                ->where('breadcrumbs.1.title', 'Guide du nouveau tireur')
                ->where('breadcrumbs.2.title', 'Sécurité')
                ->where('breadcrumbs.3.title', 'Les quatre règles de sécurité')
            )
            ->assertSee('"@type":"Article"', false)
            ->assertSee('"datePublished":"2026-12-04T00:00:00+00:00"', false)
            ->assertSee('"dateModified":"2026-12-04T00:00:00+00:00"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('"name":"Sécurité"', false)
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
                ->has('documents', 1)
            );
    }
}
