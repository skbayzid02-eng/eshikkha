<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InAppMessage;
use App\Models\PushNotification;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\NationalCommunicationService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushMessagingApiController extends Controller
{
    /**
     * Register or update a device push token (FCM or Custom Web/App token).
     */
    public function registerDeviceToken(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত ব্যবহারকারী।'], 401);
        }

        $validated = $request->validate([
            'device_token' => ['required', 'string', 'max:500'],
            'platform' => ['nullable', 'in:android,ios,web'],
        ]);

        // 163: Reject synthetic/local placeholder tokens (e.g. web-local-teacher-1)
        $token = trim((string) $validated['device_token']);
        if (
            strlen($token) < 20
            || str_starts_with(strtolower($token), 'web-local-')
            || str_starts_with(strtolower($token), 'demo-')
            || str_starts_with(strtolower($token), 'fake-')
        ) {
            return response()->json([
                'success' => false,
                'error_code' => 'invalid_device_token',
                'message' => 'অবৈধ ডিভাইস টোকেন। অনুগ্রহ করে প্রকৃত Firebase FCM টোকেন ব্যবহার করুন।',
            ], 422);
        }

        UserDeviceToken::updateOrCreate(
            [
                'user_id' => $user->id,
                'device_token' => $token,
            ],
            [
                'institution_id' => $user->institution_id ?? 1,
                'platform' => $validated['platform'] ?? 'android',
            ]
        );

        return response()->json([
            'success' => true,
            'fcm_enabled' => NotificationService::isFcmConfigured(),
            'message' => 'ডিভাইস টোকেন সফলভাবে সংরক্ষিত হয়েছে।',
        ]);
    }

    /**
     * Get push notification history (supports ?after_id= for real-time polling).
     */
    public function notifications(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত ব্যবহারকারী।'], 401);
        }

        $afterId = $request->query('after_id') ? (int) $request->query('after_id') : null;

        $query = PushNotification::where('user_id', $user->id);
        if ($afterId !== null && $afterId > 0) {
            $query->where('id', '>', $afterId)->orderBy('id');
        } else {
            $query->latest('id')->take(50);
        }

        $items = $query->get()->map(fn (PushNotification $n) => [
            'id' => $n->id,
            'title' => $n->title,
            'body' => $n->body,
            'type' => $n->type,
            'data' => $n->data ?? [],
            'is_read' => (bool) $n->is_read,
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
            'created_label' => $n->created_at?->format('d M, h:i A') ?? '',
        ])->values();

        $latestId = PushNotification::where('user_id', $user->id)->max('id') ?? 0;
        $unreadCount = PushNotification::where('user_id', $user->id)->where('is_read', false)->count();
        $unreadChatCount = InAppMessage::where('receiver_user_id', $user->id)->where('is_read', false)->count();

        return response()->json([
            'success' => true,
            'latest_id' => (int) $latestId,
            'unread_count' => $unreadCount,
            'unread_chat_count' => $unreadChatCount,
            'notifications' => $items,
        ]);
    }

    /**
     * Mark a single push notification as read.
     */
    public function markNotificationRead(Request $request, PushNotification $pushNotification): JsonResponse
    {
        $user = $request->user();
        if (! $user || $pushNotification->user_id !== $user->id) {
            return response()->json(['success' => false, 'message' => 'অনুমতি নেই।'], 403);
        }

        $pushNotification->update([
            'is_read' => true,
            'read_at' => now(),
        ]);

        NationalCommunicationService::syncReadFromPushNotification($pushNotification);

        return response()->json([
            'success' => true,
            'message' => 'নোটিফিকেশন পঠিত হিসেবে চিহ্নিত হয়েছে।',
        ]);
    }

    /**
     * Mark all push notifications as read for current user.
     */
    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত ব্যবহারকারী।'], 401);
        }

        PushNotification::where('user_id', $user->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        NationalCommunicationService::syncAllReadForUser($user->id);

        return response()->json([
            'success' => true,
            'message' => 'সকল নোটিফিকেশন পঠিত হিসেবে চিহ্নিত হয়েছে।',
        ]);
    }

    /**
     * Get available two-way messaging contacts within the same institution.
     * Teachers see Students & Admins; Students see Teachers & Admins.
     */
    public function chatContacts(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত ব্যবহারকারী।'], 401);
        }

        $institutionId = $user->institution_id;
        $search = trim((string) $request->query('search', ''));
        $classId = $request->query('class_id') ? (int) $request->query('class_id') : null;
        $contacts = [];

        if ($user->role === 'teacher') {
            $students = Student::where('institution_id', $institutionId)
                ->whereNotNull('user_id')
                ->with(['academicClass:id,name', 'section:id,name'])
                ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
                ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                ->orderBy('roll_number')
                ->take(100)
                ->get();

            foreach ($students as $st) {
                $subtitle = "রোল #{$st->roll_number}";
                if ($st->academicClass?->name) {
                    $subtitle .= ' • '.$st->academicClass->name;
                }
                if ($st->section?->name) {
                    $subtitle .= ' ('.$st->section->name.')';
                }
                $contacts[] = [
                    'user_id' => (int) $st->user_id,
                    'name' => $st->name,
                    'role' => 'student',
                    'role_bn' => 'শিক্ষার্থী',
                    'subtitle' => $subtitle,
                ];
            }

            // 169: Include colleague Teachers in the same institution for Teacher-to-Teacher chat
            $fellowTeachers = Teacher::where('institution_id', $institutionId)
                ->whereNotNull('user_id')
                ->where('user_id', '!=', $user->id)
                ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                ->orderBy('name')
                ->take(100)
                ->get();

            foreach ($fellowTeachers as $ft) {
                $contacts[] = [
                    'user_id' => (int) $ft->user_id,
                    'name' => $ft->name,
                    'role' => 'teacher',
                    'role_bn' => 'শিক্ষক',
                    'subtitle' => trim(($ft->designation ?? '').' • '.($ft->department ?? ''), ' •'),
                ];
            }
        } elseif ($user->role === 'student') {
            $teachers = Teacher::where('institution_id', $institutionId)
                ->whereNotNull('user_id')
                ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                ->orderBy('name')
                ->take(100)
                ->get();

            foreach ($teachers as $t) {
                $contacts[] = [
                    'user_id' => (int) $t->user_id,
                    'name' => $t->name,
                    'role' => 'teacher',
                    'role_bn' => 'শিক্ষক',
                    'subtitle' => trim(($t->designation ?? '').' • '.($t->department ?? ''), ' •'),
                ];
            }
        }

        // Also include Institution Admin contact so teachers/students can reply to admin
        $admins = User::where('institution_id', $institutionId)
            ->where('role', 'institution_admin')
            ->where('id', '!=', $user->id)
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->get(['id', 'name']);

        foreach ($admins as $admin) {
            $contacts[] = [
                'user_id' => $admin->id,
                'name' => $admin->name,
                'role' => 'institution_admin',
                'role_bn' => 'প্রতিষ্ঠান অ্যাডমিন',
                'subtitle' => 'স্কুল প্রশাসন',
            ];
        }

        return response()->json([
            'success' => true,
            'contacts' => $contacts,
        ]);
    }

    /**
     * List conversation threads for the authenticated user.
     */
    public function chatThreads(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত ব্যবহারকারী।'], 401);
        }

        $messages = InAppMessage::where('institution_id', $user->institution_id)
            ->where(function ($q) use ($user) {
                $q->where('sender_user_id', $user->id)
                    ->orWhere('receiver_user_id', $user->id);
            })
            ->latest('id')
            ->take(300)
            ->get();

        $threadsMap = [];
        foreach ($messages as $msg) {
            $isMine = $msg->sender_user_id === $user->id;
            $peerId = $isMine ? $msg->receiver_user_id : $msg->sender_user_id;
            $peerName = $isMine ? $msg->receiver_name : $msg->sender_name;
            $peerRole = $isMine ? $msg->receiver_role : $msg->sender_role;

            if (! isset($threadsMap[$peerId])) {
                $threadsMap[$peerId] = [
                    'peer_user_id' => $peerId,
                    'peer_name' => $peerName,
                    'peer_role' => $peerRole,
                    'peer_role_bn' => $this->roleBangla($peerRole),
                    'last_message' => $msg->body,
                    'last_message_at' => $msg->created_at?->format('d M, h:i A') ?? '',
                    'unread_count' => 0,
                ];
            }

            if (! $isMine && ! $msg->is_read) {
                $threadsMap[$peerId]['unread_count']++;
            }
        }

        return response()->json([
            'success' => true,
            'threads' => array_values($threadsMap),
        ]);
    }

    /**
     * Get full two-way message history with a specific peer user and mark incoming messages read.
     */
    public function chatMessages(Request $request, int $peerUserId): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত ব্যবহারকারী।'], 401);
        }

        $peer = User::where('institution_id', $user->institution_id)->find($peerUserId);
        if (! $peer) {
            return response()->json([
                'success' => false,
                'message' => 'প্রাপক ব্যবহারকারী আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
            ], 403);
        }

        InAppMessage::where('institution_id', $user->institution_id)
            ->where('sender_user_id', $peer->id)
            ->where('receiver_user_id', $user->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        $messages = InAppMessage::where('institution_id', $user->institution_id)
            ->where(function ($q) use ($user, $peer) {
                $q->where(function ($a) use ($user, $peer) {
                    $a->where('sender_user_id', $user->id)->where('receiver_user_id', $peer->id);
                })->orWhere(function ($b) use ($user, $peer) {
                    $b->where('sender_user_id', $peer->id)->where('receiver_user_id', $user->id);
                });
            })
            ->orderBy('id')
            ->take(150)
            ->get()
            ->map(fn (InAppMessage $m) => [
                'id' => $m->id,
                'sender_user_id' => $m->sender_user_id,
                'receiver_user_id' => $m->receiver_user_id,
                'sender_name' => $m->sender_name,
                'sender_role' => $m->sender_role,
                'subject' => $m->subject,
                'body' => $m->body,
                'is_mine' => $m->sender_user_id === $user->id,
                'is_read' => (bool) $m->is_read,
                'created_at' => $m->created_at?->toIso8601String(),
                'time_label' => $m->created_at?->format('h:i A • d M') ?? '',
            ])
            ->values();

        return response()->json([
            'success' => true,
            'peer' => [
                'user_id' => $peer->id,
                'name' => $peer->name,
                'role' => $peer->role,
                'role_bn' => $this->roleBangla($peer->role),
            ],
            'messages' => $messages,
        ]);
    }

    /**
     * Send an in-app message or reply and immediately trigger real-time push delivery.
     */
    public function sendChatMessage(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত ব্যবহারকারী।'], 401);
        }

        $validated = $request->validate([
            'receiver_user_id' => ['required', 'integer', 'exists:users,id'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        if ((int) $validated['receiver_user_id'] === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'নিজেকে বার্তা পাঠানো যাবে না।',
            ], 422);
        }

        $receiver = User::where('institution_id', $user->institution_id)
            ->find($validated['receiver_user_id']);

        if (! $receiver) {
            return response()->json([
                'success' => false,
                'message' => 'প্রাপক আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
            ], 403);
        }

        $bodyText = trim((string) $validated['body']);

        // 173: Prevent duplicate chat message send within 15 seconds
        $recentDuplicate = InAppMessage::where('institution_id', $user->institution_id)
            ->where('sender_user_id', $user->id)
            ->where('receiver_user_id', $receiver->id)
            ->where('body', $bodyText)
            ->where('created_at', '>=', now()->subSeconds(15))
            ->exists();

        if ($recentDuplicate) {
            return response()->json([
                'success' => false,
                'error_code' => 'duplicate_message',
                'message' => 'একই বার্তা একটু আগেই পাঠানো হয়েছে। ডুপ্লিকেট বার্তা প্রতিরোধ করা হয়েছে।',
            ], 409);
        }

        $senderDisplay = $this->resolveDisplayName($user);
        $receiverDisplay = $this->resolveDisplayName($receiver);

        $msg = InAppMessage::create([
            'institution_id' => $user->institution_id,
            'sender_user_id' => $user->id,
            'receiver_user_id' => $receiver->id,
            'sender_name' => $senderDisplay,
            'sender_role' => $user->role,
            'receiver_name' => $receiverDisplay,
            'receiver_role' => $receiver->role,
            'subject' => $validated['subject'] ?? null,
            'body' => $bodyText,
            'is_read' => false,
        ]);

        // Trigger real-time push notification (Custom In-App + FCM if configured)
        NotificationService::dispatchToUserIds(
            institutionId: (int) $user->institution_id,
            userIds: [$receiver->id],
            title: "নতুন বার্তা: {$senderDisplay}",
            body: mb_strimwidth($bodyText, 0, 140, '...'),
            type: 'chat_message',
            data: [
                'message_id' => $msg->id,
                'sender_user_id' => $user->id,
                'sender_name' => $senderDisplay,
                'sender_role' => $user->role,
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'বার্তা সফলভাবে পাঠানো হয়েছে।',
            'server_timestamp' => $msg->created_at?->toIso8601String() ?? now()->toIso8601String(),
            'chat_message' => [
                'id' => $msg->id,
                'sender_user_id' => $msg->sender_user_id,
                'receiver_user_id' => $msg->receiver_user_id,
                'sender_name' => $msg->sender_name,
                'sender_role' => $msg->sender_role,
                'body' => $msg->body,
                'is_mine' => true,
                'is_read' => false,
                'created_at' => $msg->created_at?->toIso8601String(),
                'time_label' => $msg->created_at?->format('h:i A • d M') ?? '',
            ],
        ]);
    }

    protected function resolveDisplayName(User $user): string
    {
        if ($user->role === 'teacher') {
            $t = Teacher::where('user_id', $user->id)->first(['name']);
            if ($t) {
                return $t->name;
            }
        } elseif ($user->role === 'student') {
            $s = Student::where('user_id', $user->id)->first(['name']);
            if ($s) {
                return $s->name;
            }
        }

        return $user->name;
    }

    protected function roleBangla(string $role): string
    {
        return match ($role) {
            'teacher' => 'শিক্ষক',
            'student' => 'শিক্ষার্থী',
            'institution_admin' => 'প্রতিষ্ঠান অ্যাডমিন',
            'guardian' => 'অভিভাবক',
            default => $role,
        };
    }
}
