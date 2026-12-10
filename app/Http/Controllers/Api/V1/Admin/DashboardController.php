<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AdmissionStatus;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\ActivityLogResource;
use App\Models\ActivityLog;
use App\Models\AdmissionApplication;
use App\Models\Guardian;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentAttendance;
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
