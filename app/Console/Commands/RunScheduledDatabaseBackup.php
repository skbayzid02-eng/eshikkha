<?php

namespace App\Console\Commands;

use App\Models\BackupSetting;
use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;

class RunScheduledDatabaseBackup extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:database-backup {--force : নির্ধারিত সময় উপেক্ষা করে সাথে সাথে স্বয়ংক্রিয় ব্যাকআপ চালান}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'নির্ধারিত সময়সূচি অনুযায়ী স্বয়ংক্রিয় Database Backup তৈরি ও পুরোনো ব্যাকআপ প্রুনিং পরিচালনা করে';

    /**
     * Execute the console command.
     */
    public function handle(DatabaseBackupService $backupService): int
    {
        $setting = BackupSetting::current();
        $force = (bool) $this->option('force');

        if (! $force && ! $backupService->isScheduledBackupDue($setting)) {
            $this->info('এই মুহূর্তে কোনো নির্ধারিত স্বয়ংক্রিয় ব্যাকআপ বাকি নেই।');

            return self::SUCCESS;
        }

        $backup = $backupService->createBackup(
            'scheduled',
            "স্বয়ংক্রিয় ব্যাকআপ ({$setting->frequencyLabel()} • সময়: {$setting->scheduled_time})"
        );

        $setting->update(['last_scheduled_run_at' => now()]);
        $pruned = $backupService->pruneOldScheduledBackups($setting->retention_count);

        $this->info("স্বয়ংক্রিয় ব্যাকআপ সম্পন্ন: {$backup->filename} ({$backup->humanSize()}), পুরোনো মুছে ফেলা হয়েছে: {$pruned}টি।");

        return self::SUCCESS;
    }
}
