<?php

namespace App\Http\Middleware;

use App\Models\GuardianStudent;
use App\Models\Student;
use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiRole
{
    /**
     * Strictly enforce that the authenticated Sanctum user matches the required API role
     * and cannot tamper with another student's or unlinked child's ID.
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

        // Defense-in-depth: block any Student ID tampering on student API routes
        if ($user->role === 'student') {
            if ($user->must_change_password
                && ! $request->is('api/student/change-password')
                && ! $request->is('api/student/logout')) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'password_change_required',
                    'must_change_password' => true,
                    'message' => 'প্রথমবার লগইনের পর নিরাপত্তা নিশ্চিত করতে আপনার অস্থায়ী পাসওয়ার্ড পরিবর্তন করা বাধ্যতামূলক।',
                ], 403);
            }

            $requestedStudentId = $request->query('student_id') ?? $request->input('student_id');
            if ($requestedStudentId !== null && $requestedStudentId !== '' && is_numeric($requestedStudentId)) {
                $ownStudentId = Student::where('user_id', $user->id)->value('id');
                if ($ownStudentId && (int) $requestedStudentId !== (int) $ownStudentId) {
                    ActivityLogger::record(
                        'security',
                        'security.student_id_tampering_blocked',
                        'অন্য শিক্ষার্থীর ID দিয়ে API অ্যাক্সেসের চেষ্টা ব্লক করা হয়েছে।',
                        $user,
                        $user->institution_id,
                        [
                            'own_student_id' => $ownStudentId,
                            'requested_student_id' => (int) $requestedStudentId,
                            'path' => $request->path(),
                            'ip' => $request->ip(),
                        ],
                        'danger',
                        $user
                    );

                    return response()->json([
                        'success' => false,
                        'error_code' => 'forbidden_student_id',
                        'message' => 'অন্য শিক্ষার্থীর তথ্য দেখার অনুমতি নেই।',
                    ], 403);
                }
            }
        }

        // Defense-in-depth: enforce Guardian ownership on every /children/{studentId}/* route
        if ($user->role === 'guardian') {
            $routeStudentId = $request->route('studentId');
            if ($routeStudentId !== null && is_numeric($routeStudentId)) {
                $isAuthorizedChild = GuardianStudent::where('guardian_user_id', $user->id)
                    ->where('student_id', (int) $routeStudentId)
                    ->where('status', 'approved')
                    ->exists();

                if (! $isAuthorizedChild) {
                    ActivityLogger::record(
                        'security',
                        'security.guardian_unauthorized_child_blocked',
                        'অভিভাবক কর্তৃক অননুমোদিত শিক্ষার্থীর তথ্য অ্যাক্সেসের চেষ্টা ব্লক করা হয়েছে।',
                        $user,
                        $user->institution_id,
                        [
                            'guardian_user_id' => $user->id,
                            'requested_student_id' => (int) $routeStudentId,
                            'path' => $request->path(),
                            'ip' => $request->ip(),
                        ],
                        'danger',
                        $user
                    );

                    return response()->json([
                        'success' => false,
                        'error_code' => 'forbidden_guardian_child',
                        'message' => 'এই শিক্ষার্থীর তথ্য দেখার অনুমতি আপনার অভিভাবক অ্যাকাউন্টে নেই।',
                    ], 403);
                }
            }
        }

        return $next($request);
    }
}
