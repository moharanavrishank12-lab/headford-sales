<?php

namespace App\Services;

/** Mailbox ka ek hi darwaza: test mode mein nakli (database), live mein asli Gmail */
interface MailPort
{
    /** @return array<int,array{id:string,threadId:?string}> */
    public function list(string $mailbox, string $folder, int $days = 3, int $max = 100): array;

    /** normalized message */
    public function get(string $mailbox, string $id): array;

    /** @return array{id:string,threadId:?string,messageId:string} */
    public function send(string $mailbox, array $m): array;

    /** Hamara bheja email (Message-ID se) Sent mein hai? ['id','threadId'] ya null */
    public function findSent(string $mailbox, string $messageId): ?array;

    /** Ek thread ke saare emails (purane pehle), har ek get() jaisa */
    public function thread(string $mailbox, string $threadId): array;
}
