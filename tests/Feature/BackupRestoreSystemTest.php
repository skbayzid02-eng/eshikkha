<?php

namespace Tests\Feature;

use App\Models\BackupSetting;
use App\Models\DatabaseBackup;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupRestoreSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
    }

    public function test_super_admin_can_create_download_view_history_and_delete_database_backup(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $this->actingAs($superAdmin)
            ->post(route('super-admin.backups.store'), [
                'notes' => 'বার্ষিক পরীক্ষার আগের ব্যাকআপ',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $backup = DatabaseBackup::firstOrFail();
        $this->assertSame('manual', $backup->trigger_type);
        $this->assertSame('completed', $backup->status);
        $this->assertSame('বার্ষিক পরীক্ষার আগের ব্যাকআপ', $backup->notes);
        $this->assertGreaterThan(0, $backup->tables_count);
        $this->assertGreaterThan(0, $backup->rows_count);
        $this->assertGreaterThan(0, $backup->size_bytes);
        $this->assertTrue($backup->fileExists());

        // History page shows the created backup
        $this->actingAs($superAdmin)
            ->get(route('super-admin.backups'))
            ->assertOk()
            ->assertSee('Backup &amp; Restore System', false)
            ->assertSee($backup->filename)
            ->assertSee('বার্ষিক পরীক্ষার আগের ব্যাকআপ');

        // Download works cleanly
        $download = $this->actingAs($superAdmin)
            ->get(route('super-admin.backups.download', $backup->id));
        $download->assertOk();
        $this->assertStringContainsString($backup->filename, (string) $download->headers->get('content-disposition'));

        // Delete removes file and record
        $filePath = $backup->file_path;
        $this->actingAs($superAdmin)
            ->delete(route('super-admin.backups.destroy', $backup->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('database_backups', ['id' => $backup->id]);
        $this->assertFalse(Storage::disk('local')->exists($filePath));
    }

    public function test_scheduled_automatic_backup_configuration_execution_and_retention_pruning(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        // Update schedule to daily at 03:30 with retention = 2
        $this->actingAs($superAdmin)
            ->post(route('super-admin.backups.schedule'), [
                'auto_backup_enabled' => 1,
                'frequency' => 'daily',
                'scheduled_time' => '03:30',
                'scheduled_day' => 'friday',
                'retention_count' => 2,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $setting = BackupSetting::current();
        $this->assertTrue($setting->auto_backup_enabled);
        $this->assertSame('daily', $setting->frequency);
        $this->assertSame('03:30', $setting->scheduled_time);
        $this->assertSame(2, $setting->retention_count);

        // Run scheduled command 3 times -> retention_count=2 prunes oldest automatically
        Artisan::call('app:database-backup', ['--force' => true]);
        Artisan::call('app:database-backup', ['--force' => true]);
        Artisan::call('app:database-backup', ['--force' => true]);

        $this->assertSame(2, DatabaseBackup::where('trigger_type', 'scheduled')->count());
        $this->assertNotNull(BackupSetting::current()->last_scheduled_run_at);
    }

    public function test_database_restore_reverts_data_and_creates_pre_restore_safety_backup(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $institution = Institution::firstOrFail();
        $originalName = $institution->name;

        // 1. Create backup before mutation
        $this->actingAs($superAdmin)
            ->post(route('super-admin.backups.store'), [
                'notes' => 'রিস্টোর টেস্ট স্ন্যাপশট',
            ])
            ->assertRedirect();

        $backup = DatabaseBackup::firstOrFail();

        // 2. Mutate database after backup
        $institution->update(['name' => 'দুর্ঘটনাবশত পরিবর্তিত নাম']);
        $this->assertSame('দুর্ঘটনাবশত পরিবর্তিত নাম', $institution->fresh()->name);

        // 3. Restore without confirmation checkbox fails validation
        $this->actingAs($superAdmin)
            ->post(route('super-admin.backups.restore', $backup->id), [])
            ->assertSessionHasErrors('confirm_restore');

        // 4. Confirm restore -> reverts DB data & creates pre_restore safety backup
        $this->actingAs($superAdmin)
            ->post(route('super-admin.backups.restore', $backup->id), [
                'confirm_restore' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($originalName, $institution->fresh()->name);

        $backup->refresh();
        $this->assertSame(1, $backup->restored_count);
        $this->assertNotNull($backup->restored_at);
        $this->assertSame($superAdmin->id, $backup->restored_by_user_id);

        // Automatic pre_restore safety backup exists in history
        $this->assertDatabaseHas('database_backups', [
            'trigger_type' => 'pre_restore',
            'status' => 'completed',
        ]);

        // Audit log persisted
        $this->assertDatabaseHas('activity_logs', [
            'category' => 'backup',
            'action' => 'backup.restored',
        ]);
    }

    public function test_rbac_blocks_staff_without_manage_backups_permission(): void
    {
        $unauthorizedStaff = User::create([
            'name' => 'Support Only Staff',
            'email' => 'support.nobackup@eshikkha.com',
            'password' => Hash::make('password'),
            'role' => 'super_admin_staff',
            'admin_permissions' => ['view_dashboard', 'manage_complaints'],
            'status' => 'active',
        ]);

        $this->actingAs($unauthorizedStaff)
            ->get(route('super-admin.backups'))
            ->assertForbidden();

        $this->actingAs($unauthorizedStaff)
            ->post(route('super-admin.backups.store'))
            ->assertForbidden();
    }
}
