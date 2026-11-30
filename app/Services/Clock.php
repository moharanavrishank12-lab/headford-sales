<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/** Insaan jaisa time: kabhi 60 second mein ya raat 3 baje jawab nahi */
class Clock
{
    public static function et(?CarbonImmutable $t = null): CarbonImmutable
    {
        return ($t ?? CarbonImmutable::now())->setTimezone('America/New_York');
    }

    /** Follow-up sirf Mon-Fri 8 AM - 6 PM New York */
    public static function inFollowupHours(): bool
    {
        $e = self::et(); [$a, $b] = config('sales.followup_hours_et');
        return ! $e->isWeekend() && $e->hour >= $a && $e->hour < $b;
    }

    public static function humanSendTime(string $kind): CarbonImmutable
    {
        $rnd = fn ($x, $y) => $x + mt_rand() / mt_getrandmax() * ($y - $x);
        $t = CarbonImmutable::now()->addSeconds((int) (60 * (in_array($kind, ['welcome', 'weekly'], true) ? $rnd(3, 15) : $rnd(12, 45))));
        [$from, $to] = config('sales.send_window_et');
        for ($i = 0; $i < 5; $i++) {
            $e = self::et($t); $m = $e->hour * 60 + $e->minute;
            $badDay = $kind === 'followup' && $e->isWeekend();
            if ($m >= $from && $m <= $to && ! $badDay) {
                break;
            }
            if ($m < $from && ! $badDay) {
                $t = $t->addSeconds((int) (60 * (($from - $m) + $rnd(15, 120))));
            } else {
                $t = $t->addSeconds((int) (60 * ((1440 - $m) + $rnd(465, 570)))); // agli subah 7:45-9:30 ET
            }
        }
        return $t->setSecond(mt_rand(0, 59));
    }
}
