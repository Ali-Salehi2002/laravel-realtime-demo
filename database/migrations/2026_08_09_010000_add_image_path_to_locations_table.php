<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->string('image_path')->nullable()->after('name_fa');
        });

        $rows = json_decode(
            file_get_contents(database_path('seeders/data/locations.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        foreach ($rows as $row) {
            DB::table('locations')
                ->where('slug', $row['id'])
                ->update(['image_path' => $row['image_path']]);
        }
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->dropColumn('image_path');
        });
    }
};
