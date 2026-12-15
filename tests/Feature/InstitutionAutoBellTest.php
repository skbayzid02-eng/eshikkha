<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\BellSchedule;
use App\Models\ClassRoutine;
use App\Models\Institution;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionAutoBellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_auto_bell_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.auto-bell'))
            ->assertOk()
            ->assertSee('অটো ঘন্টা (Auto Bell)')
            ->assertSee('তাৎক্ষণিক ম্যানুয়াল ঘন্টা')
            ->assertSee('নতুন ঘন্টার সময় যুক্ত করুন');
    }

    public function test_can_create_toggle_and_delete_bell_schedule(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $storeResponse = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.auto-bell.store'), [
                'title' => '১ম ঘন্টা শুরু',
                'bell_time' => '09:15',
                'bell_type' => 'period_start',
                'shift' => 'day',
                'days' => ['Saturday', 'Sunday', 'Monday'],
                'ring_count' => 1,
                'sound_tone' => 'classic_bell',
                'voice_announcement' => '1',
                'is_active' => '1',
            ]);

        $storeResponse->assertRedirect(route('institution.auto-bell'));
        $storeResponse->assertSessionHas('success');

        $bell = BellSchedule::where('institution_id', $institution->id)
            ->where('title', '১ম ঘন্টা শুরু')
            ->first();

        $this->assertNotNull($bell);
        $this->assertSame('09:15', $bell->bell_time);
        $this->assertTrue($bell->is_active);
        $this->assertTrue($bell->voice_announcement);

        // Toggle active -> inactive
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.auto-bell.toggle', $bell))
            ->assertSessionHas('success');

        $bell->refresh();
        $this->assertFalse($bell->is_active);

        // Delete
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.auto-bell.destroy', $bell))
            ->assertRedirect(route('institution.auto-bell'));

        $this->assertDatabaseMissing('bell_schedules', ['id' => $bell->id]);
    }

    public function test_can_apply_preset_and_import_from_class_routines(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.auto-bell.preset'), [
                'preset' => 'morning_school',
            ])
            ->assertRedirect(route('institution.auto-bell'));

        $this->assertSame(8, BellSchedule::where('institution_id', $institution->id)->where('shift', 'morning')->count());

        // Clear and test importing from ClassRoutine
        BellSchedule::where('institution_id', $institution->id)->delete();
        ClassRoutine::where('institution_id', $institution->id)->delete();

        $class = AcademicClass::where('institution_id', $institution->id)->firstOrFail();
        $section = Section::where('academic_class_id', $class->id)->firstOrFail();

        ClassRoutine::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'day' => 'Saturday',
            'period_number' => 1,
            'subject' => 'বাংলা',
            'start_time' => '09:00 AM',
            'end_time' => '09:45 AM',
            'is_break' => false,
        ]);

        ClassRoutine::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'day' => 'Saturday',
            'period_number' => 2,
            'subject' => 'টিফিন',
            'start_time' => '12:15 PM',
            'end_time' => '12:45 PM',
            'is_break' => true,
        ]);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.auto-bell.import-routine'))
            ->assertRedirect(route('institution.auto-bell'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('bell_schedules', [
            'institution_id' => $institution->id,
            'bell_time' => '09:00',
            'bell_type' => 'period_start',
        ]);
        $this->assertDatabaseHas('bell_schedules', [
            'institution_id' => $institution->id,
            'bell_time' => '12:15',
            'bell_type' => 'break',
        ]);
        $this->assertDatabaseHas('bell_schedules', [
            'institution_id' => $institution->id,
            'bell_time' => '12:45',
            'bell_type' => 'dismissal',
        ]);
    }

    public function test_prevents_cross_tenant_bell_schedule_modifications(): void
    {
        $institutions = Institution::take(2)->get();
        $this->assertCount(2, $institutions);

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminA = $this->getAdminUser($instA);

        $bellB = BellSchedule::create([
            'institution_id' => $instB->id,
            'title' => 'প্রতিষ্ঠান-বি ঘন্টা',
            'bell_time' => '10:00',
            'bell_type' => 'period_start',
            'shift' => 'day',
            'sound_tone' => 'classic_bell',
            'is_active' => true,
        ]);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.auto-bell.toggle', $bellB))
            ->assertForbidden();

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->delete(route('institution.auto-bell.destroy', $bellB))
            ->assertForbidden();
    }

    private function getAdminUser(Institution $institution): User
    {
        return User::where('role', 'institution_admin')
            ->where('institution_id', $institution->id)
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
    }
}
