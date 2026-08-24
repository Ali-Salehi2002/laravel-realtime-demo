<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LordCatalogImagesTest extends TestCase
{
    #[Test]
    public function every_lord_has_a_unique_existing_public_image(): void
    {
        $definitions = json_decode(
            file_get_contents(database_path('seeders/data/lords.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $imagePaths = array_column($definitions, 'image_path');

        $this->assertCount(count($definitions), $imagePaths);
        $this->assertCount(count($imagePaths), array_unique($imagePaths));

        foreach ($definitions as $definition) {
            $this->assertStringStartsWith('/lords/', $definition['image_path']);
            $this->assertStringEndsWith('.webp', $definition['image_path']);
            $this->assertFileExists(
                public_path(ltrim($definition['image_path'], '/')),
                "Missing lord image for {$definition['id']}",
            );
        }
    }
}
