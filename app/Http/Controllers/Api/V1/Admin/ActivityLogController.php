<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\ActivityLogResource;
use App\Models\ActivityLog;
use App\Support\Pagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ActivityLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $logs = ActivityLog::query()
            ->with('user:id,name')
            ->when($request->input('filter.module'), fn (Builder $q, string $module) => $q->where('module', $module))
            ->when($request->input('filter.action'), fn (Builder $q, string $action) => $q->where('action', $action))
            ->when($request->input('filter.user_id'), fn (Builder $q, mixed $id) => $q->where('user_id', (int) $id))
            ->when($request->input('filter.from'), fn (Builder $q, string $from) => $q->where('created_at', '>=', $from))
            ->when($request->input('filter.to'), fn (Builder $q, string $to) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->when($request->string('search')->toString(), fn (Builder $q, string $search) => $q->where('description', 'like', "%$search%"))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(Pagination::perPage($request));

        return ActivityLogResource::collection($logs);
    }
}
