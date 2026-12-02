<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('numbers:expire-linking')->everyMinute()->withoutOverlapping();
Schedule::command('campaigns:watchdog')->everyMinute()->withoutOverlapping();
Schedule::command('automation:run')->everyMinute()->withoutOverlapping();
Schedule::command('crm:tick')->everyMinute()->withoutOverlapping();
Schedule::command('crm:recalculate-scores')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('flows:expire')->everyFiveMinutes()->withoutOverlapping();

Schedule::command('billing:renewals')->dailyAt('10:00')->withoutOverlapping();
Schedule::command('domains:verify')->everyTenMinutes()->withoutOverlapping();
