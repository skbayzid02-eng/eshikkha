<?php

namespace App\Http\Middleware;

use App\Models\Institution;
use App\Models\InstitutionAccessSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstitutionPortalAccess
{
    /**
     * Block unauthenticated or unapproved access to the Institution Admin Panel.
     * Platform Admins enter in strict Read-Only Observation Mode by default; any
     * write/mutation request requires an active, non-expired Special Write Access
     * session AND the separate 'special_institution_access' permission.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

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
        } else {
            $institution = $user->institution_id ? Institution::find($user->institution_id) : null;

            if (! $institution || $institution->status !== 'active' || ! $institution->portal_token) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()
                    ->route('manage.login')
                    ->withErrors([
                        'school_code' => 'এই শিক্ষা প্রতিষ্ঠানের প্যানেল এখনো সুপার অ্যাডমিন কর্তৃক সক্রিয় করা হয়নি অথবা সাময়িকভাবে স্থগিত রয়েছে।',
                    ]);
            }

            session(['active_institution_id' => $institution->id]);
        }

        return $next($request);
    }
}
