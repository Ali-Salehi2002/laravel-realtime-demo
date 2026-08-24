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
            ->assertSee('<meta property="og:url" content="https://localhost">', false)
            ->assertSee('<meta property="og:image" content="https://localhost/images/social-preview-1200x630.webp">', false)
            ->assertSee('<meta property="og:image:secure_url" content="https://localhost/images/social-preview-1200x630.webp">', false)
            ->assertSee('<meta property="og:image:type" content="image/webp">', false)
            ->assertSee('<meta property="og:image:width" content="1200">', false)
            ->assertSee('<meta property="og:image:height" content="630">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);

        $imagePath = public_path('images/social-preview-1200x630.webp');
        $this->assertFileExists($imagePath);
        $this->assertLessThan(300_000, filesize($imagePath));
        $this->assertSame([1200, 630], array_slice(getimagesize($imagePath), 0, 2));
    }
}
