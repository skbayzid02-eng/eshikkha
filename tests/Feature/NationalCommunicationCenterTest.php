<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Notice;
use App\Models\NoticeDelivery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NationalCommunicationCenterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_can_send_all_institution_notice_via_push_sms_email_and_track_reads(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $response = $this->actingAs($superAdmin)->post(route('super-admin.notices.store'), [
            'title' => 'জাতীয় জরুরি ঘোষণা ২০২৬',
            'content' => 'সকল শিক্ষা প্রতিষ্ঠানে আগামীকাল বিশেষ অ্যাসেম্বলি অনুষ্ঠিত হবে।',
            'scope_type' => 'all_institutions',
            'audience' => 'all',
            'channels' => ['push', 'sms', 'email'],
            'is_pinned' => 1,
        ]);

        $notice = Notice::where('title', 'জাতীয় জরুরি ঘোষণা ২০২৬')->firstOrFail();
        $response->assertRedirect(route('super-admin.notices.report', $notice->id));

        $this->assertTrue($notice->sent_via_push);
        $this->assertTrue($notice->sent_via_sms);
        $this->assertTrue($notice->sent_via_email);
        $this->assertSame('all_institutions', $notice->scope_type);

        // Deliveries created across institutions & roles with Push, SMS & Email statuses
        $deliveries = NoticeDelivery::where('notice_id', $notice->id)->get();
        $this->assertGreaterThan(0, $deliveries->count());

        $teacherUser = User::where('email', 'teacher@drmc.edu.bd')->firstOrFail();
        $teacherDelivery = $deliveries->firstWhere('user_id', $teacherUser->id);
        $this->assertNotNull($teacherDelivery);
        $this->assertSame('delivered', $teacherDelivery->push_status);
        $this->assertSame('delivered', $teacherDelivery->email_status);
        $this->assertNotNull($teacherDelivery->delivered_at);
        $this->assertNull($teacherDelivery->read_at);

        // Before reading: report shows unread
        $this->actingAs($superAdmin)->get(route('super-admin.notices.report', $notice->id))
            ->assertStatus(200)
            ->assertSee('জাতীয় জরুরি ঘোষণা ২০২৬')
            ->assertSee($teacherUser->name)
            ->assertSee('অপঠিত');

        // Teacher reads their push notification via Teacher API -> syncs NoticeDelivery.read_at automatically
        $this->actingAs($teacherUser, 'sanctum')
            ->postJson("/api/teacher/notifications/{$teacherDelivery->push_notification_id}/read")
            ->assertStatus(200);

        $teacherDelivery->refresh();
        $this->assertNotNull($teacherDelivery->read_at);

        // Guardian reads their push notification via Guardian API -> syncs NoticeDelivery.read_at
        $guardianUser = User::where('role', 'guardian')->firstOrFail();
        $guardianDelivery = NoticeDelivery::where('notice_id', $notice->id)
            ->where('user_id', $guardianUser->id)
            ->firstOrFail();
        $this->assertNull($guardianDelivery->read_at);

        $this->actingAs($guardianUser, 'sanctum')
            ->postJson("/api/guardian/notifications/{$guardianDelivery->push_notification_id}/read")
            ->assertStatus(200);

        $guardianDelivery->refresh();
        $this->assertNotNull($guardianDelivery->read_at);

        // Super Admin report reflects read receipts
        $this->actingAs($superAdmin)
            ->get(route('super-admin.notices.report', ['notice' => $notice->id, 'status' => 'read']))
            ->assertStatus(200)
            ->assertSee($teacherUser->name)
            ->assertSee($guardianUser->name)
            ->assertSee('পড়েছে');
    }

    public function test_targeted_institution_role_division_and_district_notices_only_reach_matching_recipients(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin);

        $drmc = Institution::where('code', 'DRMC-101')->firstOrFail();
        $sust = Institution::where('code', 'SUST-404')->firstOrFail();
        $rcs = Institution::where('code', 'RCS-303')->firstOrFail();

        // 1. Specific institution + teachers only
        $this->post(route('super-admin.notices.store'), [
            'title' => 'DRMC শিক্ষক সভা',
            'content' => 'শুধুমাত্র DRMC শিক্ষকদের জন্য।',
            'scope_type' => 'institution',
            'institution_id' => $drmc->id,
            'audience' => 'teachers',
            'channels' => ['push', 'sms'],
        ])->assertRedirect();

        $teacherNotice = Notice::where('title', 'DRMC শিক্ষক সভা')->firstOrFail();
        $teacherDeliveries = NoticeDelivery::where('notice_id', $teacherNotice->id)->get();
        $this->assertGreaterThan(0, $teacherDeliveries->count());
        $this->assertTrue($teacherDeliveries->every(
            fn (NoticeDelivery $d) => $d->institution_id === $drmc->id && $d->recipient_role === 'teacher'
        ));

        // 2. Specific institution + students only
        $this->post(route('super-admin.notices.store'), [
            'title' => 'DRMC শিক্ষার্থী নোটিশ',
            'content' => 'শুধুমাত্র DRMC শিক্ষার্থীদের জন্য।',
            'scope_type' => 'institution',
            'institution_id' => $drmc->id,
            'audience' => 'students',
            'channels' => ['push'],
        ])->assertRedirect();

        $studentNotice = Notice::where('title', 'DRMC শিক্ষার্থী নোটিশ')->firstOrFail();
        $studentDeliveries = NoticeDelivery::where('notice_id', $studentNotice->id)->get();
        $this->assertGreaterThan(0, $studentDeliveries->count());
        $this->assertTrue($studentDeliveries->every(
            fn (NoticeDelivery $d) => $d->institution_id === $drmc->id && $d->recipient_role === 'student'
        ));

        // 3. Guardians only
        $this->post(route('super-admin.notices.store'), [
            'title' => 'অভিভাবক সমাবেশ',
            'content' => 'শুধুমাত্র অভিভাবকদের জন্য।',
            'scope_type' => 'institution',
            'institution_id' => $drmc->id,
            'audience' => 'guardians',
            'channels' => ['push', 'email'],
        ])->assertRedirect();

        $guardianNotice = Notice::where('title', 'অভিভাবক সমাবেশ')->firstOrFail();
        $guardianDeliveries = NoticeDelivery::where('notice_id', $guardianNotice->id)->get();
        $this->assertGreaterThan(0, $guardianDeliveries->count());
        $this->assertTrue($guardianDeliveries->every(
            fn (NoticeDelivery $d) => $d->recipient_role === 'guardian'
        ));

        // 4. Division-targeted (Sylhet -> SUST)
        $this->post(route('super-admin.notices.store'), [
            'title' => 'সিলেট বিভাগীয় নির্দেশনা',
            'content' => 'সিলেট বিভাগের সকল প্রতিষ্ঠানের জন্য।',
            'scope_type' => 'division',
            'target_division' => $sust->division,
            'audience' => 'all',
            'channels' => ['push'],
        ])->assertRedirect();

        $divisionNotice = Notice::where('title', 'সিলেট বিভাগীয় নির্দেশনা')->firstOrFail();
        $this->assertSame('division', $divisionNotice->scope_type);
        $this->assertSame($sust->division, $divisionNotice->target_division);
        $divisionInstitutionIds = Institution::where('division', $sust->division)->pluck('id')->all();
        $divDeliveries = NoticeDelivery::where('notice_id', $divisionNotice->id)->get();
        $this->assertGreaterThan(0, $divDeliveries->count());
        foreach ($divDeliveries as $d) {
            if ($d->recipient_role !== 'guardian') {
                $this->assertContains($d->institution_id, $divisionInstitutionIds);
            }
        }

        // 5. District-targeted (Rajshahi -> RCS)
        $this->post(route('super-admin.notices.store'), [
            'title' => 'রাজশাহী জেলা জরুরি নোটিশ',
            'content' => 'রাজশাহী জেলার সকল প্রতিষ্ঠানের জন্য।',
            'scope_type' => 'district',
            'target_division' => $rcs->division,
            'target_district' => $rcs->district,
            'audience' => 'all',
            'channels' => ['push', 'sms', 'email'],
        ])->assertRedirect();

        $districtNotice = Notice::where('title', 'রাজশাহী জেলা জরুরি নোটিশ')->firstOrFail();
        $this->assertSame('district', $districtNotice->scope_type);
        $this->assertSame($rcs->district, $districtNotice->target_district);
        $this->assertGreaterThan(0, NoticeDelivery::where('notice_id', $districtNotice->id)->count());

        // Main National Communication Center page loads with KPIs & notices
        $this->get(route('super-admin.notices'))
            ->assertStatus(200)
            ->assertSee('ন্যাশনাল কমিউনিকেশন সেন্টার')
            ->assertSee('DRMC শিক্ষক সভা')
            ->assertSee('রাজশাহী জেলা জরুরি নোটিশ');
    }
}
