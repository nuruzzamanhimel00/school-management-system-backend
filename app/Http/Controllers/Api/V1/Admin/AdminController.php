<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminRequest;
use App\Http\Requests\Admin\UpdateAdminRequest;
use App\Http\Requests\Admin\UpdateAdminStatusRequest;
use App\Http\Resources\Auth\UserResource;
use App\Models\User;
use App\Services\Admin\AdminUserService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AdminController extends Controller
{
    public function __construct(private readonly AdminUserService $admins) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $paginator = $this->admins->paginate(
            [
                'search' => $request->string('search')->toString() ?: null,
                'status' => $request->input('filter.status'),
                'role' => $request->input('filter.role'),
            ],
            $request->string('sort', '-created_at')->toString(),
            Pagination::perPage($request),
        );

        return UserResource::collection($paginator);
    }

    public function store(StoreAdminRequest $request): JsonResponse
    {
        $data = $request->safe()->except('roles');
        $user = $this->admins->create($data, $request->validated('roles'), $this->actor($request));

        return (new UserResource($user))->response()->setStatusCode(201)
            ->header('Location', route('api.v1.admin.admins.show', $user));
    }

    public function show(User $admin): UserResource
    {
        $this->ensureAdminSide($admin);

        return new UserResource($admin->load('roles'));
    }

    public function update(UpdateAdminRequest $request, User $admin): UserResource
    {
        $this->ensureAdminSide($admin);

        $data = $request->safe()->except('roles');

        if (array_key_exists('password', $data) && $data['password'] === null) {
            unset($data['password']);
        }

        return new UserResource($this->admins->update($admin, $data, $request->validated('roles'), $this->actor($request)));
    }

    public function status(UpdateAdminStatusRequest $request, User $admin): UserResource
    {
        $this->ensureAdminSide($admin);

        return new UserResource($this->admins->setStatus(
            $admin,
            UserStatus::from($request->validated('status')),
            $this->actor($request),
        ));
    }

    public function destroy(Request $request, User $admin): Response
    {
        $this->ensureAdminSide($admin);

        $this->admins->delete($admin, $this->actor($request));

        return response()->noContent();
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /**
     * The admin endpoints only address admin-side accounts (teacher/student/parent accounts belong to their modules).
     */
    private function ensureAdminSide(User $user): void
    {
        abort_unless($user->panel()?->value === 'admin', 404);
    }
}
