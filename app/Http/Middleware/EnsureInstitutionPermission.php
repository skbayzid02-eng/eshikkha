<?php

namespace App\Http\Middleware;

use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstitutionPermission
{
    /**
     * Enforce granular Institution Role permissions on the server side.
     *
     * Accepts one or more permission keys (any-of). Users lacking every listed
     * permission receive a 403 response, regardless of what the sidebar shows.
     *
     * Usage: ->middleware('institution.permission:manage_students')
     *        ->middleware('institution.permission:manage_fees_accounts,manage_payroll')
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'এই কার্যক্রমের জন্য লগইন প্রয়োজন।');
        }

        foreach ($permissions as $permission) {
            if ($user->hasInstitutionPermission($permission)) {
                return $next($request);
            }
        }

        ActivityLogger::record(
            'security',
            'institution.permission_denied',
            "'{$user->name}' অনুমতি ছাড়া প্রতিষ্ঠান প্যানেলের ({$request->path()}) রুটে প্রবেশের চেষ্টা করেছে।",
            $user,
            $user->institution_id,
            [
                'required_permissions' => $permissions,
                'path' => $request->path(),
                'method' => $request->method(),
                'ip' => $request->ip(),
            ],
            'warning'
        );

        abort(403, 'এই মডিউল ব্যবহারের অনুমতি আপনার রোলে নেই। প্রয়োজনে প্রতিষ্ঠান প্রধানের সাথে যোগাযোগ করুন।');
    }
}
