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
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('room_code', 8)->unique();
            $table->string('status')->default('lobby'); // lobby|active|final_round|finished
            $table->unsignedTinyInteger('player_count')->default(4);
            $table->unsignedBigInteger('event_seq')->default(0);
            $table->json('state'); // BoardState + TurnState + pending_interaction + armed_abilities
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
