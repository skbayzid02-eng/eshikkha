<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatic Scheduled Database Backup (checks configured BackupSetting frequency & time)
Schedule::command('app:database-backup')
    ->everyMinute()
    ->withoutOverlapping();
