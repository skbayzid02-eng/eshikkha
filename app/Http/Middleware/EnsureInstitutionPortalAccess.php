<?php

namespace App\Http\Middleware;

use App\Models\Institution;
use App\Models\InstitutionAccessSession;
use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstitutionPortalAccess
{
    /**
     * Block unauthenticated or unapproved access to the Institution Admin Panel.
     * Platform Admins enter in strict Read-Only Observation Mode by default; any
     * write/mutation request requires an active, non-expired Special Write Access
     * session scoped to the currently selected institution AND the separate
     * 'special_institution_access' permission.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->exists) {
            $user->refresh();
            $user->unsetRelation('institutionRole');
        }

        if (! $user || (! $user->isPlatformAdmin() && ! in_array($user->role, ['institution_admin', 'teacher'], true))) {
            return redirect()
                ->route('manage.login')
                ->withErrors([
                    'school_code' => 'প্রতিষ্ঠান প্যানেল ব্যবহার করতে সুপার অ্যাডমিন প্রদত্ত লিংক, স্কুল কোড, ইমেইল ও পাসওয়ার্ড দিয়ে লগইন করুন।',
                ]);
        }

        if ($user->isPlatformAdmin()) {
            if (! $user->isActiveAccount() || ! $user->hasAdminPermission('inspect_portals')) {
                abort(403, 'প্রতিষ্ঠান প্যানেল পরিদর্শনের অনুমতি আপনার অ্যাকাউন্টে নেই।');
            }

            $accessSession = null;
            $sessionId = session('super_admin_access_session_id');

            if ($sessionId) {
                $accessSession = InstitutionAccessSession::find($sessionId);
            }

            if ($accessSession && $accessSession->status === 'revoked') {
                session()->forget(['super_admin_access_session_id', 'super_admin_inspecting', 'active_institution_id']);
                abort(403, 'এই প্রতিষ্ঠান প্যানেল অ্যাক্সেস সেশনটি বাতিল (Revoked) করা হয়েছে।');
            }

            if ($accessSession && $accessSession->status === 'active' && $accessSession->isExpired()) {
                $accessSession->update(['status' => 'expired']);
                $accessSession->refresh();
            }

            view()->share('superAdminAccessSession', $accessSession);

            // Strictly enforce Read-Only Observation Mode for any non-safe HTTP method (POST/PUT/PATCH/DELETE)
            if (! $request->isMethodSafe()) {
                $activeInstitutionId = session('active_institution_id');
                $isMatchingActor = $accessSession && (int) $accessSession->actor_id === (int) $user->id;
                $isMatchingInstitution = $accessSession
                    && $activeInstitutionId !== null
                    && (int) $accessSession->institution_id === (int) $activeInstitutionId;
                $canWrite = $isMatchingActor
                    && $isMatchingInstitution
                    && $accessSession->allowsWrite()
                    && $user->hasAdminPermission('special_institution_access');

                if (! $canWrite) {
                    $blockReason = match (true) {
                        ! $accessSession => 'no_access_session',
                        ! $isMatchingActor => 'actor_mismatch',
                        ! $isMatchingInstitution => 'institution_id_mismatch',
                        $accessSession->status === 'expired' || $accessSession->isExpired() => 'session_expired',
                        $accessSession->access_mode !== 'special_write' => 'read_only_mode',
                        ! $user->hasAdminPermission('special_institution_access') => 'missing_special_permission',
                        default => 'inactive_session',
                    };

                    ActivityLogger::record(
                        'security',
                        'institution.write_blocked',
                        "{$user->name} পর্যবেক্ষণ মোডে (Read-Only) বা অবৈধ সেশনে ({$request->method()} {$request->path()}) পরিবর্তনের চেষ্টা করেছেন — ব্লক করা হয়েছে।",
                        $accessSession,
                        $activeInstitutionId ? (int) $activeInstitutionId : $accessSession?->institution_id,
                        [
                            'block_reason' => $blockReason,
                            'access_session_id' => $accessSession?->id,
                            'access_mode' => $accessSession?->access_mode,
                            'session_institution_id' => $accessSession?->institution_id,
                            'active_institution_id' => $activeInstitutionId,
                            'method' => $request->method(),
                            'path' => $request->path(),
                            'route' => $request->route()?->getName(),
                            'ip' => $request->ip(),
                        ],
                        'warning',
                        $user
                    );

                    abort(403, 'পর্যবেক্ষণ মোডে (Read-Only) কোনো পরিবর্তন অনুমোদিত নয়। পরিবর্তনের জন্য এই প্রতিষ্ঠানের জন্য সক্রিয় ও মেয়াদযুক্ত Special Write Access প্রয়োজন।');
                }

                $response = $next($request);

                ActivityLogger::record(
                    'security',
                    'institution.special_write_action',
                    "{$user->name} বিশেষ পরিবর্তন অ্যাক্সেসে (সেশন #{$accessSession->id}) {$request->method()} {$request->path()} সম্পন্ন করেছেন।",
                    $accessSession,
                    (int) $activeInstitutionId,
                    [
                        'access_session_id' => $accessSession->id,
                        'reason' => $accessSession->reason,
                        'method' => $request->method(),
                        'path' => $request->path(),
                        'route' => $request->route()?->getName(),
                        'status_code' => $response->getStatusCode(),
                        'ip' => $request->ip(),
                    ],
                    'warning',
                    $user
                );

                return $response;
            }
        } else {
            if (! $user->isActiveAccount()) {
                $this->invalidateUserSession($request, $user->id);

                return redirect()
                    ->route('manage.login')
                    ->withErrors([
                        'email' => 'আপনার অ্যাকাউন্টটি নিষ্ক্রিয় করা হয়েছে। প্রতিষ্ঠান প্রধানের সাথে যোগাযোগ করুন।',
                    ]);
            }

            $institution = $user->institution_id ? Institution::find($user->institution_id) : null;

            if (! $institution || $institution->status !== 'active' || ! $institution->portal_token) {
                $this->invalidateUserSession($request, $user->id);

                return redirect()
                    ->route('manage.login')
                    ->withErrors([
                        'school_code' => 'এই শিক্ষা প্রতিষ্ঠানের প্যানেল এখনো সুপার অ্যাডমিন কর্তৃক সক্রিয় করা হয়নি অথবা সাময়িকভাবে স্থগিত রয়েছে।',
                    ]);
            }

            // Detect role or permission changes and flush stale permission cache in session/cache
            $role = $user->institution_role_id ? $user->institutionRole : null;
            $permissionSignature = hash('sha256', json_encode([
                'role' => $user->role,
                'institution_role_id' => $user->institution_role_id,
                'role_active' => $role?->is_active,
                'permissions' => $role?->permissions,
                'role_updated_at' => $role?->updated_at?->getTimestamp(),
            ]));

            $previousSignature = $request->session()->get('institution_permission_signature');
            if ($previousSignature !== null && $previousSignature !== $permissionSignature) {
                Cache::forget("institution_user_permissions:{$user->id}");
                $request->session()->forget(['institution_permissions_cache', 'institution_role_permissions']);
                $request->session()->migrate(true);
            }
            $request->session()->put('institution_permission_signature', $permissionSignature);

            if (! $user->hasAnyInstitutionPermission()) {
                abort(403, 'আপনার রোলে প্রতিষ্ঠান প্যানেল ব্যবহারের কোনো সক্রিয় অনুমতি নেই। প্রতিষ্ঠান প্রধানের সাথে যোগাযোগ করুন।');
            }

            session(['active_institution_id' => $institution->id]);
        }

        return $next($request);
    }

    /**
     * Log the user out, invalidate the current session, and purge stored DB sessions.
     */
    protected function invalidateUserSession(Request $request, int $userId): void
    {
        Cache::forget("institution_user_permissions:{$userId}");
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $userId)->delete();
        }
    }
}
