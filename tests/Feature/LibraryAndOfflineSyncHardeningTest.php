<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Institution;
use App\Models\LibraryBook;
use App\Models\LibraryCategory;
use App\Models\LibraryIssue;
use App\Models\OfflineSyncConflict;
use App\Models\OfflineSyncConflictHistory;
use App\Models\OfflineSyncOperation;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\OfflineSyncService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class LibraryAndOfflineSyncHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(string $suffix): array
    {
        $institution = Institution::create([
            'name' => "School {$suffix}",
            'slug' => "school-{$suffix}",
            'code' => "SCH-{$suffix}",
            'eiin' => (string) (800000 + crc32($suffix) % 150000),
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'address' => '123 School Road',
            'phone' => '01700000004',
            'email' => "info-{$suffix}@example.test",
            'status' => 'active',
        ]);

        $year = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'name' => 'Class 7',
            'numeric_level' => 7,
            'program_type' => 'school',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'name' => 'A',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => "ADM-{$suffix}-001",
            'roll_number' => '1',
            'name' => "Student {$suffix}",
            'gender' => 'male',
            'guardian_name' => "Guardian {$suffix}",
            'guardian_phone' => '01766666661',
            'status' => 'active',
        ]);

        $admin = User::create([
            'institution_id' => $institution->id,
            'name' => "Admin {$suffix}",
            'email' => "admin-{$suffix}@example.test",
            'password' => bcrypt('password'),
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        return [$institution, $year, $class, $section, $student, $admin];
    }

    public function test_library_database_enforces_stock_consistency_tenant_isolation_active_issue_lock_and_soft_delete(): void
    {
        [$instA, , , , $stuA] = $this->createTenant('lib-a');
        [$instB, , , , $stuB] = $this->createTenant('lib-b');

        $catA = LibraryCategory::create([
            'institution_id' => $instA->id,
            'name' => 'Science',
        ]);

        // Stock consistency: available_copies cannot exceed total_copies
        try {
            LibraryBook::create([
                'institution_id' => $instA->id,
                'library_category_id' => $catA->id,
                'title' => 'Physics',
                'author' => 'Author A',
                'isbn' => 'ISBN-1001',
                'total_copies' => 2,
                'available_copies' => 5,
            ]);
            $this->fail('Expected available_copies > total_copies to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('cannot exceed total_copies', $e->getMessage());
        }

        $bookA = LibraryBook::create([
            'institution_id' => $instA->id,
            'library_category_id' => $catA->id,
            'title' => 'Physics',
            'author' => 'Author A',
            'isbn' => 'ISBN-1001',
            'accession_no' => 'ACC-1001',
            'total_copies' => 2,
            'available_copies' => 2,
        ]);

        // Cross-institution student on LibraryIssue rejected
        try {
            LibraryIssue::create([
                'institution_id' => $instA->id,
                'library_book_id' => $bookA->id,
                'student_id' => $stuB->id,
                'issue_no' => 'ISS-001',
                'issue_date' => '2026-07-01',
                'due_date' => '2026-07-15',
                'status' => LibraryIssue::STATUS_ISSUED,
            ]);
            $this->fail('Expected cross-institution student on LibraryIssue to fail.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // First active issue succeeds
        $issue1 = LibraryIssue::create([
            'institution_id' => $instA->id,
            'library_book_id' => $bookA->id,
            'student_id' => $stuA->id,
            'issue_no' => 'ISS-001',
            'issue_date' => '2026-07-01',
            'due_date' => '2026-07-15',
            'status' => LibraryIssue::STATUS_ISSUED,
        ]);

        // Same student cannot hold two concurrent active issues of same book (DB active_issue_lock unique)
        $dupActiveIssueBlocked = false;
        try {
            LibraryIssue::create([
                'institution_id' => $instA->id,
                'library_book_id' => $bookA->id,
                'student_id' => $stuA->id,
                'issue_no' => 'ISS-002',
                'issue_date' => '2026-07-02',
                'due_date' => '2026-07-16',
                'status' => LibraryIssue::STATUS_ISSUED,
            ]);
        } catch (QueryException) {
            $dupActiveIssueBlocked = true;
        }
        $this->assertTrue($dupActiveIssueBlocked, 'Duplicate concurrent active issue for same student and book must be blocked.');

        // Returning releases lock, and soft-deleting book preserves issue history
        $issue1->update(['status' => LibraryIssue::STATUS_RETURNED, 'returned_at' => now()]);
        $this->assertNull($issue1->fresh()->active_issue_lock);

        $bookA->delete();
        $this->assertSoftDeleted('library_books', ['id' => $bookA->id]);
        $this->assertDatabaseHas('library_issues', ['id' => $issue1->id]);
    }

    public function test_offline_sync_handles_failed_retries_blocks_cross_tenant_replay_and_audits_conflicts(): void
    {
        [$instA, $yearA, , , $stuA, $adminA] = $this->createTenant('sync-a');
        [$instB, $yearB, , , $stuB, $adminB] = $this->createTenant('sync-b');

        $service = app(OfflineSyncService::class);

        // 1. Unsupported entity_type returns clear error without blocking future valid retries
        $unsupported = $service->pushBatch([
            [
                'client_mutation_id' => 'mut-unsupported-1',
                'entity_type' => 'unknown_module_xyz',
                'payload' => ['foo' => 'bar'],
            ],
        ], $adminA, 'institution_admin', $instA->id);

        $this->assertSame(1, $unsupported['summary']['failed']);
        $this->assertStringContainsString('Unsupported entity_type', $unsupported['results'][0]['message']);

        // 2. Failed operation can be retried and succeeds on retry with retry_count incremented
        OfflineSyncOperation::create([
            'client_mutation_id' => 'mut-retry-1',
            'institution_id' => $instA->id,
            'user_id' => $adminA->id,
            'actor_type' => 'institution_admin',
            'entity_type' => 'attendance',
            'operation' => 'upsert',
            'payload' => ['student_id' => $stuA->id, 'date' => '2026-07-10', 'status' => 'present'],
            'status' => OfflineSyncOperation::STATUS_FAILED,
            'retry_count' => 0,
            'resolution_note' => 'Temporary network/validation failure',
        ]);

        $retryResult = $service->pushBatch([
            [
                'client_mutation_id' => 'mut-retry-1',
                'entity_type' => 'attendance',
                'payload' => [
                    'student_id' => $stuA->id,
                    'date' => '2026-07-10',
                    'status' => 'present',
                ],
            ],
        ], $adminA, 'institution_admin', $instA->id);

        $this->assertSame(1, $retryResult['summary']['applied']);
        $this->assertDatabaseHas('offline_sync_operations', [
            'client_mutation_id' => 'mut-retry-1',
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'retry_count' => 1,
        ]);

        // 3. Cross-institution replay of an existing client_mutation_id is blocked
        $replay = $service->pushBatch([
            [
                'client_mutation_id' => 'mut-retry-1',
                'entity_type' => 'attendance',
                'payload' => [
                    'student_id' => $stuB->id,
                    'date' => '2026-07-10',
                    'status' => 'present',
                ],
            ],
        ], $adminB, 'institution_admin', $instB->id);

        $this->assertSame(1, $replay['summary']['failed']);
        $this->assertStringContainsString('another institution', $replay['results'][0]['message']);

        // 4. Conflict resolution enforces entity ownership and writes OfflineSyncConflictHistory
        $attB = Attendance::create([
            'institution_id' => $instB->id,
            'academic_year_id' => $yearB->id,
            'student_id' => $stuB->id,
            'date' => '2026-07-11',
            'status' => 'present',
        ]);

        $crossConflict = OfflineSyncConflict::create([
            'institution_id' => $instA->id,
            'user_id' => $adminA->id,
            'actor_type' => 'institution_admin',
            'client_mutation_id' => 'mut-cross-conflict',
            'entity_type' => 'attendance',
            'entity_id' => $attB->id, // belongs to instB!
            'server_snapshot' => ['status' => 'present'],
            'client_snapshot' => ['status' => 'absent'],
            'status' => OfflineSyncConflict::STATUS_OPEN,
        ]);

        try {
            $service->resolveConflict($crossConflict, 'apply_client', $adminA, 'Attempt cross-tenant write');
            $this->fail('Expected cross-institution conflict entity write to be blocked.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('does not belong to this institution', $e->getMessage());
        }

        // Valid conflict resolution writes history
        $attA = Attendance::where('institution_id', $instA->id)->where('student_id', $stuA->id)->first();
        $validConflict = OfflineSyncConflict::create([
            'institution_id' => $instA->id,
            'user_id' => $adminA->id,
            'actor_type' => 'institution_admin',
            'client_mutation_id' => 'mut-valid-conflict',
            'entity_type' => 'attendance',
            'entity_id' => $attA->id,
            'server_snapshot' => ['status' => 'present'],
            'client_snapshot' => ['status' => 'late'],
            'status' => OfflineSyncConflict::STATUS_OPEN,
        ]);

        $resolved = $service->resolveConflict($validConflict, 'apply_client', $adminA, 'Teacher confirmed late arrival');
        $this->assertSame(OfflineSyncConflict::STATUS_RESOLVED_APPLY_CLIENT, $resolved->status);
        $this->assertSame('late', $attA->fresh()->status);
        $this->assertDatabaseHas('offline_sync_conflict_histories', [
            'institution_id' => $instA->id,
            'offline_sync_conflict_id' => $validConflict->id,
            'previous_status' => OfflineSyncConflict::STATUS_OPEN,
            'new_status' => OfflineSyncConflict::STATUS_RESOLVED_APPLY_CLIENT,
            'acted_by_user_id' => $adminA->id,
        ]);
        $this->assertSame(1, OfflineSyncConflictHistory::where('offline_sync_conflict_id', $validConflict->id)->count());
    }
}
