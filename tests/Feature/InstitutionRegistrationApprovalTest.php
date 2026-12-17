<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstitutionRegistrationApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_public_institution_registration_creates_pending_application_with_private_document_and_blocks_login(): void
    {
        Storage::fake('local');

        $document = UploadedFile::fake()->create('board-recognition.pdf', 120, 'application/pdf');

        $response = $this->post(route('register-institution'), [
            'name' => 'Rajshahi New Model High School',
            'type' => 'school',
            'division' => 'Rajshahi',
            'district' => 'Rajshahi',
            'phone' => '01712345678',
            'email' => 'principal@rajshahinewmodel.edu.bd',
            'eiin' => '126543',
            'address' => 'Shaheb Bazar, Rajshahi',
            'registration_document' => $document,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $institution = Institution::where('email', 'principal@rajshahinewmodel.edu.bd')->firstOrFail();

        $this->assertSame('pending', $institution->status);
        $this->assertNull($institution->portal_token);
        $this->assertFalse($institution->student_app_enabled);
        $this->assertSame('free', $institution->subscription_plan);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $institution->code);
        $this->assertNotNull($institution->documents_path);
        $this->assertSame('board-recognition.pdf', $institution->documents_original_name);
        Storage::disk('local')->assertExists($institution->documents_path);

        // Pending application cannot log in via /manage/login before Super Admin approval
        $this->post(route('manage.login.post'), [
            'school_code' => $institution->code,
            'email' => 'principal@rajshahinewmodel.edu.bd',
            'password' => 'anything123',
        ])->assertSessionHasErrors('school_code');

        $this->assertGuest();
    }

    public function test_super_admin_can_view_applications_and_download_uploaded_document(): void
    {
        Storage::fake('local');

        $document = UploadedFile::fake()->create('eiin-certificate.pdf', 80, 'application/pdf');

        $this->post(route('register-institution'), [
            'name' => 'Cumilla Ideal Madrasah',
            'type' => 'madrasah',
            'division' => 'Chittagong',
            'district' => 'Cumilla',
            'phone' => '01811223344',
            'email' => 'office@cumillaideal.edu.bd',
            'eiin' => '105432',
            'registration_document' => $document,
        ])->assertRedirect();

        $application = Institution::where('email', 'office@cumillaideal.edu.bd')->firstOrFail();
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $this->actingAs($superAdmin)
            ->get(route('super-admin.approvals', ['status' => 'pending']))
            ->assertStatus(200)
            ->assertSee('Cumilla Ideal Madrasah')
            ->assertSee('105432')
            ->assertSee($application->code)
            ->assertSee('eiin-certificate.pdf');

        // Secure document preview/download works for Super Admin
        $this->actingAs($superAdmin)
            ->get(route('super-admin.approvals.document', $application->id))
            ->assertStatus(200);
    }

    public function test_super_admin_can_verify_documents_eiin_and_code_and_rejects_duplicates(): void
    {
        $existingInstitution = Institution::whereNotNull('eiin')->firstOrFail();

        $application = Institution::create([
            'name' => 'Sylhet Science College',
            'slug' => 'sylhet-science-college-7788',
            'code' => '7788',
            'portal_token' => null,
            'eiin' => '130987',
            'type' => 'college',
            'division' => 'Sylhet',
            'district' => 'Sylhet',
            'phone' => '01711998877',
            'email' => 'admin@sylhetscience.edu.bd',
            'status' => 'pending',
            'subscription_plan' => 'free',
            'student_app_enabled' => false,
        ]);

        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        // Duplicate EIIN from an existing institution is blocked
        $this->actingAs($superAdmin)
            ->post(route('super-admin.approvals.verify', $application->id), [
                'eiin' => $existingInstitution->eiin,
                'code' => '7788',
                'documents_verified' => '1',
                'eiin_verified' => '1',
                'code_verified' => '1',
            ])
            ->assertSessionHasErrors('eiin');

        // Duplicate Institution Code is blocked
        $this->actingAs($superAdmin)
            ->post(route('super-admin.approvals.verify', $application->id), [
                'eiin' => '130987',
                'code' => $existingInstitution->code,
                'documents_verified' => '1',
                'eiin_verified' => '1',
                'code_verified' => '1',
            ])
            ->assertSessionHasErrors('code');

        // Valid unique EIIN & Institution Code saves full verification checklist
        $this->actingAs($superAdmin)
            ->post(route('super-admin.approvals.verify', $application->id), [
                'eiin' => '130987',
                'code' => '7799',
                'documents_verified' => '1',
                'eiin_verified' => '1',
                'code_verified' => '1',
                'verification_notes' => 'বোর্ড স্বীকৃতিপত্র ও EIIN অনলাইনে যাচাই করা হয়েছে।',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $application->refresh();

        $this->assertSame('130987', $application->eiin);
        $this->assertSame('7799', $application->code);
        $this->assertTrue($application->documents_verified);
        $this->assertTrue($application->eiin_verified);
        $this->assertTrue($application->code_verified);
        $this->assertSame('বোর্ড স্বীকৃতিপত্র ও EIIN অনলাইনে যাচাই করা হয়েছে।', $application->verification_notes);
        $this->assertNotNull($application->reviewed_at);
        $this->assertSame($superAdmin->id, $application->reviewed_by_user_id);
    }

    public function test_super_admin_approves_institution_provisions_admin_and_enables_portal_login(): void
    {
        $application = Institution::create([
            'name' => 'Barishal Model Academy',
            'slug' => 'barishal-model-academy-6621',
            'code' => '6621',
            'portal_token' => null,
            'eiin' => '100777',
            'type' => 'school',
            'division' => 'Barishal',
            'district' => 'Barishal',
            'phone' => '01755443322',
            'email' => 'head@barishalmodel.edu.bd',
            'status' => 'pending',
            'subscription_plan' => 'free',
            'student_app_enabled' => false,
        ]);

        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $response = $this->actingAs($superAdmin)
            ->post(route('super-admin.approvals.approve', $application->id), [
                'eiin' => '100777',
                'code' => '6621',
                'admin_password' => 'Barishal@2026',
                'student_app_enabled' => '1',
                'verification_notes' => 'সব কাগজপত্র সঠিক পাওয়া গেছে।',
            ]);

        $response->assertRedirect(route('super-admin.institutions.show', $application->id));
        $response->assertSessionHas('portal_credentials');

        $application->refresh();

        $this->assertSame('active', $application->status);
        $this->assertSame('free', $application->subscription_plan);
        $this->assertTrue($application->student_app_enabled);
        $this->assertTrue($application->documents_verified);
        $this->assertTrue($application->eiin_verified);
        $this->assertTrue($application->code_verified);
        $this->assertNotEmpty($application->portal_token);
        $this->assertSame('Barishal@2026', $application->admin_initial_password);

        $this->assertDatabaseHas('users', [
            'institution_id' => $application->id,
            'email' => 'head@barishalmodel.edu.bd',
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        // Log out Super Admin and verify the newly approved institution admin can log in via /manage/login
        $this->post(route('logout'));

        $this->post(route('manage.login.post'), [
            'school_code' => '6621',
            'email' => 'head@barishalmodel.edu.bd',
            'password' => 'Barishal@2026',
        ])->assertRedirect(route('institution.dashboard'));

        $this->get(route('institution.dashboard'))
            ->assertStatus(200)
            ->assertSee('Barishal Model Academy');
    }

    public function test_super_admin_rejects_application_with_reason_and_blocks_portal_access(): void
    {
        $application = Institution::create([
            'name' => 'Fake Unverified Institute',
            'slug' => 'fake-unverified-institute-9911',
            'code' => '9911',
            'portal_token' => null,
            'eiin' => '999999',
            'type' => 'school',
            'division' => 'Khulna',
            'district' => 'Khulna',
            'phone' => '01900001122',
            'email' => 'invalid@fakeinstitute.edu.bd',
            'status' => 'pending',
            'subscription_plan' => 'free',
            'student_app_enabled' => true,
        ]);

        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        // Rejection requires a reason
        $this->actingAs($superAdmin)
            ->post(route('super-admin.approvals.reject', $application->id), [
                'rejection_reason' => '',
            ])
            ->assertSessionHasErrors('rejection_reason');

        // Reject with a valid reason
        $this->actingAs($superAdmin)
            ->post(route('super-admin.approvals.reject', $application->id), [
                'rejection_reason' => 'EIIN নম্বরটি শিক্ষা বোর্ডের রেকর্ডের সাথে মেলেনি এবং কাগজপত্র অস্পষ্ট।',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $application->refresh();

        $this->assertSame('rejected', $application->status);
        $this->assertNull($application->portal_token);
        $this->assertFalse($application->student_app_enabled);
        $this->assertSame('EIIN নম্বরটি শিক্ষা বোর্ডের রেকর্ডের সাথে মেলেনি এবং কাগজপত্র অস্পষ্ট।', $application->rejection_reason);

        // Appears in rejected filter tab with reason visible
        $this->actingAs($superAdmin)
            ->get(route('super-admin.approvals', ['status' => 'rejected']))
            ->assertStatus(200)
            ->assertSee('Fake Unverified Institute')
            ->assertSee('EIIN নম্বরটি শিক্ষা বোর্ডের রেকর্ডের সাথে মেলেনি');

        // Rejected institution cannot log in via /manage/login
        $this->post(route('logout'));
        $this->post(route('manage.login.post'), [
            'school_code' => '9911',
            'email' => 'invalid@fakeinstitute.edu.bd',
            'password' => 'anything123',
        ])->assertSessionHasErrors('school_code');
    }

    public function test_non_super_admin_users_cannot_access_approval_center_or_documents(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->create('secret-doc.pdf', 50, 'application/pdf')
            ->store('institution-documents');

        $application = Institution::create([
            'name' => 'Private Applicant School',
            'slug' => 'private-applicant-school-4411',
            'code' => '4411',
            'portal_token' => null,
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Gazipur',
            'phone' => '01700001122',
            'email' => 'applicant@private.edu.bd',
            'documents_path' => $path,
            'documents_original_name' => 'secret-doc.pdf',
            'status' => 'pending',
            'subscription_plan' => 'free',
        ]);

        $institutionAdmin = User::where('role', 'institution_admin')->firstOrFail();

        $this->actingAs($institutionAdmin)
            ->get(route('super-admin.approvals'))
            ->assertStatus(403);

        $this->actingAs($institutionAdmin)
            ->get(route('super-admin.approvals.document', $application->id))
            ->assertStatus(403);

        $this->actingAs($institutionAdmin)
            ->post(route('super-admin.approvals.approve', $application->id))
            ->assertStatus(403);

        $this->actingAs($institutionAdmin)
            ->post(route('super-admin.approvals.reject', $application->id), [
                'rejection_reason' => 'Unauthorized attempt',
            ])
            ->assertStatus(403);
    }
}
