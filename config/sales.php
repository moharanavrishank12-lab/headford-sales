<?php

// HeadFord Sales Manager (cloud) - saari settings ek jagah. Chaabiyan sirf .env mein.
return [
    'mode' => env('SALES_MODE', 'test'),                     // test = nakli mailbox (kuch bahar nahi jata), live = asli Gmail
    'dashboard_password' => env('DASHBOARD_PASSWORD'),
    'owner_email' => env('OWNER_EMAIL', 'jiten.headford@gmail.com'),

    // Claude API - sirf likhne ke liye. Koi samjhauta nahi: Opus.
    'claude_key' => env('CLAUDE_API_KEY'),
    'claude_model' => env('CLAUDE_MODEL', 'claude-opus-5-5'),
    'claude_max_calls_per_day' => (int) env('CLAUDE_MAX_CALLS_PER_DAY', 150),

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
    'existing_clients' => ['westernleathergoods', 'aleezaparis', 'janefinds', 'shearpolice', 'rocciaroba', 'rivercroc', 'octavehigher', 'elkgrovenotary'],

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
