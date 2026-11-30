<?php

use Illuminate\Support\Facades\Schedule;

// Cloudways Cron (har minute):  php artisan schedule:run
// Raat 11 baje IST: dimaag ka seekhna (apne nateeje + ek sales topic)
Schedule::command('sales:learn')->dailyAt('17:30')->withoutOverlapping(120)->onOneServer();
Schedule::command('sales:tick')->everyFiveMinutes()->withoutOverlapping(30)->onOneServer();
