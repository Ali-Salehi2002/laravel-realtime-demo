<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('locations')->where('slug', 'glass_city')->update([
            'description_fa' => 'در پایان بازی، هر منطقهٔ رقیبان با لردها و هم‌پیمانان شما امتیازدهی می‌شود. شهر آبگینه بیشترین امتیاز به‌دست‌آمده را می‌گیرد.',
        ]);
    }

    public function down(): void
    {
        DB::table('locations')->where('slug', 'glass_city')->update([
            'description_fa' => 'در پایان بازی، امتیاز یکی از مناطق رقیبان را کپی کنید.',
        ]);
    }
};
