<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SharePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_links_show_an_image_title_and_description(): void
    {
        $this->assertFileExists(public_path('images/og-share.jpg'));

        foreach (['/', '/login', '/register'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('images/og-share.jpg', false)
                ->assertSee('property="og:title"', false)
                ->assertSee('property="og:description"', false);
        }
    }
}
