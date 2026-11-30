<?php

use Illuminate\Support\Facades\Schedule;

// Cloudways Cron (har minute):  php artisan schedule:run
Schedule::command('sales:tick')->everyFiveMinutes()->withoutOverlapping(30)->onOneServer();
