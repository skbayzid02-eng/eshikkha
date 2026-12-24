<?php

namespace App\Http\Middleware;

use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiRole
{
    /**
     * Strictly enforce that the authenticated Sanctum user matches the required API role.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'লগইন টোকেন পাওয়া যায়নি। পুনরায় লগইন করুন।',
            ], 401);
        }

        if (! empty($roles) && ! in_array($user->role, $roles, true)) {
            ActivityLogger::record(
                'security',
                'security.api_cross_role_blocked',
                "অননুমোদিত রোল ({$user->role}) API রুট (".$request->path().') অ্যাক্সেসের চেষ্টা করায় ব্লক করা হয়েছে।',
                $user,
                $user->institution_id,
                [
                    'user_role' => $user->role,
                    'required_roles' => $roles,
                    'path' => $request->path(),
                    'ip' => $request->ip(),
                ],
                'danger',
                $user
            );

            return response()->json([
                'success' => false,
                'message' => 'এই API রিসোর্স ব্যবহার করার অনুমতি আপনার অ্যাকাউন্টে নেই।',
            ], 403);
        }

        return $next($request);
    }
}
