<?php

namespace Tests\Feature;

use App\Models\InAppMessage;
use App\Models\Institution;
use App\Models\PushNotification;
use App\Models\Teacher;
use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherNotificationAndMessagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_fcm_token_validation_notifications_teacher_to_teacher_admin_chat_duplicate_guard_and_offline_sync(): void
    {
        $inst = Institution::create([
            'name' => 'Messaging School',
            'slug' => 'messaging-school',
            'code' => 'MSG001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Banani',
            'phone' => '01718000011',
            'email' => 'msg@example.com',
            'address' => 'Banani, Dhaka',
        ]);

        $teacher1User = User::create([
            'name' => 'Teacher One',
            'email' => 'msg.teacher1@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacher1User->id,
            'employee_id' => 'TCH-MSG-1',
            'name' => 'Teacher One',
            'designation' => 'Senior Teacher',
            'department' => 'Physics',
            'phone' => '01718000022',
            'email' => 'msg.teacher1@example.com',
            'status' => 'active',
        ]);

        $teacher2User = User::create([
            'name' => 'Teacher Two',
            'email' => 'msg.teacher2@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacher2User->id,
            'employee_id' => 'TCH-MSG-2',
            'name' => 'Teacher Two',
            'designation' => 'Lecturer',
            'department' => 'Math',
            'phone' => '01718000033',
            'email' => 'msg.teacher2@example.com',
            'status' => 'active',
        ]);

        $adminUser = User::create([
            'name' => 'Principal Admin',
            'email' => 'msg.admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'institution_admin',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacher1User);

        // 163: Reject fake local token ('web-local-teacher-1')
        $this->postJson('/api/teacher/device-token', [
            'device_token' => 'web-local-teacher-1',
            'platform' => 'android',
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'invalid_device_token');

        // 163: Accept real Firebase FCM token
        $realFcmToken = 'fcm_real_token_eShikkha_9876543210_abcdefghijklmnopqrstuvwxyz';
        $this->postJson('/api/teacher/device-token', [
            'device_token' => $realFcmToken,
            'platform' => 'android',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->assertTrue(
            UserDeviceToken::where('user_id', $teacher1User->id)
                ->where('device_token', $realFcmToken)
                ->exists()
        );

        // 169 & 170: Chat contacts include BOTH colleague Teacher Two AND Institution Admin
        $contactsRes = $this->getJson('/api/teacher/chat/contacts')->assertOk();
        $contactIds = collect($contactsRes->json('contacts'))->pluck('user_id')->all();
        $this->assertContains($teacher2User->id, $contactIds);
        $this->assertContains($adminUser->id, $contactIds);

        // 169, 171, 173: Teacher-to-Teacher chat with server timestamp + duplicate send prevention
        $sendRes = $this->postJson('/api/teacher/chat/messages', [
            'receiver_user_id' => $teacher2User->id,
            'body' => 'আগামীকাল সকাল ১০টায় মিটিং আছে।',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNotEmpty($sendRes->json('server_timestamp'));
        $this->assertNotEmpty($sendRes->json('chat_message.created_at'));

        // 173: Duplicate message within 15s blocked (409)
        $this->postJson('/api/teacher/chat/messages', [
            'receiver_user_id' => $teacher2User->id,
            'body' => 'আগামীকাল সকাল ১০টায় মিটিং আছে।',
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'duplicate_message');

        // 170: Teacher-to-Admin chat succeeds
        $this->postJson('/api/teacher/chat/messages', [
            'receiver_user_id' => $adminUser->id,
            'body' => 'স্যার, পরীক্ষার রুটিন অনুমোদন প্রয়োজন।',
        ])->assertOk()
            ->assertJsonPath('success', true);

        // 166, 167, 168, 172, 174: Teacher Two sees unread notification + unread chat count, reads history, marks all read
        Sanctum::actingAs($teacher2User);
        $notifRes = $this->getJson('/api/teacher/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('unread_chat_count', 1);

        $notifId = (int) $notifRes->json('notifications.0.id');
        $this->postJson('/api/teacher/notifications/'.$notifId.'/read')->assertOk();

        PushNotification::create([
            'institution_id' => $inst->id,
            'user_id' => $teacher2User->id,
            'title' => 'আরেকটি নোটিশ',
            'body' => 'বিস্তারিত',
            'type' => 'notice',
            'is_read' => false,
        ]);
        $this->postJson('/api/teacher/notifications/read-all')->assertOk();
        $this->getJson('/api/teacher/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        // Opening chat messages returns history & clears unread_chat_count
        $this->getJson('/api/teacher/chat/messages/'.$teacher1User->id)
            ->assertOk()
            ->assertJsonFragment(['body' => 'আগামীকাল সকাল ১০টায় মিটিং আছে।']);

        $this->getJson('/api/teacher/notifications')
            ->assertOk()
            ->assertJsonPath('unread_chat_count', 0);

        // 175: Offline chat_message syncs via /api/teacher/sync/push
        Sanctum::actingAs($teacher1User);
        $this->postJson('/api/teacher/sync/push', [
            'operations' => [
                [
                    'client_mutation_id' => 'mut-chat-001',
                    'entity_type' => 'chat_message',
                    'operation' => 'create',
                    'payload' => [
                        'receiver_user_id' => $teacher2User->id,
                        'body' => 'অফলাইন থেকে পাঠানো বার্তা।',
                    ],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.summary.applied', 1)
            ->assertJsonPath('data.summary.failed', 0);

        $this->assertTrue(
            InAppMessage::where('sender_user_id', $teacher1User->id)
                ->where('receiver_user_id', $teacher2User->id)
                ->where('body', 'অফলাইন থেকে পাঠানো বার্তা।')
                ->exists()
        );
    }
}
