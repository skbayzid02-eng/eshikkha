<?php

namespace App\Http\Middleware;

use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdminAccess
{
    /**
     * Strictly block guest (unauthenticated) users, non-platform-admin roles
     * (institution admins, teachers, students, guardians), disabled accounts,
     * and staff lacking the required granular permission from Super Admin routes.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        $user = $request->user();

        if (! $user) {
            ActivityLogger::record(
                'security',
                'security.guest_access_blocked',
                'অননুমোদিত গেস্ট ব্যবহারকারী Super Admin রুটে ('.$request->path().') প্রবেশের চেষ্টা করেছে।',
                null,
                null,
                [
                    'path' => $request->path(),
                    'method' => $request->method(),
                    'ip' => $request->ip(),
                ],
                'warning'
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Super Admin প্যানেলে প্রবেশের জন্য লগইন বাধ্যতামূলক।',
                ], 401);
            }

            return redirect()
                ->guest(route('super-admin.login'))
                ->withErrors([
                    'email' => 'Super Admin প্যানেলে প্রবেশ করতে আপনার অনুমোদিত অ্যাকাউন্ট দিয়ে লগইন করুন।',
                ]);
        }

        if (! $user->isPlatformAdmin()) {
            ActivityLogger::record(
                'security',
                'security.unauthorized_role_blocked',
                "{$user->name} ({$user->role}) অননুমোদিতভাবে Super Admin রুটে (".$request->path().') প্রবেশের চেষ্টা করেছে।',
                $user,
                $user->institution_id,
                [
                    'path' => $request->path(),
                    'role' => $user->role,
                ],
                'danger',
                $user
            );

            abort(403, 'শুধুমাত্র সুপার অ্যাডমিন এই প্যানেলে প্রবেশ করতে পারবেন।');
        }

        if (! $user->isActiveAccount()) {
            ActivityLogger::record(
                'security',
                'security.disabled_account_blocked',
                "নিষ্ক্রিয় অ্যাডমিন অ্যাকাউন্ট {$user->email} Super Admin প্যানেলে প্রবেশের চেষ্টা করেছে।",
                $user,
                null,
                ['path' => $request->path()],
                'warning',
                $user
            );

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(403, 'আপনার অ্যাডমিন অ্যাকাউন্টটি বর্তমানে বন্ধ (Disabled) রয়েছে। সুপার অ্যাডমিনের সাথে যোগাযোগ করুন।');
        }

        if ($permission !== null && ! $user->hasAdminPermission($permission)) {
            ActivityLogger::record(
                'security',
                'security.permission_denied',
                "{$user->name} ({$user->email}) অনুমতিবিহীন অংশ '{$permission}' (".$request->path().') অ্যাক্সেসের চেষ্টা করেছে।',
                $user,
                null,
                [
                    'required_permission' => $permission,
                    'path' => $request->path(),
                ],
                'warning',
                $user
            );

            abort(403, 'এই অংশে কাজ করার অনুমতি আপনার অ্যাকাউন্টে দেওয়া হয়নি।');
        }

        return $next($request);
    }
}
