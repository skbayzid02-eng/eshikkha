<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstitutionController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Middleware\EnsureInstitutionPortalAccess;
use App\Http\Middleware\EnsureSuperAdminAccess;
use Illuminate\Support\Facades\Route;

// Public Landing Page & Authentication (CSRF + HTTPS + Rate Limiting)
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/login', [HomeController::class, 'login'])->name('login');
Route::post('/login', [HomeController::class, 'authenticate'])
    ->middleware('throttle:auth-login')
    ->name('login.post');
Route::get('/manage/login/{token?}', [HomeController::class, 'institutionPortalLogin'])
    ->name('manage.login');
Route::post('/manage/login/{token?}', [HomeController::class, 'authenticateInstitutionPortal'])
    ->middleware('throttle:auth-login')
    ->name('manage.login.post');
Route::get('/logout', [HomeController::class, 'logout'])->name('logout');
Route::post('/logout', [HomeController::class, 'logout'])->name('logout.post');
Route::post('/register-institution', [HomeController::class, 'registerInstitution'])
    ->middleware('throttle:auth-register')
    ->name('register-institution');

// One-click quick demo switcher
Route::get('/quick-login/{role}/{institutionId?}', [HomeController::class, 'quickLogin'])
    ->middleware('throttle:admin-panel')
    ->name('quick-login');

// Super Admin Panel (Platform Owner - Strict Super Admin Only & Rate Limited)
Route::prefix('super-admin')->name('super-admin.')->middleware([EnsureSuperAdminAccess::class, 'throttle:admin-panel'])->group(function () {
    Route::get('/', [SuperAdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/institutions', [SuperAdminController::class, 'institutions'])->name('institutions');
    Route::post('/institutions', [SuperAdminController::class, 'storeInstitution'])->name('institutions.store');
    Route::get('/institutions/{institution}', [SuperAdminController::class, 'showInstitution'])->name('institutions.show');
    Route::post('/institutions/{institution}/status', [SuperAdminController::class, 'updateStatus'])->name('institutions.status');
    Route::post('/institutions/{institution}/plan', [SuperAdminController::class, 'updatePlan'])->name('institutions.plan');
    Route::post('/institutions/{institution}/student-app', [SuperAdminController::class, 'updateStudentAppAccess'])->name('institutions.student-app');
    Route::post('/institutions/{institution}/regenerate-access', [SuperAdminController::class, 'regeneratePortalAccess'])->name('institutions.regenerate-access');
    Route::get('/institutions/{institution}/impersonate', [SuperAdminController::class, 'impersonate'])->name('institutions.impersonate');
    Route::get('/enter-institution-panel', [SuperAdminController::class, 'enterInstitutionPanel'])->name('enter-institution-panel');
    Route::get('/portals', [SuperAdminController::class, 'portalInspector'])->name('portals');
    Route::get('/teachers/{teacher}/inspect', [SuperAdminController::class, 'inspectTeacher'])->name('teachers.inspect');
    Route::get('/students/{student}/inspect', [SuperAdminController::class, 'inspectStudent'])->name('students.inspect');
    Route::post('/students/{student}/subscription', [SuperAdminController::class, 'updateStudentSubscription'])->name('students.subscription');
    Route::post('/students/{student}/devices/reset', [SuperAdminController::class, 'resetStudentDevices'])->name('students.devices.reset');
    Route::get('/notices', [SuperAdminController::class, 'notices'])->name('notices');
    Route::post('/notices', [SuperAdminController::class, 'storeNotice'])->name('notices.store');
    Route::get('/subscriptions', [SuperAdminController::class, 'subscriptions'])->name('subscriptions');
});

// Institution Management Panel (School, College, University, Madrasah - Protected & Rate Limited)
Route::prefix('institution')->name('institution.')->middleware([EnsureInstitutionPortalAccess::class, 'throttle:admin-panel'])->group(function () {
    Route::get('/', [InstitutionController::class, 'dashboard'])->name('dashboard');
    Route::get('/switch/{id}', [InstitutionController::class, 'switchTenant'])->name('switch');
    Route::get('/classes', [InstitutionController::class, 'classes'])->name('classes');
    Route::post('/classes', [InstitutionController::class, 'storeClass'])->name('classes.store');
    Route::post('/classes/{id}/sections', [InstitutionController::class, 'storeSection'])->name('classes.sections.store');
    Route::delete('/classes/{id}', [InstitutionController::class, 'destroyClass'])->name('classes.destroy');
    Route::delete('/sections/{id}', [InstitutionController::class, 'destroySection'])->name('sections.destroy');
    Route::get('/students', [InstitutionController::class, 'students'])->name('students');
    Route::post('/students', [InstitutionController::class, 'storeStudent'])->name('students.store');
    Route::post('/students/{student}/send-report', [InstitutionController::class, 'sendStudentReport'])->name('students.send-report');
    Route::get('/students/{student}/report-history', [InstitutionController::class, 'getStudentReportHistory'])->name('students.report-history');
    Route::get('/teachers', [InstitutionController::class, 'teachers'])->name('teachers');
    Route::post('/teachers', [InstitutionController::class, 'storeTeacher'])->name('teachers.store');
    Route::post('/teachers/{teacher}/send-report', [InstitutionController::class, 'sendTeacherReport'])->name('teachers.send-report');
    Route::get('/teachers/{teacher}/report-history', [InstitutionController::class, 'getTeacherReportHistory'])->name('teachers.report-history');
    Route::get('/attendance', [AttendanceController::class, 'filter'])->name('attendance');
    Route::post('/attendance', [AttendanceController::class, 'storeAttendance'])->name('attendance.store');
    Route::get('/fees', [InstitutionController::class, 'fees'])->name('fees');
    Route::post('/fees', [InstitutionController::class, 'storeFee'])->name('fees.store');
    Route::post('/fees/{fee}/pay', [InstitutionController::class, 'markFeePaid'])->name('fees.pay');
    Route::get('/exams', [InstitutionController::class, 'exams'])->name('exams');
    Route::post('/exams', [InstitutionController::class, 'storeExam'])->name('exams.store');
    Route::post('/exams/results', [InstitutionController::class, 'storeExamResult'])->name('exams.results.store');
    Route::post('/exams/dynamic-marksheet', [InstitutionController::class, 'storeDynamicMarksheet'])->name('exams.dynamic-marksheet.store');
    Route::post('/exams/import-json', [InstitutionController::class, 'importResultsJson'])->name('exams.import-json');
    Route::get('/exams/export-json', [InstitutionController::class, 'exportResultsJson'])->name('exams.export-json');
    Route::get('/exams/students/{student}/marksheet', [InstitutionController::class, 'getStudentMarksheet'])->name('exams.student-marksheet');
    Route::post('/subjects', [InstitutionController::class, 'storeSubject'])->name('subjects.store');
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
    Route::post('/homework-diary/homework/{homework}/status', [InstitutionController::class, 'updateHomeworkStatus'])->name('homework-diary.homework.status');
    Route::delete('/homework-diary/homework/{homework}', [InstitutionController::class, 'destroyHomework'])->name('homework-diary.homework.destroy');
    Route::post('/homework-diary/diary', [InstitutionController::class, 'storeDiary'])->name('homework-diary.diary.store');
    Route::delete('/homework-diary/diary/{classReport}', [InstitutionController::class, 'destroyDiary'])->name('homework-diary.diary.destroy');

    // অটো ঘন্টা (Auto Bell)
    Route::get('/auto-bell', [InstitutionController::class, 'autoBell'])->name('auto-bell');
    Route::post('/auto-bell', [InstitutionController::class, 'storeBellSchedule'])->name('auto-bell.store');
    Route::post('/auto-bell/{bellSchedule}/toggle', [InstitutionController::class, 'toggleBellSchedule'])->name('auto-bell.toggle');
    Route::post('/auto-bell/preset', [InstitutionController::class, 'applyBellPreset'])->name('auto-bell.preset');
    Route::post('/auto-bell/import-routine', [InstitutionController::class, 'importBellFromRoutine'])->name('auto-bell.import-routine');
    Route::delete('/auto-bell/{bellSchedule}', [InstitutionController::class, 'destroyBellSchedule'])->name('auto-bell.destroy');
    Route::get('/notices', [InstitutionController::class, 'notices'])->name('notices');
    Route::post('/notices', [InstitutionController::class, 'storeNotice'])->name('notices.store');
    Route::get('/push-notifications', [InstitutionController::class, 'pushNotifications'])->name('push-notifications');
    Route::post('/push-notifications/send', [InstitutionController::class, 'sendPushNotification'])->name('push-notifications.send');
    Route::get('/academic-years', [InstitutionController::class, 'academicYears'])->name('academic-years');
    Route::post('/academic-years', [InstitutionController::class, 'storeAcademicYear'])->name('academic-years.store');
    Route::get('/academic-years/switch/{id}', [InstitutionController::class, 'switchAcademicYear'])->name('academic-years.switch');
    Route::post('/academic-years/{year}/activate', [InstitutionController::class, 'activateAcademicYear'])->name('academic-years.activate');
    Route::post('/academic-years/{year}/archive', [InstitutionController::class, 'archiveAcademicYear'])->name('academic-years.archive');
    Route::delete('/academic-years/{year}', [InstitutionController::class, 'destroyAcademicYear'])->name('academic-years.destroy');
    Route::post('/academic-years/promote', [InstitutionController::class, 'promoteClass'])->name('academic-years.promote');
    Route::post('/academic-years/{year}/enroll-students', [InstitutionController::class, 'enrollStudentsInYear'])->name('academic-years.enroll');

    // QR হাজিরা
    Route::get('/qr-attendance', [InstitutionController::class, 'qrAttendance'])->name('qr-attendance');
    Route::post('/qr-attendance/scan', [InstitutionController::class, 'qrAttendanceScan'])
        ->middleware('throttle:qr-scan')
        ->name('qr-attendance.scan');
    Route::get('/qr-attendance/print', [InstitutionController::class, 'qrAttendancePrint'])->name('qr-attendance.print');

    // আইডি কার্ড (ID Card)
    Route::get('/id-cards', [InstitutionController::class, 'idCards'])->name('id-cards');
    Route::get('/id-cards/print', [InstitutionController::class, 'idCardsPrint'])->name('id-cards.print');

    // পরীক্ষার সিট প্ল্যান (Seat Plan)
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

    // আবাসিক ব্যবস্থাপনা (Hostel / Residential Management)
    Route::get('/hostel', [InstitutionController::class, 'hostel'])->name('hostel');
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

    // শিক্ষক পে-রোল (Teacher Payroll)
    Route::get('/payroll', [InstitutionController::class, 'payroll'])->name('payroll');
    Route::post('/payroll/structures', [InstitutionController::class, 'storeTeacherSalaryStructure'])->name('payroll.structures.store');
    Route::post('/payroll/generate', [InstitutionController::class, 'generateMonthlyPayroll'])->name('payroll.generate');
    Route::post('/payroll/manual', [InstitutionController::class, 'storeManualPayroll'])->name('payroll.manual.store');
    Route::post('/payroll/{payroll}/pay', [InstitutionController::class, 'markPayrollPaid'])->name('payroll.pay');
    Route::post('/payroll/pay-all', [InstitutionController::class, 'payAllMonthlyPayroll'])->name('payroll.pay-all');
    Route::delete('/payroll/{payroll}', [InstitutionController::class, 'destroyPayroll'])->name('payroll.destroy');
    Route::get('/payroll/print', [InstitutionController::class, 'printPayroll'])->name('payroll.print');
    Route::get('/payroll/export-csv', [InstitutionController::class, 'exportPayrollCsv'])->name('payroll.export-csv');

    // ফি ও অ্যাকাউন্টস (Fees & Accounts Ledger)
    Route::get('/fees-accounts', [InstitutionController::class, 'feesAccounts'])->name('fees-accounts');
    Route::post('/fees-accounts/bulk-fees', [InstitutionController::class, 'storeBulkClassFees'])->name('fees-accounts.bulk-fees');
    Route::post('/fees-accounts/fees/{fee}/collect', [InstitutionController::class, 'collectFeeWithLedger'])->name('fees-accounts.fees.collect');
    Route::post('/fees-accounts/transactions', [InstitutionController::class, 'storeAccountTransaction'])->name('fees-accounts.transactions.store');
    Route::delete('/fees-accounts/transactions/{transaction}', [InstitutionController::class, 'destroyAccountTransaction'])->name('fees-accounts.transactions.destroy');
    Route::post('/fees-accounts/heads', [InstitutionController::class, 'storeAccountHead'])->name('fees-accounts.heads.store');
    Route::delete('/fees-accounts/heads/{head}', [InstitutionController::class, 'destroyAccountHead'])->name('fees-accounts.heads.destroy');
    Route::get('/fees-accounts/print', [InstitutionController::class, 'printFeesAccounts'])->name('fees-accounts.print');
    Route::get('/fees-accounts/export-csv', [InstitutionController::class, 'exportAccountsLedgerCsv'])->name('fees-accounts.export-csv');
});
