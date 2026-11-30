<?php

namespace App\Services;

use App\Models\TestMail;

/** Test mode: emails sirf database mein (dashboard > Test inbox). Kuch bhi internet par nahi jata. */
class TestMailPort implements MailPort
{
    public function list(string $mailbox, string $folder, int $days = 3, int $max = 100): array
    {
        return TestMail::where('mailbox', strtolower($mailbox))->where('folder', $folder)->where('created_at', '>=', now()->subDays($days))
            ->orderByDesc('id')->limit($max)->get()->map(fn ($m) => ['id' => 't'.$m->id, 'threadId' => $m->thread_id])->all();
    }

    public function get(string $mailbox, string $id): array
    {
        $m = TestMail::findOrFail((int) ltrim($id, 't'));
        $h = $m->headers ?: [];
        return ['id' => 't'.$m->id, 'threadId' => $m->thread_id, 'from' => strtolower($m->from), 'fromName' => (string) $m->from_name,
            'to' => [strtolower($m->to)], 'subject' => (string) $m->subject, 'text' => (string) $m->text, 'html' => (string) $m->html,
            'messageId' => $m->message_id, 'inReplyTo' => $m->in_reply_to, 'autoSubmitted' => $h['Auto-Submitted'] ?? '',
            'listUnsubscribe' => $h['List-Unsubscribe'] ?? '', 'precedence' => $h['Precedence'] ?? '', 'attachments' => $m->attachments, 'date' => $m->created_at];
    }

    public function findSent(string $mailbox, string $messageId): ?array
    {
        $m = TestMail::where('mailbox', strtolower($mailbox))->where('folder', 'sent')->where('message_id', $messageId)->first();
        return $m ? ['id' => 't'.$m->id, 'threadId' => $m->thread_id] : null;
    }

    public function thread(string $mailbox, string $threadId): array
    {
        return TestMail::where('mailbox', strtolower($mailbox))->where('thread_id', $threadId)->orderBy('id')->get()->map(fn ($m) => $this->get($mailbox, 't'.$m->id))->all();
    }

    public function send(string $mailbox, array $m): array
    {
        $msgid = $m['messageId'] ?? Mime::msgId($mailbox);
        $thread = $m['threadId'] ?? ('th'.bin2hex(random_bytes(5)));
        $row = TestMail::create(['mailbox' => strtolower($mailbox), 'folder' => 'sent', 'from' => strtolower($mailbox), 'from_name' => $m['fromName'] ?? null,
            'to' => strtolower($m['to']), 'bcc' => implode(',', $m['bcc'] ?? []), 'subject' => $m['subject'], 'text' => $m['text'], 'html' => $m['html'],
            'thread_id' => $thread, 'message_id' => $msgid, 'in_reply_to' => $m['inReplyTo'] ?? null, 'attachments' => count($m['attachments'] ?? [])]);
        return ['id' => 't'.$row->id, 'threadId' => $thread, 'messageId' => $msgid];
    }

    /** Rehearsal: nakli lead ka email consultant ke inbox mein */
    public static function inbound(string $toMailbox, string $from, string $fromName, string $subject, string $text, array $headers = [], ?string $threadId = null): TestMail
    {
        return TestMail::create(['mailbox' => strtolower($toMailbox), 'folder' => 'inbox', 'from' => strtolower($from), 'from_name' => $fromName,
            'to' => strtolower($toMailbox), 'subject' => $subject, 'text' => $text, 'html' => '<p>'.nl2br(e($text)).'</p>',
            'thread_id' => $threadId ?? ('th'.bin2hex(random_bytes(5))), 'message_id' => Mime::msgId($from), 'headers' => $headers]);
    }
}
