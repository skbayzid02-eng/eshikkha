<?php

namespace App\Services;

use App\Models\BackupSetting;
use App\Models\DatabaseBackup;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class DatabaseBackupService
{
    public const BACKUP_DISK = 'local';

    public const BACKUP_DIRECTORY = 'backups';

    /**
     * System/meta tables excluded from snapshot/restore so backup history,
     * schedule config, migrations, and active sessions remain intact.
     *
     * @var list<string>
     */
    private const EXCLUDED_TABLES = [
        'migrations',
        'database_backups',
        'backup_settings',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'sqlite_sequence',
    ];

    /**
     * Create a complete, portable JSON snapshot of the application database and record its history.
     */
    public function createBackup(
        string $triggerType = 'manual',
        ?string $notes = null,
        ?User $actor = null
    ): DatabaseBackup {
        $resolvedActor = $actor ?? Auth::user();
        $driver = (string) DB::connection()->getDriverName();
        $timestamp = now()->format('Ymd-His');
        $suffix = substr(bin2hex(random_bytes(3)), 0, 6);
        $filename = "eshikkha-backup-{$triggerType}-{$timestamp}-{$suffix}.json";
        $filePath = self::BACKUP_DIRECTORY.'/'.$filename;

        try {
            $tables = $this->getApplicationTables();
            $snapshotData = [];
            $totalRows = 0;

            foreach ($tables as $table) {
                $rows = DB::table($table)->get()->map(fn ($row): array => (array) $row)->all();
                $snapshotData[$table] = $rows;
                $totalRows += count($rows);
            }

            $payload = [
                'app' => config('app.name', 'eShikkha'),
                'version' => '1.0',
                'driver' => $driver,
                'trigger_type' => $triggerType,
                'created_at' => now()->toIso8601String(),
                'tables_count' => count($tables),
                'rows_count' => $totalRows,
                'tables' => $snapshotData,
            ];

            $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if ($encoded === false) {
                throw new RuntimeException('ব্যাকআপ ডেটা JSON-এ এনকোড করা যায়নি।');
            }

            Storage::disk(self::BACKUP_DISK)->put($filePath, $encoded);
            $sizeBytes = strlen($encoded);

            $backup = DatabaseBackup::create([
                'filename' => $filename,
                'file_path' => $filePath,
                'disk' => self::BACKUP_DISK,
                'driver' => $driver,
                'format' => 'json',
                'size_bytes' => $sizeBytes,
                'tables_count' => count($tables),
                'rows_count' => $totalRows,
                'trigger_type' => $triggerType,
                'status' => 'completed',
                'notes' => $notes ? trim($notes) : null,
                'created_by_user_id' => $resolvedActor?->id,
                'created_by_name' => $resolvedActor?->name ?? ($triggerType === 'scheduled' ? 'Auto Scheduler' : 'System'),
            ]);

            ActivityLogger::record(
                'backup',
                'backup.created',
                "{$backup->created_by_name} নতুন Database Backup ({$backup->filename}, {$backup->humanSize()}, {$backup->tables_count}টি টেবিল) তৈরি করেছেন।",
                $backup,
                null,
                [
                    'filename' => $backup->filename,
                    'trigger_type' => $triggerType,
                    'tables_count' => $backup->tables_count,
                    'rows_count' => $backup->rows_count,
                    'size_bytes' => $sizeBytes,
                ],
                'success',
                $resolvedActor
            );

            return $backup;
        } catch (Throwable $e) {
            $failedBackup = DatabaseBackup::create([
                'filename' => $filename,
                'file_path' => $filePath,
                'disk' => self::BACKUP_DISK,
                'driver' => $driver,
                'format' => 'json',
                'size_bytes' => 0,
                'tables_count' => 0,
                'rows_count' => 0,
                'trigger_type' => $triggerType,
                'status' => 'failed',
                'notes' => $notes ? trim($notes) : null,
                'created_by_user_id' => $resolvedActor?->id,
                'created_by_name' => $resolvedActor?->name ?? ($triggerType === 'scheduled' ? 'Auto Scheduler' : 'System'),
                'error_message' => substr($e->getMessage(), 0, 1000),
            ]);

            ActivityLogger::record(
                'backup',
                'backup.failed',
                "Database Backup ({$filename}) ব্যর্থ হয়েছে: ".$e->getMessage(),
                $failedBackup,
                null,
                ['trigger_type' => $triggerType, 'error' => $e->getMessage()],
                'danger',
                $resolvedActor
            );

            throw $e;
        }
    }

    /**
     * Restore the database from a stored backup snapshot after taking an automatic pre-restore safety backup.
     *
     * @return array{safety_backup: DatabaseBackup, tables_restored: int, rows_restored: int}
     */
    public function restoreBackup(DatabaseBackup $backup, ?User $actor = null): array
    {
        $resolvedActor = $actor ?? Auth::user();
        $disk = Storage::disk($backup->disk ?: self::BACKUP_DISK);

        if ($backup->status !== 'completed' || ! $disk->exists($backup->file_path)) {
            throw new RuntimeException('ব্যাকআপ ফাইলটি পাওয়া যায়নি অথবা এটি অসম্পূর্ণ।');
        }

        $raw = $disk->get($backup->file_path);
        $decoded = json_decode((string) $raw, true);

        if (! is_array($decoded) || ! isset($decoded['tables']) || ! is_array($decoded['tables'])) {
            throw new RuntimeException('ব্যাকআপ ফাইলটির গঠন সঠিক নয় (Invalid Snapshot Format)।');
        }

        // 1. Always create an automatic pre-restore safety backup first
        $safetyBackup = $this->createBackup(
            'pre_restore',
            "রিস্টোর (#{$backup->id} — {$backup->filename}) করার পূর্ববর্তী স্বয়ংক্রিয় নিরাপত্তা ব্যাকআপ",
            $resolvedActor
        );

        $existingTables = array_flip($this->getApplicationTables());
        $tablesRestored = 0;
        $rowsRestored = 0;

        // 2. Restore tables with foreign key checks safely disabled/deferred (works inside SQLite transactions too)
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        if ($isSqlite) {
            DB::statement('PRAGMA defer_foreign_keys = ON');
        }
        Schema::disableForeignKeyConstraints();

        try {
            $orderedTables = $this->orderTablesForRestore(array_keys($decoded['tables']), $existingTables);

            DB::transaction(function () use ($decoded, $orderedTables, &$tablesRestored, &$rowsRestored): void {
                // Delete child tables first (reverse topological order)
                foreach (array_reverse($orderedTables) as $tableName) {
                    DB::table($tableName)->delete();
                }

                // Re-insert parent tables first in chunks
                foreach ($orderedTables as $tableName) {
                    $rows = $decoded['tables'][$tableName] ?? [];
                    if (is_array($rows) && count($rows) > 0) {
                        foreach (array_chunk($rows, 200) as $chunk) {
                            DB::table($tableName)->insert($chunk);
                        }
                        $rowsRestored += count($rows);
                    }

                    $tablesRestored++;
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
            if ($isSqlite) {
                DB::statement('PRAGMA defer_foreign_keys = OFF');
            }
        }

        $backup->update([
            'restored_at' => now(),
            'restored_by_user_id' => $resolvedActor?->id,
            'restored_count' => $backup->restored_count + 1,
        ]);

        ActivityLogger::record(
            'backup',
            'backup.restored',
            ($resolvedActor?->name ?? 'Super Admin')." ব্যাকআপ {$backup->filename} থেকে ডেটাবেজ রিস্টোর করেছেন ({$tablesRestored}টি টেবিল, {$rowsRestored}টি রেকর্ড)। নিরাপত্তা ব্যাকআপ: {$safetyBackup->filename}",
            $backup,
            null,
            [
                'restored_filename' => $backup->filename,
                'safety_backup' => $safetyBackup->filename,
                'tables_restored' => $tablesRestored,
                'rows_restored' => $rowsRestored,
            ],
            'warning',
            $resolvedActor
        );

        return [
            'safety_backup' => $safetyBackup,
            'tables_restored' => $tablesRestored,
            'rows_restored' => $rowsRestored,
        ];
    }

    /**
     * Delete a backup file and its history record.
     */
    public function deleteBackup(DatabaseBackup $backup, ?User $actor = null): void
    {
        $resolvedActor = $actor ?? Auth::user();
        $disk = Storage::disk($backup->disk ?: self::BACKUP_DISK);
        $filename = $backup->filename;

        if ($disk->exists($backup->file_path)) {
            $disk->delete($backup->file_path);
        }

        $backup->delete();

        ActivityLogger::record(
            'backup',
            'backup.deleted',
            ($resolvedActor?->name ?? 'Super Admin')." ব্যাকআপ ফাইল {$filename} মুছে ফেলেছেন।",
            null,
            null,
            ['filename' => $filename],
            'warning',
            $resolvedActor
        );
    }

    /**
     * Remove oldest scheduled backups exceeding retention limit.
     */
    public function pruneOldScheduledBackups(int $retentionCount): int
    {
        $retention = max($retentionCount, 1);

        $excessBackups = DatabaseBackup::where('trigger_type', 'scheduled')
            ->where('status', 'completed')
            ->latest('id')
            ->skip($retention)
            ->take(100)
            ->get();

        $deleted = 0;
        foreach ($excessBackups as $old) {
            $disk = Storage::disk($old->disk ?: self::BACKUP_DISK);
            if ($disk->exists($old->file_path)) {
                $disk->delete($old->file_path);
            }
            $old->delete();
            $deleted++;
        }

        return $deleted;
    }

    /**
     * Determine whether an automatic scheduled backup is due at the given time.
     */
    public function isScheduledBackupDue(BackupSetting $setting, ?Carbon $now = null): bool
    {
        if (! $setting->auto_backup_enabled) {
            return false;
        }

        $now = $now ?? now();
        $lastRun = $setting->last_scheduled_run_at;

        if ($setting->frequency === 'hourly') {
            return $lastRun === null || $lastRun->diffInMinutes($now) >= 60;
        }

        $targetTime = $setting->scheduled_time ?: '02:00';
        $currentHm = $now->format('H:i');

        if ($setting->frequency === 'weekly') {
            $targetDay = strtolower($setting->scheduled_day ?: 'sunday');
            $currentDay = strtolower($now->format('l'));

            if ($currentDay !== $targetDay || $currentHm < $targetTime) {
                return false;
            }

            return $lastRun === null || ! $lastRun->isSameDay($now);
        }

        // Daily
        if ($currentHm < $targetTime) {
            return false;
        }

        return $lastRun === null || ! $lastRun->isSameDay($now);
    }

    /**
     * @return list<string>
     */
    private function getApplicationTables(): array
    {
        $allTables = Schema::getTableListing();

        $filtered = [];
        foreach ($allTables as $table) {
            // Strip schema prefix if present (e.g. main.users -> users)
            $cleanName = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
            if (! in_array($cleanName, self::EXCLUDED_TABLES, true) && ! str_starts_with($cleanName, 'sqlite_')) {
                $filtered[] = $cleanName;
            }
        }

        sort($filtered);

        return array_values(array_unique($filtered));
    }

    /**
     * Order tables so core parent tables are inserted before dependent child tables.
     *
     * @param  list<string>  $snapshotTables
     * @param  array<string, int>  $existingTables
     * @return list<string>
     */
    private function orderTablesForRestore(array $snapshotTables, array $existingTables): array
    {
        $priorityOrder = [
            'institutions',
            'users',
            'academic_years',
            'academic_classes',
            'sections',
            'subjects',
            'teachers',
            'students',
            'guardian_students',
            'exam_types',
            'exams',
            'exam_rooms',
            'hostel_buildings',
            'hostel_rooms',
            'account_heads',
            'notices',
            'complaints',
            'student_app_subscriptions',
            'textbooks',
        ];

        $valid = [];
        foreach ($snapshotTables as $table) {
            if (isset($existingTables[$table]) && ! in_array($table, self::EXCLUDED_TABLES, true)) {
                $valid[] = $table;
            }
        }

        $ordered = [];
        foreach ($priorityOrder as $priorityTable) {
            if (in_array($priorityTable, $valid, true)) {
                $ordered[] = $priorityTable;
            }
        }

        foreach ($valid as $table) {
            if (! in_array($table, $ordered, true)) {
                $ordered[] = $table;
            }
        }

        return $ordered;
    }
}
