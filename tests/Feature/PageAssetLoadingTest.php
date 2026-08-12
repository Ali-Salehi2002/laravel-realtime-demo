<?php

namespace Tests\Feature;

use Tests\TestCase;

class PageAssetLoadingTest extends TestCase
{
    public function test_main_stylesheet_does_not_block_rendering_on_google_fonts(): void
    {
        $stylesheet = file_get_contents(resource_path('css/app.css'));

        $this->assertStringNotContainsString('fonts.googleapis.com', $stylesheet);
    }
}
