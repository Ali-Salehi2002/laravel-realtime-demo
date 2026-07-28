<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LocationTile extends Model
{
    protected $table = 'locations';
    protected $casts = ['params' => 'array'];
}
