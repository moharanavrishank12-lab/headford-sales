# HeadFord Sales Manager (cloud)

Mark aur Vijay ka sales assistant, Cloudways par. Laptop band ho tab bhi chalta hai.
Cold-email sender (sender.headfordcommerce.com) se positive lead aati hai -> lead number odd = Vijay, even = Mark ->
audit, jawab, proposal, Razorpay invoice, welcome. Har 5 minute `php artisan sales:tick`.

## Kya kahan
- `app/Services/Manager.php` - har 5 min ka kaam (inbox, Sent folder, likhna, bhejna, follow-up, payment)
- `app/Services/Writer.php` + `Brain.php` + `resources/brain/` - Mark/Vijay ki style, Claude Opus
- `app/Services/Qa.php` - har email bhejne se pehle jaanch (AI jaisi bhasha, galat daam, discount, link, attachment)
- `app/Services/SenderBridge.php` - cold sender se leads
- `app/Services/GmailMailPort.php` - asli Gmail (har mailbox ek baar "Allow"); `TestMailPort.php` - nakli inbox
- Dashboard: `/` (password; live mein Gmail par 6-digit code bhi)

## Pehli baar (Cloudways)
1. Cloudways > same server > Add Application (PHP, custom) - naam `headford-sales`, domain `sales.headfordcommerce.com`, SSL.
2. Deployment via Git: is repo ka `deploy` branch.
3. SSH: `cd public_html && bash scripts/setup-cloudways.sh` (keys wahi server par type hoti hain).
4. Cron: script jo line dikhaye.
5. `php artisan sales:check` - sab hara hona chahiye.
6. Test mode mein dashboard se rehearsal. Sab theek -> `.env` mein `SALES_MODE=live` -> Mailboxes page par Mark, Vijay, alerts ko Connect.
7. PC wala Sales Manager band karo (dono saath kabhi nahi).

## Tests
`php tests/flow_test.php` aur `php tests/web_test.php` (nakli Claude/Gmail/Razorpay, kuch bahar nahi jata).
