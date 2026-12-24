<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicClass;
use App\Models\Attendance;
use App\Models\BellSchedule;
use App\Models\ClassAttendance;
use App\Models\ClassReport;
use App\Models\ClassRoutine;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Fee;
use App\Models\GateAttendance;
use App\Models\GuardianStudent;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\SchoolCalendarEvent;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeePayment;
use App\Models\StudentLeave;
use App\Models\StudentMessage;
use App\Models\Subject;
use App\Models\SyllabusChapter;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\TeacherMessage;
use App\Models\TeacherPayroll;
use App\Models\TeachingMaterial;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\QrTokenService;
use App\Services\StudentFeeLedgerService;
use App\Services\TeacherAcademicInsightsService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TeacherApiController extends Controller
{
    /**
     * Resolve authenticated teacher context with strict role verification.
     *
     * @return array{user: User, teacher: ?Teacher, institution_id: ?int}|null
     */
    protected function resolveTeacherContext(Request $request): ?array
    {
        $user = $request->user();
        if (! $user || $user->role !== 'teacher') {
            return null;
        }

        $teacher = Teacher::where('user_id', $user->id)->first();
        if (! $teacher && $user->email) {
            $teacher = Teacher::where('institution_id', $user->institution_id)
                ->where('email', $user->email)
                ->first();
            if ($teacher && $teacher->user_id === null) {
                $teacher->update(['user_id' => $user->id]);
            }
        }

        $institutionId = $user->institution_id ?? $teacher?->institution_id;

        return [
            'user' => $user,
            'teacher' => $teacher,
            'institution_id' => $institutionId,
        ];
    }

    protected function unauthorizedRoleResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'শুধুমাত্র অনুমোদিত শিক্ষক অ্যাকাউন্ট দিয়ে এই সেবা ব্যবহার করা যাবে।',
        ], 403);
    }

    /**
     * Format teacher payload consistently across login, profile, and dashboard.
     *
     * @return array<string, mixed>
     */
    protected function formatTeacher(User $user, ?Teacher $teacher): array
    {
        $photoUrl = $teacher?->photo_url;
        if (! $photoUrl && $user->avatar) {
            $photoUrl = str_starts_with($user->avatar, 'http://') || str_starts_with($user->avatar, 'https://')
                ? $user->avatar
                : asset('storage/'.ltrim($user->avatar, '/'));
        }

        return [
            'id' => $teacher?->id,
            'user_id' => $user->id,
            'name' => $teacher?->name ?? $user->name,
            'employee_id' => $teacher?->employee_id ?? 'EMP-'.$user->id,
            'id_card_number' => $teacher?->id_card_number ?? $teacher?->employee_id ?? 'EMP-'.$user->id,
            'photo' => $photoUrl,
            'avatar' => $photoUrl,
            'can_edit_photo' => false,
            'photo_managed_by' => 'institution_admin',
            'designation' => $teacher?->designation ?? 'সহকারী শিক্ষক',
            'department' => $teacher?->department ?? 'সাধারণ বিভাগ',
            'phone' => $teacher?->phone ?? $user->phone,
            'email' => $teacher?->email ?? $user->email,
            'qualification' => $teacher?->qualification,
            'joining_date' => $teacher?->joining_date?->toDateString(),
            'status' => $teacher?->status ?? $user->status ?? 'active',
        ];
    }

    /**
     * Format institution payload consistently.
     *
     * @return array<string, mixed>|null
     */
    protected function formatInstitution(?User $user, ?Teacher $teacher): ?array
    {
        $institution = $user?->institution ?? $teacher?->institution;
        if (! $institution) {
            return null;
        }

        $logoUrl = null;
        if (! empty($institution->logo)) {
            $logoUrl = str_starts_with($institution->logo, 'http://') || str_starts_with($institution->logo, 'https://')
                ? $institution->logo
                : asset('storage/'.ltrim($institution->logo, '/'));
        }

        return [
            'id' => $institution->id,
            'name' => $institution->name,
            'code' => $institution->code,
            'eiin' => $institution->eiin,
            'type' => $institution->type,
            'logo' => $logoUrl,
            'address' => $institution->address,
            'phone' => $institution->phone,
            'has_hostel' => (bool) ($institution->has_hostel ?? false),
        ];
    }

    /**
     * Teacher Login supporting Email, Phone, or Employee ID.
     * Prevents unlinked legacy Teacher records from being claimed without an Admin-issued activation code.
     */
    public function login(Request $request): JsonResponse
    {
        $identifier = trim((string) ($request->input('identifier') ?? $request->input('email', '')));
        $password = (string) $request->input('password', '');
        $activationCode = trim((string) ($request->input('activation_code') ?? ''));

        if ($identifier === '' || $password === '') {
            return response()->json([
                'success' => false,
                'error_code' => 'validation_error',
                'message' => 'ইমেইল/আইডি এবং পাসওয়ার্ড উভয়ই প্রয়োজন।',
            ], 422);
        }

        if (mb_strlen($password) < 6) {
            return response()->json([
                'success' => false,
                'error_code' => 'validation_error',
                'message' => 'পাসওয়ার্ড সর্বনিম্ন ৬ অক্ষরের হতে হবে।',
            ], 422);
        }

        $user = User::where('role', 'teacher')
            ->where(function ($q) use ($identifier) {
                $q->where('email', $identifier)
                    ->orWhere('phone', $identifier);
            })
            ->first();

        $teacher = null;

        if (! $user) {
            $teacher = Teacher::where('employee_id', $identifier)
                ->orWhere('email', $identifier)
                ->orWhere('phone', $identifier)
                ->first();

            if ($teacher) {
                if ($teacher->status === 'inactive') {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'account_inactive',
                        'message' => 'আপনার শিক্ষক অ্যাকাউন্টটি নিষ্ক্রিয় রয়েছে। প্রতিষ্ঠানের অ্যাডমিনের সাথে যোগাযোগ করুন।',
                    ], 403);
                }

                if ($teacher->user_id) {
                    $candidate = User::find($teacher->user_id);
                    if ($candidate && $candidate->role === 'teacher') {
                        $user = $candidate;
                    }
                } else {
                    $existingByEmail = $teacher->email
                        ? User::where('email', $teacher->email)->where('role', 'teacher')->first()
                        : null;

                    if ($existingByEmail) {
                        $teacher->update(['user_id' => $existingByEmail->id]);
                        $user = $existingByEmail;
                    } else {
                        // SECURITY: Never allow claiming an unlinked teacher record with an arbitrary password.
                        // Require an Admin-issued one-time activation code stored in Cache.
                        $cacheKey = 'teacher_activation_code:'.$teacher->id;
                        $expectedCode = Cache::get($cacheKey);

                        if (! is_string($expectedCode) || $expectedCode === '' || $activationCode === '' || ! hash_equals($expectedCode, $activationCode)) {
                            return response()->json([
                                'success' => false,
                                'error_code' => 'account_not_activated',
                                'message' => 'আপনার শিক্ষক অ্যাকাউন্টটি এখনো সক্রিয় (Activate) করা হয়নি। প্রথমবার লগইনের জন্য প্রতিষ্ঠানের অ্যাডমিনের কাছ থেকে অস্থায়ী পাসওয়ার্ড বা অ্যাক্টিভেশন কোড সংগ্রহ করুন।',
                            ], 403);
                        }

                        $email = $teacher->email ?: strtolower((string) $teacher->employee_id).'@teacher.eshikkha.local';
                        $user = User::create([
                            'institution_id' => $teacher->institution_id,
                            'name' => $teacher->name,
                            'email' => $email,
                            'phone' => $teacher->phone,
                            'role' => 'teacher',
                            'password' => $password,
                            'status' => 'active',
                        ]);
                        $teacher->update(['user_id' => $user->id]);
                        Cache::forget($cacheKey);
                    }
                }
            }
        }

        if (! $user || ! Hash::check($password, $user->password)) {
            return response()->json([
                'success' => false,
                'error_code' => 'invalid_credentials',
                'message' => 'ইমেইল/আইডি অথবা পাসওয়ার্ড সঠিক নয়।',
            ], 401);
        }

        if (! $teacher) {
            $teacher = Teacher::where('user_id', $user->id)->first();
        }

        if ($user->status === 'inactive' || $teacher?->status === 'inactive') {
            return response()->json([
                'success' => false,
                'error_code' => 'account_inactive',
                'message' => 'আপনার শিক্ষক অ্যাকাউন্টটি নিষ্ক্রিয় রয়েছে। প্রতিষ্ঠানের অ্যাডমিনের সাথে যোগাযোগ করুন।',
            ], 403);
        }

        $user->loadMissing('institution');
        $teacher?->loadMissing('institution');

        $token = $user->createToken('teacher_app')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'সফলভাবে লগইন হয়েছে',
            'token' => $token,
            'teacher' => $this->formatTeacher($user, $teacher),
            'institution' => $this->formatInstitution($user, $teacher),
        ]);
    }

    /**
     * Teacher Logout (revoke current Sanctum token).
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user && method_exists($user, 'currentAccessToken') && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'সফলভাবে লগআউট সম্পন্ন হয়েছে।',
        ]);
    }

    /**
     * Get authenticated teacher profile & institution info.
     */
    public function profile(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $user = $ctx['user'];
        $teacher = $ctx['teacher'];
        $user->loadMissing('institution');
        $teacher?->loadMissing(['institution', 'salaryStructure']);

        return response()->json([
            'success' => true,
            'teacher' => $this->formatTeacher($user, $teacher),
            'institution' => $this->formatInstitution($user, $teacher),
            'salary_structure' => $teacher?->salaryStructure,
        ]);
    }

    /**
     * Change authenticated teacher's password.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $user = $ctx['user'];
        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'বর্তমান পাসওয়ার্ডটি সঠিক নয়।',
            ], 422);
        }

        $user->update([
            'password' => $validated['new_password'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'পাসওয়ার্ড সফলভাবে পরিবর্তন করা হয়েছে।',
        ]);
    }

    /**
     * Update authenticated teacher's profile details and optional profile picture (Items 213 & 214).
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'designation' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'photo' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp'],
            'photo_base64' => ['nullable', 'string'],
            'photo_name' => ['nullable', 'string', 'max:180'],
        ]);

        $user = $ctx['user'];
        $teacher = $ctx['teacher'];
        $institutionId = (int) ($ctx['institution_id'] ?? $user->institution_id ?? 0);

        $storedPhotoPath = null;
        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            if ($file && $file->isValid()) {
                $ext = strtolower((string) $file->getClientOriginalExtension()) ?: 'jpg';
                $storedPhotoPath = "teachers/photos/{$institutionId}/teacher_{$user->id}_".Str::random(8).".{$ext}";
                Storage::disk('public')->put($storedPhotoPath, file_get_contents($file->getRealPath()));
            }
        } elseif (! empty($validated['photo_base64'])) {
            $rawB64 = trim((string) $validated['photo_base64']);
            if (str_contains($rawB64, ',')) {
                $rawB64 = substr($rawB64, strpos($rawB64, ',') + 1);
            }
            $bytes = base64_decode($rawB64, true);
            if ($bytes === false || $bytes === '') {
                return response()->json([
                    'success' => false,
                    'error_code' => 'invalid_photo_data',
                    'message' => 'অবৈধ ছবির ডেটা। অনুগ্রহ করে JPG/PNG/WebP ছবি নির্বাচন করুন।',
                ], 422);
            }
            if (strlen($bytes) > 5 * 1024 * 1024) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'photo_too_large',
                    'message' => 'প্রোফাইল ছবির আকার সর্বোচ্চ ৫ মেগাবাইট (5 MB) হতে পারবে।',
                ], 422);
            }
            $origName = (string) ($validated['photo_name'] ?? 'avatar.jpg');
            $ext = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'invalid_photo_type',
                    'message' => 'শুধুমাত্র JPG, PNG বা WebP ছবি আপলোড করা যাবে।',
                ], 422);
            }
            $storedPhotoPath = "teachers/photos/{$institutionId}/teacher_{$user->id}_".Str::random(8).".{$ext}";
            Storage::disk('public')->put($storedPhotoPath, $bytes);
        }

        if (isset($validated['name'])) {
            $user->name = trim((string) $validated['name']);
        }
        if (array_key_exists('phone', $validated) && $validated['phone'] !== null) {
            $user->phone = trim((string) $validated['phone']);
        }
        $user->save();

        if ($teacher) {
            if (isset($validated['name'])) {
                $teacher->name = trim((string) $validated['name']);
            }
            if (array_key_exists('phone', $validated) && $validated['phone'] !== null) {
                $teacher->phone = trim((string) $validated['phone']);
            }
            if (array_key_exists('designation', $validated) && $validated['designation'] !== null) {
                $teacher->designation = trim((string) $validated['designation']);
            }
            if (array_key_exists('department', $validated) && $validated['department'] !== null) {
                $teacher->department = trim((string) $validated['department']);
            }
            if ($storedPhotoPath !== null) {
                if ($teacher->photo && Storage::disk('public')->exists($teacher->photo)) {
                    Storage::disk('public')->delete($teacher->photo);
                }
                $teacher->photo = $storedPhotoPath;
            }
            $teacher->save();
        }

        $photoUrl = null;
        if ($teacher?->photo) {
            $photoUrl = str_starts_with($teacher->photo, 'http')
                ? $teacher->photo
                : url('storage/'.ltrim($teacher->photo, '/'));
        }

        return response()->json([
            'success' => true,
            'message' => 'প্রোফাইল সফলভাবে হালনাগাদ করা হয়েছে।',
            'teacher' => [
                'id' => $teacher?->id,
                'user_id' => $user->id,
                'employee_id' => $teacher?->employee_id,
                'name' => $teacher?->name ?? $user->name,
                'designation' => $teacher?->designation,
                'department' => $teacher?->department,
                'phone' => $teacher?->phone ?? $user->phone,
                'email' => $teacher?->email ?? $user->email,
                'photo' => $photoUrl,
            ],
        ]);
    }

    /**
     * Teacher Dashboard with live stats, classes, today's routine, and notices.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $user = $ctx['user'];
        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];
        $user->loadMissing('institution');

        $classes = AcademicClass::where('institution_id', $institutionId)
            ->with('sections')
            ->orderBy('numeric_level')
            ->get();

        $totalStudents = Student::where('institution_id', $institutionId)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', 'active');
            })
            ->count();

        $today = Carbon::today()->toDateString();
        $todayDay = Carbon::today()->format('l');

        $classAttStudentIds = ClassAttendance::where('institution_id', $institutionId)
            ->whereDate('date', $today)
            ->pluck('student_id');
        $dailyAttStudentIds = Attendance::where('institution_id', $institutionId)
            ->whereDate('date', $today)
            ->pluck('student_id');
        $todayAttendanceTaken = $classAttStudentIds->merge($dailyAttStudentIds)->unique()->count();

        $todayReportsCount = ClassReport::where('institution_id', $institutionId)
            ->when($teacher, fn ($q) => $q->where('teacher_id', $teacher->id))
            ->whereDate('date', $today)
            ->count();

        $homeworkCount = Homework::where('institution_id', $institutionId)
            ->when($teacher, fn ($q) => $q->where('teacher_id', $teacher->id))
            ->count();

        $unreadMessagesCount = $teacher
            ? TeacherMessage::where('institution_id', $institutionId)
                ->where('teacher_id', $teacher->id)
                ->where('is_read', false)
                ->count()
            : 0;

        $pendingLeavesCount = StudentLeave::where('institution_id', $institutionId)
            ->where('status', 'pending')
            ->count();

        $todayRoutines = ClassRoutine::where('institution_id', $institutionId)
            ->where('day', $todayDay)
            ->where('is_break', false)
            ->when($teacher, function ($q) use ($teacher) {
                $q->where(function ($inner) use ($teacher) {
                    $inner->where('teacher_id', $teacher->id)
                        ->orWhereNull('teacher_id');
                });
            })
            ->with(['academicClass', 'section'])
            ->orderBy('period_number')
            ->orderBy('start_time')
            ->get()
            ->map(fn (ClassRoutine $r) => $this->formatRoutineItem($r))
            ->values();

        $notices = Notice::where(function ($q) use ($institutionId) {
            $q->where('institution_id', $institutionId)->orWhereNull('institution_id');
        })
            ->whereIn('audience', ['all', 'teachers'])
            ->orderByDesc('is_pinned')
            ->latest()
            ->take(3)
            ->get();

        return response()->json([
            'success' => true,
            'teacher' => $this->formatTeacher($user, $teacher),
            'institution' => $this->formatInstitution($user, $teacher),
            'today_date' => $today,
            'today_day' => $todayDay,
            'stats' => [
                'total_classes' => $classes->count(),
                'total_students' => $totalStudents,
                'attendance_today_count' => $todayAttendanceTaken,
                'today_routines_count' => $todayRoutines->count(),
                'today_reports_count' => $todayReportsCount,
                'homework_count' => $homeworkCount,
                'unread_messages_count' => $unreadMessagesCount,
                'pending_leaves_count' => $pendingLeavesCount,
            ],
            'today_routines' => $todayRoutines,
            'classes' => $classes,
            'recent_notices' => $notices,
        ]);
    }

    /**
     * Get full weekly class routine for the teacher's institution.
     */
    public function getRoutine(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];
        $day = $request->query('day');

        $routines = ClassRoutine::where('institution_id', $institutionId)
            ->when($day, fn ($q) => $q->where('day', $day))
            ->when($teacher, function ($q) use ($teacher) {
                $q->where(function ($inner) use ($teacher) {
                    $inner->where('teacher_id', $teacher->id)
                        ->orWhereNull('teacher_id');
                });
            })
            ->with(['academicClass', 'section'])
            ->orderBy('period_number')
            ->orderBy('start_time')
            ->get()
            ->map(fn (ClassRoutine $r) => $this->formatRoutineItem($r))
            ->values();

        return response()->json([
            'success' => true,
            'routines' => $routines,
        ]);
    }

    /**
     * Format a ClassRoutine record cleanly for the mobile/web app.
     *
     * @return array<string, mixed>
     */
    protected function formatRoutineItem(ClassRoutine $routine): array
    {
        return [
            'id' => $routine->id,
            'day' => $routine->day,
            'period_number' => $routine->period_number ?? 1,
            'subject' => $routine->subject,
            'start_time' => $routine->start_time,
            'end_time' => $routine->end_time,
            'room' => $routine->room,
            'is_break' => (bool) $routine->is_break,
            'academic_class_id' => $routine->academic_class_id,
            'class_name' => $routine->display_class_name,
            'section_id' => $routine->section_id,
            'section_name' => $routine->display_section_name,
        ];
    }

    /**
     * Get institution students with optional class, section, search, and existing attendance lookup.
     */
    public function getStudents(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = $ctx['institution_id'];
        $classId = $request->query('class_id') ?? $request->query('academic_class_id');
        $sectionId = $request->query('section_id');
        $search = trim((string) $request->query('search', ''));
        $date = $request->query('date');
        $mode = $request->query('mode', 'class');
        $periodNumber = (int) ($request->query('period_number') ?? 1);

        // Enforce institution ownership on class_id & section_id filters
        if ($classId !== null && $classId !== '' && is_numeric($classId)) {
            $classInst = AcademicClass::where('id', (int) $classId)->value('institution_id');
            if ($classInst !== null && (int) $classInst !== (int) $institutionId) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'forbidden_institution',
                    'message' => 'অন্য প্রতিষ্ঠানের শ্রেণির শিক্ষার্থী দেখার অনুমতি নেই।',
                ], 403);
            }
        }

        if ($sectionId !== null && $sectionId !== '' && is_numeric($sectionId)) {
            $sectionInst = Section::where('id', (int) $sectionId)->value('institution_id');
            if ($sectionInst !== null && (int) $sectionInst !== (int) $institutionId) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'forbidden_institution',
                    'message' => 'অন্য প্রতিষ্ঠানের শাখার শিক্ষার্থী দেখার অনুমতি নেই।',
                ], 403);
            }
        }

        $students = Student::where('institution_id', $institutionId)
            ->with(['academicClass:id,name', 'section:id,name'])
            ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('admission_number', 'like', "%{$search}%")
                        ->orWhere('roll_number', 'like', "%{$search}%");
                });
            })
            ->orderBy('roll_number')
            ->get();

        $existingStatuses = [];
        if ($date && $students->isNotEmpty()) {
            $studentIds = $students->pluck('id');
            if ($mode === 'gate') {
                $existingStatuses = GateAttendance::where('institution_id', $institutionId)
                    ->whereIn('student_id', $studentIds)
                    ->whereDate('date', $date)
                    ->pluck('status', 'student_id')
                    ->all();
            } else {
                $existingStatuses = ClassAttendance::where('institution_id', $institutionId)
                    ->whereIn('student_id', $studentIds)
                    ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
                    ->whereDate('date', $date)
                    ->where('period_number', $periodNumber)
                    ->pluck('status', 'student_id')
                    ->all();
            }
        }

        $payload = $students->map(function (Student $student) use ($existingStatuses) {
            return [
                'id' => $student->id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
                'admission_number' => $student->admission_number,
                'academic_class_id' => $student->academic_class_id,
                'class_name' => $student->academicClass?->name,
                'section_id' => $student->section_id,
                'section_name' => $student->section?->name,
                'phone' => $student->phone,
                'email' => $student->email,
                'gender' => $student->gender,
                'blood_group' => $student->blood_group,
                'status' => $student->status ?? 'active',
                'guardian_name' => $student->guardian_name,
                'guardian_phone' => $student->guardian_phone,
                'attendance_status' => $existingStatuses[$student->id] ?? null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'students' => $payload,
        ]);
    }

    /**
     * Single Student Detail with strict institution authorization.
     */
    public function getStudentDetail(Request $request, int $studentId): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = (int) $ctx['institution_id'];
        $student = Student::with(['academicClass:id,name', 'section:id,name'])->find($studentId);

        if (! $student) {
            return response()->json([
                'success' => false,
                'message' => 'শিক্ষার্থী পাওয়া যায়নি।',
            ], 404);
        }

        if ((int) $student->institution_id !== $institutionId) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_institution',
                'message' => 'অন্য প্রতিষ্ঠানের শিক্ষার্থীর তথ্য দেখার অনুমতি নেই।',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
                'admission_number' => $student->admission_number,
                'academic_class_id' => $student->academic_class_id,
                'class_name' => $student->academicClass?->name,
                'section_id' => $student->section_id,
                'section_name' => $student->section?->name,
                'phone' => $student->phone,
                'email' => $student->email,
                'gender' => $student->gender,
                'blood_group' => $student->blood_group,
                'status' => $student->status ?? 'active',
                'guardian_name' => $student->guardian_name,
                'guardian_phone' => $student->guardian_phone,
            ],
        ]);
    }

    /**
     * Submit Daily Attendance.
     */
    public function submitAttendance(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $user = $ctx['user'];
        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'attendances' => ['required', 'array', 'min:1'],
            'attendances.*.student_id' => ['required', 'exists:students,id'],
            'attendances.*.status' => ['required', 'in:present,absent,late,excused'],
        ]);

        $studentIds = collect($validated['attendances'])->pluck('student_id')->unique();
        $validStudentIds = Student::where('institution_id', $institutionId)
            ->whereIn('id', $studentIds)
            ->pluck('id')
            ->flip();

        $savedCount = 0;
        foreach ($validated['attendances'] as $item) {
            if (! isset($validStudentIds[$item['student_id']])) {
                continue;
            }

            Attendance::updateOrCreate(
                [
                    'institution_id' => $institutionId,
                    'student_id' => $item['student_id'],
                    'date' => Carbon::parse($validated['date'])->format('Y-m-d'),
                ],
                [
                    'teacher_id' => $teacher?->id,
                    'status' => $item['status'],
                    'remarks' => 'Submitted via Teacher App by '.$user->name.' at '.Carbon::now()->format('h:i A'),
                ]
            );
            $savedCount++;
        }

        return response()->json([
            'success' => true,
            'saved_count' => $savedCount,
            'message' => 'শিক্ষার্থীদের উপস্থিতি সফলভাবে সংরক্ষিত হয়েছে!',
        ]);
    }

    /**
     * Get Institution Exams and Subjects for Marks Entry & Class Reports.
     */
    public function getExams(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = $ctx['institution_id'];
        $classId = $request->query('class_id') ?? $request->query('academic_class_id');

        $exams = Exam::where('institution_id', $institutionId)
            ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
            ->with('academicClass:id,name')
            ->latest('start_date')
            ->get()
            ->map(fn (Exam $exam) => [
                'id' => $exam->id,
                'title' => $exam->title,
                'academic_class_id' => $exam->academic_class_id,
                'class_name' => $exam->academicClass?->name,
                'start_date' => $exam->start_date?->toDateString(),
                'end_date' => $exam->end_date?->toDateString(),
                'session_year' => $exam->session_year,
            ])
            ->values();

        $subjects = Subject::where('institution_id', $institutionId)
            ->when($classId, function ($q) use ($classId) {
                $q->where(function ($inner) use ($classId) {
                    $inner->where('academic_class_id', $classId)
                        ->orWhereNull('academic_class_id');
                });
            })
            ->orderBy('name')
            ->get()
            ->map(fn (Subject $subject) => [
                'id' => $subject->id,
                'name' => $subject->name,
                'code' => $subject->code,
                'academic_class_id' => $subject->academic_class_id,
                'full_marks' => (float) ($subject->full_marks ?? 100),
                'pass_marks' => (float) ($subject->pass_marks ?? 33),
            ])
            ->values();

        return response()->json([
            'success' => true,
            'exams' => $exams,
            'subjects' => $subjects,
        ]);
    }

    /**
     * Get students along with existing exam marks for a specific exam & subject.
     */
    public function getMarks(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = $ctx['institution_id'];

        $validated = $request->validate([
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'subject_name' => ['required', 'string'],
            'class_id' => ['nullable', 'integer'],
            'section_id' => ['nullable', 'integer'],
        ]);

        $exam = Exam::where('institution_id', $institutionId)->find($validated['exam_id']);
        if (! $exam) {
            return response()->json([
                'success' => false,
                'message' => 'নির্বাচিত পরীক্ষাটি আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
            ], 404);
        }

        $classId = $validated['class_id'] ?? $exam->academic_class_id;

        $students = Student::where('institution_id', $institutionId)
            ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
            ->when($validated['section_id'] ?? null, fn ($q, $sec) => $q->where('section_id', $sec))
            ->orderBy('roll_number')
            ->get();

        $existingResults = ExamResult::where('institution_id', $institutionId)
            ->where('exam_id', $exam->id)
            ->where('subject_name', $validated['subject_name'])
            ->whereIn('student_id', $students->pluck('id'))
            ->get()
            ->keyBy('student_id');

        $subjectFullMarks = (float) (Subject::where('institution_id', $institutionId)
            ->when($classId, function ($q) use ($classId) {
                $q->where(function ($inner) use ($classId) {
                    $inner->where('academic_class_id', $classId)
                        ->orWhereNull('academic_class_id');
                });
            })
            ->where('name', $validated['subject_name'])
            ->value('full_marks') ?? 100.0);

        $entries = $students->map(function (Student $student) use ($existingResults, $subjectFullMarks) {
            $result = $existingResults->get($student->id);

            return [
                'student_id' => $student->id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
                'admission_number' => $student->admission_number,
                'obtained_marks' => $result ? (float) $result->obtained_marks : null,
                'total_marks' => $result ? (float) $result->total_marks : $subjectFullMarks,
                'grade' => $result?->grade,
                'grade_point' => $result ? (float) $result->grade_point : null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'exam' => [
                'id' => $exam->id,
                'title' => $exam->title,
                'academic_class_id' => $exam->academic_class_id,
            ],
            'subject_name' => $validated['subject_name'],
            'entries' => $entries,
        ]);
    }

    /**
     * Submit Exam Marks with automatic Bangladesh Grade/GPA calculation.
     */
    public function submitMarks(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];

        $validated = $request->validate([
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'subject_name' => ['required', 'string', 'max:255'],
            'marks' => ['required', 'array', 'min:1'],
            'marks.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'marks.*.obtained_marks' => ['required', 'numeric', 'min:0'],
            'marks.*.total_marks' => ['required', 'numeric', 'gt:0'],
        ]);

        $exam = Exam::where('institution_id', $institutionId)->find($validated['exam_id']);
        if (! $exam) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_exam',
                'message' => 'নির্বাচিত পরীক্ষাটি আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
            ], 403);
        }

        // Verify Subject belongs to this institution (and exam's class if specified)
        if (! empty($validated['subject_id'])) {
            $subject = Subject::where('institution_id', $institutionId)->find($validated['subject_id']);
            if (! $subject || ($subject->academic_class_id && $exam->academic_class_id && (int) $subject->academic_class_id !== (int) $exam->academic_class_id)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'unauthorized_class_subject',
                    'message' => 'নির্বাচিত বিষয়টি এই শ্রেণি বা প্রতিষ্ঠানের অনুমোদিত নয়।',
                ], 403);
            }
        }

        // Enforce Teacher's assigned Class/Subject authorization when routines are configured
        if ($teacher && $exam->academic_class_id) {
            $assignedRoutines = ClassRoutine::where('institution_id', $institutionId)
                ->where('teacher_id', $teacher->id)
                ->get(['academic_class_id', 'subject']);

            if ($assignedRoutines->isNotEmpty()) {
                $allowedClassIds = $assignedRoutines->pluck('academic_class_id')->unique()->all();
                if (! in_array($exam->academic_class_id, $allowedClassIds, true)) {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'unauthorized_class_subject',
                        'message' => 'এই শ্রেণির পরীক্ষার নম্বর দেওয়ার অনুমতি আপনার রুটিনে নির্ধারিত নেই।',
                    ], 403);
                }
            }
        }

        // Reject any entry where obtained_marks > total_marks (never silently clamp)
        foreach ($validated['marks'] as $item) {
            if ((float) $item['obtained_marks'] > (float) $item['total_marks']) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'marks_exceed_full_marks',
                    'message' => 'প্রাপ্ত নম্বর পূর্ণমানের (Full Marks) চেয়ে বেশি হতে পারবে না।',
                ], 422);
            }
        }

        $studentIds = collect($validated['marks'])->pluck('student_id')->unique();
        $validStudentIds = Student::where('institution_id', $institutionId)
            ->when($exam->academic_class_id, fn ($q) => $q->where('academic_class_id', $exam->academic_class_id))
            ->whereIn('id', $studentIds)
            ->pluck('id')
            ->flip();

        $savedCount = 0;
        foreach ($validated['marks'] as $item) {
            if (! isset($validStudentIds[$item['student_id']])) {
                continue;
            }

            $totalMarks = round((float) $item['total_marks'], 2);
            $obtainedMarks = round((float) $item['obtained_marks'], 2);
            $pct = ($obtainedMarks / $totalMarks) * 100;

            [$grade, $point] = match (true) {
                $pct >= 80 => ['A+', 5.00],
                $pct >= 70 => ['A', 4.00],
                $pct >= 60 => ['A-', 3.50],
                $pct >= 50 => ['B', 3.00],
                $pct >= 40 => ['C', 2.00],
                $pct >= 33 => ['D', 1.00],
                default => ['F', 0.00],
            };

            ExamResult::updateOrCreate(
                [
                    'institution_id' => $institutionId,
                    'exam_id' => $exam->id,
                    'student_id' => $item['student_id'],
                    'subject_name' => $validated['subject_name'],
                ],
                [
                    'subject_id' => $validated['subject_id'] ?? null,
                    'total_marks' => $totalMarks,
                    'obtained_marks' => $obtainedMarks,
                    'grade' => $grade,
                    'grade_point' => $point,
                ]
            );
            $savedCount++;
        }

        return response()->json([
            'success' => true,
            'saved_count' => $savedCount,
            'message' => 'পরীক্ষার ফলাফল সফলভাবে এন্ট্রি হয়েছে!',
        ]);
    }

    /**
     * Get real Guardian Messages sent by teachers of this institution (with delivered/read status).
     */
    public function getGuardianMessages(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = (int) $ctx['institution_id'];
        $studentId = $request->query('student_id') ? (int) $request->query('student_id') : null;

        $messages = StudentMessage::where('institution_id', $institutionId)
            ->where('sender_role', 'teacher')
            ->when($studentId, fn ($q) => $q->where('student_id', $studentId))
            ->with(['student:id,name,roll_number,guardian_name,guardian_phone'])
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(function (StudentMessage $msg) {
                return [
                    'id' => $msg->id,
                    'student_id' => $msg->student_id,
                    'student_name' => $msg->student?->name ?? 'শিক্ষার্থী',
                    'guardian_name' => $msg->student?->guardian_name ?? 'অভিভাবক',
                    'guardian_phone' => $msg->student?->guardian_phone ?? '-',
                    'category' => $msg->category ?? 'general',
                    'title' => $msg->title,
                    'message' => $msg->message,
                    'is_read' => (bool) $msg->is_read,
                    'status' => $msg->is_read ? 'read' : 'delivered',
                    'sent_at' => $msg->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'messages' => $messages,
        ]);
    }

    /**
     * Send a real message from Teacher to a Student's approved Guardian(s) with Push Notification
     * and duplicate-send prevention.
     */
    public function sendGuardianMessage(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $user = $ctx['user'];
        $teacher = $ctx['teacher'];
        $institutionId = (int) $ctx['institution_id'];

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'category' => ['nullable', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $student = Student::where('institution_id', $institutionId)
            ->find($validated['student_id']);

        if (! $student) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student',
                'message' => 'এই শিক্ষার্থী আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
            ], 403);
        }

        $senderName = $teacher?->name ?? $user->name;
        $cleanMessage = trim($validated['message']);
        $category = trim((string) ($validated['category'] ?? 'অভিভাবক যোগাযোগ'));
        $title = trim((string) ($validated['title'] ?? $category));

        // Prevent accidental duplicate message sends within 5 minutes
        $duplicate = StudentMessage::where('institution_id', $institutionId)
            ->where('student_id', $student->id)
            ->where('sender_name', $senderName)
            ->where('message', $cleanMessage)
            ->where('created_at', '>=', Carbon::now()->subMinutes(5))
            ->exists();

        if ($duplicate) {
            return response()->json([
                'success' => false,
                'error_code' => 'duplicate_message',
                'message' => 'একই বার্তা ইতিমধ্যে এই অভিভাবকের কাছে পাঠানো হয়েছে।',
            ], 409);
        }

        $msg = StudentMessage::create([
            'institution_id' => $institutionId,
            'student_id' => $student->id,
            'sender_name' => $senderName,
            'sender_role' => 'teacher',
            'category' => $category,
            'title' => $title,
            'message' => $cleanMessage,
            'sms_phone' => $student->guardian_phone,
            'is_read' => false,
        ]);

        // Resolve approved Guardian User IDs for response metadata; NotificationService::notifyStudent
        // notifies both the Student App and all approved Guardian accounts once without duplicates.
        $guardianUserIds = GuardianStudent::where('student_id', $student->id)
            ->where('status', 'approved')
            ->pluck('guardian_user_id')
            ->all();

        NotificationService::notifyStudent(
            $student,
            "শিক্ষকের বার্তা ({$student->name}): {$title}",
            "{$senderName}: {$cleanMessage}",
            'guardian_message',
            [
                'student_message_id' => $msg->id,
                'student_id' => $student->id,
                'guardian_user_ids' => $guardianUserIds,
                'category' => $category,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => "{$student->name}-এর অভিভাবকের কাছে বার্তা সফলভাবে পাঠানো হয়েছে!",
            'guardian_user_ids' => $guardianUserIds,
            'message_record' => [
                'id' => $msg->id,
                'student_id' => $student->id,
                'student_name' => $student->name,
                'guardian_name' => $student->guardian_name ?? 'অভিভাবক',
                'guardian_phone' => $student->guardian_phone ?? '-',
                'category' => $category,
                'title' => $title,
                'message' => $cleanMessage,
                'is_read' => false,
                'status' => 'delivered',
                'sent_at' => $msg->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * Publish a new Class/Section Notice directly from Teacher App, notifying students & guardians.
     */
    public function createNotice(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = (int) $ctx['institution_id'];
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
            'body' => ['nullable', 'string'],
            'category' => ['nullable', 'in:class,exam,urgent'],
            'academic_class_id' => ['nullable', 'integer', 'exists:academic_classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
        ]);

        $content = trim((string) ($validated['content'] ?? $validated['body'] ?? ''));
        if ($content === '') {
            return response()->json([
                'success' => false,
                'message' => 'নোটিশের বিস্তারিত বিবরণ লিখুন।',
            ], 422);
        }

        $classModel = null;
        if (! empty($validated['academic_class_id'])) {
            $classModel = AcademicClass::where('institution_id', $institutionId)
                ->find($validated['academic_class_id']);
            if (! $classModel) {
                return response()->json([
                    'success' => false,
                    'message' => 'নির্বাচিত শ্রেণিটি আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
                ], 403);
            }
        }

        $sectionModel = null;
        if (! empty($validated['section_id'])) {
            $sectionModel = Section::where('institution_id', $institutionId)
                ->when($classModel, fn ($q) => $q->where('academic_class_id', $classModel->id))
                ->find($validated['section_id']);
            if (! $sectionModel) {
                return response()->json([
                    'success' => false,
                    'message' => 'নির্বাচিত শাখাটি এই শ্রেণির সাথে সামঞ্জস্যপূর্ণ নয়।',
                ], 422);
            }
        }

        $category = (string) ($validated['category'] ?? 'class');
        $recipientType = $sectionModel ? 'section' : ($classModel ? 'class' : 'all');
        $recipientId = $sectionModel?->id ?? $classModel?->id;
        $recipientName = $sectionModel
            ? ($classModel?->name ? "{$classModel->name} • {$sectionModel->name}" : $sectionModel->name)
            : ($classModel?->name ?? 'সকল শ্রেণি');

        $notice = Notice::create([
            'institution_id' => $institutionId,
            'title' => trim($validated['title']),
            'content' => $content,
            'audience' => 'students',
            'scope_type' => $category,
            'recipient_type' => $recipientType,
            'recipient_id' => $recipientId,
            'recipient_name' => $recipientName,
            'published_at' => Carbon::today()->toDateString(),
            'is_pinned' => $category === 'urgent',
            'sent_via_push' => true,
        ]);

        // Notify targeted students & their approved guardians
        $students = Student::where('institution_id', $institutionId)
            ->when($classModel, fn ($q) => $q->where('academic_class_id', $classModel->id))
            ->when($sectionModel, fn ($q) => $q->where('section_id', $sectionModel->id))
            ->get();

        foreach ($students as $st) {
            NotificationService::notifyStudent(
                $st,
                $notice->title,
                $notice->content,
                'class_notice',
                [
                    'notice_id' => $notice->id,
                    'category' => $category,
                    'academic_class_id' => $classModel?->id,
                    'section_id' => $sectionModel?->id,
                ]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'ক্লাসভিত্তিক নোটিশ সফলভাবে প্রকাশিত হয়েছে!',
            'notice' => [
                'id' => $notice->id,
                'title' => $notice->title,
                'content' => $notice->content,
                'category' => $category,
                'recipient_type' => $recipientType,
                'recipient_id' => $recipientId,
                'recipient_name' => $recipientName,
                'academic_class_id' => $classModel?->id,
                'section_id' => $sectionModel?->id,
                'published_at' => $notice->published_at?->toDateString() ?? $notice->created_at?->toDateString(),
                'is_pinned' => (bool) $notice->is_pinned,
                'status' => 'synced',
            ],
        ], 201);
    }

    /**
     * Edit an existing Notice belonging to the teacher's institution.
     */
    public function updateNotice(Request $request, Notice $notice): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        if ((int) $notice->institution_id !== (int) $ctx['institution_id']) {
            return response()->json([
                'success' => false,
                'message' => 'এই নোটিশটি সম্পাদনা করার অনুমতি আপনার নেই।',
            ], 403);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
            'body' => ['nullable', 'string'],
            'category' => ['nullable', 'in:class,exam,urgent'],
        ]);

        $nextContent = $validated['content'] ?? $validated['body'] ?? $notice->content;
        $nextCategory = $validated['category'] ?? ($notice->scope_type ?: 'class');

        $notice->update([
            'title' => isset($validated['title']) ? trim($validated['title']) : $notice->title,
            'content' => trim((string) $nextContent),
            'scope_type' => $nextCategory,
            'is_pinned' => $nextCategory === 'urgent',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'নোটিশ সফলভাবে হালনাগাদ করা হয়েছে!',
            'notice' => [
                'id' => $notice->id,
                'title' => $notice->title,
                'content' => $notice->content,
                'category' => $nextCategory,
                'recipient_name' => $notice->recipient_name ?? 'সকল শ্রেণি',
                'published_at' => $notice->published_at?->toDateString() ?? $notice->created_at?->toDateString(),
                'is_pinned' => (bool) $notice->is_pinned,
                'status' => 'synced',
            ],
        ]);
    }

    /**
     * Delete an existing Notice belonging to the teacher's institution.
     */
    public function deleteNotice(Request $request, Notice $notice): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        if ((int) $notice->institution_id !== (int) $ctx['institution_id']) {
            return response()->json([
                'success' => false,
                'message' => 'এই নোটিশটি মুছে ফেলার অনুমতি আপনার নেই।',
            ], 403);
        }

        $notice->delete();

        return response()->json([
            'success' => true,
            'message' => 'নোটিশ সফলভাবে মুছে ফেলা হয়েছে।',
        ]);
    }

    /**
     * Get Notices for Teachers (Global + Institution).
     */
    public function getNotices(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = $ctx['institution_id'];

        $notices = Notice::where(function ($q) use ($institutionId) {
            $q->where('institution_id', $institutionId)->orWhereNull('institution_id');
        })
            ->whereIn('audience', ['all', 'teachers'])
            ->orderByDesc('is_pinned')
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'notices' => $notices,
        ]);
    }

    /**
     * Get the authenticated teacher's OWN leave applications & annual leave balance.
     */
    public function myLeaves(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];
        $year = (int) ($request->query('year') ?: Carbon::now()->year);
        $statusFilter = $request->query('status');

        $quotas = [
            'casual' => ['label_bn' => 'নৈমিত্তিক ছুটি', 'quota' => 15, 'used' => 0, 'pending' => 0],
            'sick' => ['label_bn' => 'অসুস্থতাজনিত ছুটি', 'quota' => 14, 'used' => 0, 'pending' => 0],
            'earned' => ['label_bn' => 'অর্জিত ছুটি', 'quota' => 10, 'used' => 0, 'pending' => 0],
            'emergency' => ['label_bn' => 'জরুরি ছুটি', 'quota' => 5, 'used' => 0, 'pending' => 0],
        ];
        $totalQuota = 44;

        if (! $teacher) {
            return response()->json([
                'success' => true,
                'year' => $year,
                'summary' => [
                    'total_quota' => $totalQuota,
                    'used_days' => 0,
                    'pending_days' => 0,
                    'remaining_days' => $totalQuota,
                    'pending_count' => 0,
                    'approved_count' => 0,
                    'rejected_count' => 0,
                ],
                'by_type' => $quotas,
                'leaves' => [],
            ]);
        }

        $yearStart = Carbon::create($year, 1, 1)->toDateString();
        $yearEnd = Carbon::create($year, 12, 31)->toDateString();

        $allYearLeaves = TeacherLeave::where('institution_id', $institutionId)
            ->where('teacher_id', $teacher->id)
            ->whereBetween('start_date', [$yearStart, $yearEnd])
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $usedDays = 0;
        $pendingDays = 0;
        $pendingCount = 0;
        $approvedCount = 0;
        $rejectedCount = 0;

        foreach ($allYearLeaves as $leave) {
            $type = array_key_exists($leave->leave_type, $quotas) ? $leave->leave_type : 'casual';
            if ($leave->status === 'approved') {
                $usedDays += (int) $leave->days_count;
                $quotas[$type]['used'] += (int) $leave->days_count;
                $approvedCount++;
            } elseif ($leave->status === 'pending') {
                $pendingDays += (int) $leave->days_count;
                $quotas[$type]['pending'] += (int) $leave->days_count;
                $pendingCount++;
            } elseif ($leave->status === 'rejected') {
                $rejectedCount++;
            }
        }

        $filtered = $statusFilter && in_array($statusFilter, ['pending', 'approved', 'rejected'], true)
            ? $allYearLeaves->where('status', $statusFilter)->values()
            : $allYearLeaves;

        $formatted = $filtered->map(fn (TeacherLeave $l) => [
            'id' => $l->id,
            'leave_type' => $l->leave_type,
            'leave_type_bn' => $quotas[$l->leave_type]['label_bn'] ?? $l->leave_type,
            'title' => $l->title,
            'start_date' => $l->start_date?->toDateString(),
            'end_date' => $l->end_date?->toDateString(),
            'days_count' => $l->days_count,
            'reason' => $l->reason,
            'status' => $l->status,
            'approved_by' => $l->approved_by,
            'admin_remarks' => $l->admin_remarks,
            'created_at' => $l->created_at?->toDateString(),
        ])->values();

        $institution = Institution::find($institutionId);
        $settings = is_array($institution?->id_card_settings) ? $institution->id_card_settings : [];
        $leavePolicy = is_array($settings['leave_policy'] ?? null) ? $settings['leave_policy'] : [];
        $allowBackdated = ! empty($leavePolicy['allow_backdated_leave']);
        $maxBackdatedDays = $allowBackdated ? max(0, (int) ($leavePolicy['max_backdated_days'] ?? 3)) : 0;

        return response()->json([
            'success' => true,
            'year' => $year,
            'policy' => [
                'allow_backdated_leave' => $allowBackdated,
                'max_backdated_days' => $maxBackdatedDays,
            ],
            'summary' => [
                'total_quota' => $totalQuota,
                'used_days' => $usedDays,
                'pending_days' => $pendingDays,
                'remaining_days' => max(0, $totalQuota - $usedDays),
                'pending_count' => $pendingCount,
                'approved_count' => $approvedCount,
                'rejected_count' => $rejectedCount,
            ],
            'by_type' => $quotas,
            'leaves' => $formatted,
        ]);
    }

    /**
     * Submit a new leave application by the authenticated teacher.
     */
    public function applyMyLeave(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];

        if (! $teacher) {
            return response()->json([
                'success' => false,
                'message' => 'আপনার শিক্ষক প্রোফাইল প্রতিষ্ঠানের সাথে সংযুক্ত নয়।',
            ], 422);
        }

        $validated = $request->validate([
            'leave_type' => ['required', 'in:casual,sick,earned,emergency'],
            'title' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $start = Carbon::parse($validated['start_date'])->startOfDay();
        $end = Carbon::parse($validated['end_date'])->startOfDay();
        $today = Carbon::today();

        // 150: Backdated Leave Policy control per Institution settings
        $institution = Institution::find($institutionId);
        $settings = is_array($institution?->id_card_settings) ? $institution->id_card_settings : [];
        $leavePolicy = is_array($settings['leave_policy'] ?? null) ? $settings['leave_policy'] : [];
        $allowBackdated = ! empty($leavePolicy['allow_backdated_leave']);
        $maxBackdatedDays = $allowBackdated ? max(0, (int) ($leavePolicy['max_backdated_days'] ?? 3)) : 0;

        if ($start->lt($today)) {
            if (! $allowBackdated) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'backdated_leave_not_allowed',
                    'message' => 'প্রতিষ্ঠানের নীতিমালা অনুযায়ী পূর্ববর্তী তারিখের (Backdated) ছুটির আবেদন অনুমোদিত নয়।',
                ], 422);
            }
            $daysAgo = (int) $start->diffInDays($today);
            if ($maxBackdatedDays > 0 && $daysAgo > $maxBackdatedDays) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'backdated_limit_exceeded',
                    'message' => "সর্বোচ্চ {$maxBackdatedDays} দিন পূর্বের তারিখের জন্য ছুটির আবেদন করা যাবে।",
                ], 422);
            }
        }

        $daysCount = (int) $start->diffInDays($end) + 1;

        $overlap = TeacherLeave::where('institution_id', $institutionId)
            ->where('teacher_id', $teacher->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->exists();

        if ($overlap) {
            return response()->json([
                'success' => false,
                'error_code' => 'overlapping_leave',
                'message' => 'নির্বাচিত তারিখে আপনার ইতিমধ্যেই একটি ছুটির আবেদন রয়েছে।',
            ], 422);
        }

        $leave = TeacherLeave::create([
            'institution_id' => $institutionId,
            'teacher_id' => $teacher->id,
            'leave_type' => $validated['leave_type'],
            'title' => trim($validated['title']),
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days_count' => $daysCount,
            'reason' => trim($validated['reason']),
            'status' => 'pending',
        ]);

        return response()->json([
            'success' => true,
            'message' => "ছুটির আবেদন সফলভাবে জমা দেওয়া হয়েছে ({$daysCount} দিন)। অনুমোদনের জন্য অপেক্ষমাণ।",
            'leave' => [
                'id' => $leave->id,
                'leave_type' => $leave->leave_type,
                'title' => $leave->title,
                'start_date' => $leave->start_date?->toDateString(),
                'end_date' => $leave->end_date?->toDateString(),
                'days_count' => $leave->days_count,
                'reason' => $leave->reason,
                'status' => $leave->status,
            ],
        ]);
    }

    /**
     * Get the authenticated teacher's OWN attendance:
     * today's arrival time, monthly present/absent/leave/late counts, 12-month overview, and daily history.
     */
    public function myAttendance(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];
        $year = (int) ($request->query('year') ?: Carbon::now()->year);
        $monthRaw = $request->query('month');
        $month = ($monthRaw !== null && $monthRaw !== '') ? (int) $monthRaw : Carbon::now()->month;
        if ($month < 1 || $month > 12) {
            $month = Carbon::now()->month;
        }

        $todayStr = Carbon::today()->toDateString();

        $institution = Institution::find($institutionId);
        $settings = is_array($institution?->id_card_settings) ? $institution->id_card_settings : [];
        $weeklyHolidays = is_array($settings['weekly_holidays'] ?? null)
            ? array_map('intval', $settings['weekly_holidays'])
            : [Carbon::FRIDAY, Carbon::SATURDAY];

        // Collect all holiday dates for the requested year (weekly off-days + SchoolCalendarEvent holidays)
        $yearStart = Carbon::create($year, 1, 1);
        $yearEnd = Carbon::create($year, 12, 31);
        $calendarEvents = SchoolCalendarEvent::where('institution_id', $institutionId)
            ->where(function ($q): void {
                $q->where('is_school_closed', true)
                    ->orWhereIn('event_type', [
                        SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY,
                        SchoolCalendarEvent::TYPE_INSTITUTION_HOLIDAY,
                    ]);
            })
            ->whereDate('start_date', '<=', $yearEnd->toDateString())
            ->where(function ($q) use ($yearStart): void {
                $q->whereNull('end_date')->whereDate('start_date', '>=', $yearStart->toDateString())
                    ->orWhereDate('end_date', '>=', $yearStart->toDateString());
            })
            ->get();

        $holidayMap = [];
        foreach ($calendarEvents as $ev) {
            $cursor = $ev->start_date->copy()->max($yearStart);
            $evEnd = ($ev->end_date ?? $ev->start_date)->copy()->min($yearEnd);
            while ($cursor->lte($evEnd)) {
                $holidayMap[$cursor->toDateString()] = $ev->title;
                $cursor->addDay();
            }
        }

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $daysInMonth = Carbon::create($year, $m, 1)->daysInMonth;
            $holidayDays = 0;
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $dt = Carbon::create($year, $m, $d);
                $ds = $dt->toDateString();
                if (isset($holidayMap[$ds]) || in_array($dt->dayOfWeek, $weeklyHolidays, true)) {
                    $holidayDays++;
                }
            }
            $months[$m] = [
                'month' => $m,
                'month_name_bn' => TeacherAcademicInsightsService::MONTHS[$m]['bn'],
                'calendar_days' => $daysInMonth,
                'holiday_days' => $holidayDays,
                'working_days' => max(0, $daysInMonth - $holidayDays),
                'present_days' => 0,
                'on_time_days' => 0,
                'late_days' => 0,
                'absent_days' => 0,
                'leave_days' => 0,
                'total_days' => 0,
                'percentage' => 0.0,
            ];
        }

        $todayCarbon = Carbon::today();
        $todayIsHoliday = isset($holidayMap[$todayStr]) || in_array($todayCarbon->dayOfWeek, $weeklyHolidays, true);
        $todayHolidayTitle = $holidayMap[$todayStr] ?? ($todayIsHoliday ? 'সাপ্তাহিক ছুটি' : null);

        if (! $teacher) {
            $yearWorking = array_sum(array_column($months, 'working_days'));
            $yearHoliday = array_sum(array_column($months, 'holiday_days'));

            return response()->json([
                'success' => true,
                'year' => $year,
                'month' => $month,
                'today' => [
                    'date' => $todayStr,
                    'checked_in' => false,
                    'checked_out' => false,
                    'status' => null,
                    'check_in_time' => null,
                    'check_out_time' => null,
                    'check_in_method' => null,
                    'is_holiday' => $todayIsHoliday,
                    'holiday_title' => $todayHolidayTitle,
                    'remarks' => null,
                ],
                'month_stats' => $months[$month],
                'year_stats' => [
                    'year' => $year,
                    'working_days' => $yearWorking,
                    'holiday_days' => $yearHoliday,
                    'present_days' => 0,
                    'on_time_days' => 0,
                    'late_days' => 0,
                    'absent_days' => 0,
                    'leave_days' => 0,
                    'total_days' => 0,
                    'percentage' => 0.0,
                ],
                'months' => array_values($months),
                'records' => [],
            ]);
        }

        $allYearRows = Attendance::where('institution_id', $institutionId)
            ->where('teacher_id', $teacher->id)
            ->whereNull('student_id')
            ->whereBetween('date', [$yearStart->toDateString(), $yearEnd->toDateString()])
            ->orderByDesc('date')
            ->get();

        $todayRecord = Attendance::where('institution_id', $institutionId)
            ->where('teacher_id', $teacher->id)
            ->whereNull('student_id')
            ->whereDate('date', $todayStr)
            ->first();

        $selectedMonthRecords = [];

        foreach ($allYearRows as $row) {
            $dateStr = $row->date instanceof Carbon
                ? $row->date->toDateString()
                : substr((string) $row->date, 0, 10);
            $m = (int) substr($dateStr, 5, 2);
            if ($m < 1 || $m > 12) {
                continue;
            }

            $status = (string) $row->status;
            $months[$m]['total_days']++;

            if ($status === 'late') {
                // Late counts ONCE as present and tracked separately as late
                $months[$m]['present_days']++;
                $months[$m]['late_days']++;
            } elseif ($status === 'present') {
                $months[$m]['present_days']++;
                $months[$m]['on_time_days']++;
            } elseif (in_array($status, ['leave', 'excused'], true)) {
                $months[$m]['leave_days']++;
            } else {
                $months[$m]['absent_days']++;
            }

            if ($m === $month) {
                $recCarbon = Carbon::parse($dateStr);
                $isHol = isset($holidayMap[$dateStr]) || in_array($recCarbon->dayOfWeek, $weeklyHolidays, true);
                $selectedMonthRecords[] = [
                    'id' => $row->id,
                    'date' => $dateStr,
                    'status' => $status,
                    'check_in_time' => $this->extractArrivalTime($row),
                    'check_out_time' => $row->check_out_at?->format('h:i:s A'),
                    'check_in_method' => $row->check_in_method ?? 'app',
                    'is_holiday' => $isHol,
                    'holiday_title' => $holidayMap[$dateStr] ?? ($isHol ? 'সাপ্তাহিক ছুটি' : null),
                    'remarks' => $row->remarks,
                ];
            }
        }

        $yearPresent = 0;
        $yearOnTime = 0;
        $yearLate = 0;
        $yearAbsent = 0;
        $yearLeave = 0;
        $yearTotal = 0;
        $yearWorking = 0;
        $yearHoliday = 0;

        for ($m = 1; $m <= 12; $m++) {
            $t = $months[$m]['total_days'];
            $months[$m]['percentage'] = $t > 0
                ? round(($months[$m]['present_days'] / $t) * 100, 1)
                : 0.0;

            $yearPresent += $months[$m]['present_days'];
            $yearOnTime += $months[$m]['on_time_days'];
            $yearLate += $months[$m]['late_days'];
            $yearAbsent += $months[$m]['absent_days'];
            $yearLeave += $months[$m]['leave_days'];
            $yearTotal += $t;
            $yearWorking += $months[$m]['working_days'];
            $yearHoliday += $months[$m]['holiday_days'];
        }

        return response()->json([
            'success' => true,
            'year' => $year,
            'month' => $month,
            'today' => [
                'date' => $todayStr,
                'checked_in' => $todayRecord !== null,
                'checked_out' => $todayRecord?->check_out_at !== null,
                'status' => $todayRecord?->status,
                'check_in_time' => $todayRecord ? $this->extractArrivalTime($todayRecord) : null,
                'check_out_time' => $todayRecord?->check_out_at?->format('h:i:s A'),
                'check_in_method' => $todayRecord?->check_in_method,
                'is_holiday' => $todayIsHoliday,
                'holiday_title' => $todayHolidayTitle,
                'remarks' => $todayRecord?->remarks,
            ],
            'month_stats' => $months[$month],
            'year_stats' => [
                'year' => $year,
                'working_days' => $yearWorking,
                'holiday_days' => $yearHoliday,
                'present_days' => $yearPresent,
                'on_time_days' => $yearOnTime,
                'late_days' => $yearLate,
                'absent_days' => $yearAbsent,
                'leave_days' => $yearLeave,
                'total_days' => $yearTotal,
                'percentage' => $yearTotal > 0 ? round(($yearPresent / $yearTotal) * 100, 1) : 0.0,
            ],
            'months' => array_values($months),
            'records' => $selectedMonthRecords,
        ]);
    }

    /**
     * Teacher self check-in or leave marking for today (with duplicate guard, late cutoff, and GPS/institution verification).
     */
    public function myAttendanceCheckIn(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];

        if (! $teacher) {
            return response()->json([
                'success' => false,
                'message' => 'আপনার শিক্ষক প্রোফাইল প্রতিষ্ঠানের সাথে সংযুক্ত নয়।',
            ], 422);
        }

        $validated = $request->validate([
            'status' => ['nullable', 'in:auto,present,late,leave'],
            'remarks' => ['nullable', 'string', 'max:255'],
            'method' => ['nullable', 'in:app,gps,institution_qr'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'checked_in_at' => ['nullable', 'date'],
        ]);

        $now = isset($validated['checked_in_at'])
            ? Carbon::parse((string) $validated['checked_in_at'])
            : Carbon::now();
        $todayStr = $now->toDateString();

        // 130: Strict duplicate check-in prevention on the same day
        $existing = Attendance::where('institution_id', $institutionId)
            ->where('teacher_id', $teacher->id)
            ->whereNull('student_id')
            ->whereDate('date', $todayStr)
            ->first();

        if ($existing) {
            return response()->json([
                'success' => false,
                'error_code' => 'duplicate_check_in',
                'already_checked_in' => true,
                'record' => [
                    'date' => $todayStr,
                    'status' => $existing->status,
                    'check_in_time' => $this->extractArrivalTime($existing),
                    'check_out_time' => $existing->check_out_at?->format('h:i:s A'),
                    'remarks' => $existing->remarks,
                ],
                'message' => 'আজকের Check-in ইতিমধ্যে সম্পন্ন হয়েছে ('.$this->extractArrivalTime($existing).')। একই দিনে পুনরায় Check-in করা যাবে না।',
            ], 409);
        }

        $institution = Institution::find($institutionId);
        $settings = is_array($institution?->id_card_settings) ? $institution->id_card_settings : [];
        $requestedStatus = $validated['status'] ?? 'auto';

        // 131: Verify GPS / Institution-configured check-in geofence when enabled (skipped for leave)
        $geofence = is_array($settings['attendance_geofence'] ?? null) ? $settings['attendance_geofence'] : [];
        $geofenceEnabled = ! empty($geofence['enabled'])
            && isset($geofence['latitude'], $geofence['longitude']);

        $lat = isset($validated['latitude']) ? (float) $validated['latitude'] : null;
        $lng = isset($validated['longitude']) ? (float) $validated['longitude'] : null;

        if ($requestedStatus !== 'leave' && $geofenceEnabled) {
            if ($lat === null || $lng === null) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'gps_required',
                    'message' => 'প্রতিষ্ঠানের নিয়ম অনুযায়ী Check-in করতে GPS লোকেশন চালু করা বাধ্যতামূলক।',
                ], 422);
            }

            $radiusMeters = (float) ($geofence['radius_meters'] ?? 200);
            $distanceMeters = $this->calculateHaversineMeters(
                $lat,
                $lng,
                (float) $geofence['latitude'],
                (float) $geofence['longitude']
            );
            if ($distanceMeters > $radiusMeters) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'outside_geofence',
                    'distance_meters' => round($distanceMeters, 1),
                    'allowed_radius_meters' => $radiusMeters,
                    'message' => 'আপনি প্রতিষ্ঠানের নির্ধারিত সীমার ('.round($radiusMeters).' মিটার) বাইরে রয়েছেন।',
                ], 422);
            }
        }

        // 126: Institution-configured late cutoff (default 09:15)
        $cutoffStr = is_string($settings['late_cutoff_time'] ?? null) && preg_match('/^\d{1,2}:\d{2}$/', $settings['late_cutoff_time'])
            ? $settings['late_cutoff_time']
            : '09:15';
        [$cutoffHour, $cutoffMin] = array_map('intval', explode(':', $cutoffStr));
        $cutoffMoment = $now->copy()->setTime($cutoffHour, $cutoffMin, 0);

        $lateMinutes = 0;
        if ($requestedStatus === 'auto') {
            if ($now->greaterThan($cutoffMoment)) {
                $status = 'late';
                $lateMinutes = (int) $cutoffMoment->diffInMinutes($now);
            } else {
                $status = 'present';
            }
        } else {
            $status = $requestedStatus;
            if ($status === 'late' && $now->greaterThan($cutoffMoment)) {
                $lateMinutes = (int) $cutoffMoment->diffInMinutes($now);
            }
        }

        $timeFormatted = $now->format('h:i:s A');
        $method = $validated['method'] ?? ($lat !== null && $lng !== null ? 'gps' : 'app');
        $note = trim((string) ($validated['remarks'] ?? ''));
        $remarks = $status === 'leave'
            ? ($note !== '' ? "ছুটি: {$note}" : 'ছুটি (টিচার অ্যাপ)')
            : ($note !== '' ? "আগমন: {$timeFormatted} • {$note}" : "আগমন: {$timeFormatted}");

        $record = Attendance::create([
            'institution_id' => $institutionId,
            'student_id' => null,
            'teacher_id' => $teacher->id,
            'date' => $todayStr,
            'status' => $status,
            'check_in_at' => $status === 'leave' ? null : $now,
            'check_in_method' => $method,
            'check_in_lat' => $lat,
            'check_in_lng' => $lng,
            'remarks' => $remarks,
        ]);

        return response()->json([
            'success' => true,
            'already_checked_in' => false,
            'record' => [
                'id' => $record->id,
                'date' => $todayStr,
                'status' => $record->status,
                'check_in_time' => $timeFormatted,
                'check_out_time' => null,
                'check_in_method' => $record->check_in_method,
                'late_minutes' => $lateMinutes,
                'remarks' => $record->remarks,
            ],
            'message' => match ($status) {
                'leave' => 'আজকের ছুটি সফলভাবে রেকর্ড করা হয়েছে।',
                'late' => "আজকের হাজিরা রেকর্ড হয়েছে (দেরিতে আগমন: {$timeFormatted})।",
                default => "আজকের হাজিরা সফলভাবে রেকর্ড হয়েছে (আগমন: {$timeFormatted})।",
            },
        ], 201);
    }

    /**
     * Teacher self check-out for today (Item 125).
     */
    public function myAttendanceCheckOut(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];
        if (! $teacher) {
            return response()->json([
                'success' => false,
                'message' => 'আপনার শিক্ষক প্রোফাইল প্রতিষ্ঠানের সাথে সংযুক্ত নয়।',
            ], 422);
        }

        $validated = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'remarks' => ['nullable', 'string', 'max:255'],
            'checked_out_at' => ['nullable', 'date'],
        ]);

        $now = isset($validated['checked_out_at'])
            ? Carbon::parse((string) $validated['checked_out_at'])
            : Carbon::now();
        $todayStr = $now->toDateString();

        $record = Attendance::where('institution_id', $institutionId)
            ->where('teacher_id', $teacher->id)
            ->whereNull('student_id')
            ->whereDate('date', $todayStr)
            ->first();

        if (! $record) {
            return response()->json([
                'success' => false,
                'error_code' => 'not_checked_in',
                'message' => 'Check-out করার আগে আজকের Check-in সম্পন্ন করতে হবে।',
            ], 422);
        }

        if ($record->check_out_at !== null) {
            return response()->json([
                'success' => false,
                'error_code' => 'already_checked_out',
                'message' => 'আজকের Check-out ইতিমধ্যে সম্পন্ন হয়েছে ('.$record->check_out_at->format('h:i:s A').')।',
            ], 409);
        }

        $timeFormatted = $now->format('h:i:s A');
        $note = trim((string) ($validated['remarks'] ?? ''));
        $updatedRemarks = trim((string) $record->remarks);
        $checkoutTag = "প্রস্থান: {$timeFormatted}".($note !== '' ? " • {$note}" : '');
        $record->update([
            'check_out_at' => $now,
            'check_out_lat' => isset($validated['latitude']) ? (float) $validated['latitude'] : null,
            'check_out_lng' => isset($validated['longitude']) ? (float) $validated['longitude'] : null,
            'remarks' => $updatedRemarks !== '' ? "{$updatedRemarks} | {$checkoutTag}" : $checkoutTag,
        ]);

        return response()->json([
            'success' => true,
            'record' => [
                'id' => $record->id,
                'date' => $todayStr,
                'status' => $record->status,
                'check_in_time' => $this->extractArrivalTime($record),
                'check_out_time' => $timeFormatted,
                'remarks' => $record->remarks,
            ],
            'message' => "আজকের Check-out সফলভাবে রেকর্ড হয়েছে (প্রস্থান: {$timeFormatted})।",
        ]);
    }

    protected function calculateHaversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) * sin($dLng / 2);

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    protected function extractArrivalTime(Attendance $att): string
    {
        if ($att->check_in_at) {
            return $att->check_in_at->format('h:i:s A');
        }
        if (is_string($att->remarks) && preg_match('/(\d{1,2}:\d{2}(?::\d{2})?\s?[AP]M)/i', $att->remarks, $m)) {
            return strtoupper($m[1]);
        }

        return $att->created_at?->format('h:i A') ?? '-';
    }

    /**
     * Get today's QR-scanned and daily attendance log for the QR scanner screen.
     */
    public function qrAttendanceToday(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = $ctx['institution_id'];
        $date = $request->query('date')
            ? Carbon::parse((string) $request->query('date'))->toDateString()
            : Carbon::today()->toDateString();
        $classId = $request->query('class_id') ? (int) $request->query('class_id') : null;
        $sectionId = $request->query('section_id') ? (int) $request->query('section_id') : null;

        $records = Attendance::where('institution_id', $institutionId)
            ->whereDate('date', $date)
            ->with(['student.academicClass:id,name', 'student.section:id,name'])
            ->when($classId || $sectionId, function ($q) use ($classId, $sectionId) {
                $q->whereHas('student', function ($sq) use ($classId, $sectionId) {
                    if ($classId) {
                        $sq->where('academic_class_id', $classId);
                    }
                    if ($sectionId) {
                        $sq->where('section_id', $sectionId);
                    }
                });
            })
            ->latest('updated_at')
            ->take(100)
            ->get();

        $presentCount = $records->whereIn('status', ['present', 'late'])->count();
        $lateCount = $records->where('status', 'late')->count();
        $absentCount = $records->where('status', 'absent')->count();

        $formatted = $records->map(function (Attendance $att) {
            $student = $att->student;

            return [
                'id' => $att->id,
                'student_id' => $att->student_id,
                'name' => $student?->name ?? 'শিক্ষার্থী',
                'roll_number' => $student?->roll_number ?? 0,
                'admission_number' => $student?->admission_number,
                'class_name' => $student?->academicClass?->name,
                'section_name' => $student?->section?->name,
                'status' => $att->status,
                'remarks' => $att->remarks,
                'time' => $att->updated_at?->format('h:i A') ?? '',
            ];
        })->values();

        return response()->json([
            'success' => true,
            'date' => $date,
            'stats' => [
                'present' => $presentCount,
                'late' => $lateCount,
                'absent' => $absentCount,
                'total' => $records->count(),
            ],
            'records' => $formatted,
        ]);
    }

    /**
     * Scan a student's signed QR code (or official ID card admission number) to mark attendance.
     * Protected by auth:sanctum, throttle:qr-scan rate limiter, and HMAC-SHA256 anti-forgery verification.
     * Saves to Attendance, ClassAttendance, and GateAttendance with exact arrival timestamp.
     */
    public function qrAttendanceScan(Request $request, QrTokenService $qrTokenService): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $user = $ctx['user'];
        $teacher = $ctx['teacher'];
        $institutionId = (int) $ctx['institution_id'];

        $validated = $request->validate([
            'qr_data' => ['required', 'string', 'max:500'],
            'date' => ['nullable', 'date'],
            'scanned_at' => ['nullable', 'date'],
            'class_id' => ['nullable', 'integer', 'exists:academic_classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'period_number' => ['nullable', 'integer', 'min:1', 'max:12'],
            'subject_name' => ['nullable', 'string', 'max:255'],
            'status_override' => ['nullable', 'in:auto,present,late'],
        ]);

        $qrData = trim($validated['qr_data']);
        $scanMoment = ! empty($validated['scanned_at'])
            ? Carbon::parse($validated['scanned_at'])->timezone(config('app.timezone'))
            : Carbon::now();
        $date = ! empty($validated['date'])
            ? Carbon::parse($validated['date'])->toDateString()
            : $scanMoment->toDateString();

        $student = null;
        $verificationMethod = 'id_card';

        if ($qrTokenService->isSignedToken($qrData)) {
            $check = $qrTokenService->verifySignedToken($qrData, $institutionId);
            if (! $check['valid']) {
                $errorCode = $check['error_code'] ?? 'forged';
                $statusCode = $errorCode === 'wrong_institution' ? 403 : 422;

                Log::warning('QR attendance security check rejected token', [
                    'error_code' => $errorCode,
                    'teacher_user_id' => $user->id,
                    'institution_id' => $institutionId,
                    'ip' => $request->ip(),
                ]);

                return response()->json([
                    'success' => false,
                    'error_code' => $errorCode,
                    'message' => $check['message'] ?? 'অবৈধ QR কোড।',
                ], $statusCode);
            }

            $student = Student::where('institution_id', $institutionId)
                ->where('id', $check['student_id'])
                ->with(['academicClass:id,name', 'section:id,name', 'institution:id,name'])
                ->first();
            $verificationMethod = 'signed_qr';
        } else {
            // Support Student App QR, School ID Card QR (ESHIKKHA:STUDENT:id:admission),
            // Exam Admit Card QR (ESHIKKHA:ADMIT:id:admission), admission_number, or roll_number
            $lookupCode = $qrData;
            if (preg_match('/^ESHIKKHA:(STUDENT|ADMIT):(\d+):(.+)$/i', $qrData, $matches)) {
                $qrType = strtoupper($matches[1]);
                $parsedId = (int) $matches[2];
                $parsedAdmission = trim($matches[3]);
                $verificationMethod = $qrType === 'ADMIT' ? 'admit_card' : 'id_card';

                // Strict 1-to-1 match by unique student primary key AND admission number within this institution
                $student = Student::where('institution_id', $institutionId)
                    ->where('id', $parsedId)
                    ->where('admission_number', $parsedAdmission)
                    ->with(['academicClass:id,name', 'section:id,name', 'institution:id,name'])
                    ->first();

                if (! $student) {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'forged',
                        'message' => 'জাল বা অমিলযুক্ত QR কোড শনাক্ত হয়েছে। শিক্ষার্থী যাচাই ব্যর্থ হয়েছে।',
                    ], 422);
                }
                $lookupCode = $parsedAdmission;
            }

            if (! $student) {
                $student = Student::where('institution_id', $institutionId)
                    ->where('admission_number', $lookupCode)
                    ->with(['academicClass:id,name', 'section:id,name', 'institution:id,name'])
                    ->first();
            }

            if (! $student && is_numeric($lookupCode)) {
                $student = Student::where('institution_id', $institutionId)
                    ->when($validated['class_id'] ?? null, fn ($q, $c) => $q->where('academic_class_id', $c))
                    ->when($validated['section_id'] ?? null, fn ($q, $s) => $q->where('section_id', $s))
                    ->where('roll_number', (int) $lookupCode)
                    ->with(['academicClass:id,name', 'section:id,name', 'institution:id,name'])
                    ->first();
            }
        }

        if (! $student) {
            return response()->json([
                'success' => false,
                'error_code' => 'not_found',
                'message' => "'{$qrData}' — এই QR কোডের কোনো শিক্ষার্থী পাওয়া যায়নি। বৈধ QR কোড বা ভর্তি নম্বর ব্যবহার করুন।",
            ], 404);
        }

        $existing = Attendance::where('institution_id', $institutionId)
            ->where('student_id', $student->id)
            ->whereDate('date', $date)
            ->first();

        $studentPayload = [
            'id' => $student->id,
            'name' => $student->name,
            'roll_number' => $student->roll_number,
            'admission_number' => $student->admission_number,
            'class_name' => $student->academicClass?->name,
            'section_name' => $student->section?->name,
            'institution_name' => $student->institution?->name,
            'blood_group' => $student->blood_group,
        ];

        if ($existing && in_array($existing->status, ['present', 'late'], true)) {
            $statusBn = $existing->status === 'late'
                ? 'উপস্থিত (দেরি)'
                : 'উপস্থিত';

            return response()->json([
                'success' => true,
                'duplicate' => true,
                'server_verified' => true,
                'verification_status' => 'server_verified',
                'verified_by' => $verificationMethod,
                'date' => $date,
                'time' => $this->extractArrivalTime($existing),
                'scanned_at' => $existing->updated_at?->toIso8601String(),
                'attendance_status' => $existing->status,
                'student' => $studentPayload,
                'message' => "{$student->name} এর হাজিরা আজ ইতিমধ্যে দেওয়া হয়েছে ({$statusBn})।",
            ]);
        }

        $now = $scanMoment;
        $timeFormatted = $now->format('h:i:s A');
        $override = $validated['status_override'] ?? 'auto';
        if ($override === 'present' || $override === 'late') {
            $status = $override;
        } else {
            // Apply Institution's configured late cutoff time (HH:MM), defaulting to 09:15
            $institution = Institution::find($institutionId);
            $cutoffRaw = is_array($institution?->id_card_settings)
                ? (string) ($institution->id_card_settings['late_cutoff_time'] ?? '09:15')
                : '09:15';
            [$cutHour, $cutMinute] = array_pad(explode(':', $cutoffRaw), 2, '15');
            $cutHourInt = max(0, min(23, (int) $cutHour));
            $cutMinInt = max(0, min(59, (int) $cutMinute));
            $status = ($now->hour > $cutHourInt || ($now->hour === $cutHourInt && $now->minute > $cutMinInt))
                ? 'late'
                : 'present';
        }

        $remarks = $status === 'late'
            ? "QR স্ক্যান (দেরিতে উপস্থিত • {$timeFormatted}) - {$user->name}"
            : "QR স্ক্যান (উপস্থিত • {$timeFormatted}) - {$user->name}";

        DB::transaction(function () use (
            $existing,
            $institutionId,
            $student,
            $teacher,
            $date,
            $status,
            $remarks,
            $now,
            $verificationMethod,
            $validated
        ): void {
            if ($existing) {
                $existing->update([
                    'teacher_id' => $teacher?->id ?? $existing->teacher_id,
                    'status' => $status,
                    'remarks' => $remarks,
                ]);
            } else {
                Attendance::create([
                    'institution_id' => $institutionId,
                    'student_id' => $student->id,
                    'teacher_id' => $teacher?->id,
                    'date' => $date,
                    'status' => $status,
                    'remarks' => $remarks,
                ]);
            }

            // Also store exact entry_time in GateAttendance for Student App live time display
            GateAttendance::updateOrCreate(
                [
                    'institution_id' => $institutionId,
                    'student_id' => $student->id,
                    'date' => $date,
                ],
                [
                    'status' => $status,
                    'entry_time' => $now->format('H:i:s'),
                    'gate_number' => $verificationMethod === 'signed_qr'
                        ? 'Signed QR'
                        : ($verificationMethod === 'admit_card' ? 'Admit Card QR' : 'ID Card QR'),
                    'remarks' => $remarks,
                ]
            );

            if ($student->academic_class_id) {
                $periodNumber = $validated['period_number'] ?? 1;
                ClassAttendance::updateOrCreate(
                    [
                        'institution_id' => $institutionId,
                        'student_id' => $student->id,
                        'academic_class_id' => $student->academic_class_id,
                        'date' => $date,
                        'period_number' => $periodNumber,
                    ],
                    [
                        'section_id' => $student->section_id,
                        'subject_name' => $validated['subject_name'] ?? 'QR স্ক্যান হাজিরা',
                        'teacher_id' => $teacher?->id,
                        'status' => $status,
                        'remarks' => $remarks,
                    ]
                );
            }
        });

        $statusText = $status === 'late' ? 'দেরিতে উপস্থিত হয়েছে' : 'উপস্থিত হয়েছে';
        NotificationService::notifyStudent(
            $student,
            'QR স্ক্যান হাজিরা আপডেট',
            "{$student->name} আজ {$date} তারিখে {$timeFormatted}-এ QR স্ক্যানের মাধ্যমে {$statusText}।",
            'qr_attendance',
            ['date' => $date, 'time' => $timeFormatted, 'status' => $status]
        );

        return response()->json([
            'success' => true,
            'duplicate' => false,
            'server_verified' => true,
            'verification_status' => 'server_verified',
            'verified_by' => $verificationMethod,
            'date' => $date,
            'time' => $timeFormatted,
            'scanned_at' => $now->toIso8601String(),
            'attendance_status' => $status,
            'student' => $studentPayload,
            'message' => $status === 'late'
                ? "{$student->name} (রোল #{$student->roll_number}) {$timeFormatted}-এ দেরিতে উপস্থিত হিসেবে সংরক্ষিত হয়েছে!"
                : "{$student->name} (রোল #{$student->roll_number}) {$timeFormatted}-এ উপস্থিত হিসেবে সংরক্ষিত হয়েছে!",
        ]);
    }

    /**
     * Get 12-Month (Jan-Dec) Attendance Report & Individual Student History.
     * Present + Late counts ONCE as present while tracking late days separately.
     */
    public function yearlyAttendance(
        Request $request,
        TeacherAcademicInsightsService $insights,
    ): JsonResponse {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $year = (int) ($request->query('year') ?: Carbon::now()->year);
        $classId = $request->query('class_id') ? (int) $request->query('class_id') : null;
        $sectionId = $request->query('section_id') ? (int) $request->query('section_id') : null;
        $studentId = $request->query('student_id') ? (int) $request->query('student_id') : null;
        $monthRaw = $request->query('month');
        $month = ($monthRaw !== null && $monthRaw !== '') ? (int) $monthRaw : null;

        if ($month !== null && ($month < 1 || $month > 12)) {
            $month = null;
        }

        $report = $insights->buildYearlyAttendanceReport(
            institutionId: (int) $ctx['institution_id'],
            year: $year,
            classId: $classId,
            sectionId: $sectionId,
            studentId: $studentId,
            month: $month,
        );

        return response()->json(array_merge(['success' => true], $report));
    }

    /**
     * AI-Driven Academic Insights, Risk Detection, and Lesson Planning Assistant.
     */
    public function aiInsights(
        Request $request,
        TeacherAcademicInsightsService $insights,
    ): JsonResponse {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $year = (int) ($request->query('year') ?: Carbon::now()->year);
        $data = $insights->buildAiInsights(
            institutionId: (int) $ctx['institution_id'],
            teacher: $ctx['teacher'],
            year: $year,
        );

        return response()->json([
            'success' => true,
            'insights' => $data,
        ]);
    }

    /**
     * Format a ClassReport with teacher info, timeline status, and strict edit ownership flag.
     *
     * @return array<string, mixed>
     */
    protected function formatClassReport(ClassReport $report, ?Teacher $currentTeacher): array
    {
        $today = Carbon::today()->toDateString();
        $dateStr = $report->date?->toDateString() ?? substr((string) $report->date, 0, 10);
        $planType = $report->plan_type ?: ($report->class_conducted ? 'completed' : 'cancelled');

        if ($planType === 'planned' || $dateStr > $today) {
            $timelineStatus = 'upcoming';
        } elseif ($dateStr === $today) {
            $timelineStatus = 'today';
        } else {
            $timelineStatus = 'past';
        }

        return [
            'id' => $report->id,
            'institution_id' => $report->institution_id,
            'teacher_id' => $report->teacher_id,
            'teacher_name' => $report->teacher?->name ?? 'শিক্ষক',
            'teacher_designation' => $report->teacher?->designation,
            'academic_class_id' => $report->academic_class_id,
            'academic_class' => $report->academicClass ? [
                'id' => $report->academicClass->id,
                'name' => $report->academicClass->name,
            ] : null,
            'section_id' => $report->section_id,
            'section' => $report->section ? [
                'id' => $report->section->id,
                'name' => $report->section->name,
            ] : null,
            'subject_id' => $report->subject_id,
            'subject_name' => $report->subject_name,
            'book_name' => $report->book_name,
            'chapter_name' => $report->chapter_name,
            'page_number' => $report->page_number,
            'period_number' => $report->period_number ?? 1,
            'date' => $dateStr,
            'class_conducted' => (bool) $report->class_conducted,
            'plan_type' => $planType,
            'timeline_status' => $timelineStatus,
            'cancellation_reason' => $report->cancellation_reason,
            'topics_covered' => $report->topics_covered,
            'homework_assigned' => $report->homework_assigned,
            'next_class_plan' => $report->next_class_plan,
            'next_class_date' => $report->next_class_date?->toDateString(),
            'present_count' => $report->present_count,
            'absent_count' => $report->absent_count,
            'remarks' => $report->remarks,
            'can_edit' => $currentTeacher !== null && $report->teacher_id === $currentTeacher->id,
        ];
    }

    /**
     * Format a Homework record with assigned date, teacher info, timeline status, and edit ownership flag.
     *
     * @return array<string, mixed>
     */
    protected function formatHomework(Homework $hw, ?Teacher $currentTeacher): array
    {
        $today = Carbon::today()->toDateString();
        $assignedStr = $hw->assigned_date?->toDateString()
            ?? $hw->created_at?->toDateString()
            ?? $hw->due_date?->toDateString()
            ?? $today;
        $dueStr = $hw->due_date?->toDateString() ?? $today;

        if ($assignedStr > $today || $dueStr > $today) {
            $timelineStatus = $assignedStr === $today ? 'today' : 'upcoming';
        } elseif ($assignedStr === $today || $dueStr === $today) {
            $timelineStatus = 'today';
        } else {
            $timelineStatus = 'past';
        }

        $rawStatus = (string) ($hw->status ?? 'pending');
        $isOverdue = $dueStr < $today && ! in_array($rawStatus, ['cancelled', 'completed'], true);
        $displayStatus = $rawStatus === 'cancelled'
            ? 'cancelled'
            : ($isOverdue ? 'overdue' : $rawStatus);

        return [
            'id' => $hw->id,
            'is_overdue' => $isOverdue,
            'display_status' => $displayStatus,
            'institution_id' => $hw->institution_id,
            'teacher_id' => $hw->teacher_id,
            'teacher_name' => $hw->teacher?->name ?? 'শিক্ষক',
            'teacher_designation' => $hw->teacher?->designation,
            'academic_class_id' => $hw->academic_class_id,
            'academic_class' => $hw->academicClass ? [
                'id' => $hw->academicClass->id,
                'name' => $hw->academicClass->name,
            ] : null,
            'section_id' => $hw->section_id,
            'section' => $hw->section ? [
                'id' => $hw->section->id,
                'name' => $hw->section->name,
            ] : null,
            'subject' => $hw->subject,
            'book_name' => $hw->book_name,
            'chapter_name' => $hw->chapter_name,
            'page_number' => $hw->page_number,
            'title' => $hw->title,
            'description' => $hw->description,
            'assigned_date' => $assignedStr,
            'due_date' => $dueStr,
            'total_marks' => $hw->total_marks ?? 100,
            'status' => $hw->status ?? 'pending',
            'submissions_count' => (int) ($hw->submissions_count ?? 0),
            'graded_count' => (int) ($hw->graded_count ?? 0),
            'timeline_status' => $timelineStatus,
            'can_edit' => $currentTeacher !== null && $hw->teacher_id === $currentTeacher->id,
        ];
    }

    /**
     * Submit School Gate Entry & Exit Attendance.
     * Automatically dispatches push notification to guardians.
     */
    public function submitGateAttendance(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $user = $ctx['user'];
        $institutionId = $ctx['institution_id'];

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'allow_edit' => ['nullable', 'boolean'],
            'attendances' => ['required', 'array', 'min:1'],
            'attendances.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'attendances.*.status' => ['required', 'in:present,late,absent,left_early'],
            'attendances.*.is_late' => ['nullable', 'boolean'],
            'attendances.*.entry_time' => ['nullable', 'string'],
            'attendances.*.exit_time' => ['nullable', 'string'],
            'attendances.*.gate_number' => ['nullable', 'string'],
        ]);

        $studentIds = collect($validated['attendances'])->pluck('student_id')->unique();
        $studentsById = Student::where('institution_id', $institutionId)
            ->whereIn('id', $studentIds)
            ->get()
            ->keyBy('id');

        $dateFormatted = Carbon::parse($validated['date'])->format('Y-m-d');
        $allowEdit = (bool) ($validated['allow_edit'] ?? false);

        if (! $allowEdit && $studentsById->isNotEmpty()) {
            $alreadyExists = GateAttendance::where('institution_id', $institutionId)
                ->whereIn('student_id', $studentsById->keys())
                ->whereDate('date', $dateFormatted)
                ->exists();

            if ($alreadyExists) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'duplicate_attendance',
                    'message' => 'এই তারিখের গেট হাজিরা ইতিমধ্যে জমা দেওয়া হয়েছে। পরিবর্তনের জন্য Edit নিশ্চিত করুন।',
                ], 409);
            }
        }
        $savedCount = 0;

        foreach ($validated['attendances'] as $item) {
            $student = $studentsById->get($item['student_id']);
            if (! $student) {
                continue;
            }

            $resolvedStatus = (! empty($item['is_late']) && $item['status'] === 'present')
                ? 'late'
                : $item['status'];

            $gateRecord = GateAttendance::where('institution_id', $institutionId)
                ->where('student_id', $student->id)
                ->whereDate('date', $dateFormatted)
                ->first();

            $payload = [
                'status' => $resolvedStatus,
                'entry_time' => $item['entry_time'] ?? Carbon::now()->format('H:i:s'),
                'exit_time' => $item['exit_time'] ?? null,
                'gate_number' => $item['gate_number'] ?? 'Gate 1',
                'remarks' => 'Scanned by '.$user->name,
            ];

            if ($gateRecord) {
                $gateRecord->update($payload);
            } else {
                GateAttendance::create(array_merge($payload, [
                    'institution_id' => $institutionId,
                    'student_id' => $student->id,
                    'date' => $dateFormatted,
                ]));
            }

            $timeStr = $item['entry_time'] ?? Carbon::now()->format('h:i A');
            $statusBangla = match ($resolvedStatus) {
                'late' => 'দেরিতে স্কুলে উপস্থিত হয়েছে',
                'absent' => 'আজ স্কুলে অনুপস্থিত রয়েছে',
                'left_early' => 'নির্ধারিত সময়ের আগে স্কুল ত্যাগ করেছে',
                default => 'স্কুলে প্রবেশ করেছে',
            };

            NotificationService::notifyStudent(
                $student,
                'স্কুল গেট উপস্থিতি আপডেট',
                "আপনার সন্তান {$student->name} আজ {$timeStr}-এ {$statusBangla}।",
                'gate_entry',
                ['date' => $dateFormatted, 'status' => $resolvedStatus]
            );
            $savedCount++;
        }

        return response()->json([
            'success' => true,
            'saved_count' => $savedCount,
            'message' => 'স্কুল গেট উপস্থিতি সফলভাবে সংরক্ষিত ও অভিভাবকদের নোটিফাই করা হয়েছে!',
        ]);
    }

    /**
     * Submit Class/Period Attendance.
     * Supports Present + Late dual selection: `late` counts ONCE as present and syncs to Student App.
     */
    public function submitClassAttendance(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $user = $ctx['user'];
        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];

        $validated = $request->validate([
            'academic_class_id' => ['required', 'integer', 'exists:academic_classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'subject_name' => ['nullable', 'string', 'max:255'],
            'period_number' => ['nullable', 'integer', 'min:1', 'max:12'],
            'date' => ['required', 'date'],
            'allow_edit' => ['nullable', 'boolean'],
            'attendances' => ['required', 'array', 'min:1'],
            'attendances.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'attendances.*.status' => ['required', 'in:present,absent,late,excused'],
            'attendances.*.is_late' => ['nullable', 'boolean'],
        ]);

        $classExists = AcademicClass::where('institution_id', $institutionId)
            ->where('id', $validated['academic_class_id'])
            ->exists();
        if (! $classExists) {
            return response()->json([
                'success' => false,
                'error_code' => 'invalid_class_section',
                'message' => 'নির্বাচিত শ্রেণিটি আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
            ], 403);
        }

        if (! empty($validated['section_id'])) {
            $sectionValid = Section::where('institution_id', $institutionId)
                ->where('id', $validated['section_id'])
                ->where('academic_class_id', $validated['academic_class_id'])
                ->exists();
            if (! $sectionValid) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'invalid_class_section',
                    'message' => 'নির্বাচিত শাখাটি এই শ্রেণির সাথে সামঞ্জস্যপূর্ণ নয়।',
                ], 422);
            }
        }

        $studentIds = collect($validated['attendances'])->pluck('student_id')->unique();
        $validStudentIds = Student::where('institution_id', $institutionId)
            ->whereIn('id', $studentIds)
            ->pluck('id')
            ->flip();

        $dateFormatted = Carbon::parse($validated['date'])->format('Y-m-d');
        $periodNumber = $validated['period_number'] ?? 1;
        $allowEdit = (bool) ($validated['allow_edit'] ?? false);

        // Enforce duplicate submission prevention & original-teacher edit permission
        $existingRecords = ClassAttendance::where('institution_id', $institutionId)
            ->where('academic_class_id', $validated['academic_class_id'])
            ->whereDate('date', $dateFormatted)
            ->where('period_number', $periodNumber)
            ->whereIn('student_id', $validStudentIds->keys())
            ->get()
            ->keyBy('student_id');

        if ($existingRecords->isNotEmpty()) {
            $foreignTeacherRecord = $existingRecords->first(function (ClassAttendance $rec) use ($teacher): bool {
                return $rec->teacher_id !== null
                    && $teacher !== null
                    && (int) $rec->teacher_id !== (int) $teacher->id;
            });

            if ($foreignTeacherRecord) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'edit_forbidden',
                    'message' => 'অন্য শিক্ষকের জমা দেওয়া হাজিরা পরিবর্তন করার অনুমতি আপনার নেই।',
                ], 403);
            }

            if (! $allowEdit) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'duplicate_attendance',
                    'message' => 'এই পিরিয়ডের হাজিরা ইতিমধ্যে জমা দেওয়া হয়েছে। পরিবর্তন করতে চাইলে Edit নিশ্চিত করুন।',
                ], 409);
            }
        }
        $savedCount = 0;
        $presentCount = 0;
        $lateCount = 0;
        $absentCount = 0;

        foreach ($validated['attendances'] as $item) {
            if (! isset($validStudentIds[$item['student_id']])) {
                continue;
            }

            // Present + Late dual press resolves cleanly to 'late' (counted ONCE as present)
            $resolvedStatus = (! empty($item['is_late']) && $item['status'] === 'present')
                ? 'late'
                : $item['status'];

            if ($resolvedStatus === 'late') {
                $presentCount++;
                $lateCount++;
            } elseif ($resolvedStatus === 'present') {
                $presentCount++;
            } elseif ($resolvedStatus === 'absent') {
                $absentCount++;
            }

            $classRecord = ClassAttendance::where('institution_id', $institutionId)
                ->where('student_id', $item['student_id'])
                ->where('academic_class_id', $validated['academic_class_id'])
                ->whereDate('date', $dateFormatted)
                ->where('period_number', $periodNumber)
                ->first();

            $payload = [
                'section_id' => $validated['section_id'] ?? null,
                'subject_id' => $validated['subject_id'] ?? null,
                'subject_name' => $validated['subject_name'] ?? 'সাধারণ ক্লাস',
                'teacher_id' => $teacher?->id,
                'status' => $resolvedStatus,
                'remarks' => $resolvedStatus === 'late'
                    ? 'উপস্থিত (দেরিতে) - '.$user->name
                    : 'Class attendance submitted by '.$user->name,
            ];

            if ($classRecord) {
                $classRecord->update($payload);
            } else {
                ClassAttendance::create(array_merge($payload, [
                    'institution_id' => $institutionId,
                    'student_id' => $item['student_id'],
                    'academic_class_id' => $validated['academic_class_id'],
                    'date' => $dateFormatted,
                    'period_number' => $periodNumber,
                ]));
            }

            // Sync daily attendance record so Student App analytics stay up to date
            Attendance::updateOrCreate(
                [
                    'institution_id' => $institutionId,
                    'student_id' => $item['student_id'],
                    'date' => $dateFormatted,
                ],
                [
                    'teacher_id' => $teacher?->id,
                    'status' => $resolvedStatus,
                    'remarks' => $payload['remarks'],
                ]
            );

            $savedCount++;
        }

        return response()->json([
            'success' => true,
            'saved_count' => $savedCount,
            'present_count' => $presentCount,
            'late_count' => $lateCount,
            'absent_count' => $absentCount,
            'message' => "হাজিরা সংরক্ষিত হয়েছে! মোট উপস্থিত: {$presentCount} (দেরিতে: {$lateCount}), অনুপস্থিত: {$absentCount}",
        ]);
    }

    /**
     * Submit daily or future planned class report (visible to students; never deletable).
     */
    public function submitClassReport(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];

        if (! $teacher) {
            return response()->json([
                'success' => false,
                'message' => 'আপনার শিক্ষক প্রোফাইল প্রতিষ্ঠানের সাথে সংযুক্ত নয়। অ্যাডমিনের সাথে যোগাযোগ করুন।',
            ], 422);
        }

        $validated = $request->validate([
            'academic_class_id' => ['required', 'integer', 'exists:academic_classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'subject_name' => ['required', 'string', 'max:255'],
            'book_name' => ['nullable', 'string', 'max:255'],
            'chapter_name' => ['nullable', 'string', 'max:255'],
            'page_number' => ['nullable', 'string', 'max:100'],
            'period_number' => ['nullable', 'integer', 'min:1', 'max:12'],
            'date' => ['required', 'date'],
            'class_conducted' => ['required', 'boolean'],
            'plan_type' => ['nullable', 'in:completed,cancelled,planned'],
            'cancellation_reason' => ['nullable', 'string', 'required_if:class_conducted,false'],
            'topics_covered' => ['nullable', 'string'],
            'homework_assigned' => ['nullable', 'string'],
            'next_class_plan' => ['nullable', 'string'],
            'next_class_date' => ['nullable', 'date'],
            'present_count' => ['nullable', 'integer', 'min:0'],
            'absent_count' => ['nullable', 'integer', 'min:0'],
            'remarks' => ['nullable', 'string'],
        ]);

        $classExists = AcademicClass::where('institution_id', $institutionId)
            ->where('id', $validated['academic_class_id'])
            ->exists();
        if (! $classExists) {
            return response()->json([
                'success' => false,
                'message' => 'নির্বাচিত শ্রেণিটি আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
            ], 403);
        }

        $dateStr = Carbon::parse($validated['date'])->format('Y-m-d');
        $periodNumber = (int) ($validated['period_number'] ?? 1);
        $today = Carbon::today()->toDateString();
        $planType = $validated['plan_type']
            ?? (! $validated['class_conducted'] ? 'cancelled' : ($dateStr > $today ? 'planned' : 'completed'));

        // Prevent duplicate Class Report for the same class/section/date/period
        $duplicateExists = ClassReport::where('institution_id', $institutionId)
            ->where('academic_class_id', $validated['academic_class_id'])
            ->where('section_id', $validated['section_id'] ?? null)
            ->whereDate('date', $dateStr)
            ->where('period_number', $periodNumber)
            ->exists();

        if ($duplicateExists) {
            return response()->json([
                'success' => false,
                'error_code' => 'duplicate_class_report',
                'message' => 'এই তারিখের এই পিরিয়ডের ক্লাস রিপোর্ট ইতিমধ্যে জমা দেওয়া হয়েছে। পরিবর্তনের জন্য Edit ব্যবহার করুন।',
            ], 409);
        }

        // Auto-populate present/absent counts from ClassAttendance if not explicitly passed
        $presentCount = $validated['present_count'] ?? null;
        $absentCount = $validated['absent_count'] ?? null;
        if ($planType !== 'cancelled' && ($presentCount === null || $absentCount === null)) {
            $periodAtt = ClassAttendance::where('institution_id', $institutionId)
                ->where('academic_class_id', $validated['academic_class_id'])
                ->when($validated['section_id'] ?? null, fn ($q, $sec) => $q->where('section_id', $sec))
                ->whereDate('date', $dateStr)
                ->where('period_number', $periodNumber)
                ->get(['status']);
            if ($periodAtt->isNotEmpty()) {
                $presentCount ??= $periodAtt->whereIn('status', ['present', 'late'])->count();
                $absentCount ??= $periodAtt->where('status', 'absent')->count();
            }
        }

        $report = ClassReport::create([
            'institution_id' => $institutionId,
            'teacher_id' => $teacher->id,
            'academic_class_id' => $validated['academic_class_id'],
            'section_id' => $validated['section_id'] ?? null,
            'subject_id' => $validated['subject_id'] ?? null,
            'subject_name' => $validated['subject_name'],
            'book_name' => $validated['book_name'] ?? null,
            'chapter_name' => $validated['chapter_name'] ?? null,
            'page_number' => $validated['page_number'] ?? null,
            'period_number' => $periodNumber,
            'date' => $dateStr,
            'class_conducted' => $planType === 'cancelled' ? false : true,
            'plan_type' => $planType,
            'cancellation_reason' => $validated['cancellation_reason'] ?? null,
            'topics_covered' => $validated['topics_covered'] ?? null,
            'homework_assigned' => $validated['homework_assigned'] ?? null,
            'next_class_plan' => $validated['next_class_plan'] ?? null,
            'next_class_date' => ! empty($validated['next_class_date'])
                ? Carbon::parse($validated['next_class_date'])->format('Y-m-d')
                : null,
            'present_count' => $presentCount,
            'absent_count' => $absentCount,
            'remarks' => $validated['remarks'] ?? null,
        ]);

        $report->load(['academicClass:id,name', 'section:id,name', 'teacher:id,name,designation']);

        $students = Student::where('institution_id', $institutionId)
            ->where('academic_class_id', $validated['academic_class_id'])
            ->when($validated['section_id'] ?? null, fn ($q, $sec) => $q->where('section_id', $sec))
            ->get();

        if ($planType === 'cancelled') {
            $notifTitle = "ক্লাস বাতিল বিজ্ঞপ্তি ({$validated['subject_name']})";
            $notifBody = "{$dateStr} তারিখের {$validated['subject_name']} ক্লাস অনুষ্ঠিত হয়নি। কারণ: ".($validated['cancellation_reason'] ?? 'অনিবার্য কারণ');
            $notifType = 'class_cancelled';
        } elseif ($planType === 'planned') {
            $notifTitle = "আসন্ন ক্লাস পরিকল্পনা ({$validated['subject_name']})";
            $notifBody = "{$dateStr} তারিখের নির্ধারিত পাঠ: ".($validated['topics_covered'] ?? $validated['next_class_plan'] ?? 'পাঠ পরিকল্পনা যুক্ত হয়েছে');
            $notifType = 'class_plan';
        } else {
            $notifTitle = "দৈনিক ক্লাস রিপোর্ট ({$validated['subject_name']})";
            $notifBody = 'পাঠ: '.($validated['topics_covered'] ?? 'নির্ধারিত পাঠ সম্পন্ন হয়েছে');
            if (! empty($validated['homework_assigned'])) {
                $notifBody .= ' | হোমওয়ার্ক: '.$validated['homework_assigned'];
            }
            $notifType = 'class_report';
        }

        foreach ($students as $st) {
            NotificationService::notifyStudent($st, $notifTitle, $notifBody, $notifType, [
                'class_report_id' => $report->id,
                'subject' => $validated['subject_name'],
                'date' => $dateStr,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => match ($planType) {
                'cancelled' => 'ক্লাস বাতিলের তথ্য সংরক্ষিত হয়েছে এবং শিক্ষার্থীদের নোটিফাই করা হয়েছে!',
                'planned' => 'ভবিষ্যৎ ক্লাস পরিকল্পনা সফলভাবে সংরক্ষিত হয়েছে এবং স্টুডেন্ট অ্যাপে দৃশ্যমান হবে!',
                default => 'দৈনিক ক্লাস রিপোর্ট সফলভাবে জমা দেওয়া হয়েছে!',
            },
            'report' => $this->formatClassReport($report, $teacher),
        ]);
    }

    /**
     * Update an existing class report. ONLY the responsible teacher who created it may edit.
     * Deletion is intentionally prohibited across the system.
     */
    public function updateClassReport(Request $request, ClassReport $classReport): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        if (! $teacher || $classReport->institution_id !== $ctx['institution_id'] || $classReport->teacher_id !== $teacher->id) {
            return response()->json([
                'success' => false,
                'message' => 'শুধুমাত্র এই ক্লাসের দায়িত্বপ্রাপ্ত শিক্ষক রিপোর্টটি পরিবর্তন করতে পারবেন। অন্য কেউ এটি পরিবর্তন বা মুছতে পারবেন না।',
            ], 403);
        }

        $validated = $request->validate([
            'subject_name' => ['sometimes', 'required', 'string', 'max:255'],
            'book_name' => ['nullable', 'string', 'max:255'],
            'chapter_name' => ['nullable', 'string', 'max:255'],
            'page_number' => ['nullable', 'string', 'max:100'],
            'period_number' => ['nullable', 'integer', 'min:1', 'max:12'],
            'date' => ['sometimes', 'required', 'date'],
            'class_conducted' => ['sometimes', 'required', 'boolean'],
            'plan_type' => ['nullable', 'in:completed,cancelled,planned'],
            'cancellation_reason' => ['nullable', 'string'],
            'topics_covered' => ['nullable', 'string'],
            'homework_assigned' => ['nullable', 'string'],
            'next_class_plan' => ['nullable', 'string'],
            'next_class_date' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string'],
        ]);

        $dateStr = isset($validated['date'])
            ? Carbon::parse($validated['date'])->format('Y-m-d')
            : $classReport->date?->toDateString();

        $planType = $validated['plan_type'] ?? $classReport->plan_type ?? 'completed';
        $conducted = array_key_exists('class_conducted', $validated)
            ? (bool) $validated['class_conducted']
            : ($planType !== 'cancelled');

        $classReport->update([
            'subject_name' => $validated['subject_name'] ?? $classReport->subject_name,
            'book_name' => array_key_exists('book_name', $validated)
                ? $validated['book_name']
                : $classReport->book_name,
            'chapter_name' => array_key_exists('chapter_name', $validated)
                ? $validated['chapter_name']
                : $classReport->chapter_name,
            'page_number' => array_key_exists('page_number', $validated)
                ? $validated['page_number']
                : $classReport->page_number,
            'period_number' => $validated['period_number'] ?? $classReport->period_number,
            'date' => $dateStr,
            'class_conducted' => $planType === 'cancelled' ? false : $conducted,
            'plan_type' => $planType,
            'cancellation_reason' => array_key_exists('cancellation_reason', $validated)
                ? $validated['cancellation_reason']
                : $classReport->cancellation_reason,
            'topics_covered' => array_key_exists('topics_covered', $validated)
                ? $validated['topics_covered']
                : $classReport->topics_covered,
            'homework_assigned' => array_key_exists('homework_assigned', $validated)
                ? $validated['homework_assigned']
                : $classReport->homework_assigned,
            'next_class_plan' => array_key_exists('next_class_plan', $validated)
                ? $validated['next_class_plan']
                : $classReport->next_class_plan,
            'next_class_date' => array_key_exists('next_class_date', $validated)
                ? (! empty($validated['next_class_date']) ? Carbon::parse($validated['next_class_date'])->format('Y-m-d') : null)
                : $classReport->next_class_date,
            'remarks' => array_key_exists('remarks', $validated)
                ? $validated['remarks']
                : $classReport->remarks,
        ]);

        $classReport->load(['academicClass:id,name', 'section:id,name', 'teacher:id,name,designation']);

        return response()->json([
            'success' => true,
            'message' => 'ক্লাস রিপোর্ট সফলভাবে হালনাগাদ করা হয়েছে!',
            'report' => $this->formatClassReport($classReport, $teacher),
        ]);
    }

    /**
     * Get full-year class reports archive (past, today, and future plans) for the institution.
     */
    public function getClassReports(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];
        $year = $request->query('year') ? (int) $request->query('year') : null;
        $month = $request->query('month') ? (int) $request->query('month') : null;
        $classId = $request->query('class_id') ? (int) $request->query('class_id') : null;
        $sectionId = $request->query('section_id') ? (int) $request->query('section_id') : null;
        $timeline = (string) ($request->query('timeline') ?? 'all');
        $today = Carbon::today()->toDateString();

        $query = ClassReport::where('institution_id', $institutionId)
            ->with(['academicClass:id,name', 'section:id,name', 'teacher:id,name,designation'])
            ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->when($year, function ($q) use ($year, $month) {
                if ($month && $month >= 1 && $month <= 12) {
                    $start = Carbon::create($year, $month, 1)->startOfMonth()->toDateString();
                    $end = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
                } else {
                    $start = Carbon::create($year, 1, 1)->toDateString();
                    $end = Carbon::create($year, 12, 31)->toDateString();
                }
                $q->whereBetween('date', [$start, $end]);
            });

        if ($timeline === 'past') {
            $query->whereDate('date', '<', $today);
        } elseif ($timeline === 'today') {
            $query->whereDate('date', $today);
        } elseif ($timeline === 'upcoming') {
            $query->where(function ($q) use ($today) {
                $q->whereDate('date', '>', $today)->orWhere('plan_type', 'planned');
            });
        }

        $summaryRows = (clone $query)->get(['class_conducted', 'plan_type', 'homework_assigned', 'present_count', 'absent_count']);
        $summary = [
            'total_reports' => $summaryRows->count(),
            'conducted_count' => $summaryRows->where('class_conducted', true)->count(),
            'cancelled_count' => $summaryRows->filter(fn ($r) => ! $r->class_conducted || $r->plan_type === 'cancelled')->count(),
            'with_homework_count' => $summaryRows->filter(fn ($r) => trim((string) ($r->homework_assigned ?? '')) !== '')->count(),
            'total_present' => (int) $summaryRows->sum('present_count'),
            'total_absent' => (int) $summaryRows->sum('absent_count'),
        ];

        $paginated = $query->orderByDesc('date')->orderByDesc('id')->paginate(50);
        $formatted = $paginated->getCollection()->map(
            fn (ClassReport $r) => $this->formatClassReport($r, $teacher)
        );
        $paginated->setCollection($formatted);

        return response()->json([
            'success' => true,
            'summary' => $summary,
            'reports' => $paginated,
        ]);
    }

    /**
     * Submit Homework (past, today, or future scheduled date) for class/section.
     */
    public function submitHomework(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];

        $validated = $request->validate([
            'academic_class_id' => ['required', 'integer', 'exists:academic_classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'subject' => ['required', 'string', 'max:255'],
            'book_name' => ['nullable', 'string', 'max:255'],
            'chapter_name' => ['nullable', 'string', 'max:255'],
            'page_number' => ['nullable', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'assigned_date' => ['nullable', 'date'],
            'due_date' => ['required', 'date'],
            'total_marks' => ['nullable', 'integer', 'min:1'],
            'color_theme' => ['nullable', 'string', 'max:50'],
        ]);

        $classExists = AcademicClass::where('institution_id', $institutionId)
            ->where('id', $validated['academic_class_id'])
            ->exists();
        if (! $classExists) {
            return response()->json([
                'success' => false,
                'message' => 'নির্বাচিত শ্রেণিটি আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
            ], 403);
        }

        $assignedDate = ! empty($validated['assigned_date'])
            ? Carbon::parse($validated['assigned_date'])->format('Y-m-d')
            : Carbon::today()->format('Y-m-d');
        $dueDate = Carbon::parse($validated['due_date'])->format('Y-m-d');

        if ($dueDate < $assignedDate) {
            return response()->json([
                'success' => false,
                'error_code' => 'invalid_date_range',
                'message' => 'জমা দেওয়ার শেষ তারিখ পড়া দেওয়ার তারিখের আগে হতে পারবে না।',
            ], 422);
        }

        $duplicateHw = Homework::where('institution_id', $institutionId)
            ->where('academic_class_id', $validated['academic_class_id'])
            ->where('section_id', $validated['section_id'] ?? null)
            ->where('subject', $validated['subject'])
            ->where('title', $validated['title'])
            ->whereDate('due_date', $dueDate)
            ->where('status', '!=', 'cancelled')
            ->exists();

        if ($duplicateHw) {
            return response()->json([
                'success' => false,
                'error_code' => 'duplicate_homework',
                'message' => 'একই শ্রেণি, বিষয় ও শিরোনামের হোমওয়ার্ক ইতিমধ্যে তৈরি করা হয়েছে।',
            ], 409);
        }

        $hw = Homework::create([
            'institution_id' => $institutionId,
            'teacher_id' => $teacher?->id,
            'academic_class_id' => $validated['academic_class_id'],
            'section_id' => $validated['section_id'] ?? null,
            'subject' => $validated['subject'],
            'book_name' => $validated['book_name'] ?? null,
            'chapter_name' => $validated['chapter_name'] ?? null,
            'page_number' => $validated['page_number'] ?? null,
            'title' => $validated['title'],
            'description' => $validated['description'],
            'assigned_date' => $assignedDate,
            'due_date' => $dueDate,
            'total_marks' => $validated['total_marks'] ?? 100,
            'status' => 'pending',
            'color_theme' => $validated['color_theme'] ?? 'emerald',
        ]);

        $hw->load(['academicClass:id,name', 'section:id,name', 'teacher:id,name,designation']);

        $students = Student::where('institution_id', $institutionId)
            ->where('academic_class_id', $validated['academic_class_id'])
            ->when($validated['section_id'] ?? null, fn ($q, $sec) => $q->where('section_id', $sec))
            ->get();

        foreach ($students as $st) {
            NotificationService::notifyStudent(
                $st,
                "নতুন হোমওয়ার্ক: {$validated['subject']}",
                "{$validated['title']} (পড়া তারিখ: {$assignedDate}, জমা দেওয়ার শেষ তারিখ: {$dueDate})",
                'homework',
                ['homework_id' => $hw->id, 'assigned_date' => $assignedDate, 'due_date' => $dueDate]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'হোমওয়ার্ক সফলভাবে সংরক্ষিত হয়েছে এবং স্টুডেন্ট অ্যাপে দৃশ্যমান হয়েছে!',
            'homework' => $this->formatHomework($hw, $teacher),
        ]);
    }

    /**
     * Update an existing homework. ONLY the responsible teacher who created it may edit.
     * Deletion is intentionally prohibited so yearly academic history stays intact.
     */
    public function updateHomework(Request $request, Homework $homework): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        if (! $teacher || $homework->institution_id !== $ctx['institution_id'] || $homework->teacher_id !== $teacher->id) {
            return response()->json([
                'success' => false,
                'message' => 'শুধুমাত্র দায়িত্বপ্রাপ্ত শিক্ষক এই হোমওয়ার্কটি পরিবর্তন করতে পারবেন।',
            ], 403);
        }

        $validated = $request->validate([
            'subject' => ['sometimes', 'required', 'string', 'max:255'],
            'book_name' => ['nullable', 'string', 'max:255'],
            'chapter_name' => ['nullable', 'string', 'max:255'],
            'page_number' => ['nullable', 'string', 'max:100'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string'],
            'assigned_date' => ['nullable', 'date'],
            'due_date' => ['sometimes', 'required', 'date'],
            'total_marks' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:pending,assigned,cancelled,completed'],
        ]);

        $nextAssigned = array_key_exists('assigned_date', $validated) && $validated['assigned_date']
            ? Carbon::parse($validated['assigned_date'])->format('Y-m-d')
            : ($homework->assigned_date?->toDateString() ?? Carbon::today()->toDateString());
        $nextDue = isset($validated['due_date'])
            ? Carbon::parse($validated['due_date'])->format('Y-m-d')
            : ($homework->due_date?->toDateString() ?? $nextAssigned);

        if ($nextDue < $nextAssigned) {
            return response()->json([
                'success' => false,
                'error_code' => 'invalid_date_range',
                'message' => 'জমা দেওয়ার শেষ তারিখ পড়া দেওয়ার তারিখের আগে হতে পারবে না।',
            ], 422);
        }

        $homework->update([
            'subject' => $validated['subject'] ?? $homework->subject,
            'book_name' => array_key_exists('book_name', $validated)
                ? $validated['book_name']
                : $homework->book_name,
            'chapter_name' => array_key_exists('chapter_name', $validated)
                ? $validated['chapter_name']
                : $homework->chapter_name,
            'page_number' => array_key_exists('page_number', $validated)
                ? $validated['page_number']
                : $homework->page_number,
            'title' => $validated['title'] ?? $homework->title,
            'description' => $validated['description'] ?? $homework->description,
            'assigned_date' => $nextAssigned,
            'due_date' => $nextDue,
            'total_marks' => $validated['total_marks'] ?? $homework->total_marks,
            'status' => $validated['status'] ?? $homework->status,
        ]);

        $homework->load(['academicClass:id,name', 'section:id,name', 'teacher:id,name,designation']);

        return response()->json([
            'success' => true,
            'message' => 'হোমওয়ার্ক সফলভাবে হালনাগাদ করা হয়েছে!',
            'homework' => $this->formatHomework($homework, $teacher),
        ]);
    }

    /**
     * Get full-year Homework archive (past, today, and future scheduled dates).
     */
    public function getHomeworkList(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];
        $year = $request->query('year') ? (int) $request->query('year') : null;
        $month = $request->query('month') ? (int) $request->query('month') : null;
        $classId = $request->query('class_id') ? (int) $request->query('class_id') : null;
        $sectionId = $request->query('section_id') ? (int) $request->query('section_id') : null;
        $timeline = (string) ($request->query('timeline') ?? 'all');
        $today = Carbon::today()->toDateString();

        $query = Homework::where('institution_id', $institutionId)
            ->with(['academicClass:id,name', 'section:id,name', 'teacher:id,name,designation'])
            ->withCount([
                'submissions',
                'submissions as graded_count' => fn ($q) => $q->whereIn('status', ['checked', 'graded']),
            ])
            ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->when($year, function ($q) use ($year, $month) {
                if ($month && $month >= 1 && $month <= 12) {
                    $start = Carbon::create($year, $month, 1)->startOfMonth()->toDateString();
                    $end = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
                } else {
                    $start = Carbon::create($year, 1, 1)->toDateString();
                    $end = Carbon::create($year, 12, 31)->toDateString();
                }
                $q->where(function ($inner) use ($start, $end) {
                    $inner->whereBetween('due_date', [$start, $end])
                        ->orWhereBetween('assigned_date', [$start, $end]);
                });
            });

        if ($timeline === 'past') {
            $query->whereDate('due_date', '<', $today);
        } elseif ($timeline === 'today') {
            $query->where(function ($q) use ($today) {
                $q->whereDate('assigned_date', $today)->orWhereDate('due_date', $today);
            });
        } elseif ($timeline === 'upcoming') {
            $query->where(function ($q) use ($today) {
                $q->whereDate('assigned_date', '>', $today)->orWhereDate('due_date', '>', $today);
            });
        }

        $paginated = $query->orderByDesc('due_date')->orderByDesc('id')->paginate(50);
        $formatted = $paginated->getCollection()->map(
            fn (Homework $hw) => $this->formatHomework($hw, $teacher)
        );
        $paginated->setCollection($formatted);

        return response()->json([
            'success' => true,
            'homeworks' => $paginated,
        ]);
    }

    /**
     * Get student submissions for a specific Homework / Assignment.
     */
    public function getHomeworkSubmissions(Request $request, Homework $homework): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        if ($homework->institution_id !== $ctx['institution_id']) {
            return response()->json([
                'success' => false,
                'message' => 'এই অ্যাসাইনমেন্টটি আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
            ], 403);
        }

        $submissions = HomeworkSubmission::where('homework_id', $homework->id)
            ->with(['student:id,name,roll_number,academic_class_id,section_id', 'student.section:id,name', 'gradedByTeacher:id,name'])
            ->orderByDesc('submitted_at')
            ->get()
            ->map(function (HomeworkSubmission $sub) use ($homework): array {
                return [
                    'id' => $sub->id,
                    'homework_id' => $sub->homework_id,
                    'student_id' => $sub->student_id,
                    'student_name' => $sub->student?->name ?? 'শিক্ষার্থী',
                    'roll_number' => $sub->student?->roll_number,
                    'section_name' => $sub->student?->section?->name,
                    'answer_text' => $sub->answer_text,
                    'attachment_url' => $sub->attachment_url,
                    'attachment_name' => $sub->attachment_name,
                    'attachment_type' => $sub->attachment_type,
                    'status' => $sub->status,
                    'marks_obtained' => $sub->marks_obtained,
                    'total_marks' => $homework->total_marks ?? 100,
                    'teacher_feedback' => $sub->teacher_feedback,
                    'submitted_at' => $sub->submitted_at?->toIso8601String(),
                    'graded_at' => $sub->graded_at?->toIso8601String(),
                    'graded_by' => $sub->gradedByTeacher?->name,
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'homework_id' => $homework->id,
            'homework_title' => $homework->title,
            'total_marks' => $homework->total_marks ?? 100,
            'summary' => [
                'submitted_count' => $submissions->count(),
                'graded_count' => $submissions->whereIn('status', ['checked', 'graded'])->count(),
                'pending_check_count' => $submissions->where('status', 'submitted')->count(),
            ],
            'submissions' => $submissions,
        ]);
    }

    /**
     * Check / Grade a student's homework submission and provide feedback + marks.
     */
    public function gradeHomeworkSubmission(Request $request, HomeworkSubmission $submission): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        if ($submission->institution_id !== $ctx['institution_id']) {
            return response()->json([
                'success' => false,
                'message' => 'এই জমা দেওয়া কাজটি আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
            ], 403);
        }

        $homework = $submission->homework;
        $maxMarks = max(1, (int) ($homework?->total_marks ?? 100));

        $validated = $request->validate([
            'marks_obtained' => ['nullable', 'integer', 'min:0', "max:{$maxMarks}"],
            'teacher_feedback' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', 'in:checked,graded'],
        ]);

        $status = $validated['status'] ?? (isset($validated['marks_obtained']) ? 'graded' : 'checked');

        $submission->update([
            'marks_obtained' => array_key_exists('marks_obtained', $validated)
                ? $validated['marks_obtained']
                : $submission->marks_obtained,
            'teacher_feedback' => array_key_exists('teacher_feedback', $validated)
                ? $validated['teacher_feedback']
                : $submission->teacher_feedback,
            'status' => $status,
            'graded_at' => Carbon::now(),
            'graded_by_teacher_id' => $ctx['teacher']?->id,
        ]);

        $submission->load(['student:id,institution_id,user_id,name,roll_number', 'gradedByTeacher:id,name']);

        if ($submission->student) {
            $marksInfo = $submission->marks_obtained !== null
                ? "প্রাপ্ত নম্বর: {$submission->marks_obtained}/{$maxMarks}"
                : 'অ্যাসাইনমেন্ট যাচাই সম্পন্ন হয়েছে';
            $feedbackPreview = ! empty($submission->teacher_feedback)
                ? " • মন্তব্য: {$submission->teacher_feedback}"
                : '';

            NotificationService::notifyStudent(
                $submission->student,
                'অ্যাসাইনমেন্ট মূল্যায়ন: '.($homework?->subject ?? 'হোমওয়ার্ক'),
                "{$marksInfo}{$feedbackPreview}",
                'homework_feedback',
                [
                    'homework_id' => $submission->homework_id,
                    'submission_id' => $submission->id,
                    'marks_obtained' => $submission->marks_obtained,
                ]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'শিক্ষার্থীর অ্যাসাইনমেন্ট মূল্যায়ন ও মন্তব্য সফলভাবে সংরক্ষিত হয়েছে!',
            'submission' => [
                'id' => $submission->id,
                'homework_id' => $submission->homework_id,
                'student_id' => $submission->student_id,
                'student_name' => $submission->student?->name ?? 'শিক্ষার্থী',
                'status' => $submission->status,
                'marks_obtained' => $submission->marks_obtained,
                'total_marks' => $maxMarks,
                'teacher_feedback' => $submission->teacher_feedback,
                'graded_at' => $submission->graded_at?->toIso8601String(),
                'graded_by' => $submission->gradedByTeacher?->name,
            ],
        ]);
    }

    /**
     * Get Student Leave Applications for the teacher's institution.
     */
    public function getLeaves(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = $ctx['institution_id'];
        $status = $request->query('status');

        $leaves = StudentLeave::where('institution_id', $institutionId)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->with(['student:id,name,roll_number,academic_class_id,section_id', 'student.academicClass:id,name', 'student.section:id,name'])
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'leaves' => $leaves,
        ]);
    }

    /**
     * Approve or Reject a Student Leave Application.
     */
    public function updateLeaveStatus(Request $request, StudentLeave $studentLeave): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        if ($studentLeave->institution_id !== $ctx['institution_id']) {
            return response()->json([
                'success' => false,
                'message' => 'এই ছুটির আবেদনটি আপনার প্রতিষ্ঠানের আওতাভুক্ত নয়।',
            ], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
        ]);

        $approverName = $ctx['teacher']?->name ?? $ctx['user']->name;

        $studentLeave->update([
            'status' => $validated['status'],
            'approved_by' => $approverName,
        ]);

        $student = $studentLeave->student;
        if ($student) {
            $statusLabel = $validated['status'] === 'approved' ? 'অনুমোদিত (Approved)' : 'বাতিল (Rejected)';
            NotificationService::notifyStudent(
                $student,
                'ছুটির আবেদনের আপডেট',
                "আপনার '{$studentLeave->title}' ছুটির আবেদনটি {$statusLabel} হয়েছে।",
                'leave_status',
                ['leave_id' => $studentLeave->id, 'status' => $validated['status']]
            );
        }

        return response()->json([
            'success' => true,
            'message' => $validated['status'] === 'approved'
                ? 'ছুটির আবেদনটি সফলভাবে অনুমোদন করা হয়েছে।'
                : 'ছুটির আবেদনটি বাতিল করা হয়েছে।',
            'leave' => $studentLeave->fresh(['student.academicClass', 'student.section']),
        ]);
    }

    /**
     * Get Official Messages sent to the Teacher by Institution Administration.
     */
    public function getMessages(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];

        if (! $teacher) {
            return response()->json([
                'success' => true,
                'unread_count' => 0,
                'messages' => [],
            ]);
        }

        $messages = TeacherMessage::where('institution_id', $institutionId)
            ->where('teacher_id', $teacher->id)
            ->latest()
            ->take(30)
            ->get();

        return response()->json([
            'success' => true,
            'unread_count' => $messages->where('is_read', false)->count(),
            'messages' => $messages,
        ]);
    }

    /**
     * Mark a Teacher Message as read.
     */
    public function markMessageRead(Request $request, TeacherMessage $teacherMessage): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        if (! $teacher || $teacherMessage->teacher_id !== $teacher->id || $teacherMessage->institution_id !== $ctx['institution_id']) {
            return response()->json([
                'success' => false,
                'message' => 'এই বার্তাটি দেখার অনুমতি নেই।',
            ], 403);
        }

        $teacherMessage->update(['is_read' => true]);

        return response()->json([
            'success' => true,
            'message' => 'বার্তাটি পঠিত হিসেবে চিহ্নিত হয়েছে।',
        ]);
    }

    /**
     * Get Teacher Salary Structure and Payroll History.
     */
    public function getPayrolls(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $teacher = $ctx['teacher'];
        $institutionId = $ctx['institution_id'];

        if (! $teacher) {
            return response()->json([
                'success' => true,
                'salary_structure' => null,
                'payrolls' => [],
            ]);
        }

        $teacher->loadMissing('salaryStructure');

        $payrolls = TeacherPayroll::where('institution_id', $institutionId)
            ->where('teacher_id', $teacher->id)
            ->latest('payroll_month')
            ->take(12)
            ->get();

        return response()->json([
            'success' => true,
            'salary_structure' => $teacher->salaryStructure,
            'payrolls' => $payrolls,
        ]);
    }

    /**
     * List students in teacher's institution with automatic fee summary (billed, paid, due, advance).
     */
    public function getStudentFees(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = $ctx['institution_id'];
        if (! $institutionId) {
            return response()->json(['success' => false, 'message' => 'প্রতিষ্ঠানের তথ্য পাওয়া যায়নি।'], 404);
        }

        $classId = $request->filled('class_id') ? (int) $request->query('class_id') : null;
        $search = trim((string) $request->query('search', ''));
        $statusFilter = in_array($request->query('balance_status'), ['due', 'advance', 'settled'], true)
            ? (string) $request->query('balance_status')
            : '';

        $classes = AcademicClass::where('institution_id', $institutionId)
            ->orderBy('numeric_level')
            ->orderBy('name')
            ->get(['id', 'name']);

        $students = Student::where('institution_id', $institutionId)
            ->with(['academicClass:id,name', 'section:id,name'])
            ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('roll_number', 'like', "%{$search}%")
                        ->orWhere('admission_number', 'like', "%{$search}%");
                });
            })
            ->orderBy('academic_class_id')
            ->orderBy('roll_number')
            ->take(200)
            ->get();

        $ledgerService = app(StudentFeeLedgerService::class);
        $summaryMap = $ledgerService->summarizeForStudents($students);

        $rows = $students->map(function (Student $st) use ($summaryMap): array {
            $sum = $summaryMap[$st->id] ?? [
                'total_billed' => 0.0,
                'total_paid' => 0.0,
                'total_due' => 0.0,
                'advance_balance' => 0.0,
                'net_balance' => 0.0,
                'balance_status' => 'settled',
                'payments_count' => 0,
                'fees_count' => 0,
            ];

            return [
                'student_id' => $st->id,
                'name' => $st->name,
                'roll_number' => $st->roll_number,
                'admission_number' => $st->admission_number,
                'class_id' => $st->academic_class_id,
                'class_name' => $st->academicClass?->name ?? '',
                'section_name' => $st->section?->name ?? '',
                'photo' => $st->photo_url,
                'total_billed' => $sum['total_billed'],
                'total_paid' => $sum['total_paid'],
                'total_due' => $sum['total_due'],
                'advance_balance' => $sum['advance_balance'],
                'net_balance' => $sum['net_balance'],
                'balance_status' => $sum['balance_status'],
                'payments_count' => $sum['payments_count'],
                'fees_count' => $sum['fees_count'],
            ];
        })->when($statusFilter !== '', fn ($c) => $c->where('balance_status', $statusFilter))
            ->values();

        return response()->json([
            'success' => true,
            'categories' => StudentFeeLedgerService::categories(),
            'classes' => $classes,
            'totals' => [
                'students_count' => $rows->count(),
                'total_billed' => round((float) $rows->sum('total_billed'), 2),
                'total_paid' => round((float) $rows->sum('total_paid'), 2),
                'total_due' => round((float) $rows->sum('total_due'), 2),
                'total_advance' => round((float) $rows->sum('advance_balance'), 2),
            ],
            'students' => $rows,
        ]);
    }

    /**
     * Get complete fee ledger (summary, fees, payment history) for a single student.
     */
    public function getStudentFeeLedger(Request $request, int $studentId): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $student = Student::where('id', $studentId)
            ->where('institution_id', $ctx['institution_id'])
            ->with(['academicClass:id,name', 'section:id,name'])
            ->first();

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থী পাওয়া যায়নি।'], 404);
        }

        $ledger = app(StudentFeeLedgerService::class)->buildStudentLedger($student);

        return response()->json([
            'success' => true,
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
                'admission_number' => $student->admission_number,
                'class_name' => $student->academicClass?->name ?? '',
                'section_name' => $student->section?->name ?? '',
                'guardian_phone' => $student->guardian_phone,
                'photo' => $student->photo_url,
            ],
            'categories' => StudentFeeLedgerService::categories(),
            'summary' => $ledger['summary'],
            'fees' => $ledger['fees'],
            'payments' => $ledger['payments'],
        ]);
    }

    /**
     * Collect student fee payment directly from Teacher App (auto-syncs to Student App, Institution Panel & Super Admin).
     */
    public function collectStudentFee(Request $request, int $studentId): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institution = Institution::find($ctx['institution_id']);
        if (! $institution) {
            return response()->json(['success' => false, 'message' => 'প্রতিষ্ঠান পাওয়া যায়নি।'], 404);
        }

        $student = Student::find($studentId);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থী পাওয়া যায়নি।'], 404);
        }
        if ((int) $student->institution_id !== (int) $institution->id) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_institution',
                'message' => 'অন্য প্রতিষ্ঠানের শিক্ষার্থীর ফি সংগ্রহের অনুমতি নেই।',
            ], 403);
        }

        // 162: Enforce assigned-class permission when institution restricts fee collection to class/routine teachers
        $feeSettings = is_array($institution->id_card_settings) ? ($institution->id_card_settings['fee_collection_policy'] ?? []) : [];
        if (! empty($feeSettings['assigned_class_teachers_only']) && $ctx['teacher']) {
            $isAssigned = ClassRoutine::where('institution_id', $institution->id)
                ->where('teacher_id', $ctx['teacher']->id)
                ->where('academic_class_id', $student->academic_class_id)
                ->exists();
            if (! $isAssigned) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'unauthorized_fee_collection',
                    'message' => 'এই শ্রেণির শিক্ষার্থীর ফি সংগ্রহের অনুমতি আপনার নেই।',
                ], 403);
            }
        }

        $validated = $request->validate([
            'fee_id' => 'nullable|integer|exists:fees,id',
            'category' => 'nullable|string|max:80',
            'title' => 'nullable|string|max:200',
            'bill_amount' => 'nullable|numeric|min:0|max:5000000',
            'received_amount' => 'required|numeric|min:1|max:5000000',
            'payment_method' => 'nullable|in:Cash,Bank,bKash,Nagad,Rocket',
            'transaction_id' => 'nullable|string|max:100',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string|max:255',
        ]);

        // 162: Ensure referenced fee_id belongs strictly to this student & institution
        if (! empty($validated['fee_id'])) {
            $feeOwned = Fee::where('id', (int) $validated['fee_id'])
                ->where('institution_id', $institution->id)
                ->where('student_id', $student->id)
                ->exists();
            if (! $feeOwned) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'forbidden_fee',
                    'message' => 'নির্বাচিত ফি ইনভয়েসটি এই শিক্ষার্থীর নয়।',
                ], 403);
            }
        }

        // 157: Duplicate Payment protection (duplicate transaction_id OR identical payment within 60 seconds)
        $trxId = trim((string) ($validated['transaction_id'] ?? ''));
        if ($trxId !== '') {
            $dupTrx = StudentFeePayment::where('institution_id', $institution->id)
                ->where('transaction_ref', $trxId)
                ->exists();
            if ($dupTrx) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'duplicate_payment',
                    'message' => "Transaction ID ({$trxId}) দিয়ে ইতিমধ্যে একটি পেমেন্ট সংরক্ষিত হয়েছে।",
                ], 409);
            }
        }

        $method = (string) ($validated['payment_method'] ?? 'Cash');
        $recentDup = StudentFeePayment::where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->where('amount', round((float) $validated['received_amount'], 2))
            ->where('payment_method', $method)
            ->when(! empty($validated['fee_id']), fn ($q) => $q->where('fee_id', (int) $validated['fee_id']))
            ->where('paid_at', '>=', now()->subSeconds(60))
            ->exists();
        if ($recentDup) {
            return response()->json([
                'success' => false,
                'error_code' => 'duplicate_payment',
                'message' => 'একই পরিমাণ ও পদ্ধতির পেমেন্ট একটু আগেই গ্রহণ করা হয়েছে। ডুপ্লিকেট পেমেন্ট প্রতিরোধ করা হয়েছে।',
            ], 409);
        }

        if (empty($validated['fee_id']) && empty($validated['title'])) {
            $validated['title'] = $validated['category'] ?? 'শিক্ষার্থী ফি জমা';
        }

        $teacherName = $ctx['teacher']?->name ?: $ctx['user']->name;
        $teacherId = $ctx['teacher']?->id;
        $ledgerService = app(StudentFeeLedgerService::class);
        $beforeSummary = $ledgerService->buildStudentLedger($student)['summary'];

        $payment = $ledgerService->collectPayment(
            $institution,
            $student,
            $validated,
            $ctx['user'],
            StudentFeePayment::SOURCE_TEACHER_APP,
            'teacher',
            $teacherName,
            $teacherId,
        );

        $updatedLedger = $ledgerService->buildStudentLedger($student);

        return response()->json([
            'success' => true,
            'message' => "{$student->name}-এর ৳".number_format((float) $payment->amount, 0)." সফলভাবে জমা হয়েছে! রসিদ: {$payment->receipt_no}",
            'payment' => [
                'id' => $payment->id,
                'receipt_no' => $payment->receipt_no,
                'receipt_url' => url("/api/student/payments/{$payment->id}/receipt"),
                'category' => $payment->category,
                'title' => $payment->title,
                'amount' => round((float) $payment->amount, 2),
                'payment_method' => $payment->payment_method,
                'transaction_ref' => $payment->transaction_ref,
                'collected_by_teacher_id' => $payment->collected_by_teacher_id,
                'collected_by_name' => $payment->collected_by_name,
                'source' => $payment->source,
                'source_label' => $payment->sourceLabel(),
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ],
            'ledger_before' => $beforeSummary,
            'summary' => $updatedLedger['summary'],
            'fees' => $updatedLedger['fees'],
            'payments' => $updatedLedger['payments'],
        ], 201);
    }

    /**
     * Create a new fee charge for a student from Teacher App (e.g., Exam Fee, Monthly Fee, Residential Fee).
     */
    public function createStudentFeeCharge(Request $request, int $studentId): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institution = Institution::find($ctx['institution_id']);
        if (! $institution) {
            return response()->json(['success' => false, 'message' => 'প্রতিষ্ঠান পাওয়া যায়নি।'], 404);
        }

        $student = Student::find($studentId);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থী পাওয়া যায়নি।'], 404);
        }
        if ((int) $student->institution_id !== (int) $institution->id) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_institution',
                'message' => 'অন্য প্রতিষ্ঠানের শিক্ষার্থীর ফি চার্জ যুক্ত করার অনুমতি নেই।',
            ], 403);
        }

        $validated = $request->validate([
            'category' => 'required|string|max:80',
            'title' => 'required|string|max:200',
            'amount' => 'required|numeric|min:1|max:5000000',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string|max:255',
        ]);

        $ledgerService = app(StudentFeeLedgerService::class);
        $fee = $ledgerService->createFeeCharge($institution, $student, $validated);
        $updatedLedger = $ledgerService->buildStudentLedger($student);

        return response()->json([
            'success' => true,
            'message' => "{$student->name}-এর জন্য {$fee->title} (৳".number_format((float) $fee->amount, 0).') যোগ করা হয়েছে!',
            'summary' => $updatedLedger['summary'],
            'fees' => $updatedLedger['fees'],
            'payments' => $updatedLedger['payments'],
        ], 201);
    }

    /**
     * List teaching materials for the teacher's institution, filterable by class, subject, and type.
     */
    public function getTeachingMaterials(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $query = TeachingMaterial::with(['academicClass:id,name', 'section:id,name', 'subject:id,name', 'teacher:id,name', 'creator:id,name'])
            ->where('institution_id', $ctx['institution_id']);

        if ($request->filled('academic_class_id')) {
            $query->where('academic_class_id', (int) $request->input('academic_class_id'));
        }

        if ($request->filled('subject')) {
            $subjectFilter = trim((string) $request->input('subject'));
            $query->where('subject_name', 'like', '%'.$subjectFilter.'%');
        }

        if ($request->filled('type') && in_array($request->input('type'), ['pdf', 'image', 'note'], true)) {
            $query->where('type', $request->input('type'));
        }

        $materials = $query
            ->orderBy('academic_class_id')
            ->orderBy('subject_name')
            ->latest()
            ->get()
            ->map(fn (TeachingMaterial $m): array => $m->toApiArray())
            ->values();

        return response()->json([
            'success' => true,
            'materials' => $materials,
        ]);
    }

    /**
     * Upload and create a real teaching material (PDF, Image, or Note) with strict type/size validation and storage check.
     */
    public function createTeachingMaterial(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'subject' => 'required_without:subject_name|nullable|string|max:150',
            'subject_name' => 'required_without:subject|nullable|string|max:150',
            'description' => 'nullable|string|max:5000',
            'notes' => 'nullable|string|max:5000',
            'type' => 'required|in:pdf,image,note',
            'academic_class_id' => 'nullable|integer',
            'section_id' => 'nullable|integer',
            'subject_id' => 'nullable|integer',
            'file' => 'nullable|file',
            'file_base64' => 'nullable|string',
            'file_name' => 'nullable|string|max:255',
            'mime_type' => 'nullable|string|max:100',
            'client_mutation_id' => 'nullable|string|max:120',
        ]);

        $institutionId = (int) $ctx['institution_id'];
        $classId = isset($validated['academic_class_id']) ? (int) $validated['academic_class_id'] : null;
        if ($classId !== null) {
            $classExists = AcademicClass::where('id', $classId)
                ->where('institution_id', $institutionId)
                ->exists();
            if (! $classExists) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'forbidden_institution',
                    'message' => 'নির্বাচিত শ্রেণিটি আপনার প্রতিষ্ঠানের নয়।',
                ], 403);
            }
        }

        $sectionId = isset($validated['section_id']) ? (int) $validated['section_id'] : null;
        if ($sectionId !== null) {
            $sectionExists = Section::where('id', $sectionId)
                ->where('institution_id', $institutionId)
                ->when($classId !== null, fn ($q) => $q->where('academic_class_id', $classId))
                ->exists();
            if (! $sectionExists) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'invalid_section',
                    'message' => 'নির্বাচিত শাখাটি সঠিক নয়।',
                ], 422);
            }
        }

        $clientMutationId = trim((string) ($validated['client_mutation_id'] ?? ''));
        if ($clientMutationId !== '') {
            $existing = TeachingMaterial::where('client_mutation_id', $clientMutationId)
                ->where('institution_id', $institutionId)
                ->first();
            if ($existing) {
                $existing->load(['academicClass:id,name', 'section:id,name', 'subject:id,name', 'teacher:id,name', 'creator:id,name']);

                return response()->json([
                    'success' => true,
                    'duplicate' => true,
                    'message' => 'এই শিক্ষা উপকরণটি আগেই সংরক্ষিত হয়েছে।',
                    'material' => $existing->toApiArray(),
                ], 200);
            }
        }

        $type = (string) $validated['type'];
        $storedPath = null;
        $storedFileName = null;
        $storedMime = null;
        $storedSize = null;

        if ($type !== 'note') {
            $fileResult = $this->validateAndStoreTeachingMaterialFile($request, $type, $institutionId);
            if (! $fileResult['ok']) {
                return response()->json([
                    'success' => false,
                    'error_code' => $fileResult['error_code'],
                    'message' => $fileResult['message'],
                ], 422);
            }
            $storedPath = $fileResult['path'];
            $storedFileName = $fileResult['file_name'];
            $storedMime = $fileResult['mime_type'];
            $storedSize = $fileResult['file_size'];
        }

        $subjectName = trim((string) ($validated['subject_name'] ?? $validated['subject'] ?? ''));
        $description = trim((string) ($validated['description'] ?? $validated['notes'] ?? ''));

        $material = TeachingMaterial::create([
            'institution_id' => $institutionId,
            'teacher_id' => $ctx['teacher']?->id,
            'academic_class_id' => $classId,
            'section_id' => $sectionId,
            'subject_id' => isset($validated['subject_id']) ? (int) $validated['subject_id'] : null,
            'subject_name' => $subjectName,
            'title' => trim((string) $validated['title']),
            'description' => $description !== '' ? $description : null,
            'type' => $type,
            'file_path' => $storedPath,
            'file_name' => $storedFileName,
            'mime_type' => $storedMime,
            'file_size' => $storedSize,
            'client_mutation_id' => $clientMutationId !== '' ? $clientMutationId : null,
            'created_by' => $ctx['user']->id,
        ]);

        $material->load(['academicClass:id,name', 'section:id,name', 'subject:id,name', 'teacher:id,name', 'creator:id,name']);

        return response()->json([
            'success' => true,
            'message' => 'শিক্ষা উপকরণ সফলভাবে সার্ভারে সংরক্ষণ করা হয়েছে!',
            'material' => $material->toApiArray(),
        ], 201);
    }

    /**
     * Edit title, description, subject, or class of an existing teaching material.
     */
    public function updateTeachingMaterial(Request $request, TeachingMaterial $material): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        if ((int) $material->institution_id !== (int) $ctx['institution_id']) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_institution',
                'message' => 'অন্য প্রতিষ্ঠানের শিক্ষা উপকরণ সম্পাদনার অনুমতি নেই।',
            ], 403);
        }

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'subject' => 'nullable|string|max:150',
            'subject_name' => 'nullable|string|max:150',
            'description' => 'nullable|string|max:5000',
            'notes' => 'nullable|string|max:5000',
            'academic_class_id' => 'nullable|integer',
            'section_id' => 'nullable|integer',
        ]);

        if (array_key_exists('academic_class_id', $validated) && $validated['academic_class_id'] !== null) {
            $classExists = AcademicClass::where('id', (int) $validated['academic_class_id'])
                ->where('institution_id', $ctx['institution_id'])
                ->exists();
            if (! $classExists) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'forbidden_institution',
                    'message' => 'নির্বাচিত শ্রেণিটি আপনার প্রতিষ্ঠানের নয়।',
                ], 403);
            }
            $material->academic_class_id = (int) $validated['academic_class_id'];
        }

        if (isset($validated['title'])) {
            $material->title = trim((string) $validated['title']);
        }
        if (isset($validated['subject_name']) || isset($validated['subject'])) {
            $subjectName = trim((string) ($validated['subject_name'] ?? $validated['subject'] ?? ''));
            if ($subjectName !== '') {
                $material->subject_name = $subjectName;
            }
        }
        if (array_key_exists('description', $validated) || array_key_exists('notes', $validated)) {
            $desc = trim((string) ($validated['description'] ?? $validated['notes'] ?? ''));
            $material->description = $desc !== '' ? $desc : null;
        }
        if (array_key_exists('section_id', $validated)) {
            $material->section_id = $validated['section_id'] !== null ? (int) $validated['section_id'] : null;
        }

        $material->save();
        $material->load(['academicClass:id,name', 'section:id,name', 'subject:id,name', 'teacher:id,name', 'creator:id,name']);

        return response()->json([
            'success' => true,
            'message' => 'শিক্ষা উপকরণ হালনাগাদ করা হয়েছে।',
            'material' => $material->toApiArray(),
        ]);
    }

    /**
     * Delete a teaching material and remove its stored file from server storage.
     */
    public function deleteTeachingMaterial(Request $request, TeachingMaterial $material): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        if ((int) $material->institution_id !== (int) $ctx['institution_id']) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_institution',
                'message' => 'অন্য প্রতিষ্ঠানের শিক্ষা উপকরণ মুছে ফেলার অনুমতি নেই।',
            ], 403);
        }

        if ($material->file_path && Storage::disk('public')->exists($material->file_path)) {
            Storage::disk('public')->delete($material->file_path);
        }

        $material->delete();

        return response()->json([
            'success' => true,
            'message' => 'শিক্ষা উপকরণ এবং সংরক্ষিত ফাইল মুছে ফেলা হয়েছে।',
        ]);
    }

    /**
     * Validate file type/size (PDF/Image <= 10MB) and persist to public storage with post-write verification.
     *
     * @return array{ok: bool, error_code?: string, message?: string, path?: string, file_name?: string, mime_type?: string, file_size?: int}
     */
    private function validateAndStoreTeachingMaterialFile(Request $request, string $type, int $institutionId): array
    {
        $rawBytes = null;
        $originalName = '';
        $mimeType = '';

        if ($request->hasFile('file')) {
            $uploaded = $request->file('file');
            if (! $uploaded || ! $uploaded->isValid()) {
                return [
                    'ok' => false,
                    'error_code' => 'invalid_upload',
                    'message' => 'ফাইল আপলোড সফল হয়নি। অনুগ্রহ করে পুনরায় চেষ্টা করুন।',
                ];
            }
            $rawBytes = file_get_contents($uploaded->getRealPath());
            $originalName = (string) $uploaded->getClientOriginalName();
            $mimeType = strtolower((string) ($uploaded->getMimeType() ?: $uploaded->getClientMimeType()));
        } elseif ($request->filled('file_base64')) {
            $b64 = trim((string) $request->input('file_base64'));
            if (str_contains($b64, ',')) {
                $b64 = substr($b64, strpos($b64, ',') + 1);
            }
            $decoded = base64_decode($b64, true);
            if ($decoded === false || $decoded === '') {
                return [
                    'ok' => false,
                    'error_code' => 'invalid_file_data',
                    'message' => 'অবৈধ ফাইল ডেটা। অনুগ্রহ করে সঠিক PDF বা ছবি নির্বাচন করুন।',
                ];
            }
            $rawBytes = $decoded;
            $originalName = trim((string) $request->input('file_name', $type === 'pdf' ? 'material.pdf' : 'material.jpg'));
            $mimeType = strtolower(trim((string) $request->input('mime_type', '')));
        } else {
            return [
                'ok' => false,
                'error_code' => 'file_required',
                'message' => $type === 'pdf'
                    ? 'অনুগ্রহ করে একটি প্রকৃত PDF ফাইল আপলোড করুন।'
                    : 'অনুগ্রহ করে একটি প্রকৃত ছবি (JPG/PNG/WebP) আপলোড করুন।',
            ];
        }

        if (! is_string($rawBytes) || $rawBytes === '') {
            return [
                'ok' => false,
                'error_code' => 'empty_file',
                'message' => 'ফাঁকা ফাইল আপলোড করা যাবে না।',
            ];
        }

        $fileSize = strlen($rawBytes);
        if ($fileSize > TeachingMaterial::MAX_FILE_SIZE_BYTES) {
            return [
                'ok' => false,
                'error_code' => 'file_too_large',
                'message' => 'ফাইলের আকার সর্বোচ্চ ১০ মেগাবাইট (10 MB) হতে পারবে।',
            ];
        }

        $ext = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedPdfExts = ['pdf'];
        $allowedImgExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

        if ($type === 'pdf') {
            $mimeValid = $mimeType === '' || in_array($mimeType, TeachingMaterial::ALLOWED_PDF_MIMES, true);
            $extValid = in_array($ext, $allowedPdfExts, true);
            $hasPdfMagic = str_starts_with($rawBytes, '%PDF');
            if (! $mimeValid || ! $extValid || ! $hasPdfMagic) {
                return [
                    'ok' => false,
                    'error_code' => 'invalid_file_type',
                    'message' => 'শুধুমাত্র বৈধ PDF (.pdf) ফাইল আপলোড করা যাবে।',
                ];
            }
            $mimeType = 'application/pdf';
            $ext = 'pdf';
        } elseif ($type === 'image') {
            $mimeValid = $mimeType === '' || in_array($mimeType, TeachingMaterial::ALLOWED_IMAGE_MIMES, true);
            $extValid = in_array($ext, $allowedImgExts, true);
            if (! $mimeValid || ! $extValid) {
                return [
                    'ok' => false,
                    'error_code' => 'invalid_file_type',
                    'message' => 'শুধুমাত্র বৈধ ছবি (JPG, PNG, WebP, GIF) আপলোড করা যাবে।',
                ];
            }
            if ($mimeType === '' || $mimeType === 'image/jpg') {
                $mimeType = match ($ext) {
                    'png' => 'image/png',
                    'webp' => 'image/webp',
                    'gif' => 'image/gif',
                    default => 'image/jpeg',
                };
            }
        }

        $safeBase = Str::slug(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'material';
        $storedName = $safeBase.'_'.Str::random(10).'.'.$ext;
        $relativePath = "teaching-materials/{$institutionId}/{$storedName}";

        Storage::disk('public')->put($relativePath, $rawBytes);

        if (! Storage::disk('public')->exists($relativePath)) {
            return [
                'ok' => false,
                'error_code' => 'storage_failed',
                'message' => 'সার্ভারে ফাইল সংরক্ষণ নিশ্চিত করা যায়নি।',
            ];
        }

        return [
            'ok' => true,
            'path' => $relativePath,
            'file_name' => $originalName !== '' ? basename($originalName) : $storedName,
            'mime_type' => $mimeType,
            'file_size' => $fileSize,
        ];
    }

    /**
     * List syllabus chapters for the teacher's institution, grouped/filterable by class, subject, and status, with completion percentages.
     */
    public function getSyllabusChapters(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $query = SyllabusChapter::with(['academicClass:id,name', 'subject:id,name', 'teacher:id,name', 'creator:id,name'])
            ->where('institution_id', $ctx['institution_id']);

        if ($request->filled('academic_class_id')) {
            $query->where('academic_class_id', (int) $request->input('academic_class_id'));
        }
        if ($request->filled('subject')) {
            $query->where('subject_name', 'like', '%'.trim((string) $request->input('subject')).'%');
        }
        if ($request->filled('status') && in_array($request->input('status'), SyllabusChapter::ALLOWED_STATUSES, true)) {
            $query->where('status', $request->input('status'));
        }

        $chapters = $query
            ->orderBy('academic_class_id')
            ->orderBy('subject_name')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'chapters' => $chapters->map(fn (SyllabusChapter $c): array => $c->toApiArray())->values(),
            'summary' => SyllabusChapter::buildSummary($chapters),
        ]);
    }

    /**
     * Create a new syllabus chapter in the database.
     */
    public function createSyllabusChapter(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $validated = $request->validate([
            'chapter' => 'required_without:chapter_title|nullable|string|max:255',
            'chapter_title' => 'required_without:chapter|nullable|string|max:255',
            'subject' => 'required_without:subject_name|nullable|string|max:150',
            'subject_name' => 'required_without:subject|nullable|string|max:150',
            'description' => 'nullable|string|max:2000',
            'status' => 'nullable|in:pending,in_progress,completed',
            'academic_class_id' => 'nullable|integer',
            'subject_id' => 'nullable|integer',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'client_mutation_id' => 'nullable|string|max:120',
        ]);

        $institutionId = (int) $ctx['institution_id'];
        $classId = isset($validated['academic_class_id']) ? (int) $validated['academic_class_id'] : null;
        if ($classId !== null) {
            $classExists = AcademicClass::where('id', $classId)
                ->where('institution_id', $institutionId)
                ->exists();
            if (! $classExists) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'forbidden_institution',
                    'message' => 'নির্বাচিত শ্রেণিটি আপনার প্রতিষ্ঠানের নয়।',
                ], 403);
            }
        }

        $clientMutationId = trim((string) ($validated['client_mutation_id'] ?? ''));
        if ($clientMutationId !== '') {
            $existing = SyllabusChapter::where('client_mutation_id', $clientMutationId)
                ->where('institution_id', $institutionId)
                ->first();
            if ($existing) {
                $existing->load(['academicClass:id,name', 'subject:id,name', 'teacher:id,name', 'creator:id,name']);

                return response()->json([
                    'success' => true,
                    'duplicate' => true,
                    'message' => 'এই অধ্যায়টি আগেই সংরক্ষিত হয়েছে।',
                    'chapter' => $existing->toApiArray(),
                ]);
            }
        }

        $chapter = SyllabusChapter::create([
            'institution_id' => $institutionId,
            'teacher_id' => $ctx['teacher']?->id,
            'academic_class_id' => $classId,
            'subject_id' => isset($validated['subject_id']) ? (int) $validated['subject_id'] : null,
            'subject_name' => trim((string) ($validated['subject_name'] ?? $validated['subject'] ?? '')),
            'chapter_title' => trim((string) ($validated['chapter_title'] ?? $validated['chapter'] ?? '')),
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'status' => $validated['status'] ?? SyllabusChapter::STATUS_PENDING,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'client_mutation_id' => $clientMutationId !== '' ? $clientMutationId : null,
            'created_by' => $ctx['user']->id,
        ]);

        $chapter->load(['academicClass:id,name', 'subject:id,name', 'teacher:id,name', 'creator:id,name']);

        return response()->json([
            'success' => true,
            'message' => 'নতুন অধ্যায় ডেটাবেজে সংরক্ষণ করা হয়েছে।',
            'chapter' => $chapter->toApiArray(),
        ], 201);
    }

    /**
     * Update syllabus chapter status (pending / in_progress / completed) or edit chapter details.
     */
    public function updateSyllabusChapter(Request $request, SyllabusChapter $chapter): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        if ((int) $chapter->institution_id !== (int) $ctx['institution_id']) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_institution',
                'message' => 'অন্য প্রতিষ্ঠানের সিলেবাস সম্পাদনার অনুমতি নেই।',
            ], 403);
        }

        $validated = $request->validate([
            'chapter' => 'nullable|string|max:255',
            'chapter_title' => 'nullable|string|max:255',
            'subject' => 'nullable|string|max:150',
            'subject_name' => 'nullable|string|max:150',
            'description' => 'nullable|string|max:2000',
            'status' => 'nullable|in:pending,in_progress,completed',
            'academic_class_id' => 'nullable|integer',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ]);

        if (array_key_exists('academic_class_id', $validated) && $validated['academic_class_id'] !== null) {
            $classExists = AcademicClass::where('id', (int) $validated['academic_class_id'])
                ->where('institution_id', $ctx['institution_id'])
                ->exists();
            if (! $classExists) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'forbidden_institution',
                    'message' => 'নির্বাচিত শ্রেণিটি আপনার প্রতিষ্ঠানের নয়।',
                ], 403);
            }
            $chapter->academic_class_id = (int) $validated['academic_class_id'];
        }

        $newTitle = trim((string) ($validated['chapter_title'] ?? $validated['chapter'] ?? ''));
        if ($newTitle !== '') {
            $chapter->chapter_title = $newTitle;
        }
        $newSubject = trim((string) ($validated['subject_name'] ?? $validated['subject'] ?? ''));
        if ($newSubject !== '') {
            $chapter->subject_name = $newSubject;
        }
        if (array_key_exists('description', $validated)) {
            $chapter->description = trim((string) ($validated['description'] ?? '')) ?: null;
        }
        if (isset($validated['status'])) {
            $chapter->status = $validated['status'];
        }
        if (isset($validated['sort_order'])) {
            $chapter->sort_order = (int) $validated['sort_order'];
        }

        $chapter->save();
        $chapter->load(['academicClass:id,name', 'subject:id,name', 'teacher:id,name', 'creator:id,name']);

        return response()->json([
            'success' => true,
            'message' => 'সিলেবাস অধ্যায় হালনাগাদ করা হয়েছে।',
            'chapter' => $chapter->toApiArray(),
        ]);
    }

    /**
     * Delete a syllabus chapter from the database.
     */
    public function deleteSyllabusChapter(Request $request, SyllabusChapter $chapter): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        if ((int) $chapter->institution_id !== (int) $ctx['institution_id']) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_institution',
                'message' => 'অন্য প্রতিষ্ঠানের সিলেবাস মুছে ফেলার অনুমতি নেই।',
            ], 403);
        }

        $chapter->delete();

        return response()->json([
            'success' => true,
            'message' => 'সিলেবাস অধ্যায় মুছে ফেলা হয়েছে।',
        ]);
    }

    /**
     * Real Student Performance & Weak Student Identification API + Class-wise Performance Report.
     * Aggregates genuine Attendance, ExamResult, HomeworkSubmission, and Guardian data with zero synthetic fallback.
     */
    public function getStudentPerformance(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = (int) $ctx['institution_id'];
        $classId = $request->filled('class_id')
            ? (int) $request->input('class_id')
            : ($request->filled('academic_class_id') ? (int) $request->input('academic_class_id') : null);
        $sectionId = $request->filled('section_id') ? (int) $request->input('section_id') : null;

        if ($classId !== null) {
            $classOwned = AcademicClass::where('id', $classId)
                ->where('institution_id', $institutionId)
                ->exists();
            if (! $classOwned) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'forbidden_institution',
                    'message' => 'নির্বাচিত শ্রেণিটি আপনার প্রতিষ্ঠানের নয়।',
                ], 403);
            }
        }

        $students = Student::with(['academicClass:id,name', 'section:id,name'])
            ->where('institution_id', $institutionId)
            ->where('status', 'active')
            ->when($classId !== null, fn ($q) => $q->where('academic_class_id', $classId))
            ->when($sectionId !== null, fn ($q) => $q->where('section_id', $sectionId))
            ->orderBy('academic_class_id')
            ->orderBy('roll_number')
            ->get();

        if ($students->isEmpty()) {
            return response()->json([
                'success' => true,
                'students' => [],
                'weak_students' => [],
                'class_report' => [
                    'total_students' => 0,
                    'weak_students_count' => 0,
                    'average_attendance' => null,
                    'average_exam_score' => null,
                    'average_homework_rate' => null,
                    'by_class' => [],
                ],
            ]);
        }

        $studentIds = $students->pluck('id')->all();
        $classIds = $students->pluck('academic_class_id')->filter()->unique()->values()->all();

        // 1. Real Attendance from ClassAttendance (primary) + Attendance (fallback when no ClassAttendance exists)
        $classAttStats = ClassAttendance::where('institution_id', $institutionId)
            ->whereIn('student_id', $studentIds)
            ->selectRaw("student_id, COUNT(*) as total_days, SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present_days")
            ->groupBy('student_id')
            ->get()
            ->keyBy('student_id');

        $generalAttStats = Attendance::where('institution_id', $institutionId)
            ->whereIn('student_id', $studentIds)
            ->selectRaw("student_id, COUNT(*) as total_days, SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present_days")
            ->groupBy('student_id')
            ->get()
            ->keyBy('student_id');

        // 2. Real Exam Average from ExamResult
        $examStats = ExamResult::where('institution_id', $institutionId)
            ->whereIn('student_id', $studentIds)
            ->where('total_marks', '>', 0)
            ->selectRaw('student_id, COUNT(*) as exam_count, SUM(obtained_marks) as sum_obtained, SUM(total_marks) as sum_total')
            ->groupBy('student_id')
            ->get()
            ->keyBy('student_id');

        // 3. Real Homework Completion from active Homework & HomeworkSubmission
        $activeHomeworks = Homework::where('institution_id', $institutionId)
            ->whereIn('academic_class_id', $classIds)
            ->where(function ($q): void {
                $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
            })
            ->get(['id', 'academic_class_id', 'section_id']);

        $activeHomeworkIds = $activeHomeworks->pluck('id')->all();
        $submissionsByStudent = empty($activeHomeworkIds)
            ? collect()
            : HomeworkSubmission::where('institution_id', $institutionId)
                ->whereIn('student_id', $studentIds)
                ->whereIn('homework_id', $activeHomeworkIds)
                ->get(['student_id', 'homework_id'])
                ->groupBy('student_id');

        // 4. Real Guardian Links from approved GuardianStudent records
        $guardianLinks = GuardianStudent::with('guardian:id,name,phone,email')
            ->whereIn('student_id', $studentIds)
            ->where('status', 'approved')
            ->get()
            ->groupBy('student_id');

        $rows = [];
        $weakRows = [];
        $classBuckets = [];

        foreach ($students as $student) {
            $sid = (int) $student->id;

            // Attendance calculation
            $attRow = $classAttStats->get($sid) ?? $generalAttStats->get($sid);
            $attTotal = $attRow ? (int) $attRow->total_days : 0;
            $attPresent = $attRow ? (int) $attRow->present_days : 0;
            $attendancePct = $attTotal > 0 ? round(($attPresent / $attTotal) * 100, 1) : null;

            // Exam average calculation
            $exRow = $examStats->get($sid);
            $examCount = $exRow ? (int) $exRow->exam_count : 0;
            $examSumTotal = $exRow ? (float) $exRow->sum_total : 0.0;
            $examSumObtained = $exRow ? (float) $exRow->sum_obtained : 0.0;
            $examAvg = ($examCount > 0 && $examSumTotal > 0)
                ? round(($examSumObtained / $examSumTotal) * 100, 1)
                : null;

            // Homework completion calculation
            $studentHomeworks = $activeHomeworks->filter(function (Homework $hw) use ($student): bool {
                if ((int) $hw->academic_class_id !== (int) $student->academic_class_id) {
                    return false;
                }

                return $hw->section_id === null || (int) $hw->section_id === (int) $student->section_id;
            });
            $assignedHwIds = $studentHomeworks->pluck('id')->all();
            $assignedHwCount = count($assignedHwIds);
            $submittedHwCount = 0;
            if ($assignedHwCount > 0 && $submissionsByStudent->has($sid)) {
                $submittedHwCount = $submissionsByStudent->get($sid)
                    ->whereIn('homework_id', $assignedHwIds)
                    ->pluck('homework_id')
                    ->unique()
                    ->count();
            }
            $homeworkRate = $assignedHwCount > 0
                ? round(($submittedHwCount / $assignedHwCount) * 100, 1)
                : null;

            // Weak student identification strictly from real available data
            $weakReasons = [];
            if ($attendancePct !== null && $attendancePct < 75.0) {
                $weakReasons[] = "কম উপস্থিতি ({$attendancePct}%)";
            }
            if ($examAvg !== null && $examAvg < 50.0) {
                $weakReasons[] = "পরীক্ষায় কম নম্বর ({$examAvg}%)";
            }
            if ($homeworkRate !== null && $homeworkRate < 65.0) {
                $weakReasons[] = "হোমওয়ার্ক অসম্পূর্ণ ({$homeworkRate}%)";
            }

            $availableMetrics = array_values(array_filter(
                [$attendancePct, $examAvg, $homeworkRate],
                static fn ($v): bool => $v !== null
            ));
            $overallScore = count($availableMetrics) > 0
                ? round(array_sum($availableMetrics) / count($availableMetrics), 1)
                : null;

            // Real Guardian information
            $approvedLink = $guardianLinks->get($sid)?->first();
            $guardianName = $approvedLink?->guardian?->name ?: ($student->guardian_name ?: '');
            $guardianPhone = $approvedLink?->guardian?->phone ?: ($student->guardian_phone ?: '');
            $guardianUserId = $approvedLink?->guardian_user_id;

            $isWeak = count($weakReasons) > 0;
            $className = $student->academicClass?->name ?? 'অনির্ধারিত';

            $entry = [
                'student_id' => $sid,
                'id' => $sid,
                'name' => $student->name,
                'roll_number' => (int) ($student->roll_number ?? 0),
                'admission_number' => $student->admission_number ?? '',
                'academic_class_id' => $student->academic_class_id,
                'class_name' => $className,
                'section_id' => $student->section_id,
                'section_name' => $student->section?->name ?? '',
                'guardian_name' => $guardianName,
                'guardian_phone' => $guardianPhone,
                'guardian_user_id' => $guardianUserId,
                'attendance_percentage' => $attendancePct,
                'attendance_present_days' => $attPresent,
                'attendance_total_days' => $attTotal,
                'exam_average' => $examAvg,
                'exam_count' => $examCount,
                'homework_completion_rate' => $homeworkRate,
                'homework_submitted_count' => $submittedHwCount,
                'homework_assigned_count' => $assignedHwCount,
                'overall_score' => $overallScore,
                'is_weak' => $isWeak,
                'weak_reasons' => $weakReasons,
            ];

            $rows[] = $entry;
            if ($isWeak) {
                $weakRows[] = $entry;
            }

            $bucketKey = (int) ($student->academic_class_id ?? 0);
            if (! isset($classBuckets[$bucketKey])) {
                $classBuckets[$bucketKey] = [
                    'academic_class_id' => $student->academic_class_id,
                    'class_name' => $className,
                    'student_count' => 0,
                    'weak_count' => 0,
                    'att_values' => [],
                    'exam_values' => [],
                    'hw_values' => [],
                ];
            }
            $classBuckets[$bucketKey]['student_count']++;
            if ($isWeak) {
                $classBuckets[$bucketKey]['weak_count']++;
            }
            if ($attendancePct !== null) {
                $classBuckets[$bucketKey]['att_values'][] = $attendancePct;
            }
            if ($examAvg !== null) {
                $classBuckets[$bucketKey]['exam_values'][] = $examAvg;
            }
            if ($homeworkRate !== null) {
                $classBuckets[$bucketKey]['hw_values'][] = $homeworkRate;
            }
        }

        $avgOf = static fn (array $vals): ?float => count($vals) > 0
            ? round(array_sum($vals) / count($vals), 1)
            : null;

        $byClass = [];
        $allAtt = [];
        $allExam = [];
        $allHw = [];

        foreach ($classBuckets as $b) {
            $allAtt = array_merge($allAtt, $b['att_values']);
            $allExam = array_merge($allExam, $b['exam_values']);
            $allHw = array_merge($allHw, $b['hw_values']);

            $byClass[] = [
                'academic_class_id' => $b['academic_class_id'],
                'class_name' => $b['class_name'],
                'student_count' => $b['student_count'],
                'weak_count' => $b['weak_count'],
                'average_attendance' => $avgOf($b['att_values']),
                'average_exam_score' => $avgOf($b['exam_values']),
                'average_homework_rate' => $avgOf($b['hw_values']),
            ];
        }

        return response()->json([
            'success' => true,
            'students' => $rows,
            'weak_students' => $weakRows,
            'class_report' => [
                'total_students' => count($rows),
                'weak_students_count' => count($weakRows),
                'average_attendance' => $avgOf($allAtt),
                'average_exam_score' => $avgOf($allExam),
                'average_homework_rate' => $avgOf($allHw),
                'by_class' => $byClass,
            ],
        ]);
    }

    /**
     * Send push notifications to guardians of absent students for a given date/class/section (Item 139).
     */
    public function notifyAbsentGuardians(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $validated = $request->validate([
            'date' => 'required|date',
            'class_id' => 'nullable|integer',
            'section_id' => 'nullable|integer',
            'student_ids' => 'nullable|array',
            'student_ids.*' => 'integer',
            'message' => 'nullable|string|max:500',
        ]);

        $institutionId = (int) $ctx['institution_id'];
        $dateStr = Carbon::parse((string) $validated['date'])->toDateString();

        $absentStudentIds = [];
        if (! empty($validated['student_ids'])) {
            $absentStudentIds = array_map('intval', $validated['student_ids']);
        } else {
            $classAbsent = ClassAttendance::where('institution_id', $institutionId)
                ->whereDate('date', $dateStr)
                ->where('status', 'absent')
                ->when(! empty($validated['class_id']), fn ($q) => $q->where('academic_class_id', (int) $validated['class_id']))
                ->when(! empty($validated['section_id']), fn ($q) => $q->where('section_id', (int) $validated['section_id']))
                ->pluck('student_id')
                ->all();

            $generalAbsent = Attendance::where('institution_id', $institutionId)
                ->whereNotNull('student_id')
                ->whereDate('date', $dateStr)
                ->where('status', 'absent')
                ->pluck('student_id')
                ->all();

            $absentStudentIds = array_values(array_unique(array_merge($classAbsent, $generalAbsent)));
        }

        if (empty($absentStudentIds)) {
            return response()->json([
                'success' => true,
                'notified_students_count' => 0,
                'notified_guardians_count' => 0,
                'message' => 'নির্বাচিত তারিখে কোনো অনুপস্থিত শিক্ষার্থী পাওয়া যায়নি।',
            ]);
        }

        $students = Student::where('institution_id', $institutionId)
            ->whereIn('id', $absentStudentIds)
            ->when(! empty($validated['class_id']), fn ($q) => $q->where('academic_class_id', (int) $validated['class_id']))
            ->when(! empty($validated['section_id']), fn ($q) => $q->where('section_id', (int) $validated['section_id']))
            ->get();

        $notificationService = app(NotificationService::class);
        $customMessage = trim((string) ($validated['message'] ?? ''));
        $notifiedStudents = 0;
        $notifiedGuardians = 0;

        foreach ($students as $student) {
            $body = $customMessage !== ''
                ? $customMessage
                : "আপনার সন্তান {$student->name} ({$dateStr}) তারিখে ক্লাসে অনুপস্থিত রয়েছে। অনুগ্রহ করে কারণ জানান।";

            $notificationService->notifyStudent(
                student: $student,
                title: 'অনুপস্থিতি সতর্কতা',
                body: $body,
                type: 'absent_alert',
                data: [
                    'student_id' => $student->id,
                    'date' => $dateStr,
                    'status' => 'absent',
                ],
            );
            $notifiedStudents++;
            $notifiedGuardians += GuardianStudent::where('student_id', $student->id)
                ->where('status', 'approved')
                ->count();
        }

        return response()->json([
            'success' => true,
            'notified_students_count' => $notifiedStudents,
            'notified_guardians_count' => $notifiedGuardians,
            'message' => "{$notifiedStudents} জন অনুপস্থিত শিক্ষার্থীর অভিভাবককে নোটিফিকেশন পাঠানো হয়েছে।",
        ]);
    }

    /**
     * Return the institution's Auto Bell Schedule (periods, start/end times, tiffin break, closing bell)
     * alongside the authenticated teacher's day-wise Class Routine (Items 221-229).
     */
    public function getBellSchedule(Request $request): JsonResponse
    {
        $ctx = $this->resolveTeacherContext($request);
        if (! $ctx) {
            return $this->unauthorizedRoleResponse();
        }

        $institutionId = (int) $ctx['institution_id'];
        $schedules = BellSchedule::where('institution_id', $institutionId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('bell_time')
            ->get();

        $periodCounter = 0;
        $formattedBells = $schedules->map(function (BellSchedule $b) use (&$periodCounter): array {
            $type = strtolower((string) ($b->bell_type ?: 'period'));
            $isPeriod = in_array($type, ['period', 'class', 'class_start'], true);
            $periodNum = $b->period_number;
            if ($isPeriod) {
                $periodCounter++;
                $periodNum = $periodNum ?: $periodCounter;
            }

            return [
                'id' => $b->id,
                'title' => $b->title,
                'bell_type' => $type,
                'period_number' => $periodNum,
                'start_time' => $b->bell_time,
                'bell_time' => $b->bell_time,
                'end_time' => $b->end_time,
                'shift' => $b->shift ?? 'day',
                'days' => is_array($b->days) ? $b->days : ['Sun', 'Mon', 'Tue', 'Wed', 'Thu'],
                'ring_duration' => (int) ($b->ring_duration ?? 5),
                'ring_count' => (int) ($b->ring_count ?? 1),
                'sound_tone' => $b->sound_tone ?? 'classic',
                'voice_announcement' => (bool) $b->voice_announcement,
                'is_active' => (bool) $b->is_active,
            ];
        })->values();

        $routines = ClassRoutine::with(['academicClass:id,name', 'section:id,name'])
            ->where('institution_id', $institutionId)
            ->when($ctx['teacher'], fn ($q) => $q->where('teacher_id', $ctx['teacher']->id))
            ->orderBy('day')
            ->orderBy('start_time')
            ->get()
            ->map(fn (ClassRoutine $r): array => [
                'id' => $r->id,
                'day' => $r->day,
                'subject' => $r->subject,
                'class_name' => $r->academicClass?->name ?? '',
                'section_name' => $r->section?->name ?? '',
                'start_time' => $r->start_time,
                'end_time' => $r->end_time,
                'room_number' => $r->room_number ?? '',
            ])
            ->values();

        return response()->json([
            'success' => true,
            'server_time' => now()->toIso8601String(),
            'bell_schedules' => $formattedBells,
            'routines' => $routines,
        ]);
    }
}
