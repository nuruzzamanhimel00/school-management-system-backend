<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\ActivityLogResource;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Dashboard shell: every card is included only if the user holds its permission, so the screen can render
 * whatever it receives. Later batches add their cards here.
 */
class DashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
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

        if ($user->can('logs.activity.read')) {
            $data['recent_activity'] = ActivityLogResource::collection(
                ActivityLog::query()->with('user:id,name')->latest('created_at')->latest('id')->limit(8)->get(),
            )->resolve();
        }

        return response()->json(['data' => $data]);
    }
}
