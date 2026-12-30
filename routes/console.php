<?php

use App\Jobs\ExpireBannerCyclesJob;
use App\Jobs\ReconcilePendingPaymentsJob;
use App\Jobs\ReconcileVendorSubscriptionsJob;
use App\Jobs\SyncVendorInstagramPortfoliosJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new SyncVendorInstagramPortfoliosJob, 'integrations')
    ->everySixHours()
    ->name('vendor-instagram-portfolio-sync')
    ->withoutOverlapping();

Schedule::job(new ReconcilePendingPaymentsJob, 'default')
    ->everyFifteenMinutes()
    ->name('payments-reconcile-pending')
    ->withoutOverlapping();

Schedule::job(new ReconcileVendorSubscriptionsJob, 'default')
    ->hourly()
    ->name('vendor-subscriptions-reconcile')
    ->withoutOverlapping();

Schedule::job(new ExpireBannerCyclesJob, 'default')
    ->dailyAt('00:15')
    ->name('banner-cycles-expire')
    ->withoutOverlapping();

Schedule::command('queue:prune-failed --hours=168')
    ->dailyAt('04:00');

Schedule::command('queue:prune-batches --hours=48')
    ->dailyAt('04:15');
