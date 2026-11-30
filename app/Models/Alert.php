<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Alert extends Model
{
    protected $guarded = [];
    protected $casts = ['done' => 'boolean', 'mailed' => 'boolean'];
}
