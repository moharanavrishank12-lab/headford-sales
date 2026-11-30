<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    protected $guarded = [];

    protected $casts = ['notes' => 'array', 'approve_required' => 'boolean', 'review_next' => 'boolean', 'meet_requested' => 'boolean',
        'next_followup_at' => 'datetime', 'last_in_at' => 'datetime', 'last_out_at' => 'datetime', 'won_at' => 'datetime', 'final_paid_at' => 'datetime'];

    public function messages() { return $this->hasMany(Message::class)->orderBy('id'); }
    public function drafts() { return $this->hasMany(Draft::class); }
    public function audits() { return $this->hasMany(Audit::class); }

    public function latestAudit(): ?array
    {
        $a = $this->audits()->latest('id')->first();
        return $a ? array_merge(['facts' => $a->facts ?: []], $a->findings ?: []) : null;
    }

    public function label(): string { return $this->store ?: $this->email; }
}
