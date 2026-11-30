<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Draft extends Model
{
    protected $guarded = [];
    protected $casts = ['meta' => 'array', 'send_after' => 'datetime', 'sent_at' => 'datetime'];
    public function lead() { return $this->belongsTo(Lead::class); }
}
