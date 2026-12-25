<?php

namespace App\Services;

use App\Models\GuardianStudent;
use App\Models\PushNotification;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * Check whether Firebase Cloud Messaging credentials are configured.
     */
    public static function isFcmConfigured(): bool
    {
        $serverKey = config('services.fcm.server_key');
        $projectId = config('services.fcm.project_id');
        $accessToken = config('services.fcm.access_token');

        return (! empty($serverKey)) || (! empty($projectId) && ! empty($accessToken));
    }

    /**
     * Send a push notification to a list of user IDs (stores in DB for real-time custom push
     * delivery AND dispatches to FCM for any registered device tokens when configured).
     *
     * @param  iterable<int>  $userIds
     * @param  array<string, mixed>  $data
     * @return array{recipient_count: int, fcm_sent_count: int, delivery_channel: string}
     */
    public static function dispatchToUserIds(
        int $institutionId,
        iterable $userIds,
        string $title,
        string $body,
        string $type = 'general',
        array $data = [],
        ?int $pushCampaignId = null,
        ?string $deepLinkScreen = null,
    ): array {
        $uniqueIds = collect($userIds)
            ->filter(fn ($id) => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($pushCampaignId !== null && $uniqueIds->isNotEmpty()) {
            $alreadySentIds = PushNotification::where('push_campaign_id', $pushCampaignId)
                ->whereIn('user_id', $uniqueIds)
                ->pluck('user_id')
                ->all();
            $uniqueIds = $uniqueIds->reject(fn ($id) => in_array($id, $alreadySentIds, true))->values();
        }

        if ($uniqueIds->isEmpty()) {
            return [
                'recipient_count' => 0,
                'fcm_sent_count' => 0,
                'delivery_channel' => self::isFcmConfigured() ? 'fcm+in_app' : 'custom_in_app',
            ];
        }

        $now = now();
        $rows = [];
        foreach ($uniqueIds as $uid) {
            $rows[] = [
                'institution_id' => $institutionId,
                'push_campaign_id' => $pushCampaignId,
                'user_id' => $uid,
                'title' => $title,
                'body' => $body,
                'type' => $type,
                'deep_link_screen' => $deepLinkScreen,
                'delivery_status' => 'delivered',
                'retry_count' => 0,
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'is_read' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        PushNotification::insert($rows);

        $fcmSent = self::dispatchFcmForUserIds($uniqueIds->all(), $title, $body, $type, $data);

        return [
            'recipient_count' => $uniqueIds->count(),
            'fcm_sent_count' => $fcmSent,
            'delivery_channel' => self::isFcmConfigured() ? 'fcm+in_app' : 'custom_in_app',
        ];
    }

    /**
     * Send a notification to a specific student and automatically to their linked guardians.
     *
     * @param  array<string, mixed>  $data
     */
    public static function notifyStudent(Student $student, string $title, string $body, string $type, array $data = []): void
    {
        if ($student->user_id) {
            self::dispatchToUserIds(
                (int) $student->institution_id,
                [(int) $student->user_id],
                $title,
                $body,
                $type,
                $data
            );
        }

        $guardianLinks = GuardianStudent::where('student_id', $student->id)
            ->where('status', 'approved')
            ->pluck('guardian_user_id');

        if ($guardianLinks->isNotEmpty()) {
            self::dispatchToUserIds(
                (int) $student->institution_id,
                $guardianLinks->all(),
                $title,
                "({$student->name}) ".$body,
                $type,
                array_merge($data, ['student_id' => $student->id, 'student_name' => $student->name])
            );
        }
    }

    /**
     * Send notification to a specific teacher's user account if linked.
     *
     * @param  array<string, mixed>  $data
     */
    public static function notifyTeacher(Teacher $teacher, string $title, string $body, string $type, array $data = []): void
    {
        if (! $teacher->user_id) {
            return;
        }

        self::dispatchToUserIds(
            (int) $teacher->institution_id,
            [(int) $teacher->user_id],
            $title,
            $body,
            $type,
            array_merge($data, [
                'teacher_id' => $teacher->id,
                'teacher_name' => $teacher->name,
            ])
        );
    }

    /**
     * Send notification to a specific user (e.g. guardian, teacher, student, admin).
     *
     * @param  array<string, mixed>  $data
     */
    public static function notifyUser(User $user, string $title, string $body, string $type, array $data = []): void
    {
        self::dispatchToUserIds(
            (int) ($user->institution_id ?? 1),
            [$user->id],
            $title,
            $body,
            $type,
            $data
        );
    }

    /**
     * Dispatch push payloads via Firebase Cloud Messaging (HTTP v1 or Legacy Server Key)
     * when credentials are present in config/services.php.
     *
     * @param  array<int, int>  $userIds
     * @param  array<string, mixed>  $data
     */
    protected static function dispatchFcmForUserIds(
        array $userIds,
        string $title,
        string $body,
        string $type,
        array $data = [],
    ): int {
        if (! self::isFcmConfigured() || empty($userIds)) {
            return 0;
        }

        $tokens = UserDeviceToken::whereIn('user_id', $userIds)
            ->pluck('device_token')
            ->filter(fn ($t) => is_string($t) && $t !== '' && ! str_starts_with($t, 'web-local-'))
            ->unique()
            ->values()
            ->all();

        if (empty($tokens)) {
            return 0;
        }

        $projectId = config('services.fcm.project_id');
        $accessToken = config('services.fcm.access_token');
        $serverKey = config('services.fcm.server_key');
        $sent = 0;

        $stringData = [];
        foreach (array_merge($data, ['type' => $type]) as $k => $v) {
            $stringData[(string) $k] = is_scalar($v) ? (string) $v : (string) json_encode($v);
        }

        try {
            if (! empty($projectId) && ! empty($accessToken)) {
                $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
                foreach ($tokens as $token) {
                    $response = Http::timeout(4)
                        ->withToken((string) $accessToken)
                        ->post($url, [
                            'message' => [
                                'token' => $token,
                                'notification' => [
                                    'title' => $title,
                                    'body' => $body,
                                ],
                                'data' => $stringData,
                            ],
                        ]);
                    if ($response->successful()) {
                        $sent++;
                    }
                }
            } elseif (! empty($serverKey)) {
                $endpoint = (string) config('services.fcm.endpoint', 'https://fcm.googleapis.com/fcm/send');
                foreach (array_chunk($tokens, 500) as $chunk) {
                    $response = Http::timeout(4)
                        ->withHeaders([
                            'Authorization' => 'key='.$serverKey,
                            'Content-Type' => 'application/json',
                        ])
                        ->post($endpoint, [
                            'registration_ids' => $chunk,
                            'notification' => [
                                'title' => $title,
                                'body' => $body,
                            ],
                            'data' => $stringData,
                        ]);
                    if ($response->successful()) {
                        $sent += count($chunk);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('FCM push dispatch skipped due to transport error', [
                'error' => $e->getMessage(),
            ]);
        }

        return $sent;
    }
}
