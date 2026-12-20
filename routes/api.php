<?php

use App\Http\Controllers\Api\V1\Admin\Academic\AcademicGroupController;
use App\Http\Controllers\Api\V1\Admin\Academic\AcademicSessionController;
use App\Http\Controllers\Api\V1\Admin\Academic\CalendarController;
use App\Http\Controllers\Api\V1\Admin\Academic\CalendarEventController;
use App\Http\Controllers\Api\V1\Admin\Academic\ClassroomController;
use App\Http\Controllers\Api\V1\Admin\Academic\ClassSubjectController;
use App\Http\Controllers\Api\V1\Admin\Academic\ClassTeacherController;
use App\Http\Controllers\Api\V1\Admin\Academic\DepartmentController;
use App\Http\Controllers\Api\V1\Admin\Academic\HolidayController;
use App\Http\Controllers\Api\V1\Admin\Academic\PeriodController;
use App\Http\Controllers\Api\V1\Admin\Academic\SchoolClassController;
use App\Http\Controllers\Api\V1\Admin\Academic\SectionController;
use App\Http\Controllers\Api\V1\Admin\Academic\ShiftController;
use App\Http\Controllers\Api\V1\Admin\Academic\SubjectController;
use App\Http\Controllers\Api\V1\Admin\Academic\SyllabusController;
use App\Http\Controllers\Api\V1\Admin\Academic\SyllabusDocumentController;
use App\Http\Controllers\Api\V1\Admin\Academic\TeacherSubjectController;
use App\Http\Controllers\Api\V1\Admin\ActivityLogController;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Controllers\Api\V1\Admin\Attendance\StudentAttendanceController;
use App\Http\Controllers\Api\V1\Admin\Attendance\TeacherAttendanceController as AdminTeacherAttendanceController;
use App\Http\Controllers\Api\V1\Admin\Communication\EmailComposeController;
use App\Http\Controllers\Api\V1\Admin\Communication\EmailLogController;
use App\Http\Controllers\Api\V1\Admin\Communication\FailedJobController;
use App\Http\Controllers\Api\V1\Admin\Communication\NoticeController;
use App\Http\Controllers\Api\V1\Admin\Communication\NoticeDocumentController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\Guardians\GuardianController;
use App\Http\Controllers\Api\V1\Admin\InstitutionBrandingController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\Routine\CancellationController;
use App\Http\Controllers\Api\V1\Admin\Routine\RoutineController;
use App\Http\Controllers\Api\V1\Admin\Routine\SubstitutionController;
use App\Http\Controllers\Api\V1\Admin\SettingController;
use App\Http\Controllers\Api\V1\Admin\Students\AdmissionApplicationController;
use App\Http\Controllers\Api\V1\Admin\Students\AdmissionDocumentController;
use App\Http\Controllers\Api\V1\Admin\Students\StudentController;
use App\Http\Controllers\Api\V1\Admin\Students\StudentDocumentController;
use App\Http\Controllers\Api\V1\Admin\Students\StudentPromotionController;
use App\Http\Controllers\Api\V1\Admin\Teachers\LeaveApplicationController;
use App\Http\Controllers\Api\V1\Admin\Teachers\TeacherController;
use App\Http\Controllers\Api\V1\Admin\Teachers\TeacherDocumentController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\ParentPanel\ChildController as ParentChildController;
use App\Http\Controllers\Api\V1\ParentPanel\DashboardController as ParentDashboardController;
use App\Http\Controllers\Api\V1\ParentPanel\NoticeController as ParentNoticeController;
use App\Http\Controllers\Api\V1\Teacher\AssignmentController as TeacherAssignmentController;
use App\Http\Controllers\Api\V1\Teacher\AttendanceController as TeacherAttendanceController;
use App\Http\Controllers\Api\V1\Teacher\DashboardController as TeacherDashboardController;
use App\Http\Controllers\Api\V1\Teacher\LeaveController as TeacherLeaveController;
use App\Http\Controllers\Api\V1\Teacher\NoticeController as TeacherNoticeController;
use App\Http\Controllers\Api\V1\Teacher\ProfileController as TeacherProfileController;
use App\Http\Controllers\Api\V1\Teacher\RoutineController as TeacherRoutineController;
use App\Http\Controllers\Api\V1\Teacher\StudentController as TeacherStudentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 routes (prefix /api/v1)
|--------------------------------------------------------------------------
|
| Contract: docs/api-spec.md. Every non-public route must carry auth:sanctum
| and either a panel guard or a permission (enforced by tests/Feature/RouteGuardTest).
|
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {

    // Auth (public part)
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset')->name('forgot-password');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset')->name('reset-password');

    });

    // Auth (any signed-in, active user)
    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->prefix('auth')->name('auth.')->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('logout-all', [AuthController::class, 'logoutAll'])->name('logout-all');
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::match(['put', 'post'], 'profile', [AuthController::class, 'updateProfile'])->name('profile');
        Route::put('password', [AuthController::class, 'changePassword'])->name('password');
    });

    // Admin panel
    Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('dashboard/summary', [DashboardController::class, 'summary'])->middleware('can:dashboard.overview.read')->name('dashboard.summary');

        // Administrators
        Route::get('admins', [AdminController::class, 'index'])->middleware('can:admins.accounts.read')->name('admins.index');
        Route::post('admins', [AdminController::class, 'store'])->middleware('can:admins.accounts.create')->name('admins.store');
        Route::get('admins/{admin}', [AdminController::class, 'show'])->middleware('can:admins.accounts.read')->name('admins.show');
        Route::match(['put', 'patch'], 'admins/{admin}', [AdminController::class, 'update'])->middleware('can:admins.accounts.update')->name('admins.update');
        Route::put('admins/{admin}/status', [AdminController::class, 'status'])->middleware('can:admins.accounts.update')->name('admins.status');
        Route::delete('admins/{admin}', [AdminController::class, 'destroy'])->middleware('can:admins.accounts.delete')->name('admins.destroy');

        // Roles & permissions
        Route::get('permissions/catalog', [RoleController::class, 'catalog'])->middleware('can:admins.roles.read')->name('permissions.catalog');
        Route::get('options/roles', [RoleController::class, 'options'])->middleware('can:admins.accounts.read')->name('options.roles');
        Route::get('roles', [RoleController::class, 'index'])->middleware('can:admins.roles.read')->name('roles.index');
        Route::post('roles', [RoleController::class, 'store'])->middleware('can:admins.roles.create')->name('roles.store');
        Route::get('roles/{role}', [RoleController::class, 'show'])->middleware('can:admins.roles.read')->name('roles.show');
        Route::match(['put', 'patch'], 'roles/{role}', [RoleController::class, 'update'])->middleware('can:admins.roles.update')->name('roles.update');
        Route::put('roles/{role}/permissions', [RoleController::class, 'syncPermissions'])->middleware('can:admins.roles.update')->name('roles.permissions');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('can:admins.roles.delete')->name('roles.destroy');

        // Settings
        Route::post('settings/institution/{asset}', [InstitutionBrandingController::class, 'update'])->whereIn('asset', ['logo', 'favicon'])->middleware('can:settings.general.update')->name('settings.branding.update');
        Route::delete('settings/institution/{asset}', [InstitutionBrandingController::class, 'destroy'])->whereIn('asset', ['logo', 'favicon'])->middleware('can:settings.general.update')->name('settings.branding.destroy');
        Route::get('settings/{group}', [SettingController::class, 'show'])->middleware('can:settings.general.read')->name('settings.show');
        Route::put('settings/{group}', [SettingController::class, 'update'])->middleware('can:settings.general.update')->name('settings.update');

        /*
         * CRUD routes for the setup lists that share CatalogController. `$permission` is "module.submodule";
         * `except` drops verbs a list does not have (e.g. cancellations cannot be edited).
         */
        $catalog = function (string $uri, string $controller, string $permission, bool $options = true, array $except = []): void {
            if ($options) {
                Route::get("options/$uri", [$controller, 'options'])->middleware("can:$permission.read")->name("options.$uri");
            }

            Route::get($uri, [$controller, 'index'])->middleware("can:$permission.read")->name("$uri.index");
            Route::post($uri, [$controller, 'store'])->middleware("can:$permission.create")->name("$uri.store");
            Route::get("$uri/{id}", [$controller, 'show'])->whereNumber('id')->middleware("can:$permission.read")->name("$uri.show");

            if (! in_array('update', $except, true)) {
                Route::match(['put', 'patch'], "$uri/{id}", [$controller, 'update'])->whereNumber('id')->middleware("can:$permission.update")->name("$uri.update");
            }

            Route::delete("$uri/{id}", [$controller, 'destroy'])->whereNumber('id')->middleware("can:$permission.delete")->name("$uri.destroy");
        };

        // Academic management
        $catalog('academic-sessions', AcademicSessionController::class, 'academic.sessions');
        Route::post('academic-sessions/{id}/make-current', [AcademicSessionController::class, 'makeCurrent'])->whereNumber('id')->middleware('can:academic.sessions.update')->name('academic-sessions.make-current');
        $catalog('shifts', ShiftController::class, 'academic.shifts');
        $catalog('departments', DepartmentController::class, 'academic.departments');
        $catalog('academic-groups', AcademicGroupController::class, 'academic.groups');
        $catalog('classes', SchoolClassController::class, 'academic.classes');
        $catalog('sections', SectionController::class, 'academic.sections');
        $catalog('classrooms', ClassroomController::class, 'academic.classrooms');
        $catalog('subjects', SubjectController::class, 'academic.subjects');
        $catalog('class-subjects', ClassSubjectController::class, 'academic.class_subjects');
        $catalog('class-teachers', ClassTeacherController::class, 'academic.assignments', false);
        $catalog('teacher-subject-assignments', TeacherSubjectController::class, 'academic.assignments', false);
        $catalog('periods', PeriodController::class, 'academic.periods');
        $catalog('holidays', HolidayController::class, 'academic.calendar', false);
        $catalog('calendar-events', CalendarEventController::class, 'academic.calendar', false);
        Route::get('calendar', [CalendarController::class, 'index'])->middleware('can:academic.calendar.read')->name('calendar.index');
        $catalog('syllabi', SyllabusController::class, 'academic.syllabi', false);
        Route::post('syllabi/{id}/documents', [SyllabusDocumentController::class, 'store'])->whereNumber('id')->middleware('can:academic.syllabi.update')->name('syllabi.documents.store');
        Route::delete('syllabi/{id}/documents/{document}', [SyllabusDocumentController::class, 'destroy'])->whereNumber(['id', 'document'])->middleware('can:academic.syllabi.update')->name('syllabi.documents.destroy');
        Route::get('syllabi/{id}/documents/{document}/download', [SyllabusDocumentController::class, 'download'])->whereNumber(['id', 'document'])->middleware('can:academic.syllabi.read')->name('syllabi.documents.download');

        // Teachers
        Route::get('options/teachers', [TeacherController::class, 'options'])->middleware('can:teachers.profiles.read')->name('options.teachers');
        Route::get('teachers', [TeacherController::class, 'index'])->middleware('can:teachers.profiles.read')->name('teachers.index');
        Route::post('teachers', [TeacherController::class, 'store'])->middleware('can:teachers.profiles.create')->name('teachers.store');
        Route::get('teachers/{id}', [TeacherController::class, 'show'])->whereNumber('id')->middleware('can:teachers.profiles.read')->name('teachers.show');
        Route::match(['put', 'patch'], 'teachers/{id}', [TeacherController::class, 'update'])->whereNumber('id')->middleware('can:teachers.profiles.update')->name('teachers.update');
        Route::delete('teachers/{id}', [TeacherController::class, 'destroy'])->whereNumber('id')->middleware('can:teachers.profiles.delete')->name('teachers.destroy');
        Route::post('teachers/{id}/photo', [TeacherController::class, 'photo'])->whereNumber('id')->middleware('can:teachers.profiles.update')->name('teachers.photo');
        Route::delete('teachers/{id}/photo', [TeacherController::class, 'destroyPhoto'])->whereNumber('id')->middleware('can:teachers.profiles.update')->name('teachers.photo.destroy');
        Route::post('teachers/{id}/reset-password', [TeacherController::class, 'resetPassword'])->whereNumber('id')->middleware('can:teachers.profiles.update')->name('teachers.reset-password');
        Route::get('teachers/{id}/routine', [TeacherController::class, 'routine'])->whereNumber('id')->middleware('can:routines.schedule.read')->name('teachers.routine');
        Route::post('teachers/{id}/documents', [TeacherDocumentController::class, 'store'])->whereNumber('id')->middleware('can:teachers.profiles.update')->name('teachers.documents.store');
        Route::delete('teachers/{id}/documents/{document}', [TeacherDocumentController::class, 'destroy'])->whereNumber(['id', 'document'])->middleware('can:teachers.profiles.update')->name('teachers.documents.destroy');
        Route::get('teachers/{id}/documents/{document}/download', [TeacherDocumentController::class, 'download'])->whereNumber(['id', 'document'])->middleware('can:teachers.profiles.read')->name('teachers.documents.download');

        Route::get('leave-applications', [LeaveApplicationController::class, 'index'])->middleware('can:teachers.leaves.read')->name('leave-applications.index');
        Route::get('leave-applications/{id}', [LeaveApplicationController::class, 'show'])->whereNumber('id')->middleware('can:teachers.leaves.read')->name('leave-applications.show');
        Route::post('leave-applications/{id}/approve', [LeaveApplicationController::class, 'approve'])->whereNumber('id')->middleware('can:teachers.leaves.update')->name('leave-applications.approve');
        Route::post('leave-applications/{id}/reject', [LeaveApplicationController::class, 'reject'])->whereNumber('id')->middleware('can:teachers.leaves.update')->name('leave-applications.reject');

        // Routine
        Route::get('routines', [RoutineController::class, 'index'])->middleware('can:routines.schedule.read')->name('routines.index');
        Route::post('routines', [RoutineController::class, 'store'])->middleware('can:routines.schedule.create')->name('routines.store');
        Route::post('routines/check-conflicts', [RoutineController::class, 'checkConflicts'])->middleware('can:routines.schedule.create')->name('routines.check-conflicts');
        Route::match(['put', 'patch'], 'routines/{id}', [RoutineController::class, 'update'])->whereNumber('id')->middleware('can:routines.schedule.update')->name('routines.update');
        Route::delete('routines/{id}', [RoutineController::class, 'destroy'])->whereNumber('id')->middleware('can:routines.schedule.delete')->name('routines.destroy');
        $catalog('routine-substitutions', SubstitutionController::class, 'routines.substitutions', false);
        $catalog('routine-cancellations', CancellationController::class, 'routines.cancellations', false, ['update']);

        // Students & admissions
        Route::get('admission-applications', [AdmissionApplicationController::class, 'index'])->middleware('can:students.admissions.read')->name('admission-applications.index');
        Route::post('admission-applications', [AdmissionApplicationController::class, 'store'])->middleware('can:students.admissions.create')->name('admission-applications.store');
        Route::get('admission-applications/{id}', [AdmissionApplicationController::class, 'show'])->whereNumber('id')->middleware('can:students.admissions.read')->name('admission-applications.show');
        Route::match(['put', 'patch'], 'admission-applications/{id}', [AdmissionApplicationController::class, 'update'])->whereNumber('id')->middleware('can:students.admissions.update')->name('admission-applications.update');
        Route::delete('admission-applications/{id}', [AdmissionApplicationController::class, 'destroy'])->whereNumber('id')->middleware('can:students.admissions.delete')->name('admission-applications.destroy');
        Route::post('admission-applications/{id}/review', [AdmissionApplicationController::class, 'review'])->whereNumber('id')->middleware('can:students.admissions.update')->name('admission-applications.review');
        Route::post('admission-applications/{id}/approve', [AdmissionApplicationController::class, 'approve'])->whereNumber('id')->middleware('can:students.admissions.update')->name('admission-applications.approve');
        Route::post('admission-applications/{id}/reject', [AdmissionApplicationController::class, 'reject'])->whereNumber('id')->middleware('can:students.admissions.update')->name('admission-applications.reject');
        Route::post('admission-applications/{id}/documents', [AdmissionDocumentController::class, 'store'])->whereNumber('id')->middleware('can:students.admissions.update')->name('admission-applications.documents.store');
        Route::delete('admission-applications/{id}/documents/{document}', [AdmissionDocumentController::class, 'destroy'])->whereNumber(['id', 'document'])->middleware('can:students.admissions.update')->name('admission-applications.documents.destroy');
        Route::get('admission-applications/{id}/documents/{document}/download', [AdmissionDocumentController::class, 'download'])->whereNumber(['id', 'document'])->middleware('can:students.admissions.read')->name('admission-applications.documents.download');

        Route::get('options/students', [StudentController::class, 'options'])->middleware('can:students.profiles.read')->name('options.students');
        Route::get('students/promotion/preview', [StudentPromotionController::class, 'preview'])->middleware('can:students.promotions.read')->name('students.promotion.preview');
        Route::post('students/promotion', [StudentPromotionController::class, 'promote'])->middleware('can:students.promotions.create')->name('students.promotion.store');
        Route::get('students', [StudentController::class, 'index'])->middleware('can:students.profiles.read')->name('students.index');
        Route::post('students', [StudentController::class, 'store'])->middleware('can:students.profiles.create')->name('students.store');
        Route::get('students/{id}', [StudentController::class, 'show'])->whereNumber('id')->middleware('can:students.profiles.read')->name('students.show');
        Route::match(['put', 'patch'], 'students/{id}', [StudentController::class, 'update'])->whereNumber('id')->middleware('can:students.profiles.update')->name('students.update');
        Route::delete('students/{id}', [StudentController::class, 'destroy'])->whereNumber('id')->middleware('can:students.profiles.delete')->name('students.destroy');
        Route::post('students/{id}/photo', [StudentController::class, 'photo'])->whereNumber('id')->middleware('can:students.profiles.update')->name('students.photo');
        Route::put('students/{id}/status', [StudentController::class, 'status'])->whereNumber('id')->middleware('can:students.profiles.update')->name('students.status');
        Route::put('students/{id}/placement', [StudentController::class, 'placement'])->whereNumber('id')->middleware('can:students.profiles.update')->name('students.placement');
        Route::put('students/{id}/subjects', [StudentController::class, 'subjects'])->whereNumber('id')->middleware('can:students.profiles.update')->name('students.subjects');
        Route::post('students/{id}/transfer', [StudentController::class, 'transfer'])->whereNumber('id')->middleware('can:students.profiles.update')->name('students.transfer');
        Route::post('students/{id}/account', [StudentController::class, 'account'])->whereNumber('id')->middleware('can:students.profiles.update')->name('students.account');
        Route::post('students/{id}/reset-password', [StudentController::class, 'resetPassword'])->whereNumber('id')->middleware('can:students.profiles.update')->name('students.reset-password');
        Route::post('students/{id}/documents', [StudentDocumentController::class, 'store'])->whereNumber('id')->middleware('can:students.profiles.update')->name('students.documents.store');
        Route::delete('students/{id}/documents/{document}', [StudentDocumentController::class, 'destroy'])->whereNumber(['id', 'document'])->middleware('can:students.profiles.update')->name('students.documents.destroy');
        Route::get('students/{id}/documents/{document}/download', [StudentDocumentController::class, 'download'])->whereNumber(['id', 'document'])->middleware('can:students.profiles.read')->name('students.documents.download');

        // Guardians
        Route::get('guardians', [GuardianController::class, 'index'])->middleware('can:guardians.profiles.read')->name('guardians.index');
        Route::post('guardians', [GuardianController::class, 'store'])->middleware('can:guardians.profiles.create')->name('guardians.store');
        Route::get('guardians/{id}', [GuardianController::class, 'show'])->whereNumber('id')->middleware('can:guardians.profiles.read')->name('guardians.show');
        Route::match(['put', 'patch'], 'guardians/{id}', [GuardianController::class, 'update'])->whereNumber('id')->middleware('can:guardians.profiles.update')->name('guardians.update');
        Route::delete('guardians/{id}', [GuardianController::class, 'destroy'])->whereNumber('id')->middleware('can:guardians.profiles.delete')->name('guardians.destroy');
        Route::post('guardians/{id}/account', [GuardianController::class, 'account'])->whereNumber('id')->middleware('can:guardians.profiles.update')->name('guardians.account');
        Route::post('guardians/{id}/reset-password', [GuardianController::class, 'resetPassword'])->whereNumber('id')->middleware('can:guardians.profiles.update')->name('guardians.reset-password');
        Route::post('guardians/{id}/students', [GuardianController::class, 'link'])->whereNumber('id')->middleware('can:guardians.profiles.update')->name('guardians.link');
        Route::delete('guardians/{id}/students/{student}', [GuardianController::class, 'unlink'])->whereNumber(['id', 'student'])->middleware('can:guardians.profiles.update')->name('guardians.unlink');

        // Attendance
        Route::get('attendance/students/sheet', [StudentAttendanceController::class, 'sheet'])->middleware('can:attendance.students.read')->name('attendance.students.sheet');
        Route::post('attendance/students', [StudentAttendanceController::class, 'store'])->middleware('can:attendance.students.create')->name('attendance.students.store');
        Route::get('attendance/students/monthly', [StudentAttendanceController::class, 'monthly'])->middleware('can:attendance.students.read')->name('attendance.students.monthly');
        Route::post('attendance/students/monthly/email', [StudentAttendanceController::class, 'emailMonthly'])->middleware('can:attendance.students.create')->name('attendance.students.monthly-email');
        Route::get('attendance/students/records/{id}', [StudentAttendanceController::class, 'show'])->whereNumber('id')->middleware('can:attendance.students.read')->name('attendance.students.show');
        Route::put('attendance/students/records/{id}', [StudentAttendanceController::class, 'correct'])->whereNumber('id')->middleware('can:attendance.students.update')->name('attendance.students.correct');
        Route::get('attendance/teachers/sheet', [AdminTeacherAttendanceController::class, 'sheet'])->middleware('can:attendance.teachers.read')->name('attendance.teachers.sheet');
        Route::post('attendance/teachers', [AdminTeacherAttendanceController::class, 'store'])->middleware('can:attendance.teachers.create')->name('attendance.teachers.store');
        Route::get('attendance/teachers/monthly', [AdminTeacherAttendanceController::class, 'monthly'])->middleware('can:attendance.teachers.read')->name('attendance.teachers.monthly');

        // Notices & e-mail
        $catalog('notices', NoticeController::class, 'communication.notices', false);
        Route::post('notices/{id}/publish', [NoticeController::class, 'publish'])->whereNumber('id')->middleware('can:communication.notices.update')->name('notices.publish');
        Route::post('notices/{id}/unpublish', [NoticeController::class, 'unpublish'])->whereNumber('id')->middleware('can:communication.notices.update')->name('notices.unpublish');
        Route::post('notices/{id}/documents', [NoticeDocumentController::class, 'store'])->whereNumber('id')->middleware('can:communication.notices.update')->name('notices.documents.store');
        Route::delete('notices/{id}/documents/{document}', [NoticeDocumentController::class, 'destroy'])->whereNumber(['id', 'document'])->middleware('can:communication.notices.update')->name('notices.documents.destroy');
        Route::get('notices/{id}/documents/{document}/download', [NoticeDocumentController::class, 'download'])->whereNumber(['id', 'document'])->middleware('can:communication.notices.read')->name('notices.documents.download');
        Route::post('emails', [EmailComposeController::class, 'store'])->middleware('can:communication.emails.create')->name('emails.store');
        Route::get('email-logs', [EmailLogController::class, 'index'])->middleware('can:communication.email_logs.read')->name('email-logs.index');
        Route::post('email-logs/{id}/retry', [EmailLogController::class, 'retry'])->whereNumber('id')->middleware('can:communication.email_logs.update')->name('email-logs.retry');
        Route::get('failed-jobs', [FailedJobController::class, 'index'])->middleware('can:communication.failed_jobs.read')->name('failed-jobs.index');
        Route::post('failed-jobs/{uuid}/retry', [FailedJobController::class, 'retry'])->whereUuid('uuid')->middleware('can:communication.failed_jobs.update')->name('failed-jobs.retry');
        Route::delete('failed-jobs/{uuid}', [FailedJobController::class, 'destroy'])->whereUuid('uuid')->middleware('can:communication.failed_jobs.delete')->name('failed-jobs.destroy');

        // Logs
        Route::get('activity-logs', [ActivityLogController::class, 'index'])->middleware('can:logs.activity.read')->name('activity-logs.index');
    });
    // Teacher panel (the signed-in teacher's own data only)
    Route::middleware(['auth:sanctum', 'active', 'panel:teacher', 'throttle:api'])->prefix('teacher')->name('teacher.')->group(function (): void {
        Route::get('dashboard', [TeacherDashboardController::class, 'summary'])->name('dashboard');
        Route::get('profile', [TeacherProfileController::class, 'show'])->name('profile.show');
        Route::match(['put', 'post'], 'profile', [TeacherProfileController::class, 'update'])->name('profile.update');
        Route::get('assignments', [TeacherAssignmentController::class, 'index'])->name('assignments');
        Route::get('students', [TeacherStudentController::class, 'index'])->name('students.index');
        Route::get('routine', [TeacherRoutineController::class, 'week'])->name('routine');
        Route::get('leave-applications', [TeacherLeaveController::class, 'index'])->name('leave-applications.index');
        Route::post('leave-applications', [TeacherLeaveController::class, 'store'])->name('leave-applications.store');
        Route::get('leave-applications/{id}', [TeacherLeaveController::class, 'show'])->whereNumber('id')->name('leave-applications.show');
        Route::post('leave-applications/{id}/cancel', [TeacherLeaveController::class, 'cancel'])->whereNumber('id')->name('leave-applications.cancel');
        Route::get('attendance/students/sheet', [TeacherAttendanceController::class, 'sheet'])->name('attendance.students.sheet');
        Route::post('attendance/students', [TeacherAttendanceController::class, 'store'])->name('attendance.students.store');
        Route::get('attendance/me', [TeacherAttendanceController::class, 'me'])->name('attendance.me');
        Route::post('attendance/check-in', [TeacherAttendanceController::class, 'checkIn'])->name('attendance.check-in');
        Route::post('attendance/check-out', [TeacherAttendanceController::class, 'checkOut'])->name('attendance.check-out');
        Route::get('notices', [TeacherNoticeController::class, 'index'])->name('notices.index');
        Route::get('notices/{id}/documents/{document}/download', [TeacherNoticeController::class, 'download'])->whereNumber(['id', 'document'])->name('notices.documents.download');
    });

    // Parent panel (the signed-in guardian and their own children only)
    Route::middleware(['auth:sanctum', 'active', 'panel:parent', 'throttle:api'])->prefix('parent')->name('parent.')->group(function (): void {
        Route::get('dashboard', [ParentDashboardController::class, 'summary'])->name('dashboard');
        Route::get('children', [ParentChildController::class, 'index'])->name('children.index');
        Route::get('children/{id}', [ParentChildController::class, 'show'])->whereNumber('id')->name('children.show');
        Route::get('children/{id}/attendance', [ParentChildController::class, 'attendance'])->whereNumber('id')->name('children.attendance');
        Route::get('notices', [ParentNoticeController::class, 'index'])->name('notices.index');
        Route::get('notices/{id}/documents/{document}/download', [ParentNoticeController::class, 'download'])->whereNumber(['id', 'document'])->name('notices.documents.download');
    });

    require __DIR__.'/api/learning.php';
    require __DIR__.'/api/engagement.php';
    require __DIR__.'/api/exams.php';
    require __DIR__.'/api/results.php';
    require __DIR__.'/api/certificates.php';
    require __DIR__.'/api/fees.php';
    require __DIR__.'/api/salary.php';
    require __DIR__.'/api/events.php';
    require __DIR__.'/api/online-exams.php';
    require __DIR__.'/api/reports.php';
    require __DIR__.'/api/website.php';
    require __DIR__.'/api/cms.php';
    require __DIR__.'/api/public.php';
});
