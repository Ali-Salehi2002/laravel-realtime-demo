<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LocationTile extends Model
{
    protected $table = 'locations';

    protected $fillable = ['slug', 'name_fa', 'image_path', 'description_fa', 'scoring_code', 'params'];

    protected $casts = ['params' => 'array'];
}
