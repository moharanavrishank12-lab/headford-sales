<?php

namespace App\Providers;

use App\Services\GmailMailPort;
use App\Services\MailPort;
use App\Services\TestMailPort;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // test = nakli mailbox (database), live = asli Gmail
        $this->app->bind(MailPort::class, fn () => config('sales.mode') === 'live' ? new GmailMailPort : new TestMailPort);
    }

    public function boot(): void
    {
        if (config('sales.mode') === 'live' && str_starts_with((string) config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }
    }
}
