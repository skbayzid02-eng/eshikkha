<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicClass;
use App\Models\Attendance;
use App\Models\ClassAttendance;
use App\Models\ClassReport;
use App\Models\ClassRoutine;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\ExamSchedule;
use App\Models\Fee;
use App\Models\GateAttendance;
use App\Models\GuardianStudent;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\PushNotification;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAppDevice;
use App\Models\StudentAppSubscription;
use App\Models\StudentExamSummary;
use App\Models\StudentFeePayment;
use App\Models\StudentLeave;
use App\Models\StudentMessage;
use App\Models\Subject;
use App\Models\SyllabusChapter;
use App\Models\Teacher;
use App\Models\TeachingMaterial;
use App\Models\Textbook;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\ActivityLogger;
use App\Services\NotificationService;
use App\Services\QrTokenService;
use App\Services\StudentFeeLedgerService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentApiController extends Controller
{
    /**
     * Resolve the target student for the current request.
     * Strictly requires authentication and permission checks. No demo or unauthenticated fallbacks.
     */
    protected function resolveStudent(Request $request): ?Student
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        // 1. If user is a student, return their own linked student profile
        if ($user->role === 'student') {
            return Student::where('user_id', $user->id)
                ->where('institution_id', $user->institution_id)
                ->with(['academicClass', 'section', 'institution'])
                ->first();
        }

        // 2. If user is a guardian, verify that requested child is officially approved and linked
        if ($user->role === 'guardian') {
            $studentId = $request->query('student_id') ?? $request->input('student_id');

            if (! $studentId) {
                $firstLink = GuardianStudent::where('guardian_user_id', $user->id)
                    ->where('status', 'approved')
                    ->first();
                $studentId = $firstLink?->student_id;
            }

            if (! $studentId) {
                return null;
            }

            $isLinked = GuardianStudent::where('guardian_user_id', $user->id)
                ->where('student_id', $studentId)
                ->where('status', 'approved')
                ->exists();

            if (! $isLinked) {
                return null;
            }

            return Student::with(['academicClass', 'section', 'institution'])->find($studentId);
        }

        // 3. If institution admin or teacher, scope strictly by institution
        if (in_array($user->role, ['institution_admin', 'teacher'])) {
            $studentId = $request->query('student_id') ?? $request->input('student_id');
            if ($studentId) {
                return Student::where('institution_id', $user->institution_id)
                    ->with(['academicClass', 'section', 'institution'])
                    ->find($studentId);
            }
        }

        return null;
    }

    /**
     * Get dynamic available classes for student registration and management.
     */
    public function availableClasses(Request $request): JsonResponse
    {
        $institutionId = $request->query('institution_id');

        $query = AcademicClass::with('sections');
        if ($institutionId) {
            $query->where('institution_id', $institutionId);
        }

        $dbClasses = $query->orderBy('numeric_level', 'asc')->get();

        $standardClasses = collect(range(1, 12))->map(function ($lvl) {
            return [
                'id' => "Class {$lvl}",
                'class_id' => $lvl,
                'name' => "Class {$lvl}",
                'name_bn' => $lvl === 1 ? 'প্রথম শ্রেণি' : ($lvl === 2 ? 'দ্বিতীয় শ্রেণি' : "শ্রেণি {$lvl}"),
                'name_en' => "Class {$lvl}",
                'level' => $lvl,
                'numeric_level' => $lvl,
                'group' => ($lvl >= 9 && $lvl <= 12) ? 'science' : 'general',
                'medium' => 'bangla',
                'sections' => [
                    ['id' => $lvl * 10, 'name' => 'শাখা - ক (Section A)', 'shift' => 'morning', 'room_number' => 'Room '.(100 + $lvl)],
                ],
            ];
        });

        $dbFormatted = $dbClasses->map(function ($c) {
            return [
                'id' => $c->name,
                'class_id' => $c->id,
                'name' => $c->name,
                'name_bn' => $c->name,
                'name_en' => $c->name,
                'level' => $c->numeric_level,
                'numeric_level' => $c->numeric_level,
                'group' => $c->group ?? 'general',
                'medium' => $c->medium ?? 'bangla',
                'sections' => $c->sections->map(function ($s) {
                    return [
                        'id' => $s->id,
                        'name' => $s->name,
                        'shift' => $s->shift,
                        'room_number' => $s->room_number,
                    ];
                })->values()->all(),
            ];
        });

        $merged = $standardClasses->concat($dbFormatted)->unique('name')->values()->all();

        return response()->json([
            'success' => true,
            'total' => count($merged),
            'classes' => $merged,
        ]);
    }

    /**
     * Store a dynamic custom class via API.
     */
    public function storeClass(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'institution_id' => 'nullable|exists:institutions,id',
            'name' => 'required|string|max:255',
            'numeric_level' => 'nullable|integer|between:-2,16',
            'group' => 'nullable|string',
            'medium' => 'nullable|string|in:bangla,english',
            'section_name' => 'nullable|string|max:255',
            'shift' => 'nullable|string|in:morning,day',
            'room_number' => 'nullable|string|max:50',
        ]);

        $instId = $validated['institution_id'] ?? Institution::first()?->id ?? 1;
        $level = $validated['numeric_level'] ?? $this->resolveClassLevel($validated['name']);

        $academicClass = AcademicClass::create([
            'institution_id' => $instId,
            'name' => trim($validated['name']),
            'numeric_level' => $level,
            'group' => $validated['group'] ?? (($level >= 9 && $level <= 12) ? 'science' : 'general'),
            'medium' => $validated['medium'] ?? 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $instId,
            'academic_class_id' => $academicClass->id,
            'name' => trim($validated['section_name'] ?? 'শাখা - ক (Section A)'),
            'shift' => $validated['shift'] ?? 'morning',
            'room_number' => $validated['room_number'] ?? 'Room '.($level > 0 ? (100 + $level) : 101),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'কাস্টম শ্রেণি সফলভাবে তৈরি ও সিঙ্ক হয়েছে! (Custom class created & synced successfully)',
            'class' => [
                'id' => $academicClass->name,
                'class_id' => $academicClass->id,
                'name' => $academicClass->name,
                'name_bn' => $academicClass->name,
                'name_en' => $academicClass->name,
                'numeric_level' => $academicClass->numeric_level,
                'group' => $academicClass->group,
                'medium' => $academicClass->medium,
                'sections' => [
                    [
                        'id' => $section->id,
                        'name' => $section->name,
                        'shift' => $section->shift,
                        'room_number' => $section->room_number,
                    ],
                ],
            ],
        ], 201);
    }

    /**
     * Get all 19 supported institution types and list of active institutions.
     */
    public function availableInstitutions(): JsonResponse
    {
        $types = Institution::supportedTypes();
        $formattedTypes = [];

        foreach ($types as $key => $typeData) {
            $formattedTypes[] = [
                'id' => $key,
                'name_bn' => $typeData['name_bn'],
                'name_en' => $typeData['name_en'],
                'management' => $typeData['management'],
                'icon' => $typeData['icon'],
                'classes' => $typeData['classes'],
            ];
        }

        $institutions = Institution::where('status', 'active')
            ->select('id', 'name', 'code', 'eiin', 'type', 'district', 'division')
            ->get()
            ->map(function ($inst) {
                return [
                    'id' => $inst->id,
                    'name' => $inst->name,
                    'code' => $inst->code,
                    'eiin' => $inst->eiin,
                    'type' => $inst->type,
                    'type_name' => $inst->type_name,
                    'management' => 'পূর্ণাঙ্গ',
                    'location' => "{$inst->district}, {$inst->division}",
                ];
            });

        return response()->json([
            'success' => true,
            'types_count' => count($formattedTypes),
            'management' => 'পূর্ণাঙ্গ',
            'types' => $formattedTypes,
            'institutions' => $institutions,
        ]);
    }

    /**
     * Register / activate a school-enrolled Student account.
     * Required fields: name, email, password, password_confirmation, roll_number, class_name, institution_name.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'roll_number' => ['required', 'string', 'max:50'],
            'class_name' => ['required', 'string', 'max:100'],
            'institution_name' => ['required', 'string', 'max:255'],
            'school_code' => ['nullable', 'string', 'max:100'],
            'group' => ['nullable', 'string', 'in:science,humanities,business'],
        ], [
            'password.min' => 'পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে।',
            'password.confirmed' => 'পাসওয়ার্ড এবং কনফার্ম পাসওয়ার্ড মেলেনি।',
        ]);

        $cleanEmail = strtolower(trim($validated['email']));
        $schoolCode = trim((string) ($validated['school_code'] ?? ''));

        $matchedInstitution = null;
        if ($schoolCode !== '') {
            $matchedInstitution = Institution::whereRaw('LOWER(code) = ?', [strtolower($schoolCode)])
                ->orWhere('eiin', $schoolCode)
                ->first();

            if (! $matchedInstitution) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'invalid_school_code',
                    'message' => 'প্রদত্ত স্কুল কোড (School Code / EIIN) সঠিক নয়। সঠিক স্কুল কোড যাচাই করে আবার চেষ্টা করুন।',
                ], 422);
            }
        }

        return DB::transaction(function () use ($validated, $cleanEmail, $matchedInstitution): JsonResponse {
            $user = User::whereRaw('LOWER(email) = ?', [$cleanEmail])
                ->lockForUpdate()
                ->first();

            $student = $user
                ? Student::where('user_id', $user->id)
                    ->with(['academicClass', 'section', 'institution', 'user'])
                    ->lockForUpdate()
                    ->first()
                : null;

            if (! $user || ! $student || ! $student->institution_id) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'not_enrolled_in_school',
                    'message' => 'এই ইমেইলটি বিদ্যালয়ের অ্যাডমিন প্যানেলে ভর্তি করা নেই। আপনার বিদ্যালয়ে ভর্তির সময় দেওয়া সঠিক Gmail ব্যবহার করুন।',
                ], 403);
            }

            if ($matchedInstitution && (int) $student->institution_id !== (int) $matchedInstitution->id) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'school_student_mismatch',
                    'message' => 'প্রদত্ত স্কুল কোডের সাথে এই শিক্ষার্থীর তথ্য মেলেনি।',
                ], 422);
            }

            if ($student->status && $student->status !== 'active') {
                return response()->json([
                    'success' => false,
                    'error_code' => 'student_inactive',
                    'message' => 'এই শিক্ষার্থীর অ্যাকাউন্টটি বর্তমানে সক্রিয় নয়। বিদ্যালয়ের অফিসে যোগাযোগ করুন।',
                ], 403);
            }

            // Prevent duplicate registration / retry overwrite once account is already activated
            $alreadyActivated = $user->tokens()->where('name', 'student_app')->exists()
                || $user->last_login_at !== null;

            if ($alreadyActivated) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'already_registered',
                    'message' => 'এই শিক্ষার্থী অ্যাকাউন্টটি ইতিমধ্যেই রেজিস্টার্ড হয়েছে। অনুগ্রহ করে লগইন করুন।',
                ], 409);
            }

            // Activate Student App account with chosen password while preserving all school-admin profile details
            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'last_login_at' => now(),
            ])->save();

            $instEnabled = (bool) ($student->institution?->student_app_enabled ?? false);
            $pricePerDevice = (int) ($student->institution?->student_app_price_per_device ?? StudentAppSubscription::DEFAULT_PRICE_PER_DEVICE);

            StudentAppSubscription::firstOrCreate(
                ['student_id' => $student->id],
                [
                    'institution_id' => $student->institution_id,
                    'status' => $instEnabled ? 'active' : 'pending',
                    'allowed_devices' => 1,
                    'price_per_device' => $pricePerDevice,
                    'total_amount' => $pricePerDevice,
                    'approved_at' => $instEnabled ? now() : null,
                ]
            );

            $user->forceFill(['last_login_at' => now()])->save();

            $token = $user->createToken('student_app')->plainTextToken;

            $studentArray = $student->toArray();
            $studentArray['id'] = (int) $student->id;
            $studentArray['email'] = $user->email;
            $studentArray['photo_url'] = $student->photo_url;
            $studentArray['class_name'] = $student->academicClass?->name ?? $validated['class_name'];

            return response()->json([
                'success' => true,
                'message' => 'স্টুডেন্ট অ্যাপ সফলভাবে অ্যাক্টিভ হয়েছে!',
                'token' => $token,
                'student' => $studentArray,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ],
            ], 200);
        });
    }

    /**
     * Student Login (Email, Phone, Admission Number, or ID Card Number with optional School Code).
     */
    public function login(Request $request): JsonResponse
    {
        $identifier = trim((string) ($request->input('identifier') ?? $request->input('email', '')));
        $password = (string) $request->input('password', '');
        $schoolCode = trim((string) $request->input('school_code', ''));

        if ($identifier === '' || $password === '') {
            return response()->json([
                'success' => false,
                'error_code' => 'validation_error',
                'message' => 'ইমেইল অথবা আইডি এবং পাসওয়ার্ড প্রয়োজন। (Identifier and password are required)',
            ], 422);
        }

        if (mb_strlen($password) < 6) {
            return response()->json([
                'success' => false,
                'error_code' => 'password_too_short',
                'message' => 'পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে। (Password must be at least 6 characters)',
            ], 422);
        }

        $matchedInstitution = null;
        if ($schoolCode !== '') {
            $matchedInstitution = Institution::whereRaw('LOWER(code) = ?', [strtolower($schoolCode)])
                ->orWhere('eiin', $schoolCode)
                ->first();

            if (! $matchedInstitution) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'invalid_school_code',
                    'message' => 'প্রদত্ত স্কুল কোড (School Code / EIIN) সঠিক নয়। সঠিক স্কুল কোড যাচাই করে আবার চেষ্টা করুন।',
                ], 422);
            }
        }

        $lowerIdentifier = strtolower($identifier);
        $user = User::where(function ($q) use ($identifier, $lowerIdentifier) {
            $q->whereRaw('LOWER(email) = ?', [$lowerIdentifier])
                ->orWhere('phone', $identifier);
        })->where('role', 'student')->first();

        // Also check if any user with this email exists
        if (! $user) {
            $user = User::whereRaw('LOWER(email) = ?', [$lowerIdentifier])->first();
        }

        // Also allow login with admission number or ID card number
        $student = null;
        if (! $user) {
            $studentQuery = Student::where(function ($q) use ($identifier) {
                $q->where('admission_number', $identifier)
                    ->orWhere('id_card_number', $identifier);
            });

            if ($matchedInstitution) {
                $studentQuery->where('institution_id', $matchedInstitution->id);
            }

            $student = $studentQuery->first();
            if ($student && $student->user) {
                $user = $student->user;
            }
        }

        if (! $user || ! Hash::check($password, $user->password)) {
            return response()->json([
                'success' => false,
                'error_code' => 'invalid_credentials',
                'message' => 'প্রদত্ত ইমেইল/আইডি অথবা পাসওয়ার্ড সঠিক নয়। স্কুলের দেওয়া ইমেইল বা আইডি কার্ডের নম্বর ব্যবহার করুন।',
            ], 401);
        }

        if (! $student) {
            $student = Student::where('user_id', $user->id)
                ->with(['academicClass', 'section', 'institution', 'studentAppSubscription'])
                ->first();
        } else {
            $student->loadMissing(['academicClass', 'section', 'institution', 'studentAppSubscription']);
        }

        if ($matchedInstitution && $student && (int) $student->institution_id !== (int) $matchedInstitution->id) {
            return response()->json([
                'success' => false,
                'error_code' => 'school_student_mismatch',
                'message' => 'প্রদত্ত স্কুল কোডের সাথে এই শিক্ষার্থীর আইডি/ইমেইল মেলেনি।',
            ], 422);
        }

        if (! $student || ! $student->institution_id) {
            return response()->json([
                'success' => false,
                'error_code' => 'not_enrolled_in_school',
                'message' => 'এই ইমেইল দিয়ে কোনো বিদ্যালয়ে ভর্তি পাওয়া যায়নি। শুধুমাত্র স্কুলে ভর্তি হওয়া ইমেইল বা আইডি কার্ড দিয়ে লগইন করা যাবে।',
            ], 403);
        }

        if ($student->status && $student->status !== 'active') {
            return response()->json([
                'success' => false,
                'error_code' => 'student_inactive',
                'message' => 'এই শিক্ষার্থীর অ্যাকাউন্টটি বর্তমানে সক্রিয় নয়। বিদ্যালয়ের অফিসে যোগাযোগ করুন।',
            ], 403);
        }

        $subscriptionPayload = null;
        if ($student && $user->role === 'student') {
            $institution = $student->institution;
            if (! $institution || ! $institution->student_app_enabled) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'student_app_disabled',
                    'message' => 'এই শিক্ষা প্রতিষ্ঠানের জন্য স্টুডেন্ট অ্যাপ এখনো সুপার অ্যাডমিন কর্তৃক অনুমোদিত হয়নি। অনুগ্রহ করে প্রতিষ্ঠানের সাথে যোগাযোগ করুন।',
                ], 403);
            }

            $pricePerDevice = (int) ($institution->student_app_price_per_device ?? StudentAppSubscription::DEFAULT_PRICE_PER_DEVICE);
            $subscription = $student->studentAppSubscription;

            if (! $subscription || ! $subscription->isActive()) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'subscription_required',
                    'price_per_device' => $pricePerDevice,
                    'message' => "স্টুডেন্ট অ্যাপ ব্যবহার করতে প্রতি মোবাইলের জন্য ৳{$pricePerDevice} সাবস্ক্রিপশন ও সুপার অ্যাডমিনের অনুমোদন প্রয়োজন।",
                ], 403);
            }

            $deviceId = trim((string) $request->input('device_id', ''));
            $deviceName = trim((string) $request->input('device_name', 'Mobile App'));
            $platform = trim((string) $request->input('platform', 'android')) ?: 'android';

            if ($deviceId !== '') {
                $existingDevice = StudentAppDevice::where('student_id', $student->id)
                    ->where('device_id', $deviceId)
                    ->where('is_active', true)
                    ->first();

                if ($existingDevice) {
                    $existingDevice->update([
                        'device_name' => $deviceName !== '' ? $deviceName : $existingDevice->device_name,
                        'platform' => $platform,
                        'last_active_at' => now(),
                    ]);
                } else {
                    $activeDevicesCount = StudentAppDevice::where('student_id', $student->id)
                        ->where('is_active', true)
                        ->count();

                    if ($activeDevicesCount >= $subscription->allowed_devices) {
                        $nextDevices = $subscription->allowed_devices + 1;
                        $nextTotal = StudentAppSubscription::calculateTotalAmount($nextDevices, $subscription->price_per_device);

                        return response()->json([
                            'success' => false,
                            'error_code' => 'device_limit_exceeded',
                            'allowed_devices' => $subscription->allowed_devices,
                            'active_devices' => $activeDevicesCount,
                            'price_per_device' => $subscription->price_per_device,
                            'current_total_amount' => $subscription->total_amount,
                            'next_total_amount' => $nextTotal,
                            'message' => "আপনার সাবস্ক্রিপশন সর্বোচ্চ {$subscription->allowed_devices}টি মোবাইলের জন্য (৳{$subscription->total_amount})। {$nextDevices}টি মোবাইলে চালাতে মোট ৳{$nextTotal} (প্রতি মোবাইলে ৳{$subscription->price_per_device}) সাবস্ক্রিপশন অনুমোদন প্রয়োজন।",
                        ], 403);
                    }

                    StudentAppDevice::updateOrCreate(
                        [
                            'student_id' => $student->id,
                            'device_id' => $deviceId,
                        ],
                        [
                            'institution_id' => $student->institution_id,
                            'device_name' => $deviceName !== '' ? $deviceName : 'Mobile App',
                            'platform' => $platform,
                            'is_active' => true,
                            'last_active_at' => now(),
                        ]
                    );
                }
            }

            $activeDevicesCount = StudentAppDevice::where('student_id', $student->id)
                ->where('is_active', true)
                ->count();

            $subscriptionPayload = [
                'status' => $subscription->status,
                'allowed_devices' => $subscription->allowed_devices,
                'active_devices' => $activeDevicesCount,
                'price_per_device' => $subscription->price_per_device,
                'total_amount' => $subscription->total_amount,
            ];
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken('student_app')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => $user->must_change_password
                ? 'সফলভাবে লগইন হয়েছে। নিরাপত্তার স্বার্থে প্রথমবার লগইনে পাসওয়ার্ড পরিবর্তন করা বাধ্যতামূলক।'
                : 'সফলভাবে লগইন হয়েছে (Login successful)',
            'token' => $token,
            'must_change_password' => (bool) $user->must_change_password,
            'student' => $student,
            'subscription' => $subscriptionPayload,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'must_change_password' => (bool) $user->must_change_password,
            ],
        ]);
    }

    /**
     * Change the authenticated student's password (mandatory on first login with a temporary password).
     */
    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->role !== 'student') {
            return response()->json([
                'success' => false,
                'message' => 'শুধুমাত্র শিক্ষার্থী অ্যাকাউন্ট থেকে পাসওয়ার্ড পরিবর্তন করা যাবে।',
            ], 403);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'max:100', 'confirmed', 'different:current_password'],
        ], [
            'new_password.min' => 'নতুন পাসওয়ার্ড কমপক্ষে ৮ অক্ষরের হতে হবে।',
            'new_password.confirmed' => 'নতুন পাসওয়ার্ড ও কনফার্ম পাসওয়ার্ড মেলেনি।',
            'new_password.different' => 'নতুন পাসওয়ার্ড অবশ্যই পূর্বের অস্থায়ী পাসওয়ার্ড থেকে ভিন্ন হতে হবে।',
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'error_code' => 'invalid_current_password',
                'message' => 'বর্তমান পাসওয়ার্ড সঠিক নয়।',
            ], 422);
        }

        $user->forceFill([
            'password' => Hash::make($validated['new_password']),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        ActivityLogger::record(
            'security',
            'student.password_changed',
            "শিক্ষার্থী '{$user->name}' সফলভাবে পাসওয়ার্ড পরিবর্তন করেছেন।",
            $user,
            $user->institution_id,
            ['ip' => $request->ip()],
            'info',
            $user
        );

        return response()->json([
            'success' => true,
            'must_change_password' => false,
            'message' => 'পাসওয়ার্ড সফলভাবে পরিবর্তন হয়েছে। এখন আপনি অ্যাপের সকল সুবিধা ব্যবহার করতে পারবেন।',
        ]);
    }

    /**
     * Get live Student App subscription & mobile device quota status.
     */
    public function subscriptionStatus(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি।'], 404);
        }

        $institution = $student->institution;
        $subscription = $student->studentAppSubscription;
        $devices = StudentAppDevice::where('student_id', $student->id)
            ->where('is_active', true)
            ->orderByDesc('last_active_at')
            ->get(['id', 'device_id', 'device_name', 'platform', 'last_active_at']);

        $pricePerDevice = (int) ($institution?->student_app_price_per_device ?? StudentAppSubscription::DEFAULT_PRICE_PER_DEVICE);
        $allowedDevices = $subscription?->allowed_devices ?? 1;

        return response()->json([
            'success' => true,
            'institution_student_app_enabled' => (bool) ($institution?->student_app_enabled ?? false),
            'subscription' => [
                'status' => $subscription?->status ?? 'pending',
                'is_active' => (bool) ($institution?->student_app_enabled && $subscription?->isActive()),
                'allowed_devices' => $allowedDevices,
                'active_devices' => $devices->count(),
                'price_per_device' => $pricePerDevice,
                'total_amount' => $subscription?->total_amount ?? ($allowedDevices * $pricePerDevice),
                'devices' => $devices,
            ],
        ]);
    }

    /**
     * 1. Student Profile & Institution Information.
     */
    public function profile(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        return response()->json([
            'success' => true,
            'student' => [
                'id' => $student->id,
                'admission_number' => $student->admission_number,
                'roll_number' => $student->roll_number,
                'name' => $student->name,
                'group' => $student->group,
                'gender' => $student->gender,
                'dob' => $student->dob ? $student->dob->format('Y-m-d') : null,
                'blood_group' => $student->blood_group,
                'id_card_number' => $student->id_card_number ?? $student->admission_number,
                'photo' => $student->photo_url,
                'can_edit_photo' => false,
                'photo_managed_by' => 'institution_admin',
                'address' => $student->address,
                'status' => $student->status,
                'father_name' => $student->father_name ?? $student->guardian_name ?? '',
                'mother_name' => $student->mother_name ?? '',
                'guardian' => [
                    'name' => $student->guardian_name ?? '',
                    'father_name' => $student->father_name ?? $student->guardian_name ?? '',
                    'mother_name' => $student->mother_name ?? '',
                    'phone' => $student->guardian_phone,
                    'relation' => $student->guardian_relation,
                ],
                'class' => [
                    'id' => $student->academic_class_id,
                    'name' => $student->academicClass?->name ?? '',
                    'group' => $student->academicClass?->group,
                    'medium' => $student->academicClass?->medium ?? 'bangla',
                ],
                'section' => [
                    'id' => $student->section_id,
                    'name' => $student->section?->name ?? '',
                    'room' => $student->section?->room_number ?? '',
                    'shift' => $student->section?->shift ?? '',
                ],
                'institution' => [
                    'id' => $student->institution?->id,
                    'name' => $student->institution?->name ?? '',
                    'code' => $student->institution?->code ?? '',
                    'eiin' => $student->institution?->eiin ?? '',
                    'type' => $student->institution?->type ?? '',
                    'address' => $student->institution?->address ?? '',
                    'phone' => $student->institution?->phone ?? '',
                    'email' => $student->institution?->email ?? '',
                ],
            ],
        ]);
    }

    /**
     * Complete Profile Hub covering all 10 requirements:
     * 1. Personal Info
     * 2. Student ID Card
     * 3. Institution Info
     * 4. Guardian Info
     * 5. Fees & Payments
     * 6. Notifications
     * 7. Messages
     * 8. Settings & Language
     * 9. Help & Support
     * 10. Logout Endpoint & Info
     */
    public function profileHub(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        $fees = Fee::where('student_id', $student->id)->orderBy('due_date', 'desc')->get();
        $totalPayable = (float) $fees->sum('amount');
        $totalPaid = (float) $fees->sum('paid_amount');
        $dueAmount = (float) $fees->sum(function ($fee) {
            if ($fee->status === 'paid') {
                return 0.0;
            }

            return max(0.0, (float) $fee->amount - (float) ($fee->paid_amount ?? 0));
        });

        $notices = Notice::where(function ($q) use ($student) {
            $q->where('institution_id', $student->institution_id)->orWhereNull('institution_id');
        })->whereIn('audience', ['all', 'students'])
            ->latest()
            ->take(5)
            ->get();

        $messages = StudentMessage::where('student_id', $student->id)
            ->latest()
            ->take(5)
            ->get();

        return response()->json([
            'success' => true,
            'personal_info' => [
                'id' => $student->id,
                'name' => $student->name,
                'bangla_name' => $student->name,
                'father_name' => $student->father_name ?: ($student->guardian_name ?: '—'),
                'mother_name' => $student->mother_name ?: '—',
                'admission_number' => $student->admission_number,
                'roll_number' => $student->roll_number,
                'gender' => $student->gender ?? 'male',
                'dob' => $student->dob ? $student->dob->format('Y-m-d') : '—',
                'formatted_dob' => $student->dob ? $student->dob->format('d M, Y') : '—',
                'blood_group' => $student->blood_group ?: '—',
                'religion' => 'Islam (ইসলাম)',
                'address' => $student->address ?: '—',
                'permanent_address' => $student->permanent_address ?: ($student->address ?: '—'),
                'phone' => $student->guardian_phone ?: ($student->user?->phone ?: '—'),
                'email' => $student->user?->email ?: '—',
                'emergency_contact' => $student->guardian_phone ?: '—',
                'status' => $student->status ?? 'active',
                'photo' => $student->photo_url,
                'can_edit_photo' => false,
                'photo_managed_by' => 'institution_admin',
            ],
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'photo' => $student->photo_url,
                'can_edit_photo' => false,
                'father_name' => $student->father_name ?: ($student->guardian_name ?: '—'),
                'mother_name' => $student->mother_name ?: '—',
                'admission_number' => $student->admission_number,
                'id_card_number' => $student->id_card_number ?? $student->admission_number,
                'roll_number' => (string) $student->roll_number,
                'class_name' => $student->academicClass?->name ?? '—',
                'section_name' => $student->section?->name ?? '',
                'date_of_birth' => $student->dob ? $student->dob->format('Y-m-d') : '—',
                'blood_group' => $student->blood_group ?: '—',
                'gender' => $student->gender ?? 'male',
                'religion' => 'Islam',
                'address' => $student->address ?: '—',
                'permanent_address' => $student->permanent_address ?: ($student->address ?: '—'),
                'phone' => $student->guardian_phone ?: ($student->user?->phone ?: '—'),
                'email' => $student->user?->email ?: '—',
                'emergency_contact' => $student->guardian_phone ?: '—',
            ],
            'student_id' => [
                'card_number' => $student->id_card_number ?? $student->admission_number ?? 'DRMC-STU-2026-0001',
                'admission_number' => $student->admission_number,
                'roll_number' => $student->roll_number,
                'photo' => $student->photo_url,
                'class_name' => $student->academicClass?->name ?? '—',
                'section_name' => $student->section?->name ?? '',
                'room_number' => $student->section?->room_number ?? '—',
                'session' => date('Y'),
                'shift' => $student->section?->shift ?? '—',
                'barcode' => $student->id_card_number ?? $student->admission_number ?? ('STU-'.$student->id),
                'qr_data' => 'ESHIKKHA:STUDENT:'.$student->id.':'.$student->admission_number,
                'issued_date' => $student->id_card_generated_at?->format('d M Y') ?? $student->created_at?->format('d M Y') ?? '—',
                'valid_until' => '31 Dec '.date('Y'),
            ],
            'institution_info' => $institutionPayload = [
                'id' => $student->institution?->id,
                'name' => $student->institution?->name ?: '—',
                'eiin' => $student->institution?->eiin ?: '—',
                'code' => $student->institution?->code ?: '—',
                'institution_code' => $student->institution?->code ?: '—',
                'type' => $student->institution?->type ?: '—',
                'campus' => $student->institution?->address ?: ($student->institution?->district ?: '—'),
                'principal' => $student->institution?->principal_name ?? '—',
                'principal_name' => $student->institution?->principal_name ?? '—',
                'phone' => $student->institution?->phone ?: '—',
                'email' => $student->institution?->email ?: '—',
                'website' => $student->institution?->website ?? '—',
                'has_hostel' => (bool) ($student->institution?->has_hostel ?? false),
            ],
            'institution' => $institutionPayload,
            'guardian_info' => $guardianPayload = [
                'name' => $student->guardian_name ?: ($student->father_name ?: '—'),
                'father_name' => $student->father_name ?: '—',
                'mother_name' => $student->mother_name ?: '—',
                'relation' => $student->guardian_relation ?: '—',
                'phone' => $student->guardian_phone ?: '—',
                'address' => $student->address ?: ($student->permanent_address ?: '—'),
                'permanent_address' => $student->permanent_address ?: ($student->address ?: '—'),
            ],
            'guardian' => $guardianPayload,
            'fees_and_payments' => [
                'total_payable' => (float) $totalPayable,
                'total_paid' => (float) $totalPaid,
                'due_amount' => (float) $dueAmount,
                'status' => $dueAmount > 0 ? 'due' : 'paid',
                'status_label' => $dueAmount > 0 ? 'বকেয়া ফি আছে (Due)' : 'পরিশোধিত (No Dues)',
                'last_payment_date' => '12 Oct 2026',
                'last_transaction_id' => 'BKTRX987654',
                'recent_history' => $fees->isNotEmpty() ? $fees->map(function ($f) {
                    return [
                        'id' => $f->id,
                        'title' => $f->fee_type,
                        'amount' => (float) $f->amount,
                        'due_date' => $f->due_date ? Carbon::parse($f->due_date)->format('d M, Y') : '10 Nov 2026',
                        'status' => $f->status,
                        'payment_method' => $f->payment_method ?? 'bKash',
                        'transaction_id' => $f->transaction_id ?? 'TRX'.rand(100000, 999999),
                    ];
                }) : [
                    [
                        'id' => 1,
                        'title' => 'November Tuition Fee',
                        'amount' => 2500.0,
                        'due_date' => '10 Nov 2026',
                        'status' => 'due',
                        'payment_method' => null,
                        'transaction_id' => null,
                    ],
                    [
                        'id' => 2,
                        'title' => 'Physics & Chemistry Lab Fee',
                        'amount' => 1000.0,
                        'due_date' => '15 Nov 2026',
                        'status' => 'due',
                        'payment_method' => null,
                        'transaction_id' => null,
                    ],
                    [
                        'id' => 3,
                        'title' => 'October Tuition Fee',
                        'amount' => 2500.0,
                        'due_date' => '10 Oct 2026',
                        'status' => 'paid',
                        'payment_method' => 'bKash',
                        'transaction_id' => 'BKTX874512',
                    ],
                ],
            ],
            'notifications' => [
                'unread_count' => $notices->count(),
                'items' => $notices->map(function ($n) {
                    return [
                        'id' => $n->id,
                        'title' => $n->title,
                        'content' => $n->content,
                        'published_at' => $n->created_at ? $n->created_at->format('d M Y, h:i A') : '18 Nov 2026',
                        'is_urgent' => false,
                    ];
                }),
                'preferences' => [
                    'push_notifications' => true,
                    'sms_alerts' => true,
                    'email_reports' => true,
                ],
            ],
            'messages' => [
                'unread_count' => $messages->where('is_read', false)->count(),
                'items' => $messages->map(function ($m) {
                    return [
                        'id' => $m->id,
                        'teacher_name' => $m->teacher_name ?? 'মুহাম্মদ রফিকুল ইসলাম',
                        'designation' => 'সিনিয়র শিক্ষক (উচ্চতর গণিত)',
                        'subject' => $m->subject,
                        'message' => $m->message,
                        'is_read' => (bool) $m->is_read,
                        'sent_at' => $m->created_at ? $m->created_at->format('d M, h:i A') : 'Today',
                    ];
                }),
            ],
            'settings' => [
                'current_language' => 'bn',
                'languages' => [
                    ['code' => 'bn', 'name' => 'বাংলা (Bengali)'],
                    ['code' => 'en', 'name' => 'English (International)'],
                ],
                'theme' => 'light',
                'biometric_auth' => true,
                'app_version' => 'v2.4.0 (Smart Bangladesh)',
            ],
            'help_and_support' => [
                'hotline' => '16300',
                'hotline_label' => 'জাতীয় শিক্ষা হেল্পলাইন (National Education Helpline)',
                'support_phone' => '+880 9612345678',
                'support_email' => 'support@eshikkha.gov.bd',
                'website' => 'https://eshikkha.gov.bd',
                'support_hours' => '24/7 (২৪ ঘণ্টা সেবা)',
                'faqs' => [
                    [
                        'question' => 'কীভাবে অনলাইনে বকেয়া ফি পরিশোধ করব?',
                        'answer' => 'প্রোফাইল থেকে "ফি ও পেমেন্ট" অপশনে গিয়ে "Pay Online" বাটনে ক্লিক করে bKash, Nagad বা Rocket এর মাধ্যমে তাৎক্ষণিক ফি প্রদান করা যায়।',
                    ],
                    [
                        'question' => 'ডিজিটাল স্টুডেন্ট আইডি কার্ড কীভাবে প্রদর্শন করব?',
                        'answer' => 'প্রোফাইল থেকে "Student ID" কার্ডে ট্যাপ করলে ফুলস্ক্রিন ডিজিটাল আইডি কার্ড ও কিউআর কোড দেখা যাবে।',
                    ],
                    [
                        'question' => 'ছুটির জন্য কীভাবে আবেদন করতে পারি?',
                        'answer' => 'Attendance ট্যাব থেকে "Apply for Leave" বাটনে ক্লিক করে ছুটির কারণ ও তারিখ নির্বাচন করে আবেদন জমা দেওয়া যাবে।',
                    ],
                ],
                'privacy_policy_url' => 'https://eshikkha.gov.bd/privacy',
                'terms_url' => 'https://eshikkha.gov.bd/terms',
            ],
            'logout' => [
                'endpoint' => '/api/student/logout',
                'confirmation_title' => 'লগআউট নিশ্চিতকরণ (Confirm Logout)',
                'confirmation_message' => 'আপনি কি নিশ্চিত যে আপনি শিক্ষার্থী অ্যাকাউন্ট থেকে লগআউট করতে চান?',
            ],
        ]);
    }

    /**
     * Student Logout.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user && method_exists($user, 'currentAccessToken') && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'সফলভাবে লগআউট সম্পন্ন হয়েছে (Logged out successfully)',
        ]);
    }

    /**
     * Student Main Dashboard Overview (covering all 11 items).
     */
    public function dashboard(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        // Attendance stats
        $today = Carbon::today()->toDateString();
        $todayAttendance = Attendance::where('student_id', $student->id)
            ->whereDate('date', $today)
            ->first();

        $totalAttendanceDays = Attendance::where('student_id', $student->id)->count();
        $presentDays = Attendance::where('student_id', $student->id)->where('status', 'present')->count();
        $attendancePercentage = $totalAttendanceDays > 0 ? round(($presentDays / $totalAttendanceDays) * 100, 1) : 0.0;

        // Results summary
        $results = ExamResult::where('student_id', $student->id)->get();
        $totalObtained = $results->sum('obtained_marks');
        $totalPossible = $results->sum('total_marks');
        $overallPercentage = $totalPossible > 0 ? round(($totalObtained / $totalPossible) * 100, 1) : 0.0;
        $avgGpa = $results->count() > 0 ? round($results->avg('grade_point'), 2) : 0.00;
        $letterGrade = $results->count() === 0
            ? 'N/A'
            : ($avgGpa >= 5.0 ? 'A+' : ($avgGpa >= 4.0 ? 'A' : ($avgGpa >= 3.5 ? 'A-' : ($avgGpa >= 3.0 ? 'B' : ($avgGpa >= 2.0 ? 'C' : ($avgGpa >= 1.0 ? 'D' : 'F'))))));

        // Homework / Assignments
        $homeworks = Homework::where('academic_class_id', $student->academic_class_id)
            ->orderBy('due_date', 'asc')
            ->get();

        // Today's Routine
        $dayOfWeek = Carbon::now()->format('l'); // e.g. Saturday, Sunday, Monday
        $todayRoutine = ClassRoutine::where('academic_class_id', $student->academic_class_id)
            ->where('day', $dayOfWeek)
            ->orderBy('start_time', 'asc')
            ->get();

        if ($todayRoutine->isEmpty()) {
            $todayRoutine = ClassRoutine::where('academic_class_id', $student->academic_class_id)
                ->where('day', 'Saturday')
                ->orderBy('start_time', 'asc')
                ->get();
        }

        // Upcoming Exam Schedules
        $upcomingExams = ExamSchedule::where('academic_class_id', $student->academic_class_id)
            ->orderBy('exam_date', 'asc')
            ->take(5)
            ->get();

        // Messages from teachers
        $unreadMessagesCount = StudentMessage::where('student_id', $student->id)->where('is_read', false)->count();
        $recentMessages = StudentMessage::where('student_id', $student->id)->latest()->take(3)->get();

        // Notices
        $notices = Notice::where(function ($q) use ($student) {
            $q->where('institution_id', $student->institution_id)->orWhereNull('institution_id');
        })->whereIn('audience', ['all', 'students'])->latest()->take(3)->get();

        // Fees (real calculation from database)
        $allFees = Fee::where('student_id', $student->id)->get();
        $unpaidFees = $allFees->where('status', '!=', 'paid')->values();
        $totalPayableFees = (float) $allFees->sum('amount');
        $totalPaidFees = (float) $allFees->sum('paid_amount');
        $totalDueFees = (float) $unpaidFees->sum(fn ($f) => max(0.0, (float) $f->amount - (float) ($f->paid_amount ?? 0)));

        $classLevel = $this->resolveClassLevel($student->academicClass?->name);
        $textbooksData = $this->getTextbooksForLevel($classLevel);

        return response()->json([
            'success' => true,
            'student' => $student,
            'attendance' => [
                'today_status' => $todayAttendance ? $todayAttendance->status : 'not_marked',
                'today_remarks' => $todayAttendance ? (string) ($todayAttendance->remarks ?? '') : '',
                'percentage' => $attendancePercentage,
                'total_days' => $totalAttendanceDays,
                'present_days' => $presentDays,
            ],
            'results_summary' => [
                'overall_percentage' => $overallPercentage,
                'gpa' => $avgGpa,
                'letter_grade' => $letterGrade,
                'total_subjects' => $results->count(),
                'passed_subjects' => $results->where('obtained_marks', '>=', 33)->count(),
                'failed_subjects' => $results->where('obtained_marks', '<', 33)->count(),
            ],
            'fees_summary' => [
                'total_payable' => $totalPayableFees,
                'total_paid' => $totalPaidFees,
                'due_amount' => $totalDueFees,
                'unpaid_count' => $unpaidFees->count(),
            ],
            'textbooks' => $textbooksData['books'],
            'textbooks_summary' => [
                'total_books' => count($textbooksData['books']),
                'class_level' => $classLevel,
                'class_name' => $textbooksData['class_name'],
                'class_name_bn' => $textbooksData['class_name_bn'],
            ],
            'homeworks' => $homeworks,
            'today_routine' => $todayRoutine,
            'upcoming_exams' => $upcomingExams,
            'unread_messages_count' => $unreadMessagesCount,
            'recent_messages' => $recentMessages,
            'notices' => $notices,
            'unpaid_fees_count' => $unpaidFees->count(),
            'unpaid_fees_amount' => $unpaidFees->sum('amount'),
        ]);
    }

    /**
     * Generate a unique cryptographically signed QR code for the authenticated student
     * along with their real-time today attendance date & arrival time.
     */
    public function qrCode(Request $request, QrTokenService $qrTokenService): JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->role !== 'student') {
            return response()->json([
                'success' => false,
                'message' => 'শুধুমাত্র শিক্ষার্থী অ্যাকাউন্ট থেকে নিজস্ব হাজিরা QR কোড তৈরি করা যাবে।',
            ], 403);
        }

        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি।'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return $this->forbiddenStudentResponse();
        }

        $signed = $qrTokenService->generateForStudent($student);

        return response()->json([
            'success' => true,
            'qr_token' => $signed['token'],
            'expires_at' => $signed['expires_at'],
            'expires_in_seconds' => $signed['expires_in_seconds'],
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
                'admission_number' => $student->admission_number,
                'class_name' => $student->academicClass?->name,
                'section_name' => $student->section?->name,
                'institution_name' => $student->institution?->name,
                'blood_group' => $student->blood_group,
            ],
            'today_attendance' => $this->buildTodayAttendancePayload($student),
        ]);
    }

    /**
     * Lightweight polling endpoint for the student app to reflect live attendance
     * date and time updates without rotating the displayed QR token.
     */
    public function qrAttendanceStatus(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->role !== 'student') {
            return response()->json([
                'success' => false,
                'message' => 'শুধুমাত্র শিক্ষার্থী অ্যাকাউন্ট থেকে এই তথ্য দেখা যাবে।',
            ], 403);
        }

        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি।'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return $this->forbiddenStudentResponse();
        }

        return response()->json([
            'success' => true,
            'today_attendance' => $this->buildTodayAttendancePayload($student),
        ]);
    }

    /**
     * Real Teachers Directory for the authenticated student's institution.
     */
    public function teachers(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি।'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return $this->forbiddenStudentResponse();
        }

        $themes = ['blue', 'orange', 'emerald', 'purple', 'teal'];

        $teachers = Teacher::where('institution_id', $student->institution_id)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', 'active');
            })
            ->orderBy('name')
            ->get()
            ->values()
            ->map(function ($teacher, int $idx) use ($themes) {
                return [
                    'id' => $teacher->id,
                    'name' => $teacher->name,
                    'bangla_name' => $teacher->name,
                    'subject' => $teacher->department ?: 'সাধারণ বিষয়',
                    'designation' => $teacher->designation ?: 'শিক্ষক',
                    'qualification' => $teacher->qualification ?: '',
                    'room' => '',
                    'office_hours' => '',
                    'phone' => $teacher->phone ?: '',
                    'email' => $teacher->email ?: '',
                    'is_class_teacher' => false,
                    'color_theme' => $themes[$idx % count($themes)],
                ];
            });

        return response()->json([
            'success' => true,
            'teachers' => $teachers,
            'total' => $teachers->count(),
        ]);
    }

    /**
     * Build consistent real-time today attendance date, time, and status payload for a student.
     *
     * @return array{marked: bool, date: string, status: ?string, time: ?string, scanned_at: ?string, verified_by: ?string, remarks: ?string}
     */
    protected function buildTodayAttendancePayload(Student $student): array
    {
        $today = Carbon::today()->toDateString();

        $todayAttendance = Attendance::where('institution_id', $student->institution_id)
            ->where('student_id', $student->id)
            ->whereDate('date', $today)
            ->latest('updated_at')
            ->first();

        $todayGate = GateAttendance::where('institution_id', $student->institution_id)
            ->where('student_id', $student->id)
            ->whereDate('date', $today)
            ->first();

        $arrivalTime = null;
        if ($todayGate && $todayGate->entry_time) {
            $arrivalTime = Carbon::parse($todayGate->entry_time)->format('h:i A');
        } elseif ($todayAttendance) {
            if (is_string($todayAttendance->remarks) && preg_match('/(\d{1,2}:\d{2}\s?[AP]M)/i', $todayAttendance->remarks, $m)) {
                $arrivalTime = strtoupper($m[1]);
            } else {
                $arrivalTime = $todayAttendance->updated_at?->format('h:i A');
            }
        }

        $isPresentOrLate = $todayAttendance !== null && in_array($todayAttendance->status, ['present', 'late'], true);

        return [
            'marked' => $isPresentOrLate,
            'date' => $today,
            'status' => $todayAttendance?->status,
            'time' => $arrivalTime,
            'scanned_at' => $todayAttendance?->updated_at?->toIso8601String(),
            'verified_by' => $todayGate?->gate_number,
            'remarks' => $todayAttendance?->remarks,
        ];
    }

    /**
     * 5. Attendance History.
     */
    /**
     * Ensure a logged-in student cannot request another student's records via ?student_id=...
     */
    protected function forbiddenStudentResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error_code' => 'forbidden_student_id',
            'message' => 'অন্য শিক্ষার্থীর তথ্য দেখার অনুমতি নেই।',
        ], 403);
    }

    protected function hasMismatchedStudentId(Request $request, Student $student): bool
    {
        $user = $request->user();
        if (! $user || $user->role !== 'student') {
            return false;
        }

        $requestedId = $request->query('student_id') ?? $request->input('student_id');
        if ($requestedId === null || $requestedId === '') {
            return false;
        }

        $parsed = (int) $requestedId;

        return $parsed > 0 && $parsed !== (int) $student->id;
    }

    /**
     * 3. Attendance History (Daily & Monthly Summary).
     */
    public function attendanceHistory(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর উপস্থিতির তথ্য দেখার অনুমতি নেই।',
            ], 403);
        }

        $attendances = Attendance::where('student_id', $student->id)
            ->orderBy('date', 'desc')
            ->take(60)
            ->get();

        $total = $attendances->count();
        $present = $attendances->where('status', 'present')->count();
        $late = $attendances->where('status', 'late')->count();
        $absent = $attendances->where('status', 'absent')->count();
        $leave = $attendances->where('status', 'leave')->count();

        $monthlySummary = $attendances->groupBy(fn ($att) => Carbon::parse($att->date)->format('F Y'))
            ->map(function ($records, $monthName) {
                $mTotal = $records->count();
                $mPresent = $records->where('status', 'present')->count();
                $mLate = $records->where('status', 'late')->count();

                return [
                    'month_name' => $monthName,
                    'total_days' => $mTotal,
                    'present_count' => $mPresent,
                    'late_count' => $mLate,
                    'absent_count' => $records->where('status', 'absent')->count(),
                    'leave_count' => $records->where('status', 'leave')->count(),
                    'percentage' => $mTotal > 0 ? round((($mPresent + $mLate) / $mTotal) * 100, 1) : 0.0,
                ];
            })->values();

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'student_name' => $student->name,
            'attendance_percentage' => $total > 0 ? round((($present + $late) / $total) * 100, 1) : 0.0,
            'total_days' => $total,
            'present_count' => $present,
            'late_count' => $late,
            'absent_count' => $absent,
            'leave_count' => $leave,
            'monthly_summary' => $monthlySummary,
            'attendances' => $attendances,
        ]);
    }

    /**
     * Compute comprehensive attendance analytics covering:
     * 1. Today's presence (আজ উপস্থিত কি না)
     * 2. Absent days (কোন দিন অনুপস্থিত ছিল)
     * 3. Late arrival days (কোন দিন দেরিতে এসেছে)
     * 4. Monthly attendance breakdown (মাসিক উপস্থিতি)
     * 5. Overall attendance percentage (মোট উপস্থিতির শতাংশ)
     * 6. Leave history (ছুটির ইতিহাস)
     */
    public function getAttendanceAnalyticsData(Student $student): array
    {
        $today = Carbon::today()->toDateString();
        $todayAttendance = Attendance::where('student_id', $student->id)->whereDate('date', $today)->first();
        $todayGate = GateAttendance::where('student_id', $student->id)->whereDate('date', $today)->first();
        $todayEntryTime = $todayGate?->entry_time
            ? Carbon::parse($todayGate->entry_time)->format('h:i A')
            : $todayAttendance?->updated_at?->format('h:i A');

        $allAttendances = Attendance::where('student_id', $student->id)
            ->orderBy('date', 'desc')
            ->get();

        $totalDays = $allAttendances->count();
        $presentCount = $allAttendances->where('status', 'present')->count();
        $lateCount = $allAttendances->where('status', 'late')->count();
        $absentCount = $allAttendances->where('status', 'absent')->count();
        $leaveCount = $allAttendances->where('status', 'leave')->count();

        $overallPercentage = $totalDays > 0 ? round((($presentCount + $lateCount) / $totalDays) * 100, 1) : 0.0;

        // 1. Today's Status (real DB only, no fake 'present' / '07:54 AM' fallback)
        $todayStatus = $todayAttendance ? $todayAttendance->status : 'pending';
        $todayData = [
            'is_present' => $todayAttendance && in_array($todayAttendance->status, ['present', 'late']),
            'status' => $todayStatus,
            'status_label' => match ($todayStatus) {
                'present' => 'উপস্থিত (Present)',
                'late' => 'দেরিতে উপস্থিতি (Late)',
                'absent' => 'অনুপস্থিত (Absent)',
                'leave' => 'ছুটিতে (On Leave)',
                default => 'অপেক্ষমান (Pending)',
            },
            'remarks' => $todayAttendance ? (string) ($todayAttendance->remarks ?? '') : '',
            'time' => $todayEntryTime,
            'date' => $today,
        ];

        // 2. Absent Days
        $absentDays = $allAttendances->where('status', 'absent')->map(function ($att) {
            $date = Carbon::parse($att->date);

            return [
                'id' => $att->id,
                'date' => $date->format('Y-m-d'),
                'formatted_date' => $date->format('d M, Y'),
                'day_name' => $date->format('l'),
                'status' => 'absent',
                'remarks' => $att->remarks ?: 'অনুপস্থিত (Uninformed absence)',
            ];
        })->values();

        // 3. Late Days
        $lateDays = $allAttendances->where('status', 'late')->map(function ($att) {
            $date = Carbon::parse($att->date);

            return [
                'id' => $att->id,
                'date' => $date->format('Y-m-d'),
                'formatted_date' => $date->format('d M, Y'),
                'day_name' => $date->format('l'),
                'status' => 'late',
                'remarks' => $att->remarks ?: 'দেরিতে উপস্থিতি',
            ];
        })->values();

        // 4. Monthly Attendance Breakdown
        $monthlyHistory = $allAttendances->groupBy(function ($att) {
            return Carbon::parse($att->date)->format('F Y');
        })->map(function ($monthRecords, $monthName) {
            $mTotal = $monthRecords->count();
            $mPresent = $monthRecords->where('status', 'present')->count();
            $mLate = $monthRecords->where('status', 'late')->count();
            $mAbsent = $monthRecords->where('status', 'absent')->count();
            $mLeave = $monthRecords->where('status', 'leave')->count();
            $mRate = $mTotal > 0 ? round((($mPresent + $mLate) / $mTotal) * 100, 1) : 100.0;

            return [
                'month_name' => $monthName,
                'total_days' => $mTotal,
                'present_count' => $mPresent,
                'late_count' => $mLate,
                'absent_count' => $mAbsent,
                'leave_count' => $mLeave,
                'percentage' => $mRate,
            ];
        })->values();

        // 5. Leave History
        $leaves = StudentLeave::where('student_id', $student->id)
            ->orderBy('start_date', 'desc')
            ->get();

        return [
            'student_id' => $student->id,
            'student_name' => $student->name,
            'today' => $todayData,
            'overall' => [
                'percentage' => $overallPercentage,
                'total_days' => $totalDays,
                'present_count' => $presentCount,
                'late_count' => $lateCount,
                'absent_count' => $absentCount,
                'leave_count' => $leaveCount,
            ],
            'absent_days' => $absentDays,
            'late_days' => $lateDays,
            'monthly_history' => $monthlyHistory,
            'leaves_history' => $leaves,
            'recent_records' => $allAttendances->take(20)->values(),
        ];
    }

    /**
     * Dedicated Attendance Analytics Endpoint.
     */
    public function attendanceAnalytics(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর উপস্থিতির তথ্য দেখার অনুমতি নেই।',
            ], 403);
        }

        $analytics = $this->getAttendanceAnalyticsData($student);

        return response()->json([
            'success' => true,
            'data' => $analytics,
        ]);
    }

    /**
     * Apply for Student Leave.
     */
    public function applyLeave(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        $validated = $request->validate([
            'leave_type' => 'required|string|in:sick,casual,medical,family,holiday',
            'title' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'nullable|string',
        ]);

        $startDate = Carbon::parse($validated['start_date']);
        $endDate = Carbon::parse($validated['end_date']);
        $daysCount = $startDate->diffInDays($endDate) + 1;

        $leave = StudentLeave::create([
            'institution_id' => $student->institution_id,
            'student_id' => $student->id,
            'leave_type' => $validated['leave_type'],
            'title' => $validated['title'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'days_count' => $daysCount,
            'reason' => $validated['reason'] ?? '',
            'status' => 'approved',
            'approved_by' => 'Auto Approved via Digital Portal',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'ছুটির আবেদন সফলভাবে গৃহীত হয়েছে! (Leave applied successfully)',
            'leave' => $leave,
        ]);
    }

    /**
     * 6. Exam Results.
     */
    /**
     * Compute official Bangladesh 5.00-scale Grade & Grade Point from percentage.
     *
     * @return array{grade: string, point: float}
     */
    protected function gradeFromPercentage(float $percentage): array
    {
        if ($percentage >= 80.0) {
            return ['grade' => 'A+', 'point' => 5.00];
        }
        if ($percentage >= 70.0) {
            return ['grade' => 'A', 'point' => 4.00];
        }
        if ($percentage >= 60.0) {
            return ['grade' => 'A-', 'point' => 3.50];
        }
        if ($percentage >= 50.0) {
            return ['grade' => 'B', 'point' => 3.00];
        }
        if ($percentage >= 40.0) {
            return ['grade' => 'C', 'point' => 2.00];
        }
        if ($percentage >= 33.0) {
            return ['grade' => 'D', 'point' => 1.00];
        }

        return ['grade' => 'F', 'point' => 0.00];
    }

    /**
     * Map overall GPA (0.00 - 5.00) to Letter Grade.
     */
    protected function letterGradeFromGpa(float $gpa, bool $hasFailedSubject = false): string
    {
        if ($hasFailedSubject || $gpa < 1.0) {
            return 'F';
        }
        if ($gpa >= 5.0) {
            return 'A+';
        }
        if ($gpa >= 4.0) {
            return 'A';
        }
        if ($gpa >= 3.5) {
            return 'A-';
        }
        if ($gpa >= 3.0) {
            return 'B';
        }
        if ($gpa >= 2.0) {
            return 'C';
        }

        return 'D';
    }

    /**
     * Build year-wise exam history for a student (descending by year).
     *
     * @return list<array<string, mixed>>
     */
    protected function buildYearWiseHistory(Student $student, ?string $filterYear = null): array
    {
        $allResults = ExamResult::where('student_id', $student->id)
            ->with('exam')
            ->get();

        if ($allResults->isEmpty()) {
            return [];
        }

        $byExam = $allResults->groupBy('exam_id')->map(function ($examRows) use ($student) {
            $exam = $examRows->first()?->exam;
            $year = (string) ($exam?->session_year
                ?: ($exam?->start_date ? Carbon::parse($exam->start_date)->format('Y') : null)
                ?: ($examRows->first()?->created_at?->format('Y') ?? date('Y')));

            $totalPossible = (float) $examRows->sum('total_marks');
            $totalObtained = (float) $examRows->sum('obtained_marks');
            $percentage = $totalPossible > 0 ? round(($totalObtained / $totalPossible) * 100, 2) : 0.0;

            $hasFailed = false;
            $points = [];
            foreach ($examRows as $row) {
                $rowMax = (float) ($row->total_marks ?: 100);
                $rowPct = $rowMax > 0 ? ((float) $row->obtained_marks / $rowMax) * 100.0 : 0.0;
                $computed = $this->gradeFromPercentage($rowPct);
                if ($computed['grade'] === 'F') {
                    $hasFailed = true;
                }
                $points[] = $computed['point'];
            }

            $gpa = $hasFailed ? 0.00 : (count($points) > 0 ? round(array_sum($points) / count($points), 2) : 0.00);
            $grade = $this->letterGradeFromGpa($gpa, $hasFailed);

            return [
                'year' => $year,
                'exam_id' => (int) ($exam?->id ?? 0),
                'exam_name' => $exam?->title ?? 'Examination',
                'total_obtained' => (int) round($totalObtained),
                'total_possible' => (int) round($totalPossible),
                'percentage' => $percentage,
                'gpa' => $gpa,
                'grade' => $grade,
                'status' => $hasFailed ? 'failed' : 'promoted',
                'pdf_marksheet_url' => $exam?->id
                    ? url("/api/student/marksheet/{$exam->id}/pdf?student_id={$student->id}")
                    : '',
            ];
        });

        if ($filterYear !== null && trim($filterYear) !== '') {
            $byExam = $byExam->filter(fn ($row) => $row['year'] === trim($filterYear));
        }

        return $byExam
            ->groupBy('year')
            ->sortKeysDesc()
            ->map(function ($exams, $year) {
                return [
                    'year' => (string) $year,
                    'exams' => $exams->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * 5. Exam Results & Grades (Real DB + Year-wise History + Ownership Check).
     */
    public function results(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর পরীক্ষার ফলাফল দেখার অনুমতি নেই।',
            ], 403);
        }

        $filterYear = $request->query('year') ? trim((string) $request->query('year')) : null;
        $resultsQuery = ExamResult::where('student_id', $student->id)->with('exam');
        $results = $resultsQuery->get();

        if ($filterYear !== null && $filterYear !== '') {
            $results = $results->filter(function ($r) use ($filterYear) {
                $examYear = (string) ($r->exam?->session_year
                    ?: ($r->exam?->start_date ? Carbon::parse($r->exam->start_date)->format('Y') : null)
                    ?: ($r->created_at?->format('Y') ?? ''));

                return $examYear === $filterYear;
            })->values();
        }

        $totalMarksObtained = (float) $results->sum('obtained_marks');
        $totalMarksMax = (float) $results->sum('total_marks');
        $overallPercentage = $totalMarksMax > 0 ? round(($totalMarksObtained / $totalMarksMax) * 100, 1) : 0.0;

        $hasFailed = false;
        $points = [];
        foreach ($results as $r) {
            $maxM = (float) ($r->total_marks ?: 100);
            $pct = $maxM > 0 ? ((float) $r->obtained_marks / $maxM) * 100.0 : 0.0;
            $computed = $this->gradeFromPercentage($pct);
            if ($computed['grade'] === 'F') {
                $hasFailed = true;
            }
            $points[] = $computed['point'];
        }

        $averageGpa = $results->isEmpty()
            ? 0.00
            : ($hasFailed ? 0.00 : round(array_sum($points) / count($points), 2));
        $letterGrade = $results->isEmpty()
            ? 'N/A'
            : $this->letterGradeFromGpa($averageGpa, $hasFailed);

        $terms = $results
            ->groupBy(fn ($r) => $r->exam?->title ?? $r->exam?->name ?? 'Examination')
            ->map(function ($examResults, $examName) {
                $failedCount = $examResults->filter(function ($r) {
                    $maxM = (float) ($r->total_marks ?: 100);
                    $pct = $maxM > 0 ? ((float) $r->obtained_marks / $maxM) * 100.0 : 0.0;

                    return $pct < 33.0;
                })->count();
                $firstExam = $examResults->first()?->exam;
                $period = ($firstExam?->start_date && $firstExam?->end_date)
                    ? Carbon::parse($firstExam->start_date)->format('d M, Y').' to '.Carbon::parse($firstExam->end_date)->format('d M, Y')
                    : '';

                return [
                    'exam_id' => (int) ($firstExam?->id ?? 0),
                    'term_name' => $examName,
                    'term_period' => $period,
                    'status_badge' => $failedCount === 0 ? 'Promoted' : "{$failedCount} Failed",
                    'is_promoted' => $failedCount === 0,
                    'results' => $examResults->map(function ($r) {
                        $maxM = (float) ($r->total_marks ?: 100);
                        $pct = $maxM > 0 ? ((float) $r->obtained_marks / $maxM) * 100.0 : 0.0;
                        $computed = $this->gradeFromPercentage($pct);

                        return [
                            'id' => $r->id,
                            'subject' => $r->subject_name,
                            'marks' => $r->obtained_marks,
                            'total_marks' => $r->total_marks,
                            'status' => $computed['grade'] === 'F' ? 'FAILED' : 'PASS',
                            'grade' => $computed['grade'],
                            'grade_point' => $computed['point'],
                            'date' => $r->created_at?->format('d/m/Y') ?? '',
                        ];
                    })->values()->all(),
                ];
            })
            ->values()
            ->all();

        $yearWiseHistory = $this->buildYearWiseHistory($student, $filterYear);

        return response()->json([
            'success' => true,
            'has_results' => $results->isNotEmpty(),
            'student_id' => $student->id,
            'student_name' => $student->name,
            'class_name' => $student->academicClass?->name ?? '',
            'overall_percentage' => $overallPercentage,
            'gpa' => $averageGpa,
            'letter_grade' => $letterGrade,
            'terms' => $terms,
            'year_wise_history' => $yearWiseHistory,
            'raw_results' => $results,
        ]);
    }

    /**
     * Compute comprehensive 10-Point Academic Result Details:
     * 1. পরীক্ষার নাম
     * 2. পরীক্ষার তারিখ
     * 3. প্রতিটি বিষয়ের নম্বর (Internal, Theory, Practical)
     * 4. পূর্ণমান
     * 5. প্রাপ্ত নম্বর
     * 6. গ্রেড
     * 7. GPA বা CGPA
     * 8. মোট নম্বর
     * 9. মেধাক্রম (প্রতিষ্ঠানের নীতিমালা অনুযায়ী)
     * 10. PDF মার্কশিট
     */
    public function buildAcademicDetails(Student $student, ?int $examId = null, ?string $filterYear = null): array
    {
        $exam = null;
        if ($examId) {
            $exam = Exam::where('institution_id', $student->institution_id)->find($examId);
        }

        if (! $exam) {
            // Prefer latest exam that actually has results for this student
            $latestResultExamId = ExamResult::where('student_id', $student->id)
                ->orderByDesc('exam_id')
                ->value('exam_id');
            if ($latestResultExamId) {
                $exam = Exam::where('institution_id', $student->institution_id)->find($latestResultExamId);
            }
            if (! $exam) {
                $exam = Exam::where('institution_id', $student->institution_id)
                    ->where('academic_class_id', $student->academic_class_id)
                    ->latest()
                    ->first();
            }
        }

        $examResults = $exam
            ? ExamResult::where('student_id', $student->id)
                ->where('exam_id', $exam->id)
                ->with('internalItems')
                ->get()
            : collect();

        $summary = $exam
            ? StudentExamSummary::where('student_id', $student->id)
                ->where('exam_id', $exam->id)
                ->first()
            : null;

        $hasResults = $examResults->isNotEmpty() || $summary !== null;
        $yearWiseHistory = $this->buildYearWiseHistory($student, $filterYear);

        $totalPossible = 0;
        $totalObtained = 0;
        $gpa = 0.00;
        $cgpa = 0.00;
        $grade = 'N/A';
        $sectionRank = 0;
        $classRank = 0;
        $totalSecStudents = 0;
        $totalClassStudents = 0;
        $percentage = 0.0;
        $status = 'no_results';
        $remarks = '';

        if ($hasResults) {
            $totalPossible = $summary ? (int) $summary->total_marks_possible : (int) $examResults->sum('total_marks');
            $totalObtained = $summary ? (int) $summary->total_marks_obtained : (int) $examResults->sum('obtained_marks');
            $percentage = $summary
                ? (float) $summary->percentage
                : ($totalPossible > 0 ? round(($totalObtained / $totalPossible) * 100, 2) : 0.0);

            $hasFailed = false;
            $points = [];
            foreach ($examResults as $r) {
                $maxM = (float) ($r->total_marks ?: 100);
                $pct = $maxM > 0 ? ((float) $r->obtained_marks / $maxM) * 100.0 : 0.0;
                $computed = $this->gradeFromPercentage($pct);
                if ($computed['grade'] === 'F') {
                    $hasFailed = true;
                }
                $points[] = $computed['point'];
            }

            if ($summary) {
                $gpa = (float) $summary->gpa;
                $grade = (string) ($summary->grade ?: $this->letterGradeFromGpa($gpa, $hasFailed));
                $cgpa = (float) ($summary->cgpa ?: $gpa);
                $sectionRank = (int) ($summary->section_merit_rank ?? 0);
                $classRank = (int) ($summary->class_merit_rank ?? 0);
                $totalSecStudents = (int) ($summary->total_students_section ?? 0);
                $totalClassStudents = (int) ($summary->total_students_class ?? 0);
                $status = (string) ($summary->status ?? ($hasFailed ? 'failed' : 'promoted'));
                $remarks = (string) ($summary->remarks ?? '');
            } else {
                $gpa = $hasFailed ? 0.00 : (count($points) > 0 ? round(array_sum($points) / count($points), 2) : 0.00);
                $grade = $this->letterGradeFromGpa($gpa, $hasFailed);
                // Compute cumulative GPA across all student exams (5.00 scale)
                $allExamGpas = collect($yearWiseHistory)->flatMap(fn ($y) => $y['exams'])->pluck('gpa');
                $cgpa = $allExamGpas->isNotEmpty() ? round($allExamGpas->avg(), 2) : $gpa;
                $status = $hasFailed ? 'failed' : 'promoted';
            }
        }

        $subjectMarks = $examResults->map(function ($r) {
            $maxM = (float) ($r->total_marks ?: 100);
            $pct = $maxM > 0 ? ((float) $r->obtained_marks / $maxM) * 100.0 : 0.0;
            $computed = $this->gradeFromPercentage($pct);

            $internalItems = $r->internalItems->map(function ($item) {
                return [
                    'name' => $item->item_name,
                    'marks_obtained' => $item->marks_obtained,
                    'total_marks' => $item->total_marks,
                    'display' => "{$item->marks_obtained}/{$item->total_marks}",
                    'attendance_rate' => $item->attendance_rate,
                ];
            });

            return [
                'id' => $r->id,
                'subject' => $r->subject_name,
                'credits' => $r->credits ?: 3,
                'total_marks' => (int) $r->total_marks,
                'theory_marks' => (int) ($r->theory_marks ?? 0),
                'practical_marks' => (int) ($r->practical_marks ?? 0),
                'internal_marks' => (int) ($r->internal_marks ?? 0),
                'obtained_marks' => (int) $r->obtained_marks,
                'highest_marks' => (int) ($r->highest_marks ?? $r->obtained_marks),
                'grade' => $computed['grade'],
                'grade_point' => $computed['point'],
                'attendance_rate' => $r->internalItems->isNotEmpty() ? (float) $r->internalItems->first()->attendance_rate : 0.0,
                'internal_items' => $internalItems,
                'status' => $computed['grade'] === 'F' ? 'FAILED' : 'PASS',
            ];
        })->values();

        $startDate = $exam?->start_date ? Carbon::parse($exam->start_date)->format('d M, Y') : '';
        $endDate = $exam?->end_date ? Carbon::parse($exam->end_date)->format('d M, Y') : '';
        $examDateRange = ($startDate !== '' && $endDate !== '') ? "{$startDate} to {$endDate}" : $startDate;
        $sessionYear = (string) ($exam?->session_year
            ?: ($exam?->start_date ? Carbon::parse($exam->start_date)->format('Y') : date('Y')));

        return [
            'has_results' => $hasResults,
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'admission_number' => $student->admission_number,
                'roll_number' => $student->roll_number,
                'class_name' => $student->academicClass?->name ?? '',
                'section_name' => $student->section?->name ?? '',
                'institution_name' => $student->institution?->name ?? '',
                'institution_code' => $student->institution?->code ?? '',
                'institution_eiin' => $student->institution?->eiin ?? '',
            ],
            'exam_name' => $exam?->title ?? '',
            'exam_id' => (int) ($exam?->id ?? 0),
            'exam_date' => $examDateRange,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'session_year' => $sessionYear,
            'subject_marks' => $subjectMarks,
            'total_marks_possible' => $totalPossible,
            'total_marks_obtained' => $totalObtained,
            'grade' => $grade,
            'gpa' => $gpa,
            'cgpa' => $cgpa,
            'gpa_cgpa_label' => $hasResults ? "GPA: {$gpa} / 5.00 • CGPA: {$cgpa}" : 'No Results',
            'total_marks' => $hasResults ? "{$totalObtained} / {$totalPossible} ({$percentage}%)" : '0 / 0 (0%)',
            'percentage' => $percentage,
            'merit_position' => [
                'section_rank' => $sectionRank,
                'class_rank' => $classRank,
                'total_students_section' => $totalSecStudents,
                'total_students_class' => $totalClassStudents,
                'badge' => $sectionRank > 0 ? "Section Rank: {$sectionRank}/{$totalSecStudents}" : '',
                'description' => $classRank > 0 ? "Class Rank {$classRank}/{$totalClassStudents}" : '',
            ],
            'status' => $status,
            'remarks' => $remarks,
            'year_wise_history' => $yearWiseHistory,
            'pdf_marksheet_url' => ($hasResults && $exam?->id)
                ? url("/api/student/marksheet/{$exam->id}/pdf?student_id={$student->id}")
                : '',
        ];
    }

    /**
     * Dedicated Academic Results Endpoint covering all 10 items (enforces student ownership).
     */
    public function academicResults(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর একাডেমিক ফলাফল দেখার অনুমতি নেই।',
            ], 403);
        }

        $examId = $request->query('exam_id');
        $year = $request->query('year') ? trim((string) $request->query('year')) : null;
        $academicDetails = $this->buildAcademicDetails($student, $examId ? (int) $examId : null, $year);

        return response()->json([
            'success' => true,
            'data' => $academicDetails,
        ]);
    }

    /**
     * Printable Official PDF Marksheet View (enforces student ownership & institution scope).
     */
    public function marksheetPdf(Request $request, int $examId)
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            abort(404, 'শিক্ষার্থী পাওয়া যায়নি');
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর মার্কশিট ডাউনলোড করার অনুমতি নেই।',
            ], 403);
        }

        $exam = Exam::where('institution_id', $student->institution_id)->find($examId);
        if (! $exam) {
            return response()->json([
                'success' => false,
                'message' => 'এই পরীক্ষার তথ্য পাওয়া যায়নি।',
            ], 404);
        }

        $details = $this->buildAcademicDetails($student, $examId);
        if (! ($details['has_results'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'এই পরীক্ষার কোনো ফলাফল এখনো প্রকাশিত হয়নি।',
            ], 404);
        }

        return response()
            ->view('marksheet_pdf', compact('details'))
            ->header('Content-Disposition', "inline; filename=\"marksheet-{$student->id}-exam-{$examId}.html\"");
    }

    /**
     * 7. Homework & Assignments.
     */
    public function homework(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        $query = Homework::where('institution_id', $student->institution_id)
            ->where('academic_class_id', $student->academic_class_id)
            ->when($student->section_id, function ($q) use ($student) {
                $q->where(function ($inner) use ($student) {
                    $inner->where('section_id', $student->section_id)
                        ->orWhereNull('section_id');
                });
            })
            ->with([
                'teacher:id,name,designation',
                'academicClass:id,name',
                'section:id,name',
                'submissions' => fn ($q) => $q->where('student_id', $student->id),
            ]);

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $today = Carbon::today()->toDateString();
        $homeworks = $query->orderByDesc('due_date')->get()->map(function (Homework $hw) use ($today) {
            $assignedDate = $hw->assigned_date?->toDateString() ?? $hw->created_at?->toDateString() ?? $today;
            $dueDate = $hw->due_date?->toDateString() ?? $today;
            $timeline = $assignedDate > $today || $dueDate > $today
                ? ($assignedDate === $today ? 'today' : 'upcoming')
                : (($assignedDate === $today || $dueDate === $today) ? 'today' : 'past');

            $submission = $hw->submissions->first();

            $arr = $hw->toArray();
            unset($arr['submissions']);
            $arr['assigned_date'] = $assignedDate;
            $arr['teacher_name'] = $hw->teacher?->name ?? 'শিক্ষক';
            $arr['class_name'] = $hw->academicClass?->name;
            $arr['section_name'] = $hw->section?->name;
            $arr['timeline_status'] = $timeline;
            if ($submission) {
                $arr['status'] = $submission->status;
                $arr['answer_text'] = $submission->answer_text;
                $arr['attachment_url'] = $submission->attachment_url;
                $arr['attachment_name'] = $submission->attachment_name;
                $arr['attachment_type'] = $submission->attachment_type;
                $arr['marks_obtained'] = $submission->marks_obtained;
                $arr['teacher_feedback'] = $submission->teacher_feedback;
                $arr['submitted_at'] = $submission->submitted_at?->toIso8601String();
                $arr['graded_at'] = $submission->graded_at?->toIso8601String();
            }

            return $arr;
        })->values();

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'total_count' => $homeworks->count(),
            'due_count' => $homeworks->where('status', 'due')->count(),
            'overdue_count' => $homeworks->where('status', 'overdue')->count(),
            'submitted_count' => $homeworks->where('status', 'submitted')->count(),
            'past_count' => $homeworks->where('timeline_status', 'past')->count(),
            'today_count' => $homeworks->where('timeline_status', 'today')->count(),
            'upcoming_count' => $homeworks->where('timeline_status', 'upcoming')->count(),
            'homeworks' => $homeworks,
        ]);
    }

    /**
     * Submit Homework.
     */
    public function submitHomework(Request $request, int $id): JsonResponse
    {
        $homework = Homework::findOrFail($id);
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি।'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)
            || ($homework->institution_id && (int) $homework->institution_id !== (int) $student->institution_id)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_homework',
                'message' => 'এই হোমওয়ার্কটি জমা দেওয়ার অনুমতি আপনার নেই।',
            ], 403);
        }

        if ($homework->status === 'cancelled') {
            return response()->json([
                'success' => false,
                'error_code' => 'homework_cancelled',
                'message' => 'এই হোমওয়ার্কটি শিক্ষক বাতিল করেছেন, তাই এখন জমা দেওয়া যাবে না।',
            ], 422);
        }

        $validated = $request->validate([
            'answer_text' => ['nullable', 'string', 'max:5000'],
            'attachment_url' => ['nullable', 'string', 'max:1000'],
            'attachment_name' => ['nullable', 'string', 'max:255'],
            'attachment_type' => ['nullable', 'in:image,pdf,text'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);

        return DB::transaction(function () use ($request, $homework, $student, $validated): JsonResponse {
            $existing = HomeworkSubmission::where('homework_id', $homework->id)
                ->where('student_id', $student->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'duplicate_submission',
                    'message' => 'এই হোমওয়ার্কটি ইতিমধ্যেই জমা দেওয়া হয়েছে। একই হোমওয়ার্ক দুইবার জমা দেওয়া যাবে না।',
                    'submission' => $existing,
                ], 409);
            }

            $attachmentUrl = $validated['attachment_url'] ?? null;
            $attachmentName = $validated['attachment_name'] ?? null;
            $attachmentType = $validated['attachment_type'] ?? null;

            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $storedPath = $file->store('homework-submissions', 'public');
                $attachmentUrl = '/storage/'.$storedPath;
                $attachmentName = $attachmentName ?: $file->getClientOriginalName();
                $ext = strtolower($file->getClientOriginalExtension());
                $attachmentType = $ext === 'pdf' ? 'pdf' : 'image';
            } elseif (! $attachmentType && ! empty($validated['answer_text'])) {
                $attachmentType = 'text';
            }

            $now = Carbon::now();

            $submission = HomeworkSubmission::create([
                'homework_id' => $homework->id,
                'student_id' => $student->id,
                'institution_id' => $homework->institution_id ?? $student->institution_id,
                'answer_text' => $validated['answer_text'] ?? null,
                'attachment_url' => $attachmentUrl,
                'attachment_name' => $attachmentName,
                'attachment_type' => $attachmentType,
                'status' => 'submitted',
                'submitted_at' => $now,
            ]);

            // Notify all approved Guardians of this student upon homework submission
            $guardianUserIds = GuardianStudent::where('student_id', $student->id)
                ->where('status', 'approved')
                ->pluck('guardian_user_id');

            foreach ($guardianUserIds as $guardianUserId) {
                PushNotification::create([
                    'institution_id' => $homework->institution_id ?? $student->institution_id,
                    'user_id' => $guardianUserId,
                    'title' => 'হোমওয়ার্ক জমা হয়েছে',
                    'body' => "{$student->name} ({$homework->subject}) এর হোমওয়ার্ক \"{$homework->title}\" সফলভাবে জমা দিয়েছে।",
                    'type' => 'homework_submission',
                    'data' => [
                        'homework_id' => $homework->id,
                        'submission_id' => $submission->id,
                        'student_id' => $student->id,
                    ],
                ]);
            }

            $homeworkPayload = $homework->toArray();
            $homeworkPayload['status'] = 'submitted';
            $homeworkPayload['submitted_at'] = $now->toIso8601String();

            return response()->json([
                'success' => true,
                'message' => 'হোমওয়ার্ক সফলভাবে জমা দেওয়া হয়েছে! (Homework submitted successfully)',
                'homework' => $homeworkPayload,
                'submission' => $submission,
            ]);
        });
    }

    /**
     * 8. Class Routine / Timetable.
     */
    public function routine(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        $routines = ClassRoutine::where(function ($q) use ($student) {
            $q->where('academic_class_id', $student->academic_class_id);
            if ($student->academicClass?->name) {
                $q->orWhere('class_name', $student->academicClass->name);
            }
        })
            ->with('teacher')
            ->orderBy('period_number', 'asc')
            ->orderBy('start_time', 'asc')
            ->get();

        // Group by Day
        $grouped = $routines->groupBy('day');

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'class_name' => $student->academicClass?->name,
            'section_name' => $student->section?->name,
            'grouped_routine' => $grouped,
            'all_routines' => $routines,
        ]);
    }

    /**
     * 9. Exam Routine / Schedules.
     */
    public function examRoutine(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        $schedules = ExamSchedule::where('academic_class_id', $student->academic_class_id)
            ->with('exam')
            ->orderBy('exam_date', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'class_name' => $student->academicClass?->name,
            'exam_schedules' => $schedules,
        ]);
    }

    /**
     * 10. Teacher's Messages.
     */
    public function messages(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        $messages = StudentMessage::where('student_id', $student->id)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'unread_count' => $messages->where('is_read', false)->count(),
            'messages' => $messages,
        ]);
    }

    /**
     * Mark Teacher Message as Read.
     */
    public function markMessageAsRead(Request $request, int $id): JsonResponse
    {
        $student = $this->resolveStudent($request);
        $message = StudentMessage::where('id', $id)
            ->where('student_id', $student->id)
            ->firstOrFail();

        $message->update(['is_read' => true]);

        return response()->json([
            'success' => true,
            'message' => 'মেসেজ পড়া হয়েছে (Marked as read)',
            'data' => $message,
        ]);
    }

    /**
     * 11. Institution Notices.
     */
    public function notices(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর নোটিশ দেখার অনুমতি নেই।',
            ], 403);
        }

        $notices = Notice::where(function ($q) use ($student) {
            $q->where('institution_id', $student->institution_id)->orWhereNull('institution_id');
        })
            ->whereIn('audience', ['all', 'students'])
            ->where(function ($q) use ($student) {
                $q->whereNull('recipient_type')
                    ->orWhere('recipient_type', '')
                    ->orWhere('recipient_type', 'all')
                    ->orWhere(function ($cq) use ($student) {
                        $cq->where('recipient_type', 'class')
                            ->where('recipient_id', $student->academic_class_id);
                    })
                    ->orWhere(function ($secQ) use ($student) {
                        $secQ->where('recipient_type', 'section')
                            ->where('recipient_id', $student->section_id);
                    })
                    ->orWhere(function ($sq) use ($student) {
                        $sq->where('recipient_type', 'student')
                            ->where('recipient_id', $student->id);
                    });
            })
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'class_id' => $student->academic_class_id,
            'class_name' => $student->academicClass?->name ?? '',
            'notices' => $notices,
        ]);
    }

    /**
     * Fees & Payment — complete automatic ledger (billed, paid, due, advance/overpaid + receipts).
     */
    public function fees(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর ফি ও লেনদেনের তথ্য দেখার অনুমতি নেই।',
            ], 403);
        }

        $ledger = app(StudentFeeLedgerService::class)->buildStudentLedger($student);

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'categories' => StudentFeeLedgerService::categories(),
            'summary' => $ledger['summary'],
            'fees' => $ledger['fees'],
            'payments' => $ledger['payments'],
        ]);
    }

    public function payFee(Request $request, int $feeId): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর ফি পরিশোধ করার অনুমতি নেই।',
            ], 403);
        }

        $validated = $request->validate([
            'payment_method' => ['required', 'in:bKash,Nagad,Rocket'],
            'account_number' => ['required', 'string', 'min:11', 'max:20'],
            'amount' => ['nullable', 'numeric', 'min:1', 'max:5000000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'transaction_id' => ['nullable', 'string', 'max:100'],
        ]);

        return DB::transaction(function () use ($request, $student, $feeId, $validated): JsonResponse {
            $fee = Fee::where('id', $feeId)
                ->where('student_id', $student->id)
                ->lockForUpdate()
                ->first();

            if (! $fee) {
                return response()->json([
                    'success' => false,
                    'message' => 'নির্বাচিত ফি পাওয়া যায়নি।',
                ], 404);
            }

            $trxRef = trim((string) ($validated['idempotency_key'] ?? $validated['transaction_id'] ?? ''));
            if ($trxRef !== '') {
                $existingPayment = StudentFeePayment::where('student_id', $student->id)
                    ->where('transaction_ref', $trxRef)
                    ->first();

                if ($existingPayment) {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'duplicate_transaction',
                        'message' => 'এই লেনদেনটি ইতিমধ্যেই সম্পন্ন হয়েছে। ডুপ্লিকেট পেমেন্ট প্রতিরোধ করা হয়েছে।',
                        'receipt_no' => $existingPayment->receipt_no,
                    ], 409);
                }
            }

            $remaining = max(0.0, round((float) $fee->amount - (float) $fee->paid_amount, 2));
            if ($remaining <= 0.0 || $fee->status === 'paid') {
                return response()->json([
                    'success' => false,
                    'error_code' => 'fee_already_paid',
                    'message' => 'এই ফি-টি ইতিমধ্যেই সম্পূর্ণ পরিশোধিত হয়েছে। ডুপ্লিকেট পেমেন্ট করা যাবে না।',
                ], 409);
            }

            $payAmount = isset($validated['amount']) ? round((float) $validated['amount'], 2) : $remaining;
            if ($payAmount > $remaining) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'amount_exceeds_due',
                    'message' => "বকেয়া ৳{$remaining}-এর বেশি টাকা পেমেন্ট করা যাবে না।",
                ], 422);
            }

            $trxId = $trxRef !== '' ? $trxRef : (strtoupper($validated['payment_method'][0]).'TX'.strtoupper(Str::random(10)));
            $institution = Institution::findOrFail($student->institution_id);
            $ledgerService = app(StudentFeeLedgerService::class);

            $payment = $ledgerService->collectPayment(
                $institution,
                $student,
                [
                    'fee_id' => $fee->id,
                    'received_amount' => $payAmount,
                    'payment_method' => $validated['payment_method'],
                    'transaction_id' => $trxId,
                    'notes' => 'স্টুডেন্ট অ্যাপ থেকে পেমেন্ট ('.$validated['account_number'].')',
                    'academic_year_id' => $fee->academic_year_id,
                ],
                $request->user(),
                StudentFeePayment::SOURCE_STUDENT_APP,
                'student',
                $student->name,
            );

            $fee->refresh();
            $ledger = $ledgerService->buildStudentLedger($student);

            return response()->json([
                'success' => true,
                'verified' => true,
                'message' => "ফি সফলভাবে পরিশোধিত হয়েছে! রসিদ: {$payment->receipt_no}",
                'transaction_id' => $trxId,
                'receipt_no' => $payment->receipt_no,
                'receipt_url' => url("/api/student/payments/{$payment->id}/receipt"),
                'payment_id' => $payment->id,
                'fee' => $fee,
                'summary' => $ledger['summary'],
            ]);
        });
    }

    /**
     * Downloadable / Printable Official Payment Receipt (enforces student ownership).
     */
    public function paymentReceiptPdf(Request $request, int $paymentId)
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি।'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর পেমেন্ট রসিদ দেখার অনুমতি নেই।',
            ], 403);
        }

        $payment = StudentFeePayment::where('id', $paymentId)
            ->where('student_id', $student->id)
            ->with(['fee', 'institution', 'student.academicClass', 'student.section'])
            ->first();

        if (! $payment) {
            return response()->json(['success' => false, 'message' => 'পেমেন্ট রসিদ পাওয়া যায়নি।'], 404);
        }

        $instName = e($payment->institution?->name ?? $student->institution?->name ?? 'eShikkha Institution');
        $studentName = e($student->name);
        $className = e($student->academicClass?->name ?? '');
        $sectionName = e($student->section?->name ?? '');
        $receiptNo = e($payment->receipt_no);
        $trxRef = e((string) ($payment->transaction_ref ?? '—'));
        $method = e((string) ($payment->payment_method ?? 'Online'));
        $title = e((string) ($payment->title ?? $payment->fee?->title ?? 'Tuition Fee'));
        $amount = number_format((float) $payment->amount, 2);
        $paidDate = e($payment->paid_at?->format('d M, Y h:i A') ?? '');

        $html = <<<HTML
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<title>Payment Receipt - {$receiptNo}</title>
<style>
  body { font-family: Arial, sans-serif; margin: 24px; color: #0f172a; }
  .card { max-width: 640px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 12px; padding: 24px; }
  h1 { font-size: 20px; margin: 0 0 4px; color: #059669; }
  .meta { font-size: 13px; color: #475569; margin-bottom: 16px; }
  table { width: 100%; border-collapse: collapse; margin-top: 12px; }
  td { padding: 8px 6px; border-bottom: 1px solid #e2e8f0; font-size: 14px; }
  td.label { color: #64748b; width: 42%; }
  td.val { font-weight: bold; text-align: right; }
</style>
</head>
<body>
  <div class="card">
    <h1>{$instName}</h1>
    <div class="meta">Official Payment Receipt • রসিদ নম্বর: <strong>{$receiptNo}</strong></div>
    <table>
      <tr><td class="label">Student Name</td><td class="val">{$studentName}</td></tr>
      <tr><td class="label">Class / Section</td><td class="val">{$className} {$sectionName}</td></tr>
      <tr><td class="label">Fee Title</td><td class="val">{$title}</td></tr>
      <tr><td class="label">Paid Amount</td><td class="val">BDT {$amount}</td></tr>
      <tr><td class="label">Payment Method</td><td class="val">{$method}</td></tr>
      <tr><td class="label">Transaction Ref</td><td class="val">{$trxRef}</td></tr>
      <tr><td class="label">Paid Date</td><td class="val">{$paidDate}</td></tr>
    </table>
  </div>
</body>
</html>
HTML;

        return response($html, 200)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Disposition', "inline; filename=\"receipt-{$payment->receipt_no}.html\"");
    }

    /**
     * Combined One-Stop Student Portal Data.
     */
    public function portalData(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        // Run profile, dashboard, homework, routine, exam-routine, results, messages, notices
        $profile = $this->profile($request)->getData(true);
        $dashboard = $this->dashboard($request)->getData(true);
        $results = $this->results($request)->getData(true);
        $homework = $this->homework($request)->getData(true);
        $routine = $this->routine($request)->getData(true);
        $examRoutine = $this->examRoutine($request)->getData(true);
        $messages = $this->messages($request)->getData(true);
        $notices = $this->notices($request)->getData(true);
        $attendance = $this->attendanceHistory($request)->getData(true);
        $attendanceAnalytics = $this->getAttendanceAnalyticsData($student);
        $studyData = $this->study($request)->getData(true);
        $academicDetails = $this->buildAcademicDetails($student);

        return response()->json([
            'success' => true,
            'profile' => $profile['student'] ?? null,
            'dashboard' => $dashboard,
            'results' => $results,
            'homework' => $homework,
            'routine' => $routine,
            'exam_routine' => $examRoutine,
            'messages' => $messages,
            'notices' => $notices['notices'] ?? [],
            'attendance' => $attendance,
            'attendance_analytics' => $attendanceAnalytics,
            'study' => $studyData,
            'academic_details' => $academicDetails,
        ]);
    }

    /**
     * Study Hub Endpoint covering real database subjects, homework, practicals, and routine.
     */
    public function study(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        $studentGroup = $student->academicClass?->group;

        $dbSubjects = Subject::where('institution_id', $student->institution_id)
            ->where('academic_class_id', $student->academic_class_id)
            ->where(function ($q) {
                $q->where('status', 'active')->orWhereNull('status');
            })
            ->when($studentGroup && $studentGroup !== 'general', function ($q) use ($studentGroup) {
                $q->where(function ($gq) use ($studentGroup) {
                    $gq->whereNull('group')
                        ->orWhere('group', '')
                        ->orWhere('group', 'general')
                        ->orWhere('group', $studentGroup);
                });
            })
            ->orderBy('id', 'asc')
            ->get();

        // Map subject names to routine teacher/room details if present in class routine
        $classRoutines = ClassRoutine::where('academic_class_id', $student->academic_class_id)
            ->with('teacher')
            ->get();
        $routineBySubject = [];
        foreach ($classRoutines as $rt) {
            $key = strtolower(trim((string) ($rt->subject_name ?? '')));
            if ($key !== '' && ! isset($routineBySubject[$key])) {
                $routineBySubject[$key] = $rt;
            }
        }

        $themes = ['blue', 'orange', 'emerald', 'purple', 'teal', 'indigo'];
        $subjects = [];
        $practicals = [];

        foreach ($dbSubjects as $index => $subject) {
            $nameLower = strtolower($subject->name);
            $rt = $routineBySubject[$nameLower] ?? null;
            $theme = $themes[$index % count($themes)];

            $icon = 'menu_book_rounded';
            if (str_contains($nameLower, 'math') || str_contains($subject->name, 'গণিত')) {
                $icon = 'calculate_rounded';
            } elseif (str_contains($nameLower, 'physics') || str_contains($subject->name, 'পদার্থ')) {
                $icon = 'bolt_rounded';
            } elseif (str_contains($nameLower, 'chem') || str_contains($subject->name, 'রসায়ন') || str_contains($subject->name, 'রসায়ন')) {
                $icon = 'science_rounded';
            } elseif (str_contains($nameLower, 'ict') || str_contains($nameLower, 'computer') || str_contains($subject->name, 'তথ্য')) {
                $icon = 'computer_rounded';
            } elseif (str_contains($nameLower, 'bio') || str_contains($subject->name, 'জীব')) {
                $icon = 'biotech_rounded';
            }

            $subjectHomeworks = Homework::where('academic_class_id', $student->academic_class_id)
                ->whereRaw('LOWER(subject) = ?', [$nameLower])
                ->pluck('id');
            $homeworkCount = $subjectHomeworks->count();
            $submittedHwCount = $homeworkCount > 0
                ? HomeworkSubmission::where('student_id', $student->id)
                    ->whereIn('homework_id', $subjectHomeworks)
                    ->count()
                : 0;
            $realProgress = $homeworkCount > 0
                ? (int) round(($submittedHwCount / $homeworkCount) * 100)
                : 0;

            $subjects[] = [
                'id' => (int) $subject->id,
                'name' => $subject->name,
                'bangla_name' => $subject->name,
                'code' => $subject->code ?? '',
                'chapters_count' => $homeworkCount,
                'completed_chapters' => $submittedHwCount,
                'progress' => $realProgress,
                'teacher_name' => $rt?->teacher?->name ?? '',
                'teacher_designation' => $rt?->teacher?->designation ?? '',
                'room' => $rt?->room_number ?? ($student->section?->room_number ?? ''),
                'color_theme' => $theme,
                'icon' => $icon,
                'materials_count' => $homeworkCount,
                'topics' => [],
            ];

            $isPracticalSubject = str_contains($nameLower, 'physics')
                || str_contains($nameLower, 'chemistry')
                || str_contains($nameLower, 'biology')
                || str_contains($nameLower, 'ict')
                || str_contains($nameLower, 'computer')
                || str_contains($nameLower, 'practical')
                || str_contains($nameLower, 'lab')
                || str_contains($subject->name, 'পদার্থ')
                || str_contains($subject->name, 'রসায়ন')
                || str_contains($subject->name, 'রসায়ন')
                || str_contains($subject->name, 'জীববিজ্ঞান')
                || str_contains($subject->name, 'ব্যবহারিক');

            if ($isPracticalSubject) {
                $practicals[] = [
                    'id' => (int) $subject->id,
                    'title' => $subject->name.' Practical',
                    'bangla_title' => $subject->name.' ব্যবহারিক',
                    'subject' => $subject->name,
                    'experiments_count' => 0,
                    'lab_room' => $rt?->room_number ?? ($student->section?->room_number ?? ''),
                    'icon' => $icon,
                    'color_theme' => $theme,
                ];
            }
        }

        // Homeworks
        $homeworks = Homework::where('academic_class_id', $student->academic_class_id)
            ->with('teacher')
            ->orderBy('due_date', 'asc')
            ->get();

        // Routines
        $dayOfWeek = Carbon::now()->format('l');
        $routines = ClassRoutine::where('academic_class_id', $student->academic_class_id)
            ->where('day', $dayOfWeek)
            ->orderBy('start_time', 'asc')
            ->get();

        if ($routines->isEmpty()) {
            $routines = ClassRoutine::where('academic_class_id', $student->academic_class_id)
                ->where('day', 'Saturday')
                ->orderBy('start_time', 'asc')
                ->get();
        }

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'summary' => [
                'total_subjects' => count($subjects),
                'due_homework_count' => $homeworks->where('status', 'due')->count(),
                'overdue_homework_count' => $homeworks->where('status', 'overdue')->count(),
                'submitted_homework_count' => $homeworks->where('status', 'submitted')->count(),
                'practicals_count' => count($practicals),
                'today_classes_count' => $routines->count(),
            ],
            'subjects' => $subjects,
            'homeworks' => $homeworks,
            'practicals' => $practicals,
            'routines' => $routines,
        ]);
    }

    /**
     * Unified 5-Button Student App Navigation Hub:
     * 1. Home
     * 2. Study
     * 3. Attendance
     * 4. Results
     * 5. Profile
     */
    public function navigationHub(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        $profileData = $this->profile($request)->getData(true);
        $dashboardData = $this->dashboard($request)->getData(true);
        $studyData = $this->study($request)->getData(true);
        $attendanceAnalytics = $this->getAttendanceAnalyticsData($student);
        $academicDetails = $this->buildAcademicDetails($student);

        return response()->json([
            'success' => true,
            'buttons' => [
                'home' => [
                    'id' => 'home',
                    'title' => 'Home',
                    'bangla_title' => 'হোম',
                    'icon' => 'home_filled',
                    'badge' => null,
                    'summary' => [
                        'greeting' => 'Good Morning!',
                        'student_name' => $student->name,
                        'banner_title' => 'SPECIAL Coaching Class Started!',
                        'today_attendance' => $dashboardData['attendance']['today_status'] ?? 'present',
                        'unread_messages' => $dashboardData['unread_messages_count'] ?? 0,
                        'pending_homework' => $studyData['summary']['due_homework_count'] ?? 0,
                    ],
                ],
                'study' => [
                    'id' => 'study',
                    'title' => 'Study',
                    'bangla_title' => 'স্টাডি',
                    'icon' => 'auto_stories_rounded',
                    'badge' => ($studyData['summary']['due_homework_count'] ?? 0) > 0 ? (string) ($studyData['summary']['due_homework_count']) : null,
                    'summary' => $studyData['summary'],
                ],
                'attendance' => [
                    'id' => 'attendance',
                    'title' => 'Attendance',
                    'bangla_title' => 'উপস্থিতি',
                    'icon' => 'how_to_reg_rounded',
                    'badge' => null,
                    'summary' => [
                        'today_status' => $attendanceAnalytics['today']['status'] ?? 'present',
                        'percentage' => $attendanceAnalytics['overall']['percentage'] ?? 92.5,
                        'absent_count' => $attendanceAnalytics['overall']['absent_count'] ?? 2,
                        'late_count' => $attendanceAnalytics['overall']['late_count'] ?? 3,
                        'leave_count' => $attendanceAnalytics['overall']['leave_count'] ?? 6,
                    ],
                ],
                'results' => [
                    'id' => 'results',
                    'title' => 'Results',
                    'bangla_title' => 'ফলাফল',
                    'icon' => 'assessment_outlined',
                    'badge' => 'A+',
                    'summary' => [
                        'latest_exam' => $academicDetails['exam_name'],
                        'overall_percentage' => $academicDetails['percentage'],
                        'gpa' => $academicDetails['gpa'],
                        'cgpa' => $academicDetails['cgpa'],
                        'letter_grade' => $academicDetails['grade'],
                        'section_rank' => $academicDetails['merit_position']['section_rank'],
                        'class_rank' => $academicDetails['merit_position']['class_rank'],
                        'pdf_url' => $academicDetails['pdf_marksheet_url'],
                    ],
                ],
                'profile' => [
                    'id' => 'profile',
                    'title' => 'Profile',
                    'bangla_title' => 'প্রোফাইল',
                    'icon' => 'person_outline',
                    'badge' => null,
                    'summary' => [
                        'name' => $student->name,
                        'roll' => $student->roll_number,
                        'admission_number' => $student->admission_number,
                        'class_name' => $student->academicClass?->name ?? 'Class 11',
                        'institution_name' => $student->institution?->name ?? 'DRMC',
                    ],
                ],
            ],
            'home_data' => $dashboardData,
            'study_data' => $studyData,
            'textbooks' => $this->getTextbooksForLevel($this->resolveClassLevel($student->academicClass?->name)),
            'attendance_data' => $attendanceAnalytics,
            'results_data' => $academicDetails,
            'profile_data' => $profileData['student'] ?? null,
        ]);
    }

    /**
     * Resolve class numeric level (-2 to 16) from class name.
     */
    public function resolveClassLevel(?string $className, ?int $explicitLevel = null): int
    {
        if ($explicitLevel !== null && $explicitLevel >= -2 && $explicitLevel <= 16) {
            return $explicitLevel;
        }

        if (! $className) {
            return 1;
        }

        $lower = strtolower($className);
        if (str_contains($lower, 'play') || str_contains($className, 'প্লে')) {
            return -2;
        }
        if (str_contains($lower, 'nursery') || str_contains($className, 'নার্সারি')) {
            return -1;
        }
        if (str_contains($lower, 'kg') || str_contains($className, 'কেজি')) {
            return 0;
        }
        if (str_contains($lower, 'diploma') || str_contains($className, 'ডিপ্লোমা')) {
            return 13;
        }
        if (str_contains($lower, 'honours') || str_contains($className, 'অনার্স')) {
            return 14;
        }
        if (str_contains($lower, 'degree') || str_contains($className, 'ডিগ্রি')) {
            return 15;
        }
        if (str_contains($lower, 'master') || str_contains($className, 'মাস্টার্স')) {
            return 16;
        }
        if (str_contains($lower, '12') || str_contains($className, 'দ্বাদশ')) {
            return 12;
        }
        if (str_contains($lower, '11') || str_contains($className, 'একাদশ') || str_contains($lower, 'hsc')) {
            return 11;
        }
        if (str_contains($lower, '10') || str_contains($className, 'দশম') || str_contains($lower, 'ssc')) {
            return 10;
        }
        if (str_contains($lower, '9') || str_contains($className, 'নবম')) {
            return 9;
        }
        if (str_contains($lower, '8') || str_contains($className, 'অষ্টম') || str_contains($lower, 'jsc')) {
            return 8;
        }
        if (str_contains($lower, '7') || str_contains($className, 'সপ্তম')) {
            return 7;
        }
        if (str_contains($lower, '6') || str_contains($className, 'ষষ্ঠ')) {
            return 6;
        }
        if (str_contains($lower, '5') || str_contains($className, 'পঞ্চম') || str_contains($lower, 'psc')) {
            return 5;
        }
        if (str_contains($lower, '4') || str_contains($className, 'চতুর্থ')) {
            return 4;
        }
        if (str_contains($lower, '3') || str_contains($className, 'তৃতীয়')) {
            return 3;
        }
        if (str_contains($lower, '2') || str_contains($className, 'দ্বিতীয়')) {
            return 2;
        }
        if (str_contains($lower, '1') || str_contains($className, 'প্রথম') || str_contains($className, '১ম')) {
            return 1;
        }

        return 1;
    }

    /**
     * Get Textbooks and Chapters for a specific Class level (-2 to 16) and optional group.
     */
    public function getTextbooksForLevel(int $level, ?string $group = null): array
    {
        $level = max(-2, min(16, $level));

        $query = Textbook::where('class_level', $level)
            ->where('is_active', true)
            ->with('chapters');

        if (($level >= 9 && $level <= 12) && $group && $group !== 'all') {
            $query->whereIn('group', ['general', $group]);
        }

        $dbBooks = $query->orderBy('sort_order', 'asc')->get();

        $classNameMap = [
            -2 => ['en' => 'Play Group', 'bn' => 'প্লে গ্রুপ'],
            -1 => ['en' => 'Nursery', 'bn' => 'নার্সারি'],
            0 => ['en' => 'KG', 'bn' => 'কেজি'],
            1 => ['en' => 'Class 1', 'bn' => 'প্রথম শ্রেণি'],
            2 => ['en' => 'Class 2', 'bn' => 'দ্বিতীয় শ্রেণি'],
            3 => ['en' => 'Class 3', 'bn' => 'তৃতীয় শ্রেণি'],
            4 => ['en' => 'Class 4', 'bn' => 'চতুর্থ শ্রেণি'],
            5 => ['en' => 'Class 5', 'bn' => 'পঞ্চম শ্রেণি'],
            6 => ['en' => 'Class 6', 'bn' => 'ষষ্ঠ শ্রেণি'],
            7 => ['en' => 'Class 7', 'bn' => 'সপ্তম শ্রেণি'],
            8 => ['en' => 'Class 8', 'bn' => 'অষ্টম শ্রেণি'],
            9 => ['en' => 'Class 9', 'bn' => 'নবম শ্রেণি'],
            10 => ['en' => 'Class 10', 'bn' => 'দশম শ্রেণি'],
            11 => ['en' => 'Class 11', 'bn' => 'একাদশ শ্রেণি'],
            12 => ['en' => 'Class 12', 'bn' => 'দ্বাদশ শ্রেণি'],
            13 => ['en' => 'Diploma', 'bn' => 'ডিপ্লোমা'],
            14 => ['en' => 'Honours', 'bn' => 'অনার্স'],
            15 => ['en' => 'Degree', 'bn' => 'ডিগ্রি'],
            16 => ['en' => 'Masters', 'bn' => 'মাস্টার্স'],
        ];

        $className = $classNameMap[$level]['en'] ?? "Class {$level}";
        $classNameBn = $classNameMap[$level]['bn'] ?? "শ্রেণি {$level}";

        if ($dbBooks->isNotEmpty()) {
            $formattedBooks = $dbBooks->map(function ($b) {
                return [
                    'id' => $b->id,
                    'class_level' => $b->class_level,
                    'class_name' => $b->class_name,
                    'class_name_bn' => $b->class_name_bn,
                    'group' => $b->group ?? 'general',
                    'title' => $b->title,
                    'english_title' => $b->english_title,
                    'subject' => $b->subject,
                    'cover_image' => $b->cover_image,
                    'cover_color_start' => $b->cover_color_start,
                    'cover_color_end' => $b->cover_color_end,
                    'icon' => $b->icon,
                    'author' => $b->author,
                    'edition' => $b->edition,
                    'total_pages' => $b->total_pages,
                    'has_pdf' => (bool) $b->has_pdf,
                    'pdf_url' => $b->pdf_url ?: url("/api/student/textbooks/{$b->id}/pdf"),
                    'chapters_count' => $b->chapters->count(),
                    'chapters' => $b->chapters->map(function ($c) {
                        return [
                            'id' => $c->id,
                            'chapter_number' => $c->chapter_number,
                            'title' => $c->title,
                            'english_title' => $c->english_title,
                            'page_start' => $c->page_start,
                            'page_end' => $c->page_end,
                            'summary' => $c->summary,
                            'content' => $c->content,
                        ];
                    })->values()->all(),
                ];
            })->values()->all();

            return [
                'class_level' => $level,
                'class_name' => $className,
                'class_name_bn' => $classNameBn,
                'group' => $group ?: 'general',
                'books' => $formattedBooks,
                'summary' => [
                    'total_books' => count($formattedBooks),
                    'class_level' => $level,
                    'class_name' => $className,
                    'class_name_bn' => $classNameBn,
                    'group' => $group ?: 'general',
                ],
            ];
        }

        return [
            'class_level' => $level,
            'class_name' => $className,
            'class_name_bn' => $classNameBn,
            'group' => $group ?: 'general',
            'books' => [],
            'summary' => [
                'total_books' => 0,
                'class_level' => $level,
                'class_name' => $className,
                'class_name_bn' => $classNameBn,
                'group' => $group ?: 'general',
            ],
        ];
    }

    /**
     * Dedicated API Endpoint for Textbooks according to student class/group or explicit parameter.
     */
    public function textbooks(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        $explicitLevel = ($request->has('class_level') && $request->query('class_level') !== '') ? (int) $request->query('class_level') : null;
        $explicitClass = $request->query('class_name');
        $group = $request->query('group') ?: $student?->group ?: $student?->academicClass?->group;

        $level = $this->resolveClassLevel($explicitClass ?: $student?->academicClass?->name, $explicitLevel);
        $data = $this->getTextbooksForLevel($level, $group);
        $currentYear = (int) date('Y');
        $editionFilter = strtolower(trim((string) $request->query('edition', 'all')));

        $books = collect($data['books'])->map(function (array $book) use ($currentYear) {
            $editionStr = (string) ($book['edition'] ?? '');
            $normalized = str_replace(
                ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'],
                ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
                $editionStr
            );
            preg_match('/(20\d{2})/', $normalized, $matches);
            $editionYear = isset($matches[1]) ? (int) $matches[1] : $currentYear;
            $isNew = $editionYear >= $currentYear;

            $book['edition_year'] = $editionYear;
            $book['is_new_edition'] = $isNew;
            $book['edition_badge'] = $isNew
                ? "নতুন সংস্করণ ({$editionYear})"
                : "পুরোনো সংস্করণ ({$editionYear})";

            return $book;
        });

        if ($editionFilter === 'new') {
            $books = $books->filter(fn ($b) => $b['is_new_edition'] === true);
        } elseif ($editionFilter === 'old') {
            $books = $books->filter(fn ($b) => $b['is_new_edition'] === false);
        }

        $booksList = $books->values()->all();

        return response()->json([
            'success' => true,
            'student_id' => $student?->id,
            'class_level' => $data['class_level'],
            'class_name' => $data['class_name'],
            'class_name_bn' => $data['class_name_bn'],
            'group' => $group ?: 'general',
            'total_books' => count($booksList),
            'books' => $booksList,
        ]);
    }

    /**
     * Interactive Printable & Readable NCTB PDF View.
     */
    public function textbookPdf(Request $request, int $id)
    {
        $textbook = Textbook::with('chapters')->find($id);

        if (! $textbook) {
            $level = max(-2, min(12, $id));
            $textbook = Textbook::where('class_level', $level)->with('chapters')->first();
        }

        if (! $textbook) {
            abort(404, 'বই পাওয়া যায়নি');
        }

        $html = view('textbook_pdf', ['book' => $textbook])->render();

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * Get student's school/gate entry and exit attendance history.
     */
    public function gateAttendance(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত শিক্ষার্থী তথ্য।'], 403);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর গেট হাজিরা দেখার অনুমতি নেই।',
            ], 403);
        }

        $records = GateAttendance::where('student_id', $student->id)
            ->where('institution_id', $student->institution_id)
            ->orderBy('date', 'desc')
            ->take(60)
            ->get();

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'student_name' => $student->name,
            'records' => $records,
        ]);
    }

    /**
     * Get student's period/class-wise attendance history.
     */
    public function classAttendance(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত শিক্ষার্থী তথ্য।'], 403);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর ক্লাস হাজিরা দেখার অনুমতি নেই।',
            ], 403);
        }

        $records = ClassAttendance::where('student_id', $student->id)
            ->where('institution_id', $student->institution_id)
            ->with(['academicClass', 'section', 'teacher'])
            ->orderBy('date', 'desc')
            ->take(60)
            ->get();

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'student_name' => $student->name,
            'records' => $records,
        ]);
    }

    /**
     * Get daily class reports (topics covered, homework, or class cancellation reason) for student's class.
     */
    public function classReports(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত শিক্ষার্থী তথ্য।'], 403);
        }

        $today = Carbon::today()->toDateString();

        $reports = ClassReport::where('institution_id', $student->institution_id)
            ->where('academic_class_id', $student->academic_class_id)
            ->when($student->section_id, function ($q) use ($student) {
                $q->where(function ($sq) use ($student) {
                    $sq->where('section_id', $student->section_id)->orWhereNull('section_id');
                });
            })
            ->with(['teacher:id,name,designation', 'academicClass:id,name', 'section:id,name'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->take(200)
            ->get()
            ->map(function (ClassReport $report) use ($today) {
                $dateStr = $report->date?->toDateString() ?? substr((string) $report->date, 0, 10);
                $planType = $report->plan_type ?: ($report->class_conducted ? 'completed' : 'cancelled');
                $timeline = ($planType === 'planned' || $dateStr > $today)
                    ? 'upcoming'
                    : ($dateStr === $today ? 'today' : 'past');

                $arr = $report->toArray();
                $arr['teacher_name'] = $report->teacher?->name ?? 'শিক্ষক';
                $arr['class_name'] = $report->academicClass?->name;
                $arr['section_name'] = $report->section?->name;
                $arr['plan_type'] = $planType;
                $arr['timeline_status'] = $timeline;

                return $arr;
            })
            ->values();

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'reports' => $reports,
        ]);
    }

    /**
     * Register or update push notification device token.
     */
    public function storeDeviceToken(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত ব্যবহারকারী।'], 401);
        }

        $validated = $request->validate([
            'device_token' => 'required|string|max:500',
            'platform' => 'nullable|string|in:android,ios,web',
        ]);

        UserDeviceToken::updateOrCreate(
            [
                'user_id' => $user->id,
                'device_token' => $validated['device_token'],
            ],
            [
                'institution_id' => $user->institution_id ?? 1,
                'platform' => $validated['platform'] ?? 'android',
            ]
        );

        return response()->json([
            'success' => true,
            'fcm_enabled' => NotificationService::isFcmConfigured(),
            'message' => 'ডিভাইস টোকেন সফলভাবে সংরক্ষিত হয়েছে।',
        ]);
    }

    /**
     * Get student's push notifications list.
     */
    public function notifications(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত ব্যবহারকারী।'], 401);
        }

        $notifications = PushNotification::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'notifications' => $notifications,
        ]);
    }

    /**
     * Mark a push notification as read.
     */
    public function markNotificationRead(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত ব্যবহারকারী।'], 401);
        }

        $notification = PushNotification::where('user_id', $user->id)->findOrFail($id);
        $notification->update([
            'is_read' => true,
            'read_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'নোটিফিকেশন পঠিত হিসেবে চিহ্নিত করা হয়েছে।',
        ]);
    }

    /**
     * List teaching materials shared by teachers for the student's institution and class.
     */
    public function materials(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর শিক্ষা উপকরণ দেখার অনুমতি নেই।',
            ], 403);
        }

        $query = TeachingMaterial::with(['academicClass:id,name', 'section:id,name', 'subject:id,name', 'teacher:id,name', 'creator:id,name'])
            ->where('institution_id', $student->institution_id)
            ->where(function ($q) use ($student): void {
                $q->whereNull('academic_class_id')
                    ->orWhere('academic_class_id', $student->academic_class_id);
            })
            ->where(function ($q) use ($student): void {
                $q->whereNull('section_id')
                    ->orWhere('section_id', $student->section_id);
            });

        if ($request->filled('subject')) {
            $query->where('subject_name', 'like', '%'.trim((string) $request->input('subject')).'%');
        }
        if ($request->filled('type') && in_array($request->input('type'), ['pdf', 'image', 'note'], true)) {
            $query->where('type', $request->input('type'));
        }

        $materials = $query
            ->orderBy('subject_name')
            ->latest()
            ->get()
            ->map(fn (TeachingMaterial $m): array => $m->toApiArray())
            ->values();

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'class_id' => $student->academic_class_id,
            'materials' => $materials,
        ]);
    }

    /**
     * Securely download a teaching material file for an authorized student.
     */
    public function downloadMaterial(Request $request, TeachingMaterial $material): StreamedResponse|JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর শিক্ষা উপকরণ ডাউনলোডের অনুমতি নেই।',
            ], 403);
        }

        if ((int) $material->institution_id !== (int) $student->institution_id) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_institution',
                'message' => 'অন্য প্রতিষ্ঠানের শিক্ষা উপকরণ ডাউনলোডের অনুমতি নেই।',
            ], 403);
        }

        if ($material->academic_class_id !== null && (int) $material->academic_class_id !== (int) $student->academic_class_id) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_class',
                'message' => 'এই শিক্ষা উপকরণটি আপনার শ্রেণির জন্য নয়।',
            ], 403);
        }

        if (! $material->hasStoredFile()) {
            return response()->json([
                'success' => false,
                'error_code' => 'file_not_found',
                'message' => 'ফাইলটি সার্ভারে পাওয়া যায়নি।',
            ], 404);
        }

        $downloadName = $material->file_name ?: basename((string) $material->file_path);

        return Storage::disk('public')->download(
            (string) $material->file_path,
            $downloadName,
            array_filter(['Content-Type' => $material->mime_type])
        );
    }

    /**
     * Return syllabus chapters and completion percentage for the student's class.
     */
    public function syllabusProgress(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'শিক্ষার্থীর তথ্য পাওয়া যায়নি'], 404);
        }

        if ($this->hasMismatchedStudentId($request, $student)) {
            return response()->json([
                'success' => false,
                'error_code' => 'forbidden_student_id',
                'message' => 'অন্য শিক্ষার্থীর সিলেবাস দেখার অনুমতি নেই।',
            ], 403);
        }

        $query = SyllabusChapter::with(['academicClass:id,name', 'subject:id,name', 'teacher:id,name', 'creator:id,name'])
            ->where('institution_id', $student->institution_id)
            ->where(function ($q) use ($student): void {
                $q->whereNull('academic_class_id')
                    ->orWhere('academic_class_id', $student->academic_class_id);
            });

        if ($request->filled('subject')) {
            $query->where('subject_name', 'like', '%'.trim((string) $request->input('subject')).'%');
        }

        $chapters = $query
            ->orderBy('subject_name')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'student_id' => $student->id,
            'class_id' => $student->academic_class_id,
            'class_name' => $student->academicClass?->name ?? '',
            'chapters' => $chapters->map(fn (SyllabusChapter $c): array => $c->toApiArray())->values(),
            'summary' => SyllabusChapter::buildSummary($chapters),
        ]);
    }
}
