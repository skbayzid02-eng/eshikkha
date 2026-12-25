<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\BellSchedule;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\PushCampaign;
use App\Models\PushNotification;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HomeworkBellAndNoticeHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function seedContext(): array
    {
        $institution = Institution::create([
            'name' => 'Smart School',
            'slug' => 'smart-school',
            'code' => 'SMRT-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01700000000',
            'email' => 'smart@example.edu.bd',
            'status' => 'active',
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

        $student = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $studentUser->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'SM-001',
            'roll_number' => 1,
            'name' => 'মাহমুদ হাসান',
            'gender' => 'male',
            'guardian_name' => 'Guardian',
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);

        return [$institution, $admin, $year, $class, $section, $student, $studentUser];
    }

    public function test_homework_supports_chapter_page_duplicate_block_revisions_and_soft_delete_preserving_submissions(): void
    {
        [$institution, $admin, $year, $class, $section, $student] = $this->seedContext();

        // 1. Create homework with chapter, page_number, and past due date -> status = overdue + notification tracked
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.homework-diary.homework.store'), [
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'subject' => 'গণিত',
                'chapter_name' => 'অধ্যায় ৩: বীজগণিত',
                'page_number' => '৪৫-৪৮',
                'title' => 'অনুশীলনী ৩.১ সমাধান',
                'due_date' => now()->subDay()->toDateString(),
                'total_marks' => 20,
                'notify_students' => true,
            ])
            ->assertSessionHasNoErrors();

        $hw = Homework::where('title', 'অনুশীলনী ৩.১ সমাধান')->firstOrFail();
        $this->assertSame('অধ্যায় ৩: বীজগণিত', $hw->chapter_name);
        $this->assertSame('৪৫-৪৮', $hw->page_number);
        $this->assertSame('overdue', $hw->status);
        $this->assertSame(1, $hw->notification_sent_count);
        $this->assertNotNull($hw->notification_sent_at);

        // 2. Duplicate homework for same class, section, subject, title, due_date must be rejected
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.homework-diary.homework.store'), [
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'subject' => 'গণিত',
                'title' => 'অনুশীলনী ৩.১ সমাধান',
                'due_date' => now()->subDay()->toDateString(),
            ])
            ->assertSessionHasErrors('title');

        // 3. Edit homework -> creates HomeworkRevision
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->put(route('institution.homework-diary.homework.update', $hw), [
                'subject' => 'গণিত',
                'chapter_name' => 'অধ্যায় ৩: বীজগণিত (সংশোধিত)',
                'page_number' => '৪৫-৫০',
                'title' => 'অনুশীলনী ৩.১ ও ৩.২ সমাধান',
                'due_date' => now()->addDays(2)->toDateString(),
                'total_marks' => 25,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('homework_revisions', [
            'homework_id' => $hw->id,
            'edited_by_user_id' => $admin->id,
        ]);

        // 4. Deleting homework soft-deletes it and preserves HomeworkSubmission history
        $submission = HomeworkSubmission::create([
            'institution_id' => $institution->id,
            'homework_id' => $hw->id,
            'student_id' => $student->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.homework-diary.homework.destroy', $hw))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('homeworks', ['id' => $hw->id]);
        $this->assertDatabaseHas('homework_submissions', ['id' => $submission->id]);
    }

    public function test_auto_bell_blocks_duplicate_times_supports_exam_mode_history_and_offline_cache(): void
    {
        [$institution, $admin, $year] = $this->seedContext();

        // 1. Create regular morning bell
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.auto-bell.store'), [
                'title' => '১ম পিরিয়ড শুরু',
                'bell_time' => '08:00',
                'end_time' => '08:45',
                'period_number' => 1,
                'bell_type' => 'period_start',
                'shift' => 'morning',
                'schedule_mode' => 'regular',
                'weekly_off_days' => ['Friday', 'Saturday'],
                'sound_tone' => 'classic_bell',
            ])
            ->assertSessionHasNoErrors();

        $bell = BellSchedule::where('institution_id', $institution->id)->where('bell_time', '08:00')->firstOrFail();
        $this->assertDatabaseHas('bell_schedule_histories', [
            'bell_schedule_id' => $bell->id,
            'action' => 'created',
        ]);

        // 2. Duplicate bell at exact same shift + schedule_mode + bell_time must be rejected
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.auto-bell.store'), [
                'title' => 'ডুপ্লিকেট ঘন্টা',
                'bell_time' => '08:00',
                'bell_type' => 'period_start',
                'shift' => 'morning',
                'schedule_mode' => 'regular',
                'sound_tone' => 'classic_bell',
            ])
            ->assertSessionHasErrors('bell_time');

        // 3. Same time in 'exam' mode is allowed separately
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.auto-bell.store'), [
                'title' => 'পরীক্ষা শুরু',
                'bell_time' => '08:00',
                'bell_type' => 'period_start',
                'shift' => 'morning',
                'schedule_mode' => 'exam',
                'sound_tone' => 'gong',
            ])
            ->assertSessionHasNoErrors();

        // 4. Device-side offline cache endpoint returns active regular schedules with version hash
        $cacheResponse = $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->getJson(route('institution.auto-bell.cache-json', ['mode' => 'regular']));

        $cacheResponse->assertOk()
            ->assertJsonStructure(['institution_id', 'schedule_mode', 'cached_at', 'version', 'schedules'])
            ->assertJsonCount(1, 'schedules');

        // 5. Toggling bell logs history
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.auto-bell.toggle', $bell))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('bell_schedule_histories', [
            'bell_schedule_id' => $bell->id,
            'action' => 'toggled',
        ]);
    }

    public function test_notices_support_draft_targeted_class_revisions_and_push_dedup_retry(): void
    {
        [$institution, $admin, $year, $class, $section, $student, $studentUser] = $this->seedContext();

        // 1. Create Draft targeted notice for class + section
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.notices.store'), [
                'title' => 'ক্লাস ৯ বিশেষ বিজ্ঞপ্তি',
                'content' => 'খসড়া বিজ্ঞপ্তি কন্টেন্ট',
                'audience' => 'students',
                'status' => 'draft',
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
            ])
            ->assertSessionHasNoErrors();

        $notice = Notice::where('title', 'ক্লাস ৯ বিশেষ বিজ্ঞপ্তি')->firstOrFail();
        $this->assertSame('draft', $notice->status);
        $this->assertNull($notice->published_at);
        $this->assertSame($class->id, $notice->academic_class_id);

        // 2. Edit & publish notice -> creates NoticeRevision v1
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->put(route('institution.notices.update', $notice), [
                'title' => 'ক্লাস ৯ চূড়ান্ত বিজ্ঞপ্তি',
                'content' => 'প্রকাশিত বিজ্ঞপ্তি কন্টেন্ট',
                'audience' => 'students',
                'status' => 'published',
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('published', $notice->fresh()->status);
        $this->assertDatabaseHas('notice_revisions', [
            'notice_id' => $notice->id,
            'version_number' => 1,
            'title' => 'ক্লাস ৯ বিশেষ বিজ্ঞপ্তি',
            'status' => 'draft',
        ]);

        // 3. Push campaign with dedup_key + deep_link_screen blocks duplicate dispatch
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.push-notifications.send'), [
                'target_type' => 'class_students',
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'category' => 'homework',
                'dedup_key' => 'campaign-hw-unique-01',
                'title' => 'হোমওয়ার্ক রিমাইন্ডার',
                'body' => 'আগামীকাল হোমওয়ার্ক জমা দিন',
            ])
            ->assertSessionHas('success');

        $campaign = PushCampaign::where('dedup_key', 'campaign-hw-unique-01')->firstOrFail();
        $this->assertSame('HomeworkScreen', $campaign->deep_link_screen);
        $this->assertSame(1, $campaign->recipient_count);

        // Duplicate dispatch with same dedup_key is blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.push-notifications.send'), [
                'target_type' => 'class_students',
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'category' => 'homework',
                'dedup_key' => 'campaign-hw-unique-01',
                'title' => 'হোমওয়ার্ক রিমাইন্ডার',
                'body' => 'আগামীকাল হোমওয়ার্ক জমা দিন',
            ])
            ->assertSessionHas('error');

        $this->assertSame(1, PushNotification::where('push_campaign_id', $campaign->id)->count());

        // 4. Simulate failed notification & verify retryPushCampaign recovers it
        PushNotification::where('push_campaign_id', $campaign->id)->update(['delivery_status' => 'failed']);
        $campaign->update(['delivery_status' => 'failed', 'failed_count' => 1]);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.push-notifications.retry', $campaign))
            ->assertSessionHas('success');

        $this->assertSame('sent', $campaign->fresh()->delivery_status);
        $this->assertSame(1, $campaign->fresh()->retry_count);
        $this->assertDatabaseHas('push_notifications', [
            'push_campaign_id' => $campaign->id,
            'user_id' => $studentUser->id,
            'delivery_status' => 'delivered',
            'retry_count' => 1,
        ]);
    }
}
