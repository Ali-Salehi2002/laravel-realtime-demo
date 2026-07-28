<?php

namespace Database\Seeders;

use App\Models\LocationTile;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rows = json_decode(file_get_contents(database_path('seeders/data/locations.json')), true);
        foreach ($rows as $row) {
            LocationTile::create([
                'slug' => $row['id'],
                'name_fa' => $row['name_fa'],
                'description_fa' => $row['description_fa'],
                'scoring_code' => $row['scoring_code'],
                'params' => $row['params'],
            ]);
        }
    }
}
