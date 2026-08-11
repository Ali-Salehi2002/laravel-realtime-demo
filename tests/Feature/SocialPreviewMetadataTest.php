<?php

namespace Tests\Feature;

use Tests\TestCase;

class SocialPreviewMetadataTest extends TestCase
{
    public function test_home_page_exposes_a_large_social_preview(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('<meta property="og:title" content="اعماق | بازی آنلاین Abyss">', false)
            ->assertSee('<meta property="og:description"', false)
            ->assertSee('<meta property="og:image" content="http://localhost/images/social-preview.png">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);

        $this->assertFileExists(public_path('images/social-preview.png'));
    }
}
