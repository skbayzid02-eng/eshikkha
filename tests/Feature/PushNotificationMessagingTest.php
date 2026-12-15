<?php

namespace Tests\Feature;

use App\Models\PushNotification;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushNotificationMessagingTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $teacherUser;

    protected User $studentUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->adminUser = User::where('email', 'admin@drmc.edu.bd')->firstOrFail();
        $this->teacherUser = User::where('email', 'teacher@drmc.edu.bd')->firstOrFail();
        $this->studentUser = User::where('email', 'student@drmc.edu.bd')->firstOrFail();
    }

    public function test_admin_can_send_targeted_push_notifications_to_teachers_and_students(): void
    {
        $this->actingAs($this->adminUser)
            ->withSession(['active_institution_id' => $this->adminUser->institution_id]);

        $this->get('/institution/push-notifications')
            ->assertStatus(200)
            ->assertSee('পুশ নোটিফিকেশন কেন্দ্র');

        // Send push to all teachers
        $this->post('/institution/push-notifications/send', [
            'target_type' => 'all_teachers',
            'category' => 'urgent_alert',
            'title' => 'জরুরি শিক্ষক মিটিং',
            'body' => 'আজ দুপুর ২টায় অডিটোরিয়ামে উপস্থিত থাকুন।',
        ])->assertRedirect();

        $this->assertDatabaseHas('push_campaigns', [
            'institution_id' => $this->adminUser->institution_id,
            'target_type' => 'all_teachers',
            'title' => 'জরুরি শিক্ষক মিটিং',
            'recipient_count' => 1,
        ]);

        $this->assertDatabaseHas('push_notifications', [
            'user_id' => $this->teacherUser->id,
            'title' => 'জরুরি শিক্ষক মিটিং',
            'is_read' => false,
        ]);

        // Send push to all students
        $this->post('/institution/push-notifications/send', [
            'target_type' => 'all_students',
            'category' => 'exam_update',
            'title' => 'পরীক্ষার রুটিন প্রকাশ',
            'body' => 'অর্ধবার্ষিক পরীক্ষার রুটিন অ্যাপে দেখুন।',
        ])->assertRedirect();

        $this->assertDatabaseHas('push_notifications', [
            'user_id' => $this->studentUser->id,
            'title' => 'পরীক্ষার রুটিন প্রকাশ',
        ]);
    }

    public function test_fcm_dispatch_uses_registered_device_tokens_when_configured(): void
    {
        config()->set('services.fcm.server_key', 'test-fcm-server-key');
        Http::fake([
            'https://fcm.googleapis.com/*' => Http::response(['success' => 1], 200),
        ]);

        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson('/api/teacher/device-token', [
                'device_token' => 'fcm-real-token-abc123',
                'platform' => 'android',
            ])->assertStatus(200)
            ->assertJson(['success' => true, 'fcm_enabled' => true]);

        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $this->teacherUser->id,
            'device_token' => 'fcm-real-token-abc123',
        ]);

        $this->actingAs($this->adminUser)
            ->withSession(['active_institution_id' => $this->adminUser->institution_id])
            ->post('/institution/push-notifications/send', [
                'target_type' => 'all_teachers',
                'category' => 'admin_announcement',
                'title' => 'FCM টেস্ট',
                'body' => 'রিয়েল-টাইম ডেলিভারি চেক।',
            ])->assertRedirect();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'fcm.googleapis.com')
                && $request->hasHeader('Authorization', 'key=test-fcm-server-key');
        });

        $this->assertDatabaseHas('push_campaigns', [
            'title' => 'FCM টেস্ট',
            'fcm_sent_count' => 1,
            'delivery_channel' => 'fcm+in_app',
        ]);
    }

    public function test_teacher_and_student_two_way_messaging_triggers_realtime_push_and_history(): void
    {
        // 1. Teacher fetches contacts and sees the student
        $this->actingAs($this->teacherUser, 'sanctum')
            ->getJson('/api/teacher/chat/contacts')
            ->assertStatus(200)
            ->assertJsonFragment(['user_id' => $this->studentUser->id, 'role' => 'student']);

        // 2. Teacher sends a message to Student
        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson('/api/teacher/chat/messages', [
                'receiver_user_id' => $this->studentUser->id,
                'body' => 'আগামীকাল গণিত খাতা সাথে নিয়ে আসবে।',
            ])->assertStatus(200)
            ->assertJsonPath('chat_message.is_mine', true);

        // 3. Student receives instant PushNotification + sees thread + reads message
        $studentNotifs = $this->actingAs($this->studentUser, 'sanctum')
            ->getJson('/api/student/notifications')
            ->assertStatus(200)
            ->assertJsonFragment(['type' => 'chat_message']);

        $notifId = $studentNotifs->json('notifications.0.id');
        $this->actingAs($this->studentUser, 'sanctum')
            ->postJson("/api/student/notifications/{$notifId}/read")
            ->assertStatus(200);

        $this->actingAs($this->studentUser, 'sanctum')
            ->getJson('/api/student/chat/threads')
            ->assertStatus(200)
            ->assertJsonPath('threads.0.peer_user_id', $this->teacherUser->id)
            ->assertJsonPath('threads.0.unread_count', 1);

        $this->actingAs($this->studentUser, 'sanctum')
            ->getJson("/api/student/chat/messages/{$this->teacherUser->id}")
            ->assertStatus(200)
            ->assertJsonFragment(['body' => 'আগামীকাল গণিত খাতা সাথে নিয়ে আসবে।']);

        // 4. Student replies to Teacher
        $this->actingAs($this->studentUser, 'sanctum')
            ->postJson('/api/student/chat/messages', [
                'receiver_user_id' => $this->teacherUser->id,
                'body' => 'জি স্যার, অবশ্যই নিয়ে আসব।',
            ])->assertStatus(200)
            ->assertJson(['success' => true]);

        // 5. Teacher receives Student's reply via real-time notification & chat thread
        $this->actingAs($this->teacherUser, 'sanctum')
            ->getJson('/api/teacher/notifications')
            ->assertStatus(200)
            ->assertJsonFragment(['type' => 'chat_message'])
            ->assertJsonPath('unread_chat_count', 1);

        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson('/api/teacher/notifications/read-all')
            ->assertStatus(200);

        $this->actingAs($this->teacherUser, 'sanctum')
            ->getJson("/api/teacher/chat/messages/{$this->studentUser->id}")
            ->assertStatus(200)
            ->assertJsonFragment(['body' => 'জি স্যার, অবশ্যই নিয়ে আসব।']);
    }

    public function test_cross_institution_chat_and_foreign_notification_read_are_forbidden(): void
    {
        $otherStudent = User::where('role', 'student')
            ->where('institution_id', '!=', $this->teacherUser->institution_id)
            ->firstOrFail();

        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson('/api/teacher/chat/messages', [
                'receiver_user_id' => $otherStudent->id,
                'body' => 'Cross tenant attempt',
            ])->assertStatus(403);

        $foreignNotif = PushNotification::create([
            'institution_id' => $otherStudent->institution_id,
            'user_id' => $otherStudent->id,
            'title' => 'Private',
            'body' => 'Private body',
            'type' => 'general',
            'is_read' => false,
        ]);

        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson("/api/teacher/notifications/{$foreignNotif->id}/read")
            ->assertStatus(403);
    }
}
