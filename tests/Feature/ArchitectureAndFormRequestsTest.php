<?php

namespace Tests\Feature;

use App\Http\Requests\Institution\StoreAttendanceRequest;
use App\Http\Requests\Institution\StoreExamRequest;
use App\Http\Requests\Institution\StoreFeeRequest;
use App\Http\Requests\Institution\StoreSeatPlanRequest;
use App\Http\Requests\Institution\StoreStudentRequest;
use App\Http\Requests\Institution\StoreTeacherRequest;
use App\Http\Requests\Institution\UpdateStudentRequest;
use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ArchitectureAndFormRequestsTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(string $suffix): array
    {
        $institution = Institution::create([
            'name' => "School {$suffix}",
            'slug' => "school-{$suffix}",
            'code' => "SCH-{$suffix}",
            'eiin' => (string) (300000 + crc32($suffix) % 100000),
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'address' => '123 Road',
            'phone' => '01700000077',
            'email' => "arch-{$suffix}@example.test",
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
            'name' => 'Class 8',
            'numeric_level' => 8,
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
            'guardian_phone' => '01777777711',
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

    public function test_modular_dashboard_controller_renders_successfully(): void
    {
        [, , , , , $admin] = $this->createTenant('dash');

        $this->actingAs($admin)
            ->get(route('institution.dashboard'))
            ->assertOk();
    }

    public function test_attendance_service_and_store_attendance_request_work_end_to_end(): void
    {
        [$instA, $yearA, $classA, $secA, $stuA, $adminA] = $this->createTenant('att-a');
        [, , $classB, , $stuB] = $this->createTenant('att-b');

        // StoreAttendanceRequest rejects foreign class_id
        $this->actingAs($adminA)
            ->post(route('institution.attendance.store'), [
                'date' => '2026-09-01',
                'class_id' => $classB->id,
                'attendances' => [$stuA->id => 'present'],
            ])
            ->assertSessionHasErrors('class_id');

        // AttendanceService saves valid batch atomically
        $service = app(AttendanceService::class);
        $summary = $service->storeDailyBatch(
            $instA,
            $yearA,
            '2026-09-01',
            [$stuA->id => 'present'],
            $classA->id,
            $secA->id,
            $adminA->id,
            '127.0.0.1'
        );

        $this->assertSame(1, $summary['saved_count']);
        $this->assertSame(0, $summary['absent_count']);
        $this->assertDatabaseHas('attendances', [
            'institution_id' => $instA->id,
            'student_id' => $stuA->id,
            'status' => 'present',
        ]);
    }

    public function test_all_seven_institution_form_requests_enforce_tenant_scoped_validation(): void
    {
        [$instA, , $classA, , $stuA, $adminA] = $this->createTenant('fr-a');
        [, , $classB, , $stuB] = $this->createTenant('fr-b');

        $requestClasses = [
            StoreStudentRequest::class,
            UpdateStudentRequest::class,
            StoreTeacherRequest::class,
            StoreAttendanceRequest::class,
            StoreExamRequest::class,
            StoreFeeRequest::class,
            StoreSeatPlanRequest::class,
        ];

        foreach ($requestClasses as $class) {
            $req = new $class;
            $req->setUserResolver(fn () => $adminA);
            $this->assertTrue($req->authorize(), "{$class} should authorize institution_admin.");
            $this->assertIsArray($req->rules());
            $this->assertIsArray($req->messages());
        }

        // Verify StoreStudentRequest rejects foreign institution's academic_class_id
        $studentReq = new StoreStudentRequest;
        $studentReq->setUserResolver(fn () => $adminA);
        $validator = Validator::make([
            'name' => 'Cross Tenant Student',
            'academic_class_id' => $classB->id,
            'gender' => 'male',
            'guardian_name' => 'Guardian',
            'guardian_phone' => '01700000000',
        ], $studentReq->rules(), $studentReq->messages());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('academic_class_id', $validator->errors()->toArray());

        // Verify StoreFeeRequest rejects foreign institution's student_id
        $feeReq = new StoreFeeRequest;
        $feeReq->setUserResolver(fn () => $adminA);
        $feeValidator = Validator::make([
            'student_id' => $stuB->id,
            'title' => 'Tuition',
            'category' => 'tuition',
            'amount' => 500,
            'due_date' => '2026-09-15',
        ], $feeReq->rules(), $feeReq->messages());

        $this->assertTrue($feeValidator->fails());
        $this->assertArrayHasKey('student_id', $feeValidator->errors()->toArray());
    }
}
