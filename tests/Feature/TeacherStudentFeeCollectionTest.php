<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\ClassRoutine;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeePayment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherStudentFeeCollectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_fee_collection_ledger_partial_payment_receipt_duplicate_guard_teacher_id_and_permissions(): void
    {
        $inst = Institution::create([
            'name' => 'Fee School',
            'slug' => 'fee-school',
            'code' => 'FSC001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Dhanmondi',
            'phone' => '01717000011',
            'email' => 'fsc@example.com',
            'address' => 'Dhanmondi',
            'id_card_settings' => [
                'fee_collection_policy' => [
                    'assigned_class_teachers_only' => true,
                ],
            ],
        ]);

        $otherInst = Institution::create([
            'name' => 'Other Fee School',
            'slug' => 'other-fee-school',
            'code' => 'OFS002',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Savar',
            'phone' => '01717000022',
            'email' => 'ofs@example.com',
            'address' => 'Savar',
        ]);

        $class9 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 9', 'numeric_value' => 9]);
        $secA = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'A']);
        $subject = Subject::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'Math', 'code' => 'M9']);

        $assignedTeacherUser = User::create([
            'name' => 'Assigned Fee Teacher',
            'email' => 'fee.teacher1@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $assignedTeacher = Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $assignedTeacherUser->id,
            'employee_id' => 'TCH-FEE-1',
            'name' => 'Assigned Fee Teacher',
            'designation' => 'Class Teacher',
            'department' => 'Math',
            'phone' => '01717000033',
            'email' => 'fee.teacher1@example.com',
            'status' => 'active',
        ]);

        // Unassigned teacher in same institution (cannot collect when assigned_class_teachers_only=true)
        $unassignedTeacherUser = User::create([
            'name' => 'Unassigned Teacher',
            'email' => 'fee.teacher2@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $unassignedTeacherUser->id,
            'employee_id' => 'TCH-FEE-2',
            'name' => 'Unassigned Teacher',
            'designation' => 'Teacher',
            'department' => 'Bangla',
            'phone' => '01717000044',
            'email' => 'fee.teacher2@example.com',
            'status' => 'active',
        ]);

        // Other institution teacher
        $otherInstTeacherUser = User::create([
            'name' => 'Other Inst Teacher',
            'email' => 'fee.other@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $otherInst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $otherInst->id,
            'user_id' => $otherInstTeacherUser->id,
            'employee_id' => 'TCH-FEE-3',
            'name' => 'Other Inst Teacher',
            'designation' => 'Teacher',
            'department' => 'English',
            'phone' => '01717000055',
            'email' => 'fee.other@example.com',
            'status' => 'active',
        ]);

        ClassRoutine::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'subject' => $subject->name,
            'teacher_id' => $assignedTeacher->id,
            'day' => 'Sunday',
            'start_time' => '09:00:00',
            'end_time' => '09:45:00',
        ]);

        $studentUser = User::create([
            'name' => 'Fee Student',
            'email' => 'fee.student@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $student = Student::create([
            'institution_id' => $inst->id,
            'user_id' => $studentUser->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'admission_number' => 'ADM-FEE-1',
            'roll_number' => '1',
            'name' => 'Fee Student',
            'gender' => 'male',
            'guardian_name' => 'Fee Guardian',
            'guardian_phone' => '01717000066',
            'status' => 'active',
        ]);

        // 152 & 159: Create Monthly Fee & Exam Fee charges separately
        Sanctum::actingAs($assignedTeacherUser);
        $monthlyCharge = $this->postJson('/api/teacher/student-fees/'.$student->id.'/charge', [
            'category' => 'মাসিক বেতন',
            'title' => 'ডিসেম্বর ২০২৬ মাসিক বেতন',
            'amount' => 1500,
        ])->assertStatus(201);

        $this->postJson('/api/teacher/student-fees/'.$student->id.'/charge', [
            'category' => 'পরীক্ষার ফি',
            'title' => 'বার্ষিক পরীক্ষার ফি',
            'amount' => 500,
        ])->assertStatus(201)
            ->assertJsonPath('summary.total_billed', 2000)
            ->assertJsonPath('summary.total_due', 2000);

        $monthlyFeeId = (int) Fee::where('student_id', $student->id)
            ->where('category', 'মাসিক বেতন')
            ->value('id');

        // 159: Student App sees the created fee charges immediately
        Sanctum::actingAs($studentUser);
        $this->getJson('/api/student/fees')
            ->assertOk()
            ->assertJsonPath('summary.total_billed', 2000)
            ->assertJsonPath('summary.total_due', 2000);

        // 162: Cross-institution teacher blocked (403)
        Sanctum::actingAs($otherInstTeacherUser);
        $this->postJson('/api/teacher/student-fees/'.$student->id.'/collect', [
            'fee_id' => $monthlyFeeId,
            'received_amount' => 500,
            'payment_method' => 'Cash',
        ])->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_institution');

        // 162: Unassigned teacher blocked when policy restricts to assigned class teachers (403)
        Sanctum::actingAs($unassignedTeacherUser);
        $this->postJson('/api/teacher/student-fees/'.$student->id.'/collect', [
            'fee_id' => $monthlyFeeId,
            'received_amount' => 500,
            'payment_method' => 'Cash',
        ])->assertStatus(403)
            ->assertJsonPath('error_code', 'unauthorized_fee_collection');

        // 154, 155, 156, 158, 160, 161: Partial payment (600 of 1500) via bKash with Transaction ID & Teacher ID
        Sanctum::actingAs($assignedTeacherUser);
        $payRes = $this->postJson('/api/teacher/student-fees/'.$student->id.'/collect', [
            'fee_id' => $monthlyFeeId,
            'received_amount' => 600,
            'payment_method' => 'bKash',
            'transaction_id' => 'BKASH-TXN-998877',
        ])->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('payment.payment_method', 'bKash')
            ->assertJsonPath('payment.transaction_ref', 'BKASH-TXN-998877')
            ->assertJsonPath('payment.collected_by_teacher_id', $assignedTeacher->id)
            ->assertJsonPath('ledger_before.total_paid', 0)
            ->assertJsonPath('ledger_before.total_due', 2000)
            ->assertJsonPath('summary.total_paid', 600)
            ->assertJsonPath('summary.total_due', 1400);

        $receiptNo = (string) $payRes->json('payment.receipt_no');
        $this->assertNotEmpty($receiptNo);
        $this->assertSame('partial', Fee::find($monthlyFeeId)->status);

        // 157: Duplicate payment with same transaction_id blocked (409)
        $this->postJson('/api/teacher/student-fees/'.$student->id.'/collect', [
            'fee_id' => $monthlyFeeId,
            'received_amount' => 600,
            'payment_method' => 'bKash',
            'transaction_id' => 'BKASH-TXN-998877',
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'duplicate_payment');

        // 157: Rapid duplicate payment with same amount & method within 60s blocked (409)
        $this->postJson('/api/teacher/student-fees/'.$student->id.'/collect', [
            'fee_id' => $monthlyFeeId,
            'received_amount' => 600,
            'payment_method' => 'bKash',
            'transaction_id' => 'BKASH-TXN-DIFFERENT',
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'duplicate_payment');

        // 151 & 153: Ledger reflects exact remaining balance (1400 due, 1 payment stored with teacher_id)
        $this->getJson('/api/teacher/student-fees/'.$student->id)
            ->assertOk()
            ->assertJsonPath('summary.total_billed', 2000)
            ->assertJsonPath('summary.total_paid', 600)
            ->assertJsonPath('summary.total_due', 1400)
            ->assertJsonPath('payments.0.collected_by_teacher_id', $assignedTeacher->id);

        $this->assertSame(1, StudentFeePayment::where('student_id', $student->id)->count());
    }
}
