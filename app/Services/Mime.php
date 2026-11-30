<?php

namespace App\Services;

class Mime
{
    public static function msgId(string $from): string
    {
        return '<'.bin2hex(random_bytes(12)).'@'.(Text::domainOf($from) ?: 'headford.local').'>';
    }

    private static function hdr(string $s): string
    {
        return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?'.base64_encode($s).'?=' : $s;
    }

    /** RFC 2822 email: text + html (alternative), optional attachments */
    public static function build(array $m): string
    {
        $alt = 'alt_'.bin2hex(random_bytes(8));
        $h = [];
        $h[] = 'From: '.($m['fromName'] ? self::hdr($m['fromName']).' <'.$m['from'].'>' : $m['from']);
        $h[] = 'To: '.$m['to'];
        if (! empty($m['cc'])) $h[] = 'Cc: '.implode(', ', $m['cc']);
        if (! empty($m['bcc'])) $h[] = 'Bcc: '.implode(', ', $m['bcc']);
        $h[] = 'Subject: '.self::hdr($m['subject']);
        $h[] = 'Date: '.now()->toRfc2822String();
        $h[] = 'Message-ID: '.$m['messageId'];
        if (! empty($m['inReplyTo'])) { $h[] = 'In-Reply-To: '.$m['inReplyTo']; $h[] = 'References: '.($m['references'] ?? $m['inReplyTo']); }
        $h[] = 'MIME-Version: 1.0';
        $altBody = "--$alt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($m['text']))
            ."--$alt\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($m['html']))."--$alt--\r\n";
        if (empty($m['attachments'])) {
            $h[] = "Content-Type: multipart/alternative; boundary=\"$alt\"";
            return implode("\r\n", $h)."\r\n\r\n".$altBody;
        }
        $mix = 'mix_'.bin2hex(random_bytes(8));
        $h[] = "Content-Type: multipart/mixed; boundary=\"$mix\"";
        $body = "--$mix\r\nContent-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n".$altBody;
        foreach ($m['attachments'] as $a) {
            $body .= "--$mix\r\nContent-Type: text/csv; name=\"{$a['filename']}\"\r\nContent-Disposition: attachment; filename=\"{$a['filename']}\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($a['content']));
        }
        return implode("\r\n", $h)."\r\n\r\n".$body."--$mix--\r\n";
    }
}
