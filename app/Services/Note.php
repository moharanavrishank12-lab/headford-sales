<?php

namespace App\Services;

use App\Models\Alert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Timeline + alerts */
class Note
{
    public static function lead(?int $leadId, string $text): void
    {
        DB::table('timeline')->insert(['lead_id' => $leadId, 'text' => mb_substr($text, 0, 2000), 'at' => now()]);
    }

    /** level: high = owner ko email bhi; normal = sirf dashboard. Same khula alert dobara nahi banta. */
    public static function alert(string $level, string $text, ?int $leadId = null): void
    {
        if (Alert::where('done', false)->where('text', $text)->where('lead_id', $leadId)->exists()) {
            return;
        }
        Alert::create(['lead_id' => $leadId, 'level' => $level, 'text' => mb_substr($text, 0, 2000)]);
        Log::warning("ALERT[$level] $text");
    }
}
