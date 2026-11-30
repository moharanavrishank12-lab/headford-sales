<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Lead;
use Throwable;

/** Aapko email: zaroori alerts (alerts@ se) + roz raat 9 baje ke baad CSV backup */
class OwnerMail
{
    public function __construct(private MailPort $mail) {}

    public static function sender(): string
    {
        return strtolower(config('sales.mode') === 'live' ? config('sales.alerts_mailbox') : 'alerts.test@headford.local');
    }

    public function run(): array
    {
        $out = ['alerts' => 0, 'csv' => false];
        $rows = Alert::where('done', false)->where('mailed', false)->where('level', 'high')->orderBy('id')->get();
        if ($rows->isNotEmpty()) {
            $html = '<div style="font-family:Arial,sans-serif;font-size:14px"><p><b>HeadFord Sales Manager - aapki zarurat</b></p><ol>'
                .$rows->map(fn ($r) => '<li style="margin:0 0 8px">'.e($r->text).'</li>')->implode('').'</ol><p>Dashboard: '.e(config('app.url')).'</p></div>';
            try {
                $this->mail->send(self::sender(), ['fromName' => config('sales.alerts_name'), 'to' => config('sales.owner_email'), 'subject' => 'Sales Manager: '.$rows->count().' cheez(ein) aapke liye', 'text' => Text::htmlToText($html), 'html' => $html]);
                Alert::whereIn('id', $rows->pluck('id'))->update(['mailed' => true]);
                $out['alerts'] = $rows->count();
            } catch (Throwable $e) { report($e); }
        }
        $ist = now('Asia/Kolkata'); $today = $ist->format('Y-m-d');
        if ($ist->hour >= 21 && Kv::get('daily_csv') !== $today) {
            $cols = ['id', 'email', 'name', 'store', 'website', 'owner', 'stage', 'aov', 'package', 'quoted_amount', 'followups_sent', 'next_followup_at', 'last_in_at', 'last_out_at', 'won_at', 'sender_lead_no', 'created_at'];
            $csv = implode(',', $cols)."\r\n".Lead::orderBy('id')->get($cols)->map(fn ($l) => implode(',', array_map(fn ($c) => '"'.str_replace('"', '""', preg_replace('/^([=+\-@\t\r])/', "'$1", (string) $l->{$c})).'"', $cols)))->implode("\r\n");
            try {
                $n = Lead::count();
                $this->mail->send(self::sender(), ['fromName' => config('sales.alerts_name'), 'to' => config('sales.owner_email'), 'subject' => "Daily lead backup $today ($n leads)",
                    'text' => "Roz ka backup: $n leads CSV mein.", 'html' => "<p>Roz ka backup: $n leads CSV mein.</p>", 'attachments' => [['filename' => "leads_$today.csv", 'content' => $csv]]]);
                Kv::set('daily_csv', $today); $out['csv'] = true;
            } catch (Throwable $e) { report($e); }
        }
        return $out;
    }
}
