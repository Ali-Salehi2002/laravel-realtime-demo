<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_seats', function (Blueprint $table) {
            $table->string('logo', 24)->nullable()->after('display_name');
        });
    }

    public function down(): void
    {
        Schema::table('game_seats', function (Blueprint $table) {
            $table->dropColumn('logo');
        });
    }
};
