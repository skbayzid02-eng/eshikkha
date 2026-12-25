<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\ExamRoom;
use App\Models\Institution;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompositeTenantIntegrityAndUniqueAuditTest extends TestCase
{
    use RefreshDatabase;

    private function createInstitution(string $suffix): array
    {
        $institution = Institution::create([
            'name' => "School {$suffix}",
            'slug' => "school-{$suffix}",
            'code' => "SCH-{$suffix}",
            'eiin' => (string) (900000 + crc32($suffix) % 90000),
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'address' => '123 School Road',
            'phone' => '01700000005',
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
            'name' => 'Class 6',
            'numeric_level' => 6,
            'program_type' => 'school',
        ]);

        return [$institution, $year, $class];
    }

    public function test_exams_unique_exam_code_and_exam_rooms_unique_room_number_constraints(): void
    {
        [$instA, $yearA, $classA] = $this->createInstitution('uniq-a');
        [$instB, $yearB, $classB] = $this->createInstitution('uniq-b');

        // Same exam_code allowed in different institutions, blocked in same institution+year
        Exam::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'academic_class_id' => $classA->id,
            'title' => 'First Term',
            'exam_code' => 'TERM-1',
            'start_date' => '2026-04-01',
            'end_date' => '2026-04-10',
            'session_year' => 2026,
        ]);

        Exam::create([
            'institution_id' => $instB->id,
            'academic_year_id' => $yearB->id,
            'academic_class_id' => $classB->id,
            'title' => 'First Term',
            'exam_code' => 'TERM-1',
            'start_date' => '2026-04-01',
            'end_date' => '2026-04-10',
            'session_year' => 2026,
        ]);

        $dupExamCodeBlocked = false;
        try {
            Exam::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'academic_class_id' => $classA->id,
                'title' => 'First Term Duplicate',
                'exam_code' => 'TERM-1',
                'start_date' => '2026-04-15',
                'end_date' => '2026-04-20',
                'session_year' => 2026,
            ]);
        } catch (QueryException) {
            $dupExamCodeBlocked = true;
        }
        $this->assertTrue($dupExamCodeBlocked, 'Duplicate exam_code in same institution and academic year must be blocked.');

        // Same room_number allowed in different institutions, blocked in same institution
        ExamRoom::create([
            'institution_id' => $instA->id,
            'room_number' => 'HALL-201',
            'rows_count' => 5,
            'columns_count' => 3,
            'seats_per_bench' => 2,
            'capacity' => 30,
        ]);

        ExamRoom::create([
            'institution_id' => $instB->id,
            'room_number' => 'HALL-201',
            'rows_count' => 5,
            'columns_count' => 3,
            'seats_per_bench' => 2,
            'capacity' => 30,
        ]);

        $dupRoomBlocked = false;
        try {
            ExamRoom::create([
                'institution_id' => $instA->id,
                'room_number' => 'HALL-201',
                'rows_count' => 4,
                'columns_count' => 3,
                'seats_per_bench' => 2,
                'capacity' => 24,
            ]);
        } catch (QueryException) {
            $dupRoomBlocked = true;
        }
        $this->assertTrue($dupRoomBlocked, 'Duplicate room_number in same institution must be blocked.');
    }

    public function test_audit_duplicates_artisan_command_passes_on_clean_database(): void
    {
        $this->createInstitution('aud-a');

        $this->artisan('eshikkha:audit-duplicates')
            ->expectsOutputToContain('All 15 unique constraint checks passed with 0 duplicates.')
            ->assertExitCode(0);
    }
}
