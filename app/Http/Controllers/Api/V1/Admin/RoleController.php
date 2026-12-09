<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRoleRequest;
use App\Http\Requests\Admin\SyncRolePermissionsRequest;
use App\Http\Requests\Admin\UpdateRoleRequest;
use App\Http\Resources\Admin\RoleResource;
use App\Models\Role;
use App\Models\User;
use App\Services\Roles\RoleService;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class RoleController extends Controller
{
    public function __construct(private readonly RoleService $roles) {}

    public function index(): AnonymousResourceCollection
    {
        return RoleResource::collection($this->roles->all());
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $role = $this->roles->create(
            $request->safe()->only(['label_en', 'label_bn', 'description']),
            $request->validated('permissions', []),
            $this->actor($request),
        );

        return (new RoleResource($role->load('permissions')))->response()->setStatusCode(201)
            ->header('Location', route('api.v1.admin.roles.show', $role));
    }

    public function show(Role $role): RoleResource
    {
        return new RoleResource($role->loadCount(['users', 'permissions'])->load('permissions'));
    }

    public function update(UpdateRoleRequest $request, Role $role): RoleResource
    {
        return new RoleResource($this->roles->update($role, $request->validated())->load('permissions'));
    }

    public function destroy(Role $role): Response
    {
        $this->roles->delete($role);

        return response()->noContent();
    }

    public function syncPermissions(SyncRolePermissionsRequest $request, Role $role): RoleResource
    {
        return new RoleResource(
            $this->roles->syncPermissions($role, $request->validated('permissions'), $this->actor($request))->load('permissions'),
        );
    }

    public function catalog(PermissionCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->tree()]);
    }

    /**
     * Lightweight list for dropdowns: only admin-side roles.
     */
    public function options(): JsonResponse
    {
        $options = Role::query()
            ->whereNotIn('name', ['teacher', 'student', 'guardian'])
            ->orderBy('id')
            ->get(['id', 'name', 'label_en', 'label_bn'])
            ->map(fn (Role $role): array => [
                'value' => $role->id,
                'name' => $role->name,
                'label' => $role->label_en,
                'label_bn' => $role->label_bn,
            ]);

        return response()->json(['data' => $options]);
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
