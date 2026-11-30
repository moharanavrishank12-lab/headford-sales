<?php

namespace App\Console\Commands;

use App\Services\Learner;
use Illuminate\Console\Command;

/** Roz raat: dimaag apne kaam ke nateejon se seekhta hai + ek sales topic padhta hai */
class SalesLearn extends Command
{
    protected $signature = 'sales:learn {--study= : sirf yeh topic padho (questions|objections|getting_yes|negotiation|closing|rapport|price_pitch|all)}';
    protected $description = 'Sales dimaag ka seekhna (har ghante chalta hai)';

    public function handle(Learner $l): int
    {
        if ($t = $this->option('study')) {
            foreach ($t === 'all' ? Learner::STUDY_TOPICS : [$t] as $topic) {
                if (! in_array($topic, Learner::STUDY_TOPICS, true)) { $this->error("Topic galat: $topic"); return 1; }
                $r = $l->study($topic);
                $this->info("$topic: {$r['proposed']} naye sabak (aapke OK ke liye)");
            }
            return 0;
        }
        $this->line(json_encode($l->hourly(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return 0;
    }
}
