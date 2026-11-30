<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mailbox extends Model
{
    protected $guarded = [];
    protected $casts = ['refresh_token' => 'encrypted', 'connected_at' => 'datetime'];
    protected $hidden = ['refresh_token'];
}
