<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesCase extends Model
{
    protected $table = 'cases';
    protected $guarded = [];
    protected $casts = ['owner_edited' => 'boolean'];
}
