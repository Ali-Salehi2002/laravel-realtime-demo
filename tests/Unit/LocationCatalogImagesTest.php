<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LocationCatalogImagesTest extends TestCase
{
    #[Test]
    public function every_location_has_a_unique_existing_public_image(): void
    {
        $definitions = json_decode(
            file_get_contents(database_path('seeders/data/locations.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $imagePaths = array_column($definitions, 'image_path');

        $this->assertCount(count($definitions), $imagePaths);
        $this->assertCount(count($imagePaths), array_unique($imagePaths));

        foreach ($definitions as $definition) {
            $this->assertStringStartsWith('/tiles/', $definition['image_path']);
            $this->assertSame(
                "/tiles/{$definition['name_fa']}.webp",
                $definition['image_path'],
                "Location image name must match the seeded Persian name for {$definition['id']}",
            );
            $this->assertFileExists(
                public_path(ltrim($definition['image_path'], '/')),
                "Missing location image for {$definition['id']}",
            );
        }
    }
}
