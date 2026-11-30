<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Chhoti settings / counters (database mein, server restart par bhi bachi rehti hain) */
class Kv
{
    public static function get(string $k, $d = null) { $v = DB::table('kv')->where('k', $k)->value('v'); return $v === null ? $d : $v; }
    public static function set(string $k, $v): void { DB::table('kv')->updateOrInsert(['k' => $k], ['v' => (string) $v]); }
    public static function inc(string $k): int { $n = (int) self::get($k, 0) + 1; self::set($k, $n); return $n; }
}
