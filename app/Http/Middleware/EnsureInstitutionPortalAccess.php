<?php

namespace App\Http\Middleware;

use App\Models\Institution;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstitutionPortalAccess
{
    /**
     * Block unauthenticated or unapproved access to the Institution Admin Panel.
     * Institutions can only run their panel after logging in through the Super Admin
     * provisioned link and credentials while their institution status is active.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, ['super_admin', 'institution_admin', 'teacher'], true)) {
            return redirect()
                ->route('manage.login')
                ->withErrors([
                    'school_code' => 'প্রতিষ্ঠান প্যানেল ব্যবহার করতে সুপার অ্যাডমিন প্রদত্ত লিংক, স্কুল কোড, ইমেইল ও পাসওয়ার্ড দিয়ে লগইন করুন।',
                ]);
        }

        if ($user->role !== 'super_admin') {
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
