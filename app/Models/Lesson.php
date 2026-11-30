<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lesson extends Model
{
    protected $guarded = [];
    protected $casts = ['decided_at' => 'datetime'];
    const TOPICS = ['questions' => 'Sawaal poochna', 'objections' => 'Rebuttal / objection', 'getting_yes' => 'Haan bulwana', 'negotiation' => 'Negotiation',
        'closing' => 'Closing', 'rapport' => 'Rapport / bharosa', 'price_pitch' => 'Price pitching', 'style' => 'Likhne ka andaaz'];
}
