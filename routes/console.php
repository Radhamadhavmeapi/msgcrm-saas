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
// Real TLS check of reseller domains (emails only link logos on domains with a valid certificate).
Schedule::command('domains:check-ssl')->hourly()->withoutOverlapping();

// Background exports: delete files after their 24-hour download window.
Schedule::call(fn () => \App\Support\Exports\Exports::prune())->name('exports:prune')->hourly()->withoutOverlapping();
// Groups: re-send the moderation / keyword-reply watch list to the engine (it forgets on restart).
Schedule::call(fn () => \App\Support\Groups\GroupWatch::pushAll())->name('groups:watch')->everyTenMinutes()->withoutOverlapping();

// Admin command centre: server metrics (CLI can read /proc), backup index, staged download cleanup.
Schedule::call(fn () => \App\Support\Admin\ServerMetrics::collect())->name('admin:metrics')->everyMinute()->withoutOverlapping();
Schedule::call(function () {
    \App\Support\Admin\Backups::scan();
    \App\Support\Admin\Backups::pruneStaging();
})->name('admin:backups-scan')->everyFiveMinutes()->withoutOverlapping();
