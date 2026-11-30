<?php

use Illuminate\Support\Facades\Schedule;

// Cloudways Cron (har minute):  php artisan schedule:run
// Har ghante: dimaag ka seekhna (naye nateeje + zaroorat ho to sabak + ek topic ki padhai)
Schedule::command('sales:learn')->hourlyAt(17)->withoutOverlapping(55)->onOneServer();
Schedule::command('sales:tick')->everyFiveMinutes()->withoutOverlapping(30)->onOneServer();
