<?php

namespace Tests\Feature;

use App\Support\ResponsiveImage;
use Tests\TestCase;

class ResponsiveImagesTest extends TestCase
{
    public function test_generated_variants_and_manifest_are_current(): void
    {
        $this->artisan('images:responsive', ['--check' => true])
            ->assertSuccessful();
    }

    public function test_preload_tag_references_generated_variants(): void
    {
        $tag = ResponsiveImage::preload('/images/hero.webp');

        $this->assertStringContainsString('rel="preload"', $tag);
        $this->assertStringContainsString('as="image"', $tag);
        $this->assertStringContainsString('images/responsive/hero-1280.webp', $tag);
        $this->assertStringContainsString('imagesrcset=', $tag);
        $this->assertStringContainsString('fetchpriority="high"', $tag);
    }
}
