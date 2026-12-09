<?php

use App\Models\BackgroundTask;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tâches planifiées (SFTP, FTP, Google Drive): queue the ones that are due.
Schedule::command('imports:run-due')->everyMinute()->withoutOverlapping();

// Imports / exports older than a week (and their CSV files).
Schedule::command('model:prune', ['--model' => [BackgroundTask::class]])->daily();

// Admin bell: alerts older than 90 days are deleted.
Schedule::call(fn () => DB::table('notifications')->where('created_at', '<', now()->subDays(90))->delete())
    ->daily()->name('prune-admin-notifications');
