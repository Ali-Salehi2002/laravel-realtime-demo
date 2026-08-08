<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lord extends Model
{
    protected $fillable = [
        'slug', 'name_fa', 'image_path', 'guild', 'race_fa',
        'required_race_count', 'mandatory_race', 'min_total_value',
        'influence_points', 'key_count', 'ability',
    ];

    protected $casts = ['ability' => 'array'];
}
