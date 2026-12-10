<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AdmissionStatus;
use App\Enums\EmploymentStatus;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\ActivityLogResource;
use App\Models\ActivityLog;
use App\Models\AdmissionApplication;
use App\Models\Exam;
use App\Models\Guardian;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Fees\StudentFeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Dashboard shell: every card is included only if the user holds its permission, so the screen can render
 * whatever it receives. Later batches add their cards here.
 */
class DashboardController extends Controller
{
    public function summary(Request $request, StudentFeeService $fees): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = [];

        if ($user->can('admins.accounts.read')) {
            $data['admins'] = [
                'total' => User::query()->adminSide()->count(),
                'active' => User::query()->adminSide()->where('status', UserStatus::Active->value)->count(),
            ];
        }

        if ($user->can('admins.roles.read')) {
            $data['roles'] = ['total' => Role::query()->count()];
        }

        if ($user->can('students.profiles.read')) {
            $data['students'] = [
                'total' => Student::query()->count(),
                'active' => Student::query()->where('status', StudentStatus::Active->value)->count(),
            ];
        }

        if ($user->can('guardians.profiles.read')) {
            $data['guardians'] = ['total' => Guardian::query()->count()];
        }

        if ($user->can('students.admissions.read')) {
            $data['pending_applications'] = ['total' => AdmissionApplication::query()->whereIn('status', [AdmissionStatus::Pending->value, AdmissionStatus::UnderReview->value])->count()];
        }

        if ($user->can('teachers.profiles.read')) {
            $activeTeachers = Teacher::query()->where('employment_status', EmploymentStatus::Active->value)->count();
            $data['teachers'] = ['total' => Teacher::query()->count(), 'active' => $activeTeachers];

            // Staff = working teachers plus the office accounts of people who are not teachers.
            if ($user->can('admins.accounts.read')) {
                $office = User::query()->adminSide()->where('status', UserStatus::Active->value)->whereDoesntHave('teacher')->count();
                $data['staff'] = ['total' => $activeTeachers + $office];
            }
        }

        if ($user->can('academic.classes.read')) {
            $data['classes'] = ['total' => SchoolClass::query()->where('is_active', true)->count()];
        }

        if ($user->can('academic.sections.read')) {
            $data['sections'] = ['total' => Section::query()->where('is_active', true)->count()];
        }

        if ($user->can('attendance.teachers.read')) {
            $counts = AttendanceCalculator::counts(
                TeacherAttendance::query()->whereDate('date', now()->toDateString())->get(['status'])->map(fn (TeacherAttendance $row) => $row->status->value),
            );
            $data['teacher_attendance_today'] = ['counts' => $counts, 'percentage' => AttendanceCalculator::percentage($counts), 'marked' => array_sum($counts)];
        }

        if ($user->can('exams.setup.read')) {
            // Running and future exams, nearest first.
            $exams = Exam::query()->whereDate('end_date', '>=', now()->toDateString());
            $data['upcoming_exams'] = [
                'total' => $exams->count(),
                'items' => $exams->orderBy('start_date')->orderBy('id')->limit(5)->get()->map(fn (Exam $exam): array => [
                    'id' => $exam->id,
                    'name' => $exam->name,
                    'name_bn' => $exam->name_bn,
                    'start_date' => $exam->start_date->toDateString(),
                    'end_date' => $exam->end_date->toDateString(),
                ])->all(),
            ];
        }

        if ($user->can('students.admissions.read')) {
            $data['recent_admissions'] = Student::query()->latest('admission_date')->latest('id')->limit(5)->get()->map(fn (Student $student): array => [
                'id' => $student->id,
                'name' => $student->name,
                'name_bn' => $student->name_bn,
                'student_uid' => $student->student_uid,
                'admission_date' => $student->admission_date->toDateString(),
            ])->all();
        }

        if ($user->can('attendance.students.read')) {
            $counts = AttendanceCalculator::counts(
                StudentAttendance::query()->whereDate('date', now()->toDateString())->where('scope_key', StudentAttendance::DAILY)->pluck('status')->map(fn ($status) => $status->value),
            );
            $data['attendance_today'] = ['counts' => $counts, 'percentage' => AttendanceCalculator::percentage($counts), 'marked' => array_sum($counts)];
        }

        if ($user->can('fees.payments.read')) {
            $data['fees'] = $fees->summary();
        }

        if ($user->can('logs.activity.read')) {
            $data['recent_activity'] = ActivityLogResource::collection(
                ActivityLog::query()->with('user:id,name')->latest('created_at')->latest('id')->limit(8)->get(),
            )->resolve();
        }

        return response()->json(['data' => $data]);
    }
}
