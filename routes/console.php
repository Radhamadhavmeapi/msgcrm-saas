<?php

use App\Jobs\ProcessAdminAlertWhatsApp;
use App\Jobs\ProcessFollowups;
use App\Models\AdminAlertDelivery;
use App\Support\Admin\Backups;
use App\Support\Admin\ServerMetrics;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Billing\Proration;
use App\Support\Exports\Exports;
use App\Support\Followups\Followups;
use App\Support\Followups\FollowupSender;
use App\Support\Groups\GroupWatch;
use App\Support\Helpdesk\Tickets;
use App\Support\Partners\Capacity;
use App\Support\Partners\Partners;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('numbers:expire-linking')->everyMinute()->withoutOverlapping();
Schedule::command('numbers:down-alert')->everyMinute()->withoutOverlapping();
// numbers:unscanned-alert is not scheduled: individual customer numbers never alert the admin.
Schedule::command('numbers:prune-unlinked')->everyFifteenMinutes()->withoutOverlapping();
Schedule::call(fn () => Tickets::autoClose())->name('support:auto-close')->hourly()->withoutOverlapping();
Schedule::command('campaigns:watchdog')->everyMinute()->withoutOverlapping();
Schedule::command('automation:run')->everyMinute()->withoutOverlapping();
Schedule::command('crm:tick')->everyMinute()->withoutOverlapping();
// Episodes: scheduled publishing, video compression (ffmpeg, one at a time), landing-site rebuild (App\Support\Episodes)
Schedule::command('episodes:work')->everyMinute()->withoutOverlapping(20)->runInBackground();
// Offline IP → country database for security alerts (DB-IP Lite, published at the start of each month).
Schedule::command('security:geo-update')->monthlyOn(3, '04:20')->withoutOverlapping(30);
// Security monitoring: firewall/nginx data in + "attack in progress" pattern alerts; 9:00 AM IST summary.
Schedule::command('security:watch')->everyMinute()->withoutOverlapping(5);
Schedule::command('security:daily-summary')->dailyAt('03:30')->withoutOverlapping(30);
Schedule::command('crm:recalculate-scores')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('flows:expire')->everyFiveMinutes()->withoutOverlapping();

Schedule::command('billing:renewals')->dailyAt('10:00')->withoutOverlapping();
Schedule::call(fn () => Proration::applyScheduled())->name('billing:scheduled-downgrades')->hourly()->withoutOverlapping();
Schedule::command('domains:verify')->everyTenMinutes()->withoutOverlapping();
// Real TLS check of reseller domains (emails only link logos on domains with a valid certificate).
Schedule::command('domains:check-ssl')->hourly()->withoutOverlapping();

// Background exports: delete files after their 24-hour download window.
Schedule::call(fn () => Exports::prune())->name('exports:prune')->hourly()->withoutOverlapping();
// Groups: re-send the moderation / keyword-reply watch list to the engine (it forgets on restart).
Schedule::call(fn () => GroupWatch::pushAll())->name('groups:watch')->everyTenMinutes()->withoutOverlapping();

// Admin command centre: server metrics (CLI can read /proc), backup index, staged download cleanup.
Schedule::call(fn () => ServerMetrics::collect())->name('admin:metrics')->everyMinute()->withoutOverlapping();
Schedule::call(function () {
    Backups::scan();
    Backups::pruneStaging();
})->name('admin:backups-scan')->everyFiveMinutes()->withoutOverlapping();

// Off-server backup (encrypted, S3-compatible) once a day at 03:10 IST, when remote storage is set up.
Schedule::command('backup:remote --if-configured')->dailyAt('21:40')->withoutOverlapping(180)->runInBackground();

// Partner programme: conditions, domain sleep / wake, renewal charges, read-only for overdue charges (06:30 IST).
Schedule::call(fn () => Partners::runDaily())->name('partners:daily')->dailyAt('01:00')->withoutOverlapping(120);
// Capacity guard: admin notice at 80% / 100% of whatsapp.max_live_sessions.
Schedule::call(fn () => Capacity::check())->name('capacity:check')->everyFiveMinutes()->withoutOverlapping();

// Watchdog: alerts the platform admin about outages (email + WhatsApp + push), de-duplicated.
Schedule::command('platform:watchdog')->everyMinute()->withoutOverlapping(5)->runInBackground();

// Admin alerts (Admin → System → Admin alerts): WhatsApp queue (quiet hours, retries, backlog), abuse scan,
// not-fit lead summary at 9:00 IST, delivery log kept 90 days.
Schedule::job(new ProcessAdminAlertWhatsApp)->name('admin-alerts:whatsapp')->everyMinute();
Schedule::call(fn () => PlatformEvents::abuseScan())->name('admin-alerts:abuse')->everyFifteenMinutes()->withoutOverlapping();
Schedule::call(fn () => PlatformEvents::notFitDigest())->name('admin-alerts:not-fit-digest')->dailyAt('03:30')->withoutOverlapping();

// Follow-ups (Admin → Sales & growth → Follow-ups): refresh stages every 10 minutes, send the throttled queue every
// minute (automation only when switched on), delivery ticks every 5 minutes, "due today" summary at 9:30 IST.
Schedule::call(fn () => Followups::sync())->name('followups:sync')->everyTenMinutes()->withoutOverlapping();
Schedule::job(new ProcessFollowups)->name('followups:send')->everyMinute();
Schedule::call(fn () => FollowupSender::refreshStatuses())->name('followups:statuses')->everyFiveMinutes()->withoutOverlapping();
Schedule::call(fn () => Followups::digest())->name('followups:digest')->dailyAt('04:00')->withoutOverlapping();
Schedule::call(fn () => PlatformEvents::trialEndedDigest())->name('admin-alerts:trial-ended-digest')->dailyAt('04:00')->withoutOverlapping(); // 9:30 IST
Schedule::command('model:prune', ['--model' => [AdminAlertDelivery::class]])->dailyAt('02:50')->withoutOverlapping();
