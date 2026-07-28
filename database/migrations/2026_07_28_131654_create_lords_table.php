<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('lords', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name_fa');
            $table->string('guild');            // politician|military|farmer|mage|merchant|ambassador
            $table->string('race_fa')->nullable();
            $table->unsignedTinyInteger('required_race_count');
            $table->string('mandatory_race')->nullable(); // english race slug, null = ambassador ("all")
            $table->unsignedTinyInteger('min_total_value');
            $table->unsignedTinyInteger('influence_points');
            $table->unsignedTinyInteger('key_count');
            $table->json('ability'); // {one_time_use, text_fa, trigger, resolution, fires_on, target, ability_code, params}
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lords');
    }
};
