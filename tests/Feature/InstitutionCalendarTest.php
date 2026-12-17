<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Notice;
use App\Models\SchoolCalendarEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_calendar_management_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.calendar'))
            ->assertOk()
            ->assertSee('বার্ষিক শিক্ষাপঞ্জি ও ছুটি ব্যবস্থাপনা (School Calendar)')
            ->assertSee('+ নতুন ছুটি / অনুষ্ঠান');
    }

    public function test_load_bangladesh_govt_holidays_and_prevent_duplicates(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.calendar.load-bd-holidays'), ['year' => 2026])
            ->assertRedirect(route('institution.calendar', ['tab' => 'holidays', 'year' => 2026]));

        $countAfterFirst = SchoolCalendarEvent::where('institution_id', $institution->id)
            ->where('event_type', SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY)
            ->count();

        $this->assertSame(7, $countAfterFirst);

        // Second run skips duplicates
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.calendar.load-bd-holidays'), ['year' => 2026]);

        $countAfterSecond = SchoolCalendarEvent::where('institution_id', $institution->id)
            ->where('event_type', SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY)
            ->count();

        $this->assertSame(7, $countAfterSecond);
    }

    public function test_can_create_holidays_special_events_publish_notice_and_print(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        // 1. Institution holiday (3 days) without auto notice
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.calendar.store'), [
                'title' => 'শীতকালীন অবকাশ',
                'event_type' => SchoolCalendarEvent::TYPE_INSTITUTION_HOLIDAY,
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-22',
                'is_school_closed' => 1,
                'audience' => 'all',
                'description' => 'বার্ষিক পরীক্ষা শেষে শীতকালীন ছুটি।',
            ])
            ->assertRedirect(route('institution.calendar', ['tab' => 'holidays', 'year' => 2026]));

        $holiday = SchoolCalendarEvent::where('institution_id', $institution->id)
            ->where('title', 'শীতকালীন অবকাশ')
            ->firstOrFail();

        $this->assertSame(3, $holiday->days_count);
        $this->assertTrue($holiday->is_school_closed);
        $this->assertNull($holiday->notice_id);

        // 2. Publish official holiday notice
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.calendar.publish-notice', $holiday))
            ->assertRedirect(route('institution.calendar', ['tab' => 'notices', 'year' => 2026]));

        $holiday->refresh();
        $this->assertNotNull($holiday->notice_id);
        $notice = Notice::findOrFail($holiday->notice_id);
        $this->assertStringContainsString('শীতকালীন অবকাশ', $notice->title);

        // 3. Special event with auto-publish notice
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.calendar.store'), [
                'title' => 'বার্ষিক ক্রীড়া ও পুরস্কার বিতরণী',
                'event_type' => SchoolCalendarEvent::TYPE_SPECIAL_EVENT,
                'start_date' => '2026-02-10',
                'end_date' => '2026-02-10',
                'is_school_closed' => 0,
                'audience' => 'all',
                'publish_notice' => 1,
            ])
            ->assertRedirect(route('institution.calendar', ['tab' => 'events', 'year' => 2026]));

        $special = SchoolCalendarEvent::where('institution_id', $institution->id)
            ->where('title', 'বার্ষিক ক্রীড়া ও পুরস্কার বিতরণী')
            ->firstOrFail();

        $this->assertFalse($special->is_school_closed);
        $this->assertNotNull($special->notice_id);

        // 4. Print Annual Calendar & Official Holiday Notice
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.calendar.print', ['mode' => 'annual', 'year' => 2026]))
            ->assertOk()
            ->assertSee('শীতকালীন অবকাশ')
            ->assertSee('বার্ষিক ক্রীড়া ও পুরস্কার বিতরণী');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.calendar.print', ['mode' => 'notice', 'event_id' => $holiday->id]))
            ->assertOk()
            ->assertSee('শীতকালীন অবকাশ');
    }

    public function test_cross_tenant_calendar_actions_are_blocked(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $this->markTestSkipped('Requires at least 2 seeded institutions.');
        }

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminB = $this->getAdminUser($instB);

        $eventA = SchoolCalendarEvent::create([
            'institution_id' => $instA->id,
            'title' => 'প্রতিষ্ঠান ক ছুটি',
            'event_type' => SchoolCalendarEvent::TYPE_INSTITUTION_HOLIDAY,
            'start_date' => '2026-06-10',
            'end_date' => '2026-06-10',
            'days_count' => 1,
            'is_school_closed' => true,
            'audience' => 'all',
        ]);

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.calendar.publish-notice', $eventA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->delete(route('institution.calendar.destroy', $eventA))
            ->assertNotFound();
    }

    private function getAdminUser(Institution $institution): User
    {
        $admin = User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first();

        if (! $admin) {
            $admin = User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
        }

        return $admin;
    }
}
