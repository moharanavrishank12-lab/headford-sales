<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TestMail extends Model
{
    protected $guarded = [];
    protected $casts = ['headers' => 'array'];
}
