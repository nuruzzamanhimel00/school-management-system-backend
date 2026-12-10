<?php

use App\Http\Controllers\Api\V1\Admin\Engagement\ComplaintController as AdminComplaintController;
use App\Http\Controllers\Api\V1\Admin\Engagement\MeetingController as AdminMeetingController;
use App\Http\Controllers\Api\V1\Admin\Engagement\StudentLeaveController as AdminStudentLeaveController;
use App\Http\Controllers\Api\V1\ParentPanel\ComplaintController as ParentComplaintController;
use App\Http\Controllers\Api\V1\ParentPanel\FamilyController;
use App\Http\Controllers\Api\V1\ParentPanel\LeaveController as ParentLeaveController;
use App\Http\Controllers\Api\V1\ParentPanel\MessageController as ParentMessageController;
use App\Http\Controllers\Api\V1\Student\ComplaintController as StudentComplaintController;
use App\Http\Controllers\Api\V1\Student\DashboardController as StudentDashboardController;
use App\Http\Controllers\Api\V1\Student\LeaveController as StudentLeaveController;
use App\Http\Controllers\Api\V1\Student\NoticeController as StudentNoticeController;
use App\Http\Controllers\Api\V1\Student\ProfileController as StudentProfileController;
use App\Http\Controllers\Api\V1\Teacher\ClassNoticeController;
use App\Http\Controllers\Api\V1\Teacher\MeetingController as TeacherMeetingController;
use App\Http\Controllers\Api\V1\Teacher\MessageController as TeacherMessageController;
use App\Http\Controllers\Api\V1\Teacher\StudentLeaveController as TeacherStudentLeaveController;
use Illuminate\Support\Facades\Route;

/*
 * Student panel, student leave, complaints, messages, meetings, class notices.
 * Required inside the `v1` group of routes/api.php. Contract: docs/api-spec.md §3C.
 */

// Admin panel
Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('student-leaves', [AdminStudentLeaveController::class, 'index'])->middleware('can:students.leaves.read')->name('student-leaves.index');
    Route::put('student-leaves/{id}', [AdminStudentLeaveController::class, 'review'])->whereNumber('id')->middleware('can:students.leaves.update')->name('student-leaves.review');

    Route::get('complaints', [AdminComplaintController::class, 'index'])->middleware('can:communication.complaints.read')->name('complaints.index');
    Route::get('complaints/{id}', [AdminComplaintController::class, 'show'])->whereNumber('id')->middleware('can:communication.complaints.read')->name('complaints.show');
    Route::put('complaints/{id}', [AdminComplaintController::class, 'update'])->whereNumber('id')->middleware('can:communication.complaints.update')->name('complaints.update');

    Route::get('meetings', [AdminMeetingController::class, 'index'])->middleware('can:communication.meetings.read')->name('meetings.index');
    Route::post('meetings', [AdminMeetingController::class, 'store'])->middleware('can:communication.meetings.create')->name('meetings.store');
    Route::get('meetings/{id}', [AdminMeetingController::class, 'show'])->whereNumber('id')->middleware('can:communication.meetings.read')->name('meetings.show');
    Route::put('meetings/{id}', [AdminMeetingController::class, 'update'])->whereNumber('id')->middleware('can:communication.meetings.update')->name('meetings.update');
    Route::delete('meetings/{id}', [AdminMeetingController::class, 'destroy'])->whereNumber('id')->middleware('can:communication.meetings.delete')->name('meetings.destroy');
});

// Teacher panel
Route::middleware(['auth:sanctum', 'active', 'panel:teacher', 'throttle:api'])->prefix('teacher')->name('teacher.')->group(function (): void {
    Route::get('student-leaves', [TeacherStudentLeaveController::class, 'index'])->name('student-leaves.index');
    Route::put('student-leaves/{id}', [TeacherStudentLeaveController::class, 'review'])->whereNumber('id')->name('student-leaves.review');

    Route::get('messages/contacts', [TeacherMessageController::class, 'contacts'])->name('messages.contacts');
    Route::get('messages', [TeacherMessageController::class, 'index'])->name('messages.index');
    Route::post('messages', [TeacherMessageController::class, 'store'])->name('messages.store');
    Route::get('messages/{id}', [TeacherMessageController::class, 'show'])->whereNumber('id')->name('messages.show');
    Route::post('messages/{id}/reply', [TeacherMessageController::class, 'reply'])->whereNumber('id')->name('messages.reply');

    Route::get('meetings', [TeacherMeetingController::class, 'index'])->name('meetings.index');

    Route::get('class-notices', [ClassNoticeController::class, 'index'])->name('class-notices.index');
    Route::post('class-notices', [ClassNoticeController::class, 'store'])->name('class-notices.store');
    Route::delete('class-notices/{id}', [ClassNoticeController::class, 'destroy'])->whereNumber('id')->name('class-notices.destroy');
});

// Parent panel
Route::middleware(['auth:sanctum', 'active', 'panel:parent', 'throttle:api'])->prefix('parent')->name('parent.')->group(function (): void {
    Route::get('children/{id}/routine', [FamilyController::class, 'routine'])->whereNumber('id')->name('children.routine');
    Route::get('children/{id}/teachers', [FamilyController::class, 'teachers'])->whereNumber('id')->name('children.teachers');
    Route::get('events', [FamilyController::class, 'events'])->name('events');
    Route::get('meetings', [FamilyController::class, 'meetings'])->name('meetings.index');

    Route::get('leave-applications', [ParentLeaveController::class, 'index'])->name('leave-applications.index');
    Route::post('leave-applications', [ParentLeaveController::class, 'store'])->name('leave-applications.store');
    Route::post('leave-applications/{id}/cancel', [ParentLeaveController::class, 'cancel'])->whereNumber('id')->name('leave-applications.cancel');

    Route::get('complaints', [ParentComplaintController::class, 'index'])->name('complaints.index');
    Route::post('complaints', [ParentComplaintController::class, 'store'])->name('complaints.store');
    Route::get('complaints/{id}', [ParentComplaintController::class, 'show'])->whereNumber('id')->name('complaints.show');

    Route::get('messages/contacts', [ParentMessageController::class, 'contacts'])->name('messages.contacts');
    Route::get('messages', [ParentMessageController::class, 'index'])->name('messages.index');
    Route::post('messages', [ParentMessageController::class, 'store'])->name('messages.store');
    Route::get('messages/{id}', [ParentMessageController::class, 'show'])->whereNumber('id')->name('messages.show');
    Route::post('messages/{id}/reply', [ParentMessageController::class, 'reply'])->whereNumber('id')->name('messages.reply');
});

// Student panel
Route::middleware(['auth:sanctum', 'active', 'panel:student', 'throttle:api'])->prefix('student')->name('student.')->group(function (): void {
    Route::get('dashboard', [StudentDashboardController::class, 'summary'])->name('dashboard');
    Route::get('profile', [StudentProfileController::class, 'show'])->name('profile');
    Route::get('subjects', [StudentProfileController::class, 'subjects'])->name('subjects');
    Route::get('routine', [StudentProfileController::class, 'routine'])->name('routine');
    Route::get('attendance', [StudentProfileController::class, 'attendance'])->name('attendance');
    Route::get('events', [StudentNoticeController::class, 'events'])->name('events');
    Route::get('notices', [StudentNoticeController::class, 'index'])->name('notices.index');
    Route::get('notices/{id}/documents/{document}/download', [StudentNoticeController::class, 'download'])->whereNumber(['id', 'document'])->name('notices.documents.download');

    Route::get('leave-applications', [StudentLeaveController::class, 'index'])->name('leave-applications.index');
    Route::post('leave-applications', [StudentLeaveController::class, 'store'])->name('leave-applications.store');
    Route::post('leave-applications/{id}/cancel', [StudentLeaveController::class, 'cancel'])->whereNumber('id')->name('leave-applications.cancel');

    Route::get('complaints', [StudentComplaintController::class, 'index'])->name('complaints.index');
    Route::post('complaints', [StudentComplaintController::class, 'store'])->name('complaints.store');
    Route::get('complaints/{id}', [StudentComplaintController::class, 'show'])->whereNumber('id')->name('complaints.show');
});
