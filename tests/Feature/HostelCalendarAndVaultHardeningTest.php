<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\HostelAllocation;
use App\Models\HostelBuilding;
use App\Models\HostelMealLog;
use App\Models\HostelRoom;
use App\Models\Institution;
use App\Models\InstitutionDocument;
use App\Models\InstitutionRole;
use App\Models\SchoolCalendarEvent;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class HostelCalendarAndVaultHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function seedContext(): array
    {
        $institution = Institution::create([
            'name' => 'Residential Academy',
            'slug' => 'res-academy',
            'code' => 'RES-AC',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01700000000',
            'email' => 'res@example.edu.bd',
            'status' => 'active',
            'has_hostel' => true,
            'portal_token' => Str::random(32),
        ]);

        $admin = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        $year = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'academic_year_id' => $year->id,
            'name' => 'A',
            'shift' => 'morning',
        ]);

        $studentUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'student',
            'status' => 'active',
        ]);

        $student1 = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $studentUser->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'RES-001',
            'roll_number' => 1,
            'name' => 'Resident One',
            'gender' => 'male',
            'guardian_name' => 'G1',
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);

        $student2 = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'RES-002',
            'roll_number' => 2,
            'name' => 'Resident Two',
            'gender' => 'male',
            'guardian_name' => 'G2',
            'guardian_phone' => '01722222222',
            'status' => 'active',
        ]);

        return [$institution, $admin, $year, $student1, $student2, $studentUser];
    }

    public function test_hostel_enforces_locked_capacity_unique_bed_meal_plan_fee_unique_meal_log_and_checkout_room_sync(): void
    {
        [$institution, $admin, $year, $student1, $student2] = $this->seedContext();

        $building = HostelBuilding::create([
            'institution_id' => $institution->id,
            'name' => 'Boys Hall 1',
            'code' => 'BH-1',
            'type' => 'boys',
            'status' => 'active',
        ]);

        $room = HostelRoom::create([
            'institution_id' => $institution->id,
            'hostel_building_id' => $building->id,
            'room_number' => '101',
            'bed_capacity' => 2,
            'monthly_seat_fee' => 2000,
            'monthly_meal_fee' => 3000,
            'status' => 'available',
        ]);

        // 1. Allocate student1 to Bed B-1 with two_meals plan -> meal fee auto-calculated as 2100 (70% of 3000)
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.hostel.allocations.store'), [
                'student_id' => $student1->id,
                'hostel_room_id' => $room->id,
                'bed_number' => 'B-1',
                'meal_plan' => 'two_meals',
                'check_in_date' => '2026-06-01',
            ])
            ->assertSessionHas('success');

        $alloc1 = HostelAllocation::where('student_id', $student1->id)->firstOrFail();
        $this->assertSame(2100.0, (float) $alloc1->monthly_meal_fee);

        // 2. Duplicate bed B-1 for student2 must be rejected
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.allocations.store'), [
                'student_id' => $student2->id,
                'hostel_room_id' => $room->id,
                'bed_number' => 'B-1',
                'meal_plan' => 'full_board',
                'check_in_date' => '2026-06-01',
            ])
            ->assertSessionHas('error');

        // 3. Allocate student2 to Bed B-2 -> room becomes 'full' atomically
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.allocations.store'), [
                'student_id' => $student2->id,
                'hostel_room_id' => $room->id,
                'bed_number' => 'B-2',
                'meal_plan' => 'seat_only',
                'check_in_date' => '2026-06-01',
            ])
            ->assertSessionHas('success');

        $this->assertSame('full', $room->fresh()->status);

        // 4. Duplicate daily meal log blocked by DB unique constraint
        HostelMealLog::create([
            'institution_id' => $institution->id,
            'hostel_allocation_id' => $alloc1->id,
            'student_id' => $student1->id,
            'log_date' => '2026-06-05',
            'breakfast' => true,
            'lunch' => true,
            'dinner' => true,
            'night_roll_status' => 'present',
        ]);

        $dupMealBlocked = false;
        try {
            HostelMealLog::create([
                'institution_id' => $institution->id,
                'hostel_allocation_id' => $alloc1->id,
                'student_id' => $student1->id,
                'log_date' => '2026-06-05',
                'breakfast' => false,
                'lunch' => true,
                'dinner' => true,
                'night_roll_status' => 'present',
            ]);
        } catch (QueryException) {
            $dupMealBlocked = true;
        }
        $this->assertTrue($dupMealBlocked, 'Duplicate daily meal log must be blocked by DB unique constraint.');

        // 5. Check-out student1 atomically updates room status back to 'available'
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.allocations.vacate', $alloc1))
            ->assertSessionHas('success');

        $this->assertSame('vacated', $alloc1->fresh()->status);
        $this->assertSame('available', $room->fresh()->status);
    }

    public function test_school_calendar_blocks_duplicate_events_notifies_on_publish_and_supports_archive(): void
    {
        [$institution, $admin, $year, $student1, $student2, $studentUser] = $this->seedContext();

        // 1. Create holiday event
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.calendar.store'), [
                'title' => 'Victory Day Holiday',
                'event_type' => SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY,
                'start_date' => '2026-12-16',
                'end_date' => '2026-12-16',
                'audience' => 'all',
            ])
            ->assertSessionHasNoErrors();

        // 2. Duplicate holiday event on same title + start_date must be rejected
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.calendar.store'), [
                'title' => 'Victory Day Holiday',
                'event_type' => SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY,
                'start_date' => '2026-12-16',
                'end_date' => '2026-12-16',
                'audience' => 'all',
            ])
            ->assertSessionHasErrors('title');

        $event = SchoolCalendarEvent::where('title', 'Victory Day Holiday')->firstOrFail();

        // 3. Publish calendar notice -> dispatches notification to student user
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.calendar.publish-notice', $event))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('push_notifications', [
            'institution_id' => $institution->id,
            'user_id' => $studentUser->id,
            'type' => 'calendar_notice',
        ]);

        // 4. Archive event
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.calendar.archive', $event))
            ->assertSessionHas('success');

        $this->assertTrue((bool) $event->fresh()->is_archived);
    }

    public function test_document_vault_enforces_duplicate_checksum_confidential_permission_verification_log_and_safe_delete(): void
    {
        Storage::fake('local');

        [$institution, $admin, $year, $student1] = $this->seedContext();
        InstitutionRole::ensureDefaultsForInstitution($institution);

        $officeRole = $institution->institutionRoles()->where('slug', 'office_admin')->firstOrFail();
        $officeUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'institution_role_id' => $officeRole->id,
            'status' => 'active',
        ]);

        $pdfBytes = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";

        // 1. Upload valid PDF confidential document -> succeeds
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.documents.store'), [
                'owner_type' => 'student',
                'student_id' => $student1->id,
                'document_category' => 'student_required',
                'title' => 'Birth Certificate',
                'document_file' => UploadedFile::fake()->createWithContent('birth<script>.pdf', $pdfBytes),
                'is_confidential' => true,
            ])
            ->assertSessionHasNoErrors();

        $doc = InstitutionDocument::where('title', 'Birth Certificate')->firstOrFail();
        $this->assertStringNotContainsString('<', $doc->original_name);

        // 2. Duplicate upload with identical SHA-256 checksum must be rejected
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.documents.store'), [
                'owner_type' => 'student',
                'student_id' => $student1->id,
                'document_category' => 'student_required',
                'title' => 'Birth Certificate Duplicate',
                'document_file' => UploadedFile::fake()->createWithContent('copy.pdf', $pdfBytes),
                'is_confidential' => true,
            ])
            ->assertSessionHasErrors('document_file');

        // 3. Confidential download by office_admin without view_confidential_documents returns 403
        $this->actingAs($officeUser)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.documents.download', $doc))
            ->assertForbidden();

        // Primary admin can download confidential document
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.documents.download', $doc))
            ->assertOk();

        // 4. Toggle verify records DocumentVerificationLog
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.documents.verify', $doc))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('document_verification_logs', [
            'institution_document_id' => $doc->id,
            'action' => 'verified',
            'verified_by_user_id' => $admin->id,
        ]);

        // 5. Destroy deletes both DB row and stored file safely
        $filePath = $doc->file_path;
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.documents.destroy', $doc))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('institution_documents', ['id' => $doc->id]);
        $this->assertFalse(Storage::disk('local')->exists($filePath));
    }
}
