<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentTestimonial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionTestimonialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_testimonials_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.testimonials'))
            ->assertOk()
            ->assertSee('প্রশংসাপত্র ও প্রত্যয়নপত্র (Testimonials)')
            ->assertSee('প্রশংসাপত্র তৈরি ও লাইভ প্রিভিউ');
    }

    public function test_can_create_print_revoke_and_delete_bengali_and_english_testimonials(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $student = Student::where('institution_id', $institution->id)->first();

        // 1. Create Bengali Testimonial
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.testimonials.store'), [
                'student_id' => $student?->id,
                'certificate_type' => 'testimonial',
                'language' => 'bn',
                'template_style' => 'classic_gold',
                'student_name' => 'মোঃ আরিফুল ইসলাম',
                'father_name' => 'মোঃ শহিদুল ইসলাম',
                'mother_name' => 'মোছাঃ রাবেয়া খাতুন',
                'date_of_birth' => '2010-05-12',
                'gender' => 'male',
                'class_name' => 'দশম শ্রেণি',
                'group_name' => 'বিজ্ঞান',
                'session_year' => '2025-2026',
                'roll_number' => '101',
                'registration_no' => '1910223344',
                'exam_name' => 'এসএসসি পরীক্ষা',
                'passing_year' => '2026',
                'board_name' => 'ঢাকা শিক্ষা বোর্ড',
                'gpa' => '5.00',
                'grade' => 'A+',
                'address' => 'মিরপুর, ঢাকা',
                'signatory_name' => 'অধ্যক্ষ মোঃ কামরুল হাসান',
                'signatory_designation' => 'অধ্যক্ষ',
                'issue_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('institution.testimonials', ['tab' => 'register']))
            ->assertSessionHas('created_testimonial_id');

        $bnCert = StudentTestimonial::where('institution_id', $institution->id)
            ->where('student_name', 'মোঃ আরিফুল ইসলাম')
            ->firstOrFail();

        $this->assertStringStartsWith('PRO-', $bnCert->serial_no);
        $this->assertStringStartsWith('ESK-TST-', $bnCert->verification_code);

        // Print Bengali Testimonial
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.testimonials.print', $bnCert))
            ->assertOk()
            ->assertSee('মোঃ আরিফুল ইসলাম')
            ->assertSee($bnCert->verification_code)
            ->assertSee('ঢাকা শিক্ষা বোর্ড');

        // 2. Create English Character Certificate for Alumni (manual, no student_id)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.testimonials.store'), [
                'certificate_type' => 'character',
                'language' => 'en',
                'template_style' => 'royal_emerald',
                'student_name' => 'Nusrat Jahan',
                'father_name' => 'Kamrul Islam',
                'mother_name' => 'Nasima Begum',
                'gender' => 'female',
                'class_name' => 'HSC 2nd Year',
                'passing_year' => '2026',
                'issue_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        $enCert = StudentTestimonial::where('institution_id', $institution->id)
            ->where('student_name', 'Nusrat Jahan')
            ->firstOrFail();

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.testimonials.print', $enCert))
            ->assertOk()
            ->assertSee('CHARACTER CERTIFICATE')
            ->assertSee('Nusrat Jahan')
            ->assertSee('daughter');

        // Bulk Print
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.testimonials.print-bulk'))
            ->assertOk()
            ->assertSee('মোঃ আরিফুল ইসলাম')
            ->assertSee('Nusrat Jahan');

        // Toggle Revoke Status
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.testimonials.toggle-status', $bnCert))
            ->assertRedirect();

        $bnCert->refresh();
        $this->assertSame('revoked', $bnCert->status);

        // Delete Testimonial
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.testimonials.destroy', $bnCert))
            ->assertRedirect();

        $this->assertDatabaseMissing('student_testimonials', ['id' => $bnCert->id]);
    }

    public function test_cross_tenant_testimonial_access_returns_404(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $instA = $institutions[0];
            $instB = Institution::create([
                'name' => 'অন্য প্রতিষ্ঠান প্রশংসাপত্র',
                'slug' => 'other-inst-testimonial',
                'code' => 'OTH-TST',
                'type' => 'school',
                'status' => 'active',
            ]);
        } else {
            $instA = $institutions[0];
            $instB = $institutions[1];
        }

        $adminA = $this->getAdminUser($instA);

        $certB = StudentTestimonial::create([
            'institution_id' => $instB->id,
            'serial_no' => 'PRO-2026-9999',
            'certificate_type' => 'testimonial',
            'language' => 'bn',
            'template_style' => 'classic_gold',
            'student_name' => 'অন্য প্রতিষ্ঠানের ছাত্র',
            'gender' => 'male',
            'issue_date' => now()->toDateString(),
            'verification_code' => 'ESK-TST-OTHER999',
            'status' => 'issued',
        ]);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->get(route('institution.testimonials.print', $certB))
            ->assertNotFound();

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->delete(route('institution.testimonials.destroy', $certB))
            ->assertNotFound();
    }

    private function getAdminUser(Institution $institution): User
    {
        return User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
    }
}
