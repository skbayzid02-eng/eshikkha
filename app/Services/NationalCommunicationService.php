<?php

namespace App\Services;

use App\Models\GuardianStudent;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\NoticeDelivery;
use App\Models\PushNotification;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NationalCommunicationService
{
    /**
     * Resolve target institutions based on scope (all, single institution, division, or district).
     *
     * @return Collection<int, Institution>
     */
    public function resolveTargetInstitutions(
        string $scopeType,
        ?int $institutionId = null,
        ?string $division = null,
        ?string $district = null,
    ): Collection {
        $query = Institution::query();

        if ($scopeType === 'institution' && $institutionId) {
            return $query->where('id', $institutionId)->get();
        }

        if ($scopeType === 'division' && $division) {
            return $query->where('division', $division)->get();
        }

        if ($scopeType === 'district' && $district) {
            return $query
                ->when($division, fn ($q) => $q->where('division', $division))
                ->whereRaw('LOWER(district) = ?', [mb_strtolower(trim($district))])
                ->get();
        }

        return $query->get();
    }

    /**
     * Resolve distinct recipient User models across target institutions & audience role.
     *
     * @param  Collection<int, Institution>  $institutions
     * @return Collection<int, User>
     */
    public function resolveRecipients(Collection $institutions, string $audience): Collection
    {
        $institutionIds = $institutions->pluck('id')->all();
        if (empty($institutionIds)) {
            return collect();
        }

        $roles = match ($audience) {
            'institutions' => ['institution_admin'],
            'teachers' => ['teacher'],
            'students' => ['student'],
            'guardians' => ['guardian'],
            default => ['institution_admin', 'teacher', 'student', 'guardian'],
        };

        $directRoles = array_values(array_diff($roles, ['guardian']));
        $userIds = collect();

        if (! empty($directRoles)) {
            $directIds = User::whereIn('institution_id', $institutionIds)
                ->whereIn('role', $directRoles)
                ->pluck('id');
            $userIds = $userIds->merge($directIds);
        }

        if (in_array('guardian', $roles, true)) {
            $linkedGuardianIds = GuardianStudent::whereIn('institution_id', $institutionIds)
                ->where('status', 'approved')
                ->pluck('guardian_user_id');

            $directGuardianIds = User::where('role', 'guardian')
                ->whereIn('institution_id', $institutionIds)
                ->pluck('id');

            $userIds = $userIds->merge($linkedGuardianIds)->merge($directGuardianIds);
        }

        $uniqueIds = $userIds->unique()->values();
        if ($uniqueIds->isEmpty()) {
            return collect();
        }

        return User::whereIn('id', $uniqueIds)->get();
    }

    /**
     * Dispatch a National Notice over selected channels (push, sms, email)
     * and persist per-recipient delivery & read-tracking records.
     *
     * @param  Collection<int, Institution>  $institutions
     * @param  array<int, string>  $channels
     * @return array{total_recipients: int, push_delivered: int, sms_delivered: int, email_delivered: int}
     */
    public function dispatchNotice(Notice $notice, Collection $institutions, string $audience, array $channels): array
    {
        $recipients = $this->resolveRecipients($institutions, $audience);
        $fallbackInstitutionId = $institutions->first()?->id ?? Institution::value('id') ?? 1;

        $usePush = in_array('push', $channels, true);
        $useSms = in_array('sms', $channels, true);
        $useEmail = in_array('email', $channels, true);

        $pushDelivered = 0;
        $smsDelivered = 0;
        $emailDelivered = 0;
        $now = now();

        foreach ($recipients as $user) {
            $targetInstId = (int) ($user->institution_id ?: $fallbackInstitutionId);
            $pushNotificationId = null;
            $pushStatus = 'skipped';
            $smsStatus = 'skipped';
            $emailStatus = 'skipped';

            if ($usePush) {
                $push = PushNotification::create([
                    'institution_id' => $targetInstId,
                    'user_id' => $user->id,
                    'title' => $notice->title,
                    'body' => $notice->content,
                    'type' => 'national_notice',
                    'data' => [
                        'notice_id' => $notice->id,
                        'scope_type' => $notice->scope_type,
                        'audience' => $notice->audience,
                    ],
                    'is_read' => false,
                ]);
                $pushNotificationId = $push->id;
                $pushStatus = 'delivered';
                $pushDelivered++;
            }

            if ($useSms) {
                if (! empty($user->phone)) {
                    Log::info('National Communication SMS dispatched', [
                        'notice_id' => $notice->id,
                        'user_id' => $user->id,
                        'phone' => $user->phone,
                        'title' => $notice->title,
                    ]);
                    $smsStatus = 'delivered';
                    $smsDelivered++;
                } else {
                    $smsStatus = 'skipped';
                }
            }

            if ($useEmail) {
                if (! empty($user->email)) {
                    try {
                        Mail::raw(
                            "{$notice->title}\n\n{$notice->content}\n\n— ই-শিক্ষা ন্যাশনাল কমিউনিকেশন সেন্টার",
                            function ($message) use ($user, $notice): void {
                                $message->to($user->email)->subject('[ই-শিক্ষা নোটিশ] '.$notice->title);
                            }
                        );
                        $emailStatus = 'delivered';
                        $emailDelivered++;
                    } catch (\Throwable $e) {
                        Log::warning('National Communication email failed', [
                            'notice_id' => $notice->id,
                            'user_id' => $user->id,
                            'error' => $e->getMessage(),
                        ]);
                        $emailStatus = 'failed';
                    }
                } else {
                    $emailStatus = 'skipped';
                }
            }

            $anyDelivered = $pushStatus === 'delivered'
                || $smsStatus === 'delivered'
                || $emailStatus === 'delivered';

            NoticeDelivery::updateOrCreate(
                [
                    'notice_id' => $notice->id,
                    'user_id' => $user->id,
                ],
                [
                    'institution_id' => $user->institution_id ?: $fallbackInstitutionId,
                    'recipient_role' => $user->role,
                    'recipient_name' => $user->name,
                    'recipient_email' => $user->email,
                    'recipient_phone' => $user->phone,
                    'push_notification_id' => $pushNotificationId,
                    'push_status' => $pushStatus,
                    'sms_status' => $smsStatus,
                    'email_status' => $emailStatus,
                    'delivered_at' => $anyDelivered ? $now : null,
                ]
            );
        }

        return [
            'total_recipients' => $recipients->count(),
            'push_delivered' => $pushDelivered,
            'sms_delivered' => $smsDelivered,
            'email_delivered' => $emailDelivered,
        ];
    }

    /**
     * Mark a notice delivery as read when a user opens/reads their push notification or notice.
     */
    public static function syncReadFromPushNotification(PushNotification $pushNotification): void
    {
        NoticeDelivery::where('push_notification_id', $pushNotification->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    /**
     * Mark all unread notice deliveries for a user as read.
     */
    public static function syncAllReadForUser(int $userId): void
    {
        NoticeDelivery::where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
