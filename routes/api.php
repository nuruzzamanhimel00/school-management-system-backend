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
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\Routine\CancellationController;
use App\Http\Controllers\Api\V1\Admin\Routine\RoutineController;
use App\Http\Controllers\Api\V1\Admin\Routine\SubstitutionController;
use App\Http\Controllers\Api\V1\Admin\SettingController;
use App\Http\Controllers\Api\V1\Admin\Teachers\LeaveApplicationController;
use App\Http\Controllers\Api\V1\Admin\Teachers\TeacherController;
use App\Http\Controllers\Api\V1\Admin\Teachers\TeacherDocumentController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Teacher\AssignmentController as TeacherAssignmentController;
use App\Http\Controllers\Api\V1\Teacher\DashboardController as TeacherDashboardController;
use App\Http\Controllers\Api\V1\Teacher\LeaveController as TeacherLeaveController;
use App\Http\Controllers\Api\V1\Teacher\ProfileController as TeacherProfileController;
use App\Http\Controllers\Api\V1\Teacher\RoutineController as TeacherRoutineController;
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

        // Logs
        Route::get('activity-logs', [ActivityLogController::class, 'index'])->middleware('can:logs.activity.read')->name('activity-logs.index');
    });
    // Teacher panel (the signed-in teacher's own data only)
    Route::middleware(['auth:sanctum', 'active', 'panel:teacher', 'throttle:api'])->prefix('teacher')->name('teacher.')->group(function (): void {
        Route::get('dashboard', [TeacherDashboardController::class, 'summary'])->name('dashboard');
        Route::get('profile', [TeacherProfileController::class, 'show'])->name('profile.show');
        Route::match(['put', 'post'], 'profile', [TeacherProfileController::class, 'update'])->name('profile.update');
        Route::get('assignments', [TeacherAssignmentController::class, 'index'])->name('assignments');
        Route::get('routine', [TeacherRoutineController::class, 'week'])->name('routine');
        Route::get('leave-applications', [TeacherLeaveController::class, 'index'])->name('leave-applications.index');
        Route::post('leave-applications', [TeacherLeaveController::class, 'store'])->name('leave-applications.store');
        Route::get('leave-applications/{id}', [TeacherLeaveController::class, 'show'])->whereNumber('id')->name('leave-applications.show');
        Route::post('leave-applications/{id}/cancel', [TeacherLeaveController::class, 'cancel'])->whereNumber('id')->name('leave-applications.cancel');
    });
});
