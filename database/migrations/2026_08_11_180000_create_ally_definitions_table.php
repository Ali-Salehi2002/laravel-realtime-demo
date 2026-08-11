<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ally_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name_fa');
            $table->string('image_path');
            $table->timestamps();
        });

        $rows = json_decode(
            file_get_contents(database_path('seeders/data/allies.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $now = now();

        DB::table('ally_definitions')->insert(array_map(fn (array $row): array => [
            'slug' => $row['id'],
            'name_fa' => $row['name_fa'],
            'image_path' => $row['image_path'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows));
    }

    public function down(): void
    {
        Schema::dropIfExists('ally_definitions');
    }
};
