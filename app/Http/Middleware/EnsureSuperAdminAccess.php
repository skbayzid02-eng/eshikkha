<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdminAccess
{
    /**
     * Strictly block authenticated non-super-admin users (institution admins,
     * teachers, students, guardians) from ever entering the Super Admin Panel.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->role !== 'super_admin') {
            abort(403, 'শুধুমাত্র সুপার অ্যাডমিন এই প্যানেলে প্রবেশ করতে পারবেন।');
        }

        return $next($request);
    }
}
