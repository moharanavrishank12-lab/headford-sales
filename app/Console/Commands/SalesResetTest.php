<?php

namespace App\Console\Commands;

use App\Services\Kv;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Sirf TEST mode: rehearsal se pehle saaf shuruaat. Sender ki purani leads dobara nahi aayengi. */
class SalesResetTest extends Command
{
    protected $signature = 'sales:reset-test';
    protected $description = 'Test mode ka saara data saaf (leads, drafts, nakli inbox)';

    public function handle(): int
    {
        if (config('sales.mode') !== 'test') { $this->error('Sirf TEST mode mein chalta hai. Live data kabhi nahi mitata.'); return 1; }
        $n = DB::table('leads')->count();
        foreach (['drafts', 'messages', 'audits', 'timeline', 'alerts', 'test_mails', 'leads'] as $t) DB::table($t)->delete();
        DB::table('kv')->where('k', 'like', 'seen:%')->orWhere('k', 'like', 'spam:%')->delete();
        Kv::set('mode_started_at', now()->toIso8601String()); // isse pehle ki koi purani lead/email nahi
        $this->info("Saaf ho gaya: $n test leads hataye. Sender ki purani leads dobara nahi aayengi; ab se nayi hi.");
        return 0;
    }
}
