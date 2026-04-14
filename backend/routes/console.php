<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// -------------------------------------------------------------------------
// Provider sync — incremental pull from the external payment provider
// -------------------------------------------------------------------------

Schedule::command('provider:sync --all')
    ->everyFifteenMinutes()
    ->name('provider-sync-all')
    ->withoutOverlapping()
    ->onOneServer()
    ->description('Sync all accounts with the external payment provider');

// -------------------------------------------------------------------------
// Daily transaction report — generated at 1 AM for the previous day
// -------------------------------------------------------------------------

Schedule::call(function () {
    $date   = now()->subDay();
    $report = \App\Models\Report::create([
        'type'       => 'daily_transactions',
        'status'     => 'pending',
        'parameters' => ['date' => $date->format('Y-m-d')],
    ]);
    \App\Jobs\GenerateDailyTransactionReport::dispatch($report, $date);
})
    ->dailyAt('01:00')
    ->name('daily-transaction-report')
    ->withoutOverlapping()
    ->onOneServer()
    ->description('Generate the daily transaction CSV report');

// -------------------------------------------------------------------------
// Monthly account summary — generated on the 1st of each month at 2 AM
// -------------------------------------------------------------------------

Schedule::call(function () {
    $month  = now()->subMonth()->startOfMonth();
    $report = \App\Models\Report::create([
        'type'       => 'monthly_summary',
        'status'     => 'pending',
        'parameters' => ['month' => $month->format('Y-m')],
    ]);
    \App\Jobs\GenerateMonthlyAccountSummaryReport::dispatch($report, $month);
})
    ->monthlyOn(1, '02:00')
    ->name('monthly-account-summary-report')
    ->withoutOverlapping()
    ->onOneServer()
    ->description('Generate the monthly account summary CSV report');
