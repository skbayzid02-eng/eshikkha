<?php

use App\Http\Controllers\AdmissionController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\DocumentVaultController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Institution\DashboardController as InstitutionDashboardController;
use App\Http\Controllers\InstitutionController;
use App\Http\Controllers\InstitutionLocaleController;
use App\Http\Controllers\InstitutionOfflineSyncController;
use App\Http\Controllers\InstitutionReportController;
use App\Http\Controllers\InstitutionRoleController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\SchoolCalendarController;
use App\Http\Controllers\StudentLeaveController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Controllers\TeacherLeaveController;
use App\Http\Controllers\TransportController;
use App\Http\Middleware\EnsureInstitutionPortalAccess;
use App\Http\Middleware\EnsureSuperAdminAccess;
use App\Http\Middleware\SetInstitutionLocale;
use Illuminate\Support\Facades\Route;

// Public Landing Page & Authentication (CSRF + HTTPS + Rate Limiting)
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/login', [HomeController::class, 'login'])->name('login');
Route::post('/login', [HomeController::class, 'authenticate'])
    ->middleware('throttle:auth-login')
    ->name('login.post');
Route::get('/manage/locale/{locale}', [InstitutionLocaleController::class, 'switch'])
    ->whereIn('locale', InstitutionLocaleController::SUPPORTED_LOCALES)
    ->name('manage.locale.switch');
Route::get('/manage/login/{token?}', [HomeController::class, 'institutionPortalLogin'])
    ->middleware(SetInstitutionLocale::class)
    ->name('manage.login');
Route::post('/manage/login/{token?}', [HomeController::class, 'authenticateInstitutionPortal'])
    ->middleware([SetInstitutionLocale::class, 'throttle:auth-login'])
    ->name('manage.login.post');
Route::post('/logout', [HomeController::class, 'logout'])->name('logout');
Route::post('/register-institution', [HomeController::class, 'registerInstitution'])
    ->middleware('throttle:auth-register')
    ->name('register-institution');

// Public Online Admission Portal & Status Tracker
Route::get('/admission/{institutionCode}', [AdmissionController::class, 'publicForm'])
    ->name('public.admission.form');
Route::post('/admission/{institutionCode}', [AdmissionController::class, 'publicSubmit'])
    ->middleware('throttle:auth-register')
    ->name('public.admission.submit');

// Public Guardian Student Leave Application & Status Portal
Route::get('/student-leave/{institutionCode}', [StudentLeaveController::class, 'publicGuardianForm'])
    ->name('public.student-leave.form');
Route::post('/student-leave/{institutionCode}', [StudentLeaveController::class, 'publicGuardianSubmit'])
    ->middleware('throttle:auth-register')
    ->name('public.student-leave.submit');

// One-click quick demo switcher
Route::get('/quick-login/{role}/{institutionId?}', [HomeController::class, 'quickLogin'])
    ->middleware('throttle:admin-panel')
    ->name('quick-login');

// Dedicated Secure Super Admin Authentication (Rate Limited + CSRF + Strict Platform Admin Check)
Route::get('/super-admin/login', [HomeController::class, 'superAdminLogin'])
    ->name('super-admin.login');
Route::post('/super-admin/login', [HomeController::class, 'authenticateSuperAdmin'])
    ->middleware('throttle:auth-login')
    ->name('super-admin.login.post');
Route::post('/super-admin/logout', [HomeController::class, 'logoutSuperAdmin'])
    ->name('super-admin.logout');

// Super Admin Panel (Platform Owner & Authorized Admin/Staff - Auth, Role, Active Status, Permission & Rate Limited)
Route::prefix('super-admin')->name('super-admin.')->middleware([EnsureSuperAdminAccess::class, 'throttle:admin-panel'])->group(function () {
    Route::get('/', [SuperAdminController::class, 'dashboard'])
        ->middleware(EnsureSuperAdminAccess::class.':view_dashboard')
        ->name('dashboard');

    Route::middleware(EnsureSuperAdminAccess::class.':manage_institutions')->group(function () {
        Route::get('/institutions', [SuperAdminController::class, 'institutions'])->name('institutions');
        Route::post('/institutions', [SuperAdminController::class, 'storeInstitution'])->name('institutions.store');
        Route::get('/institutions/{institution}', [SuperAdminController::class, 'showInstitution'])->name('institutions.show');
        Route::post('/institutions/{institution}/status', [SuperAdminController::class, 'updateStatus'])->name('institutions.status');
        Route::post('/institutions/{institution}/archive', [SuperAdminController::class, 'archiveInstitution'])->name('institutions.archive');
        Route::post('/institutions/{institution}/plan', [SuperAdminController::class, 'updatePlan'])->name('institutions.plan');
        Route::post('/institutions/{institution}/regenerate-access', [SuperAdminController::class, 'regeneratePortalAccess'])->name('institutions.regenerate-access');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':approve_institutions')->group(function () {
        Route::get('/approvals', [SuperAdminController::class, 'approvals'])->name('approvals');
        Route::post('/approvals/{institution}/verify', [SuperAdminController::class, 'verifyInstitutionApplication'])->name('approvals.verify');
        Route::post('/approvals/{institution}/approve', [SuperAdminController::class, 'approveInstitutionApplication'])->name('approvals.approve');
        Route::post('/approvals/{institution}/reject', [SuperAdminController::class, 'rejectInstitutionApplication'])->name('approvals.reject');
        Route::get('/approvals/{institution}/document', [SuperAdminController::class, 'downloadInstitutionDocument'])->name('approvals.document');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':global_search')->group(function () {
        Route::get('/search', [SuperAdminController::class, 'globalSearch'])->name('search');
        Route::get('/search/suggest', [SuperAdminController::class, 'globalSearchSuggest'])->name('search.suggest');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':inspect_portals')->group(function () {
        Route::get('/institutions/{institution}/impersonate', [SuperAdminController::class, 'impersonate'])->name('institutions.impersonate');
        Route::post('/institutions/{institution}/access', [SuperAdminController::class, 'enterInstitutionWithReason'])->name('institutions.access');
        Route::get('/enter-institution-panel', [SuperAdminController::class, 'enterInstitutionPanel'])->name('enter-institution-panel');
        Route::post('/portals/exit', [SuperAdminController::class, 'exitInstitutionPanel'])->name('portals.exit');
        Route::get('/portals', [SuperAdminController::class, 'portalInspector'])->name('portals');
        Route::get('/teachers/{teacher}/inspect', [SuperAdminController::class, 'inspectTeacher'])->name('teachers.inspect');
        Route::get('/students/{student}/inspect', [SuperAdminController::class, 'inspectStudent'])->name('students.inspect');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':special_institution_access')->group(function () {
        Route::post('/portals/sessions/{accessSession}/revoke', [SuperAdminController::class, 'revokeInstitutionAccessSession'])->name('portals.sessions.revoke');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':manage_subscriptions')->group(function () {
        Route::get('/subscriptions', [SuperAdminController::class, 'subscriptions'])->name('subscriptions');
        Route::post('/institutions/{institution}/student-app', [SuperAdminController::class, 'updateStudentAppAccess'])->name('institutions.student-app');
        Route::post('/students/{student}/subscription', [SuperAdminController::class, 'updateStudentSubscription'])->name('students.subscription');
        Route::post('/students/{student}/devices/reset', [SuperAdminController::class, 'resetStudentDevices'])->name('students.devices.reset');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':manage_finances')->group(function () {
        Route::get('/finance', [SuperAdminController::class, 'finance'])->name('finance');
        Route::get('/student-fees', [SuperAdminController::class, 'studentFees'])->name('student-fees');
        Route::post('/finance/transactions', [SuperAdminController::class, 'storeFinanceTransaction'])->name('finance.store');
        Route::post('/finance/transactions/{transaction}/verify', [SuperAdminController::class, 'verifyFinancePayment'])->name('finance.verify');
        Route::post('/finance/transactions/{transaction}/reject', [SuperAdminController::class, 'rejectFinancePayment'])->name('finance.reject');
        Route::post('/finance/transactions/{transaction}/refund', [SuperAdminController::class, 'refundFinancePayment'])->name('finance.refund');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':manage_notices')->group(function () {
        Route::get('/notices', [SuperAdminController::class, 'notices'])->name('notices');
        Route::post('/notices', [SuperAdminController::class, 'storeNotice'])->name('notices.store');
        Route::get('/notices/{notice}/report', [SuperAdminController::class, 'noticeReport'])->name('notices.report');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':manage_complaints')->group(function () {
        Route::get('/complaints', [SuperAdminController::class, 'complaints'])->name('complaints');
        Route::post('/complaints', [SuperAdminController::class, 'storeComplaint'])->name('complaints.store');
        Route::get('/complaints/{complaint}', [SuperAdminController::class, 'showComplaint'])->name('complaints.show');
        Route::post('/complaints/{complaint}/status', [SuperAdminController::class, 'updateComplaintStatus'])->name('complaints.status');
        Route::post('/complaints/{complaint}/resolve', [SuperAdminController::class, 'resolveComplaint'])->name('complaints.resolve');
        Route::post('/complaints/{complaint}/notes', [SuperAdminController::class, 'addComplaintNote'])->name('complaints.notes.store');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':view_monitoring')->group(function () {
        Route::get('/monitoring', [SuperAdminController::class, 'monitoring'])->name('monitoring');
        Route::get('/monitoring/export', [SuperAdminController::class, 'exportActivityLogs'])->name('monitoring.export');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':view_reports')->group(function () {
        Route::get('/reports', [SuperAdminController::class, 'reports'])->name('reports');
        Route::get('/reports/export/excel', [SuperAdminController::class, 'exportReportsExcel'])->name('reports.export.excel');
        Route::get('/reports/export/pdf', [SuperAdminController::class, 'exportReportsPdf'])->name('reports.export.pdf');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':manage_backups')->group(function () {
        Route::get('/backups', [SuperAdminController::class, 'backups'])->name('backups');
        Route::post('/backups', [SuperAdminController::class, 'storeBackup'])->name('backups.store');
        Route::post('/backups/schedule', [SuperAdminController::class, 'updateBackupSchedule'])->name('backups.schedule');
        Route::get('/backups/{backup}/download', [SuperAdminController::class, 'downloadBackup'])->name('backups.download');
        Route::post('/backups/{backup}/restore', [SuperAdminController::class, 'restoreBackup'])->name('backups.restore');
        Route::delete('/backups/{backup}', [SuperAdminController::class, 'destroyBackup'])->name('backups.destroy');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':manage_settings')->group(function () {
        Route::get('/settings', [SuperAdminController::class, 'systemSettings'])->name('settings');
        Route::post('/settings/global', [SuperAdminController::class, 'updateGlobalSettings'])->name('settings.global');
        Route::post('/settings/maintenance', [SuperAdminController::class, 'updateMaintenanceMode'])->name('settings.maintenance');
        Route::post('/settings/apps/{appVersion}', [SuperAdminController::class, 'updateAppVersion'])->name('settings.apps.update');
    });

    Route::middleware(EnsureSuperAdminAccess::class.':manage_admins')->group(function () {
        Route::get('/admins', [SuperAdminController::class, 'admins'])->name('admins');
        Route::post('/admins', [SuperAdminController::class, 'storeAdmin'])->name('admins.store');
        Route::post('/admins/{user}/update', [SuperAdminController::class, 'updateAdmin'])->name('admins.update');
        Route::post('/admins/{user}/toggle-status', [SuperAdminController::class, 'toggleAdminStatus'])->name('admins.toggle-status');
        Route::post('/admins/{user}/reset-password', [SuperAdminController::class, 'resetAdminPassword'])->name('admins.reset-password');
    });
});

// Institution Management Panel (School, College, University, Madrasah - Protected & Rate Limited)
Route::prefix('institution')->name('institution.')->middleware([SetInstitutionLocale::class, EnsureInstitutionPortalAccess::class, 'throttle:admin-panel'])->group(function () {
    Route::get('/locale/{locale}', [InstitutionLocaleController::class, 'switch'])
        ->whereIn('locale', InstitutionLocaleController::SUPPORTED_LOCALES)
        ->name('locale.switch');
    Route::get('/', [InstitutionDashboardController::class, 'index'])->name('dashboard');
    Route::get('/switch/{id}', [InstitutionController::class, 'switchTenant'])->name('switch');

    // শিক্ষার্থী, শ্রেণি ও শাখা ব্যবস্থাপনা (manage_students)
    Route::middleware('institution.permission:manage_students')->group(function () {
        Route::get('/classes', [InstitutionController::class, 'classes'])->name('classes');
        Route::post('/classes', [InstitutionController::class, 'storeClass'])->name('classes.store');
        Route::post('/classes/{id}/sections', [InstitutionController::class, 'storeSection'])->name('classes.sections.store');
        Route::post('/classes/{id}/archive', [InstitutionController::class, 'archiveClass'])->name('classes.archive');
        Route::delete('/classes/{id}', [InstitutionController::class, 'destroyClass'])->name('classes.destroy');
        Route::delete('/sections/{id}', [InstitutionController::class, 'destroySection'])->name('sections.destroy');
        Route::get('/students', [InstitutionController::class, 'students'])->name('students');
        Route::post('/students', [InstitutionController::class, 'storeStudent'])->name('students.store');
        Route::get('/students/{student}', [InstitutionController::class, 'showStudent'])->name('students.show');
        Route::put('/students/{student}', [InstitutionController::class, 'updateStudent'])->name('students.update');
        Route::post('/students/{student}/transfer', [InstitutionController::class, 'transferStudent'])->name('students.transfer');
        Route::post('/students/{student}/graduate', [InstitutionController::class, 'graduateStudent'])->name('students.graduate');
        Route::post('/students/{student}/send-report', [InstitutionController::class, 'sendStudentReport'])->name('students.send-report');
        Route::get('/students/{student}/report-history', [InstitutionController::class, 'getStudentReportHistory'])->name('students.report-history');
    });

    // শিক্ষক ও স্টাফ ব্যবস্থাপনা (manage_teachers)
    Route::middleware('institution.permission:manage_teachers')->group(function () {
        Route::get('/teachers', [InstitutionController::class, 'teachers'])->name('teachers');
        Route::post('/teachers', [InstitutionController::class, 'storeTeacher'])->name('teachers.store');
        Route::post('/teachers/{teacher}/status', [InstitutionController::class, 'updateTeacherStatus'])->name('teachers.status');
        Route::post('/teachers/{teacher}/transfer', [InstitutionController::class, 'transferTeacher'])->name('teachers.transfer');
        Route::delete('/teachers/{teacher}', [InstitutionController::class, 'destroyTeacher'])->name('teachers.destroy');
        Route::post('/teachers/{teacher}/send-report', [InstitutionController::class, 'sendTeacherReport'])->name('teachers.send-report');
        Route::get('/teachers/{teacher}/report-history', [InstitutionController::class, 'getTeacherReportHistory'])->name('teachers.report-history');
    });

    // দৈনিক হাজিরা (manage_attendance)
    Route::middleware('institution.permission:manage_attendance')->group(function () {
        Route::get('/attendance', [AttendanceController::class, 'filter'])->name('attendance');
        Route::post('/attendance', [AttendanceController::class, 'storeAttendance'])->name('attendance.store');
    });

    // ফি আদায় (manage_fees_accounts)
    Route::middleware('institution.permission:manage_fees_accounts')->group(function () {
        Route::get('/fees', [InstitutionController::class, 'fees'])->name('fees');
        Route::post('/fees', [InstitutionController::class, 'storeFee'])->name('fees.store');
        Route::post('/fees/{fee}/pay', [InstitutionController::class, 'markFeePaid'])->name('fees.pay');
    });

    // বিষয়, রুটিন, হোমওয়ার্ক, সিলেবাস ও অটো ঘন্টা (manage_exams_results)
    Route::middleware('institution.permission:manage_exams_results')->group(function () {
        Route::post('/subjects', [InstitutionController::class, 'storeSubject'])->name('subjects.store');
        Route::delete('/subjects/{subject}', [InstitutionController::class, 'destroySubject'])->name('subjects.destroy');
        Route::post('/exam-types', [InstitutionController::class, 'storeExamType'])->name('exam-types.store');
        Route::get('/routines', [InstitutionController::class, 'routines'])->name('routines');
        Route::post('/routines', [InstitutionController::class, 'storeRoutine'])->name('routines.store');
        Route::post('/routines/save-grid', [InstitutionController::class, 'saveRoutineGrid'])->name('routines.save-grid');
        Route::post('/routines/import-json', [InstitutionController::class, 'importRoutineJson'])->name('routines.import-json');
        Route::get('/routines/export-json', [InstitutionController::class, 'exportRoutineJson'])->name('routines.export-json');
        Route::delete('/routines/{routine}', [InstitutionController::class, 'destroyRoutine'])->name('routines.destroy');

        // হোমওয়ার্ক ও ডায়েরি
        Route::get('/homework-diary', [InstitutionController::class, 'homeworkDiary'])->name('homework-diary');
        Route::post('/homework-diary/homework', [InstitutionController::class, 'storeHomework'])->name('homework-diary.homework.store');
        Route::put('/homework-diary/homework/{homework}', [InstitutionController::class, 'updateHomework'])->name('homework-diary.homework.update');
        Route::post('/homework-diary/homework/{homework}/status', [InstitutionController::class, 'updateHomeworkStatus'])->name('homework-diary.homework.status');
        Route::delete('/homework-diary/homework/{homework}', [InstitutionController::class, 'destroyHomework'])->name('homework-diary.homework.destroy');
        Route::post('/homework-diary/diary', [InstitutionController::class, 'storeDiary'])->name('homework-diary.diary.store');
        Route::delete('/homework-diary/diary/{classReport}', [InstitutionController::class, 'destroyDiary'])->name('homework-diary.diary.destroy');

        // সিলেবাস অগ্রগতি (Syllabus Progress)
        Route::get('/syllabus-progress', [InstitutionController::class, 'syllabusProgress'])->name('syllabus-progress');

        // অটো ঘন্টা (Auto Bell)
        Route::get('/auto-bell', [InstitutionController::class, 'autoBell'])->name('auto-bell');
        Route::get('/auto-bell/schedule-cache', [InstitutionController::class, 'bellScheduleCacheJson'])->name('auto-bell.cache-json');
        Route::post('/auto-bell', [InstitutionController::class, 'storeBellSchedule'])->name('auto-bell.store');
        Route::post('/auto-bell/{bellSchedule}/toggle', [InstitutionController::class, 'toggleBellSchedule'])->name('auto-bell.toggle');
        Route::post('/auto-bell/preset', [InstitutionController::class, 'applyBellPreset'])->name('auto-bell.preset');
        Route::post('/auto-bell/import-routine', [InstitutionController::class, 'importBellFromRoutine'])->name('auto-bell.import-routine');
        Route::delete('/auto-bell/{bellSchedule}', [InstitutionController::class, 'destroyBellSchedule'])->name('auto-bell.destroy');
    });

    // নোটিশ ও পুশ নোটিফিকেশন (manage_calendar_notices)
    Route::middleware('institution.permission:manage_calendar_notices')->group(function () {
        Route::get('/notices', [InstitutionController::class, 'notices'])->name('notices');
        Route::post('/notices', [InstitutionController::class, 'storeNotice'])->name('notices.store');
        Route::put('/notices/{notice}', [InstitutionController::class, 'updateNotice'])->name('notices.update');
        Route::get('/push-notifications', [InstitutionController::class, 'pushNotifications'])->name('push-notifications');
        Route::post('/push-notifications/send', [InstitutionController::class, 'sendPushNotification'])->name('push-notifications.send');
        Route::post('/push-notifications/{campaign}/retry', [InstitutionController::class, 'retryPushCampaign'])->name('push-notifications.retry');
    });

    // অভিযোগ ও সাপোর্ট বক্স (Institution Complaint Box -> Super Admin)
    Route::get('/complaints', [InstitutionController::class, 'complaints'])->name('complaints');
    Route::post('/complaints', [InstitutionController::class, 'storeComplaint'])->name('complaints.store');

    // সেশনে সক্রিয় শিক্ষাবর্ষ পরিবর্তন (সকল অনুমোদিত স্টাফের জন্য)
    Route::get('/academic-years/switch/{id}', [InstitutionController::class, 'switchAcademicYear'])->name('academic-years.switch');

    // শিক্ষাবর্ষ, প্রমোশন, আইডি কার্ড, প্রশংসাপত্র ও আবাসিক (manage_students)
    Route::middleware('institution.permission:manage_students')->group(function () {
        Route::get('/academic-years', [InstitutionController::class, 'academicYears'])->name('academic-years');
        Route::post('/academic-years', [InstitutionController::class, 'storeAcademicYear'])->name('academic-years.store');
        Route::post('/academic-years/{year}/activate', [InstitutionController::class, 'activateAcademicYear'])->name('academic-years.activate');
        Route::post('/academic-years/{year}/archive', [InstitutionController::class, 'archiveAcademicYear'])->name('academic-years.archive');
        Route::delete('/academic-years/{year}', [InstitutionController::class, 'destroyAcademicYear'])->name('academic-years.destroy');
        Route::post('/academic-years/promote', [InstitutionController::class, 'promoteClass'])->name('academic-years.promote');
        Route::post('/academic-years/{year}/enroll-students', [InstitutionController::class, 'enrollStudentsInYear'])->name('academic-years.enroll');

    });

    // QR হাজিরা (manage_attendance)
    Route::middleware('institution.permission:manage_attendance')->group(function () {
        Route::get('/qr-attendance', [InstitutionController::class, 'qrAttendance'])->name('qr-attendance');
        Route::post('/qr-attendance/scan', [InstitutionController::class, 'qrAttendanceScan'])
            ->middleware('throttle:qr-scan')
            ->name('qr-attendance.scan');
        Route::get('/qr-attendance/print', [InstitutionController::class, 'qrAttendancePrint'])->name('qr-attendance.print');

    });

    // আইডি কার্ড (ID Card) — manage_students অথবা manage_teachers
    Route::middleware('institution.permission:manage_students,manage_teachers')->group(function () {
        Route::get('/id-cards', [InstitutionController::class, 'idCards'])->name('id-cards');
        Route::post('/id-cards/settings', [InstitutionController::class, 'saveIdCardSettings'])->name('id-cards.settings.save');
        Route::post('/id-cards/settings/reset', [InstitutionController::class, 'resetIdCardSettings'])->name('id-cards.settings.reset');
        Route::get('/id-cards/print', [InstitutionController::class, 'idCardsPrint'])->name('id-cards.print');

    });

    // পরীক্ষার সিট প্ল্যান ও রেজাল্ট ইঞ্জিন (manage_exams_results)
    Route::middleware('institution.permission:manage_exams_results')->group(function () {
        Route::get('/seat-plans', [InstitutionController::class, 'seatPlans'])->name('seat-plans');
        Route::post('/seat-plans', [InstitutionController::class, 'storeSeatPlan'])->name('seat-plans.store');
        Route::post('/seat-plans/{seatPlan}/regenerate', [InstitutionController::class, 'regenerateSeatPlan'])->name('seat-plans.regenerate');
        Route::post('/seat-plans/{seatPlan}/assign-seat', [InstitutionController::class, 'assignSeatPlanSeat'])->name('seat-plans.assign-seat');
        Route::delete('/seat-plans/{seatPlan}', [InstitutionController::class, 'destroySeatPlan'])->name('seat-plans.destroy');
        Route::delete('/seat-plans/allocations/{allocation}', [InstitutionController::class, 'destroySeatPlanAllocation'])->name('seat-plans.allocations.destroy');
        Route::get('/seat-plans/print', [InstitutionController::class, 'seatPlansPrint'])->name('seat-plans.print');
        Route::post('/seat-plans/rooms', [InstitutionController::class, 'storeExamRoom'])->name('seat-plans.rooms.store');
        Route::delete('/seat-plans/rooms/{examRoom}', [InstitutionController::class, 'destroyExamRoom'])->name('seat-plans.rooms.destroy');

        // রেজাল্ট ইঞ্জিন (Result Engine)
        Route::get('/result-engine', [InstitutionController::class, 'resultEngine'])->name('result-engine');
        Route::post('/result-engine/process', [InstitutionController::class, 'processResultEngine'])->name('result-engine.process');
        Route::post('/result-engine/bulk-marks', [InstitutionController::class, 'storeResultEngineBulkMarks'])->name('result-engine.bulk-marks');
        Route::post('/result-engine/publish', [InstitutionController::class, 'toggleResultEnginePublish'])->name('result-engine.publish');
        Route::get('/result-engine/print', [InstitutionController::class, 'printResultEngine'])->name('result-engine.print');
        Route::get('/result-engine/export-csv', [InstitutionController::class, 'exportResultEngineCsv'])->name('result-engine.export-csv');

    });

    // আবাসিক ব্যবস্থাপনা ও প্রশংসাপত্র (manage_students)
    Route::middleware('institution.permission:manage_students')->group(function () {
        Route::get('/hostel', [InstitutionController::class, 'hostel'])->name('hostel');
        Route::post('/hostel/toggle', [InstitutionController::class, 'toggleHostel'])->name('hostel.toggle');
        Route::post('/hostel/buildings', [InstitutionController::class, 'storeHostelBuilding'])->name('hostel.buildings.store');
        Route::delete('/hostel/buildings/{hostelBuilding}', [InstitutionController::class, 'destroyHostelBuilding'])->name('hostel.buildings.destroy');
        Route::post('/hostel/rooms', [InstitutionController::class, 'storeHostelRoom'])->name('hostel.rooms.store');
        Route::delete('/hostel/rooms/{hostelRoom}', [InstitutionController::class, 'destroyHostelRoom'])->name('hostel.rooms.destroy');
        Route::post('/hostel/allocations', [InstitutionController::class, 'storeHostelAllocation'])->name('hostel.allocations.store');
        Route::post('/hostel/allocations/{hostelAllocation}/vacate', [InstitutionController::class, 'vacateHostelAllocation'])->name('hostel.allocations.vacate');
        Route::post('/hostel/gate-passes', [InstitutionController::class, 'storeHostelGatePass'])->name('hostel.gate-passes.store');
        Route::post('/hostel/gate-passes/{hostelGatePass}/return', [InstitutionController::class, 'markHostelGatePassReturned'])->name('hostel.gate-passes.return');
        Route::post('/hostel/meal-logs', [InstitutionController::class, 'storeHostelMealLogs'])->name('hostel.meal-logs.store');
        Route::post('/hostel/generate-fees', [InstitutionController::class, 'generateHostelFees'])->name('hostel.generate-fees');
        Route::get('/hostel/print', [InstitutionController::class, 'printHostel'])->name('hostel.print');

        // প্রশংসাপত্র ও প্রত্যয়নপত্র (Testimonials & Certificates)
        Route::get('/testimonials', [InstitutionController::class, 'testimonials'])->name('testimonials');
        Route::post('/testimonials', [InstitutionController::class, 'storeTestimonial'])->name('testimonials.store');
        Route::post('/testimonials/{testimonial}/toggle-status', [InstitutionController::class, 'toggleTestimonialStatus'])->name('testimonials.toggle-status');
        Route::delete('/testimonials/{testimonial}', [InstitutionController::class, 'destroyTestimonial'])->name('testimonials.destroy');
        Route::get('/testimonials/{testimonial}/print', [InstitutionController::class, 'printTestimonial'])->name('testimonials.print');
        Route::get('/testimonials/print-bulk', [InstitutionController::class, 'printTestimonialsBulk'])->name('testimonials.print-bulk');

    });

    // শিক্ষক পে-রোল (manage_payroll)
    Route::middleware('institution.permission:manage_payroll')->group(function () {
        Route::get('/payroll', [InstitutionController::class, 'payroll'])->name('payroll');
        Route::post('/payroll/structures', [InstitutionController::class, 'storeTeacherSalaryStructure'])->name('payroll.structures.store');
        Route::post('/payroll/generate', [InstitutionController::class, 'generateMonthlyPayroll'])->name('payroll.generate');
        Route::post('/payroll/manual', [InstitutionController::class, 'storeManualPayroll'])->name('payroll.manual.store');
        Route::post('/payroll/{payroll}/pay', [InstitutionController::class, 'markPayrollPaid'])->name('payroll.pay');
        Route::post('/payroll/pay-all', [InstitutionController::class, 'payAllMonthlyPayroll'])->name('payroll.pay-all');
        Route::delete('/payroll/{payroll}', [InstitutionController::class, 'destroyPayroll'])->name('payroll.destroy');
        Route::get('/payroll/print', [InstitutionController::class, 'printPayroll'])->name('payroll.print');
        Route::get('/payroll/export-csv', [InstitutionController::class, 'exportPayrollCsv'])->name('payroll.export-csv');

    });

    // ফি ও অ্যাকাউন্টস (manage_fees_accounts)
    Route::middleware('institution.permission:manage_fees_accounts')->group(function () {
        Route::get('/fees-accounts', [InstitutionController::class, 'feesAccounts'])->name('fees-accounts');
        Route::get('/fees-accounts/class/{academicClass}', [InstitutionController::class, 'classAccounts'])->name('fees-accounts.class');
        Route::get('/fees-accounts/class/{academicClass}/print', [InstitutionController::class, 'printClassAccounts'])->name('fees-accounts.class.print');
        Route::get('/fees-accounts/class/{academicClass}/export-csv', [InstitutionController::class, 'exportClassAccountsCsv'])->name('fees-accounts.class.export-csv');
        Route::post('/fees-accounts/bulk-fees', [InstitutionController::class, 'storeBulkClassFees'])->name('fees-accounts.bulk-fees');
        Route::post('/fees-accounts/fees/{fee}/collect', [InstitutionController::class, 'collectFeeWithLedger'])->name('fees-accounts.fees.collect');
        Route::post('/fees-accounts/student-payment', [InstitutionController::class, 'collectStudentDirectPayment'])->name('fees-accounts.student-payment');
        Route::post('/fees-accounts/transactions', [InstitutionController::class, 'storeAccountTransaction'])->name('fees-accounts.transactions.store');
        Route::put('/fees-accounts/transactions/{transaction}', [InstitutionController::class, 'updateAccountTransaction'])->name('fees-accounts.transactions.update');
        Route::get('/fees-accounts/reports/summary', [InstitutionController::class, 'financialReportsSummary'])->name('fees-accounts.reports.summary');
        Route::delete('/fees-accounts/transactions/{transaction}', [InstitutionController::class, 'destroyAccountTransaction'])->name('fees-accounts.transactions.destroy');
        Route::post('/fees-accounts/heads', [InstitutionController::class, 'storeAccountHead'])->name('fees-accounts.heads.store');
        Route::delete('/fees-accounts/heads/{head}', [InstitutionController::class, 'destroyAccountHead'])->name('fees-accounts.heads.destroy');
        Route::get('/fees-accounts/print', [InstitutionController::class, 'printFeesAccounts'])->name('fees-accounts.print');
        Route::get('/fees-accounts/export-csv', [InstitutionController::class, 'exportAccountsLedgerCsv'])->name('fees-accounts.export-csv');

    });

    // ভর্তি ব্যবস্থাপনা (manage_admissions)
    Route::middleware('institution.permission:manage_admissions')->group(function () {
        Route::get('/admissions', [AdmissionController::class, 'index'])->name('admissions');
        Route::post('/admissions/sessions', [AdmissionController::class, 'storeSession'])->name('admissions.sessions.store');
        Route::post('/admissions/sessions/{admissionSession}/toggle', [AdmissionController::class, 'toggleSession'])->name('admissions.sessions.toggle');
        Route::delete('/admissions/sessions/{admissionSession}', [AdmissionController::class, 'destroySession'])->name('admissions.sessions.destroy');
        Route::post('/admissions/applications', [AdmissionController::class, 'storeApplication'])->name('admissions.applications.store');
        Route::post('/admissions/applications/{application}/verify', [AdmissionController::class, 'verifyApplication'])->name('admissions.applications.verify');
        Route::post('/admissions/applications/{application}/exam-result', [AdmissionController::class, 'storeExamResult'])->name('admissions.applications.exam-result');
        Route::post('/admissions/results/bulk', [AdmissionController::class, 'storeBulkExamResults'])->name('admissions.results.bulk');
        Route::post('/admissions/results/publish', [AdmissionController::class, 'publishMeritList'])->name('admissions.results.publish');
        Route::post('/admissions/applications/{application}/collect-fee', [AdmissionController::class, 'collectFee'])->name('admissions.applications.collect-fee');
        Route::post('/admissions/applications/{application}/confirm', [AdmissionController::class, 'confirmAdmission'])->name('admissions.applications.confirm');
        Route::post('/admissions/applications/{application}/cancel', [AdmissionController::class, 'cancelApplication'])->name('admissions.applications.cancel');
        Route::post('/admissions/applications/{application}/promote-waitlist', [AdmissionController::class, 'promoteFromWaitlist'])->name('admissions.applications.promote-waitlist');
        Route::post('/admissions/applications/{application}/refund', [AdmissionController::class, 'markRefundCompleted'])->name('admissions.applications.refund');
        Route::get('/admissions/print', [AdmissionController::class, 'print'])->name('admissions.print');

    });

    // শিক্ষক ও শিক্ষার্থী ছুটি ব্যবস্থাপনা (manage_leaves)
    Route::middleware('institution.permission:manage_leaves')->group(function () {
        Route::get('/teacher-leaves', [TeacherLeaveController::class, 'index'])->name('teacher-leaves');
        Route::post('/teacher-leaves', [TeacherLeaveController::class, 'store'])->name('teacher-leaves.store');
        Route::post('/teacher-leaves/{teacherLeave}/approve', [TeacherLeaveController::class, 'approve'])->name('teacher-leaves.approve');
        Route::post('/teacher-leaves/{teacherLeave}/reject', [TeacherLeaveController::class, 'reject'])->name('teacher-leaves.reject');
        Route::post('/teacher-leaves/{teacherLeave}/cancel', [TeacherLeaveController::class, 'cancel'])->name('teacher-leaves.cancel');
        Route::delete('/teacher-leaves/{teacherLeave}', [TeacherLeaveController::class, 'destroy'])->name('teacher-leaves.destroy');
        Route::get('/teacher-leaves/print', [TeacherLeaveController::class, 'print'])->name('teacher-leaves.print');

        // শিক্ষার্থী ছুটি ব্যবস্থাপনা (Student Leave Management)
        Route::get('/student-leaves', [StudentLeaveController::class, 'index'])->name('student-leaves');
        Route::post('/student-leaves', [StudentLeaveController::class, 'store'])->name('student-leaves.store');
        Route::post('/student-leaves/{studentLeave}/approve', [StudentLeaveController::class, 'approve'])->name('student-leaves.approve');
        Route::post('/student-leaves/{studentLeave}/reject', [StudentLeaveController::class, 'reject'])->name('student-leaves.reject');
        Route::post('/student-leaves/{studentLeave}/cancel', [StudentLeaveController::class, 'cancel'])->name('student-leaves.cancel');
        Route::delete('/student-leaves/{studentLeave}', [StudentLeaveController::class, 'destroy'])->name('student-leaves.destroy');
        Route::get('/student-leaves/print', [StudentLeaveController::class, 'print'])->name('student-leaves.print');

    });

    // গ্রন্থাগার ব্যবস্থাপনা (manage_library)
    Route::middleware('institution.permission:manage_library')->group(function () {
        Route::get('/library', [LibraryController::class, 'index'])->name('library');
        Route::post('/library/categories', [LibraryController::class, 'storeCategory'])->name('library.categories.store');
        Route::delete('/library/categories/{libraryCategory}', [LibraryController::class, 'destroyCategory'])->name('library.categories.destroy');
        Route::post('/library/books', [LibraryController::class, 'storeBook'])->name('library.books.store');
        Route::delete('/library/books/{libraryBook}', [LibraryController::class, 'destroyBook'])->name('library.books.destroy');
        Route::post('/library/issues', [LibraryController::class, 'issueBook'])->name('library.issues.store');
        Route::post('/library/issues/{libraryIssue}/return', [LibraryController::class, 'returnBook'])->name('library.issues.return');
        Route::post('/library/issues/{libraryIssue}/collect-fine', [LibraryController::class, 'collectFine'])->name('library.issues.collect-fine');
        Route::post('/library/issues/{libraryIssue}/waive-fine', [LibraryController::class, 'waiveFine'])->name('library.issues.waive-fine');
        Route::get('/library/print', [LibraryController::class, 'print'])->name('library.print');

    });

    // পরিবহন ব্যবস্থাপনা (manage_transport)
    Route::middleware('institution.permission:manage_transport')->group(function () {
        Route::get('/transport', [TransportController::class, 'index'])->name('transport');
        Route::post('/transport/vehicles', [TransportController::class, 'storeVehicle'])->name('transport.vehicles.store');
        Route::post('/transport/vehicles/{transportVehicle}/toggle', [TransportController::class, 'toggleVehicleStatus'])->name('transport.vehicles.toggle');
        Route::delete('/transport/vehicles/{transportVehicle}', [TransportController::class, 'destroyVehicle'])->name('transport.vehicles.destroy');
        Route::post('/transport/routes', [TransportController::class, 'storeRoute'])->name('transport.routes.store');
        Route::delete('/transport/routes/{transportRoute}', [TransportController::class, 'destroyRoute'])->name('transport.routes.destroy');
        Route::post('/transport/stops', [TransportController::class, 'storeStop'])->name('transport.stops.store');
        Route::delete('/transport/stops/{transportStop}', [TransportController::class, 'destroyStop'])->name('transport.stops.destroy');
        Route::post('/transport/allocations', [TransportController::class, 'storeAllocation'])->name('transport.allocations.store');
        Route::post('/transport/allocations/{transportAllocation}/vacate', [TransportController::class, 'vacateAllocation'])->name('transport.allocations.vacate');
        Route::post('/transport/fees/generate', [TransportController::class, 'generateMonthlyFees'])->name('transport.fees.generate');
        Route::post('/transport/fees/{fee}/collect', [TransportController::class, 'collectTransportFee'])->name('transport.fees.collect');
        Route::get('/transport/print', [TransportController::class, 'print'])->name('transport.print');

    });

    // ইনভেন্টরি ও স্টোর ব্যবস্থাপনা (manage_inventory)
    Route::middleware('institution.permission:manage_inventory')->group(function () {
        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory');
        Route::post('/inventory/items', [InventoryController::class, 'storeItem'])->name('inventory.items.store');
        Route::delete('/inventory/items/{inventoryItem}', [InventoryController::class, 'destroyItem'])->name('inventory.items.destroy');
        Route::post('/inventory/movements', [InventoryController::class, 'storeMovement'])->name('inventory.movements.store');
        Route::get('/inventory/print', [InventoryController::class, 'print'])->name('inventory.print');

    });

    // বার্ষিক শিক্ষাপঞ্জি (manage_calendar_notices)
    Route::middleware('institution.permission:manage_calendar_notices')->group(function () {
        Route::get('/calendar', [SchoolCalendarController::class, 'index'])->name('calendar');
        Route::post('/calendar', [SchoolCalendarController::class, 'store'])->name('calendar.store');
        Route::post('/calendar/load-bd-holidays', [SchoolCalendarController::class, 'loadBangladeshHolidays'])->name('calendar.load-bd-holidays');
        Route::post('/calendar/{calendarEvent}/publish-notice', [SchoolCalendarController::class, 'publishNotice'])->name('calendar.publish-notice');
        Route::post('/calendar/{calendarEvent}/archive', [SchoolCalendarController::class, 'archiveEvent'])->name('calendar.archive');
        Route::delete('/calendar/{calendarEvent}', [SchoolCalendarController::class, 'destroy'])->name('calendar.destroy');
        Route::get('/calendar/print', [SchoolCalendarController::class, 'print'])->name('calendar.print');

    });

    // নিরাপদ ডকুমেন্ট ভল্ট (manage_documents)
    Route::middleware('institution.permission:manage_documents')->group(function () {
        Route::get('/documents', [DocumentVaultController::class, 'index'])->name('documents');
        Route::post('/documents', [DocumentVaultController::class, 'store'])->name('documents.store');
        Route::get('/documents/{document}/download', [DocumentVaultController::class, 'download'])->name('documents.download');
        Route::post('/documents/{document}/verify', [DocumentVaultController::class, 'toggleVerify'])->name('documents.verify');
        Route::delete('/documents/{document}', [DocumentVaultController::class, 'destroy'])->name('documents.destroy');
        Route::get('/documents/print', [DocumentVaultController::class, 'print'])->name('documents.print');

    });

    // উন্নত রিপোর্ট কেন্দ্র (view_reports)
    Route::middleware('institution.permission:view_reports')->group(function () {
        Route::get('/reports', [InstitutionReportController::class, 'index'])->name('reports');
        Route::get('/reports/export/excel', [InstitutionReportController::class, 'exportExcel'])->name('reports.export.excel');
        Route::get('/reports/export/pdf', [InstitutionReportController::class, 'exportPdf'])->name('reports.export.pdf');

    });

    // রোল ও পারমিশন ব্যবস্থাপনা (manage_roles_permissions)
    Route::middleware('institution.permission:manage_roles_permissions')->group(function () {
        Route::get('/roles', [InstitutionRoleController::class, 'index'])->name('roles');
        Route::post('/roles', [InstitutionRoleController::class, 'storeRole'])->name('roles.store');
        Route::post('/roles/{institutionRole}/update', [InstitutionRoleController::class, 'updateRole'])->name('roles.update');
        Route::delete('/roles/{institutionRole}', [InstitutionRoleController::class, 'destroyRole'])->name('roles.destroy');
        Route::post('/roles/users', [InstitutionRoleController::class, 'storeStaffUser'])->name('roles.users.store');
        Route::post('/roles/users/{user}/assign', [InstitutionRoleController::class, 'assignUserRole'])->name('roles.users.assign');
    });

    // অফলাইন-ফার্স্ট সিঙ্ক ও কনফ্লিক্ট রেজোলিউশন (Offline-First Sync & Zero-Data-Loss Conflicts)
    Route::middleware('institution.permission:manage_attendance,manage_exams_results,manage_calendar_notices,manage_leaves')->group(function () {
        Route::get('/offline-sync/bundle', [InstitutionOfflineSyncController::class, 'bundle'])->name('offline-sync.bundle');
        Route::post('/offline-sync/push', [InstitutionOfflineSyncController::class, 'push'])->name('offline-sync.push');
        Route::get('/offline-sync/conflicts', [InstitutionOfflineSyncController::class, 'conflicts'])->name('offline-sync.conflicts');
        Route::post('/offline-sync/conflicts/{conflict}/resolve', [InstitutionOfflineSyncController::class, 'resolveConflict'])->name('offline-sync.conflicts.resolve');
    });
});
