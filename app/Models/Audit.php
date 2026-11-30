<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Audit extends Model
{
    protected $guarded = [];
    protected $casts = ['facts' => 'array', 'findings' => 'array'];
}
