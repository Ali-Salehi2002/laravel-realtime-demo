<?php

namespace Database\Seeders;

use App\Models\AllyDefinition;
use Illuminate\Database\Seeder;

class AllyDefinitionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rows = json_decode(
            file_get_contents(database_path('seeders/data/allies.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        foreach ($rows as $row) {
            AllyDefinition::updateOrCreate(['slug' => $row['id']], [
                'name_fa' => $row['name_fa'],
                'image_path' => $row['image_path'],
            ]);
        }
    }
}
