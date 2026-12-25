<?php

use App\Http\Controllers\Api\ComplaintApiController;
use App\Http\Controllers\Api\GuardianApiController;
use App\Http\Controllers\Api\OfflineSyncApiController;
use App\Http\Controllers\Api\PushMessagingApiController;
use App\Http\Controllers\Api\StudentApiController;
use App\Http\Controllers\Api\TeacherApiController;
use App\Models\AppVersion;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    $setting = PlatformSetting::currentIfReady();

    return response()->json([
        'status' => ($setting && $setting->maintenance_mode) ? 'maintenance' : 'online',
        'maintenance_mode' => (bool) ($setting?->maintenance_mode ?? false),
        'app' => $setting?->platform_name ?? 'eShikkha Smart Education Platform',
        'timestamp' => now()->toIso8601String(),
    ]);
})->middleware('throttle:api-public');

Route::get('/app-config/{appKey}', function (string $appKey) {
    if (! in_array($appKey, AppVersion::APP_KEYS, true)) {
        return response()->json(['message' => 'Unknown app key.'], 404);
    }

    AppVersion::ensureDefaults();
    $app = AppVersion::where('app_key', $appKey)->firstOrFail();
    $setting = PlatformSetting::current();

    return response()->json([
        'app_key' => $app->app_key,
        'app_name' => $app->app_name,
        'latest_version' => $app->latest_version,
        'min_supported_version' => $app->min_supported_version,
        'build_number' => $app->build_number,
        'force_update' => $app->force_update,
        'is_active' => $app->is_active,
        'android_download_url' => $app->android_download_url,
        'ios_download_url' => $app->ios_download_url,
        'release_notes' => $app->release_notes,
        'maintenance_mode' => $setting->maintenance_mode,
        'maintenance_title' => $setting->maintenance_title,
        'maintenance_message' => $setting->maintenance_message,
        'maintenance_ends_at' => $setting->maintenance_ends_at?->toIso8601String(),
        'support' => [
            'platform_name' => $setting->platform_name,
            'platform_name_bn' => $setting->platform_name_bn,
            'email' => $setting->support_email,
            'phone' => $setting->support_phone,
            'helpline_hours' => $setting->helpline_hours,
        ],
    ]);
})->middleware('throttle:api-public');

// Teacher Mobile App Routes
Route::prefix('teacher')->group(function () {
    Route::post('/login', [TeacherApiController::class, 'login'])
        ->middleware('throttle:auth-login');

    Route::middleware(['auth:sanctum', 'api.role:teacher', 'throttle:api'])->group(function () {
        Route::post('/logout', [TeacherApiController::class, 'logout']);
        Route::get('/profile', [TeacherApiController::class, 'profile']);
        Route::put('/profile', [TeacherApiController::class, 'updateProfile']);
        Route::post('/change-password', [TeacherApiController::class, 'changePassword']);
        Route::get('/dashboard', [TeacherApiController::class, 'dashboard']);
        Route::get('/routine', [TeacherApiController::class, 'getRoutine']);
        Route::get('/students', [TeacherApiController::class, 'getStudents']);
        Route::get('/students/{studentId}', [TeacherApiController::class, 'getStudentDetail']);
        Route::get('/attendance/yearly', [TeacherApiController::class, 'yearlyAttendance']);
        Route::post('/attendance/notify-absent', [TeacherApiController::class, 'notifyAbsentGuardians']);
        Route::get('/my-attendance', [TeacherApiController::class, 'myAttendance']);
        Route::post('/my-attendance/check-in', [TeacherApiController::class, 'myAttendanceCheckIn']);
        Route::post('/my-attendance/check-out', [TeacherApiController::class, 'myAttendanceCheckOut']);
        Route::get('/my-leaves', [TeacherApiController::class, 'myLeaves']);
        Route::post('/my-leaves', [TeacherApiController::class, 'applyMyLeave']);
        Route::post('/qr-attendance/scan', [TeacherApiController::class, 'qrAttendanceScan'])
            ->middleware('throttle:qr-scan');
        Route::get('/qr-attendance/today', [TeacherApiController::class, 'qrAttendanceToday']);
        Route::post('/attendance', [TeacherApiController::class, 'submitAttendance']);
        Route::post('/gate-attendance', [TeacherApiController::class, 'submitGateAttendance']);
        Route::post('/class-attendance', [TeacherApiController::class, 'submitClassAttendance']);
        Route::post('/class-reports', [TeacherApiController::class, 'submitClassReport']);
        Route::get('/class-reports', [TeacherApiController::class, 'getClassReports']);
        Route::put('/class-reports/{classReport}', [TeacherApiController::class, 'updateClassReport']);
        Route::post('/homework', [TeacherApiController::class, 'submitHomework']);
        Route::get('/homework', [TeacherApiController::class, 'getHomeworkList']);
        Route::put('/homework/{homework}', [TeacherApiController::class, 'updateHomework']);
        Route::get('/homework/{homework}/submissions', [TeacherApiController::class, 'getHomeworkSubmissions']);
        Route::post('/homework-submissions/{submission}/grade', [TeacherApiController::class, 'gradeHomeworkSubmission']);
        Route::get('/ai-insights', [TeacherApiController::class, 'aiInsights']);
        Route::get('/exams', [TeacherApiController::class, 'getExams']);
        Route::get('/marks', [TeacherApiController::class, 'getMarks']);
        Route::post('/marks', [TeacherApiController::class, 'submitMarks']);
        Route::get('/leaves', [TeacherApiController::class, 'getLeaves']);
        Route::post('/leaves/{studentLeave}/status', [TeacherApiController::class, 'updateLeaveStatus']);
        Route::get('/notices', [TeacherApiController::class, 'getNotices']);
        Route::post('/notices', [TeacherApiController::class, 'createNotice']);
        Route::put('/notices/{notice}', [TeacherApiController::class, 'updateNotice']);
        Route::delete('/notices/{notice}', [TeacherApiController::class, 'deleteNotice']);
        Route::get('/materials', [TeacherApiController::class, 'getTeachingMaterials']);
        Route::post('/materials', [TeacherApiController::class, 'createTeachingMaterial']);
        Route::put('/materials/{material}', [TeacherApiController::class, 'updateTeachingMaterial']);
        Route::delete('/materials/{material}', [TeacherApiController::class, 'deleteTeachingMaterial']);
        Route::get('/syllabus-chapters', [TeacherApiController::class, 'getSyllabusChapters']);
        Route::post('/syllabus-chapters', [TeacherApiController::class, 'createSyllabusChapter']);
        Route::put('/syllabus-chapters/{chapter}', [TeacherApiController::class, 'updateSyllabusChapter']);
        Route::delete('/syllabus-chapters/{chapter}', [TeacherApiController::class, 'deleteSyllabusChapter']);
        Route::get('/student-performance', [TeacherApiController::class, 'getStudentPerformance']);
        Route::get('/bell-schedule', [TeacherApiController::class, 'getBellSchedule']);
        Route::get('/messages', [TeacherApiController::class, 'getMessages']);
        Route::post('/messages/{teacherMessage}/read', [TeacherApiController::class, 'markMessageRead']);
        Route::get('/guardian-messages', [TeacherApiController::class, 'getGuardianMessages']);
        Route::post('/guardian-messages', [TeacherApiController::class, 'sendGuardianMessage']);
        Route::get('/payrolls', [TeacherApiController::class, 'getPayrolls']);

        // Student Fee Collection & Automatic Ledger (Syncs with Student App, Institution Panel & Super Admin)
        Route::get('/student-fees', [TeacherApiController::class, 'getStudentFees']);
        Route::get('/student-fees/{studentId}', [TeacherApiController::class, 'getStudentFeeLedger']);
        Route::post('/student-fees/{studentId}/collect', [TeacherApiController::class, 'collectStudentFee']);
        Route::post('/student-fees/{studentId}/charge', [TeacherApiController::class, 'createStudentFeeCharge']);

        // Real-time Push Notifications & Two-Way In-App Messaging
        Route::post('/device-token', [PushMessagingApiController::class, 'registerDeviceToken']);
        Route::get('/notifications', [PushMessagingApiController::class, 'notifications']);
        Route::post('/notifications/read-all', [PushMessagingApiController::class, 'markAllNotificationsRead']);
        Route::post('/notifications/{pushNotification}/read', [PushMessagingApiController::class, 'markNotificationRead']);
        Route::get('/chat/contacts', [PushMessagingApiController::class, 'chatContacts']);
        Route::get('/chat/threads', [PushMessagingApiController::class, 'chatThreads']);
        Route::get('/chat/messages/{peerUserId}', [PushMessagingApiController::class, 'chatMessages']);
        Route::post('/chat/messages', [PushMessagingApiController::class, 'sendChatMessage']);

        // Complaint & Support Center
        Route::get('/complaints', [ComplaintApiController::class, 'index']);
        Route::post('/complaints', [ComplaintApiController::class, 'store']);

        // Offline-First Sync Engine (Teacher App)
        Route::get('/sync/pull', [OfflineSyncApiController::class, 'teacherPull']);
        Route::post('/sync/push', [OfflineSyncApiController::class, 'teacherPush']);
    });
});

// Student Mobile App Routes
Route::prefix('student')->group(function () {
    // Public routes (Registration & initial catalog lookup ONLY - Rate Limited)
    Route::post('/register', [StudentApiController::class, 'register'])
        ->middleware('throttle:auth-register');
    Route::post('/login', [StudentApiController::class, 'login'])
        ->middleware('throttle:auth-login');
    Route::get('/available-classes', [StudentApiController::class, 'availableClasses'])
        ->middleware('throttle:api-public');
    Route::get('/available-institutions', [StudentApiController::class, 'availableInstitutions'])
        ->middleware('throttle:api-public');

    // Authenticated Student routes (Strict auth:sanctum + Rate Limited)
    Route::middleware(['auth:sanctum', 'api.role:student', 'throttle:api'])->group(function () {
        Route::post('/classes', [StudentApiController::class, 'storeClass']);
        Route::post('/logout', [StudentApiController::class, 'logout']);
        Route::post('/change-password', [StudentApiController::class, 'changePassword']);
        Route::get('/navigation-hub', [StudentApiController::class, 'navigationHub']);
        Route::get('/study', [StudentApiController::class, 'study']);
        Route::get('/profile-hub', [StudentApiController::class, 'profileHub']);
        Route::get('/portal-data', [StudentApiController::class, 'portalData']);
        Route::get('/profile', [StudentApiController::class, 'profile']);
        Route::get('/subscription', [StudentApiController::class, 'subscriptionStatus']);
        Route::get('/dashboard', [StudentApiController::class, 'dashboard']);
        Route::get('/attendance', [StudentApiController::class, 'attendanceHistory']);
        Route::get('/qr-code', [StudentApiController::class, 'qrCode'])
            ->middleware('throttle:qr-token');
        Route::get('/qr-code/status', [StudentApiController::class, 'qrAttendanceStatus'])
            ->middleware('throttle:qr-status');
        Route::get('/gate-attendance', [StudentApiController::class, 'gateAttendance']);
        Route::get('/class-attendance', [StudentApiController::class, 'classAttendance']);
        Route::get('/class-reports', [StudentApiController::class, 'classReports']);
        Route::get('/attendance-analytics', [StudentApiController::class, 'attendanceAnalytics']);
        Route::post('/leaves/apply', [StudentApiController::class, 'applyLeave']);
        Route::get('/results', [StudentApiController::class, 'results']);
        Route::get('/academic-results', [StudentApiController::class, 'academicResults']);
        Route::get('/marksheet/{examId}/pdf', [StudentApiController::class, 'marksheetPdf']);
        Route::get('/homework', [StudentApiController::class, 'homework']);
        Route::post('/homework/{id}/submit', [StudentApiController::class, 'submitHomework']);
        Route::get('/routine', [StudentApiController::class, 'routine']);
        Route::get('/exam-routine', [StudentApiController::class, 'examRoutine']);
        Route::get('/messages', [StudentApiController::class, 'messages']);
        Route::post('/messages/{id}/read', [StudentApiController::class, 'markMessageAsRead']);
        Route::get('/notices', [StudentApiController::class, 'notices']);
        Route::get('/teachers', [StudentApiController::class, 'teachers']);
        Route::get('/fees', [StudentApiController::class, 'fees']);
        Route::post('/fees/{feeId}/pay', [StudentApiController::class, 'payFee']);
        Route::get('/payments/{paymentId}/receipt', [StudentApiController::class, 'paymentReceiptPdf']);
        Route::get('/textbooks', [StudentApiController::class, 'textbooks']);
        Route::get('/textbooks/{id}/pdf', [StudentApiController::class, 'textbookPdf']);
        Route::get('/materials', [StudentApiController::class, 'materials']);
        Route::get('/materials/{material}/download', [StudentApiController::class, 'downloadMaterial']);
        Route::get('/syllabus-progress', [StudentApiController::class, 'syllabusProgress']);
        Route::post('/device-token', [StudentApiController::class, 'storeDeviceToken']);
        Route::get('/notifications', [PushMessagingApiController::class, 'notifications']);
        Route::post('/notifications/read-all', [PushMessagingApiController::class, 'markAllNotificationsRead']);
        Route::post('/notifications/{pushNotification}/read', [PushMessagingApiController::class, 'markNotificationRead']);
        Route::get('/chat/contacts', [PushMessagingApiController::class, 'chatContacts']);
        Route::get('/chat/threads', [PushMessagingApiController::class, 'chatThreads']);
        Route::get('/chat/messages/{peerUserId}', [PushMessagingApiController::class, 'chatMessages']);
        Route::post('/chat/messages', [PushMessagingApiController::class, 'sendChatMessage']);

        // Complaint & Support Center
        Route::get('/complaints', [ComplaintApiController::class, 'index']);
        Route::post('/complaints', [ComplaintApiController::class, 'store']);

        // Offline-First Sync Engine (Student App)
        Route::get('/sync/pull', [OfflineSyncApiController::class, 'studentPull']);
        Route::post('/sync/push', [OfflineSyncApiController::class, 'studentPush']);
    });
});

// Guardian Multi-Child Mobile App Routes
Route::prefix('guardian')->group(function () {
    // Public routes (Login ONLY - Rate Limited)
    Route::post('/login', [GuardianApiController::class, 'login'])
        ->middleware('throttle:auth-login');

    // Authenticated Guardian routes (Strict auth:sanctum + Rate Limited)
    Route::middleware(['auth:sanctum', 'api.role:guardian', 'throttle:api'])->group(function () {
        Route::get('/children', [GuardianApiController::class, 'getChildren']);
        Route::get('/children/{studentId}/dashboard', [GuardianApiController::class, 'getChildDashboard']);
        Route::get('/children/{studentId}/attendance-analytics', [GuardianApiController::class, 'childAttendanceAnalytics']);
        Route::get('/children/{studentId}/gate-attendance', [GuardianApiController::class, 'childGateAttendance']);
        Route::get('/children/{studentId}/class-attendance', [GuardianApiController::class, 'childClassAttendance']);
        Route::get('/children/{studentId}/class-reports', [GuardianApiController::class, 'childClassReports']);
        Route::get('/children/{studentId}/academic-results', [GuardianApiController::class, 'childAcademicResults']);
        Route::get('/children/{studentId}/marksheet/{examId}/pdf', [GuardianApiController::class, 'childMarksheetPdf']);
        Route::post('/children/lookup', [GuardianApiController::class, 'lookupChild']);
        Route::post('/children/request-link', [GuardianApiController::class, 'requestLink']);
        Route::post('/children/verify-otp', [GuardianApiController::class, 'verifyOtp']);
        Route::get('/children/{studentId}/fees', [GuardianApiController::class, 'childFees']);
        Route::post('/children/{studentId}/pay-fee', [GuardianApiController::class, 'payChildFee']);
        Route::get('/children/{studentId}/payments/{paymentId}/receipt', [GuardianApiController::class, 'childPaymentReceiptPdf']);
        Route::get('/children/{studentId}/messages', [GuardianApiController::class, 'childMessages']);
        Route::post('/children/{studentId}/messages/{messageId}/read', [GuardianApiController::class, 'markMessageAsRead']);
        Route::post('/device-token', [GuardianApiController::class, 'storeDeviceToken']);
        Route::get('/notifications', [GuardianApiController::class, 'notifications']);
        Route::post('/notifications/{id}/read', [GuardianApiController::class, 'markNotificationRead']);

        // Complaint & Support Center
        Route::get('/complaints', [ComplaintApiController::class, 'index']);
        Route::post('/complaints', [ComplaintApiController::class, 'store']);
    });
});
