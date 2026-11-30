<?php

// HeadFord Sales Manager (cloud) - saari settings ek jagah. Chaabiyan sirf .env mein.
return [
    'mode' => env('SALES_MODE', 'test'),                     // test = nakli mailbox (kuch bahar nahi jata), live = asli Gmail
    'dashboard_password' => env('DASHBOARD_PASSWORD'),
    'owner_email' => env('OWNER_EMAIL', 'jiten.headford@gmail.com'),

    // Claude API - sirf likhne ke liye. Koi samjhauta nahi: Opus.
    'claude_key' => env('CLAUDE_API_KEY'),
    'claude_model' => env('CLAUDE_MODEL', 'claude-opus-5-5'),
    'claude_max_calls_per_day' => (int) env('CLAUDE_MAX_CALLS_PER_DAY', 400), // har email ~3 calls (strategist + likhna + critic) + har ghante padhai

    // Google OAuth (har mailbox alag "Allow") - Mark, Vijay, alerts
    // Sender wali service account JSON (domain-wide delegation). Yeh ho to mailboxes ko "Connect" nahi karna padta.
    'google_sa_json' => env('GOOGLE_SA_JSON') ?: storage_path('app/private/google-sa.json'),
    'google_client_id' => env('GOOGLE_CLIENT_ID'),
    'google_client_secret' => env('GOOGLE_CLIENT_SECRET'),

    'consultants' => [
        'mark' => ['name' => 'Mark Woods', 'email' => env('MARK_EMAIL', 'mark@headfordtechnology.biz'), 'test_email' => 'mark.test@headford.local', 'style' => '3. Mark'],
        'vijay' => ['name' => 'Vijay', 'email' => env('VIJAY_EMAIL', 'vijay@headfordtechnology.biz'), 'test_email' => 'vijay.test@headford.local', 'style' => '4. Vijay'],
    ],
    'alerts_mailbox' => env('ALERTS_EMAIL', 'alerts@headfordtechnology.biz'),
    'alerts_name' => 'HeadFord Sales Manager',

    // Cloud sender (cold email) se positive leads
    'sender_url' => env('SENDER_URL', 'https://sender.headfordcommerce.com'),
    'sender_token' => env('SENDER_API_TOKEN'),
    'odd_owner' => 'vijay', 'even_owner' => 'mark',          // Lead #1,3,5 Vijay; #2,4,6 Mark

    'cold_domains' => ['headfordcommerce.com', 'headfordecomm.com'],
    // Hamare apne domain: inke emails kabhi lead nahi bante (colleague, project manager, owner)
    'internal_domains' => ['headfordtechnology.biz', 'headfordinteractive.com', 'headfordcommerce.com', 'headfordecomm.com', 'headford.local'],
    // Vijay ke 2019-2020 ke purane clients (email ya @domain): inhe system kuch nahi bhejta, aapko alert
    'past_clients_block' => [
        '90210dental@gmail.com',
        '@a1salon.net',
        '@american-national.com',
        '@arkansaswooddoors.com',
        '@biomagscience.net',
        '@boldip.com',
        '@bricksandmortgages.co.nz',
        '@bsepplus.com',
        '@bseppluscapital.com',
        '@caglellc.com',
        '@car.eu',
        '@coach.dk',
        '@colorlitelens.com',
        '@consulting24.co',
        '@dallashats.com',
        '@diasporatravelexperiences.com',
        '@engravers.net',
        '@enviromagnetics.net',
        '@fallsafety.com',
        '@fastmask.com',
        '@flinjury.com',
        '@forkandwalktoursberlin.com',
        '@fromhomewithlove.com',
        '@gefinances.com',
        '@greatholidayescapes.com',
        '@growerssecret.com',
        '@lifestream.tv',
        '@locktonaffinity.com',
        '@mobilemuster.co.nz',
        '@morgansjewelers.com',
        '@phoenixnyllc.com',
        '@prosperitygifts4u.com',
        '@quasarnorwich.com',
        '@rcaa.org',
        '@rcaa.org.au',
        '@roughnotes.com',
        '@scottjohnson.legal',
        '@seoworldclass.com',
        '@sfgiftbaskets.com',
        '@simpsonassociates.com',
        '@totalspeechtherapy.com',
        '@triumphpm.com',
        'a1salon12@gmail.com',
        'a1salon@gmail.com',
        'allenhtodeschini@aol.com',
        'amir.work@gmail.com',
        'barryduke1@aol.com',
        'chaunigan1@shaw.ca',
        'cheztabac@msn.com',
        'cookiereads@yahoo.com',
        'dboyvc1@gmail.com',
        'gozimbonu@yahoo.ca',
        'hanncustom@gmail.com',
        'hasaan.austin@aol.com',
        'janry100@gmail.com',
        'kimpcr@gmail.com',
        'kohsamuihacienda@gmail.com',
        'krystalreferrals@gmail.com',
        'lmogano@comcast.net',
        'louismagano@gmail.com',
        'myleskarl@ymail.com',
        'naren.cep@gmail.com',
        'neonjungle.events@gmail.com',
        'nileads14@gmail.com',
        'p.komar@live.com',
        'paul.gale25@yahoo.com.au',
        'peterkulish@verizon.net',
        'phoenixdogtrainer@gmail.com',
        'raysalama@mail.com',
        'shieliaemgt@gmail.com',
        'stratomparis@gmail.com',
        'swanworld777@gmail.com',
        'upperhouse1@earthlink.net',
        'w.stewart.tx@gmail.com',
        'zionhealth8100@gmail.com',
    ],
    'existing_clients' => ['westernleathergoods', 'aleezaparis', 'janefinds', 'shearpolice', 'rocciaroba', 'rivercroc', 'octavehigher', 'elkgrovenotary'],

    // Seekhne ka system: naye sabak aapke OK ke baad hi (true = apne aap active, khatra: lead galat cheez sikha sakta hai)
    // Naye sabak: ek "judge" (Claude) HARD RULES aur quality jaanchta hai, paas = turant chalu (aap Dimaag page par kabhi bhi Band kar sako)
    'auto_approve_lessons' => (bool) env('SALES_AUTO_APPROVE_LESSONS', true),
    'study_enabled' => (bool) env('SALES_STUDY', true),            // har ghante ek topic internet se padhna
    'max_active_lessons' => 80,
    // Owner ke OK ki jagah AI Approver (Sales Director): pehli leads, invoice, "dekh lo" wale emails khud jaanch kar bhejta hai
    // Payment aate hi project ka brief kisko jaaye (khaali = owner ko)
    'pm_email' => env('PM_EMAIL'),
    'ai_approval' => (bool) env('SALES_AI_APPROVAL', true),
    // Kaam dikhane ke liye ye links emails mein ja sakte hain (QA inhe allow karta hai)
    'portfolio_links' => ['https://westernleathergoods.com', 'https://www.westernleathergoods.com', 'https://roccia-roba.com', 'https://www.roccia-roba.com', 'https://shearpolice.com', 'https://www.shearpolice.com',
        'https://aleezaparis.com', 'https://www.aleezaparis.com', 'https://janefinds.com', 'https://www.janefinds.com', 'https://rivercroc.com', 'https://www.rivercroc.com', 'https://elkgrovenotary.com', 'https://www.elkgrovenotary.com',
        'https://westernlovers.com', 'https://www.westernlovers.com', 'https://mcaffeine.com', 'https://www.mcaffeine.com', 'https://bellavitaorganic.com', 'https://www.bellavitaorganic.com'],
    'approve_first_n_leads' => (int) env('APPROVE_FIRST_N', 5),
    'followup_days' => [2, 5, 10],
    'send_window_et' => [450, 1230],                          // 7:30 AM - 8:30 PM New York (minutes)
    'followup_hours_et' => [8, 18],                           // follow-ups: Mon-Fri 8 AM - 6 PM New York
    'weekly_updates_from_sales' => false,                     // Friday updates project manager bhejta hai

    'razorpay_key_id' => env('RAZORPAY_KEY_ID'),
    'razorpay_key_secret' => env('RAZORPAY_KEY_SECRET'),
    'razorpay_webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    'currency' => 'USD',
];
