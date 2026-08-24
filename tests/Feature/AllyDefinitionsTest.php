<?php

namespace Tests\Feature;

use App\Models\AllyDefinition;
use Database\Seeders\AllyDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AllyDefinitionsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function seeded_ally_art_is_available_to_the_card_ui(): void
    {
        AllyDefinition::query()->delete();
        $this->seed(AllyDefinitionSeeder::class);

        $response = $this->getJson('/ally-definitions')
            ->assertOk()
            ->assertJsonCount(5);

        $definitions = $response->json();

        $this->assertEqualsCanonicalizing(
            ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'],
            array_keys($definitions),
        );

        foreach ($definitions as $slug => $definition) {
            $this->assertNotEmpty($definition['name_fa']);
            $this->assertStringStartsWith('/allys/', $definition['image_path']);
            $this->assertStringEndsWith('.webp', $definition['image_path']);
            $this->assertFileExists(
                public_path(ltrim($definition['image_path'], '/')),
                "Missing ally image for {$slug}",
            );
        }
    }
}
