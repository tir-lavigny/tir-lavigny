<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FeatureFlagTest extends TestCase
{
    use RefreshDatabase;

    public function test_guide_routes_return_404_when_guide_feature_is_disabled(): void
    {
        config(['features.guide' => false]);

        $this->get('/guide')->assertNotFound();
        $this->get('/guide/first-visit')->assertNotFound();
    }

    public function test_guide_routes_render_when_guide_feature_is_enabled(): void
    {
        config(['features.guide' => true]);

        $this->get('/guide')->assertOk();
    }

    public function test_sitemap_omits_guide_urls_when_guide_feature_is_disabled(): void
    {
        config(['features.guide' => false]);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertDontSee(route('guide.show'), false)
            ->assertDontSee(route('guide.show', ['path' => 'first-visit']), false);
    }

    public function test_shared_features_expose_disabled_guide_flag(): void
    {
        config(['features.guide' => false]);

        $this->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('features.guide', false));
    }

    public function test_shared_features_expose_enabled_guide_flag(): void
    {
        config(['features.guide' => true]);

        $this->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('features.guide', true));
    }
}
