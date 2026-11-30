<?php

namespace App\Console\Commands;

use App\Services\Manager;
use Illuminate\Console\Command;

class SalesTick extends Command
{
    protected $signature = 'sales:tick';
    protected $description = 'Har 5 minute: leads lo, inbox padho, likho, bhejo, follow-up, payment, alerts';

    public function handle(Manager $m): int
    {
        $this->line(json_encode($m->tick('cron')));
        return 0;
    }
}
