<?php

namespace App\Services\Admin;

use App\Enums\SystemRole;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Models\Role;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Admin-side accounts (spec §1): CRUD, status, role assignment, with the last-Super-Admin safeguards.
 */
class AdminUserService
{
    private const SORTABLE = ['name', 'email', 'created_at', 'last_login_at', 'status'];

    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array{search?: string|null, status?: string|null, role?: string|null}  $filters
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(array $filters, string $sort, int $perPage): LengthAwarePaginator
    {
        $column = ltrim($sort, '-');
        $column = in_array($column, self::SORTABLE, true) ? $column : 'created_at';
        $direction = str_starts_with($sort, '-') || $sort === '' ? 'desc' : 'asc';

        return User::query()
            ->adminSide()
            ->with(['media', 'roles'])
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(fn (Builder $q) => $q
                    ->where('name', 'like', "%$search%")
                    ->orWhere('email', 'like', "%$search%")
                    ->orWhere('phone', 'like', "%$search%"));
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['role'] ?? null, fn (Builder $query, string $role) => $query->whereHas('roles', fn (Builder $q) => $q->where('name', $role)))
            ->orderBy($column, $direction)
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $roleIds
     */
    public function create(array $data, array $roleIds, User $actor): User
    {
        $roles = $this->resolveRoles($roleIds);
        $this->guardSuperAdminAssignment($roles, $actor);

        $user = DB::transaction(function () use ($data, $roles): User {
            $user = User::query()->create($data + [
                'status' => UserStatus::Active,
                'locale' => 'en',
                'must_change_password' => true,
            ]);
            $user->syncRoles($roles);

            return $user;
        });

        $this->logger->log('admins', 'created', $user, "Created admin {$user->email}", ['roles' => $roles->pluck('name')]);

        return $user->load('roles');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>|null  $roleIds  null leaves the roles untouched
     */
    public function update(User $user, array $data, ?array $roleIds, User $actor): User
    {
        $this->guardTarget($user, $actor);

        DB::transaction(function () use ($user, $data, $roleIds, $actor): void {
            if (isset($data['status']) && $data['status'] === UserStatus::Inactive->value) {
                $this->guardDeactivation($user, $actor);
            }

            if ($roleIds !== null) {
                $roles = $this->resolveRoles($roleIds);
                $this->guardSuperAdminAssignment($roles, $actor);

                $removesSuperAdmin = $user->isSuperAdmin() && ! $roles->contains('name', SystemRole::SuperAdmin->value);

                if ($removesSuperAdmin) {
                    $this->guardLastSuperAdmin($user);
                }

                $user->syncRoles($roles);
            }

            $user->fill($data)->save();

            if (($data['status'] ?? null) === UserStatus::Inactive->value) {
                $user->tokens()->delete();
            }
        });

        $this->logger->log('admins', 'updated', $user, "Updated admin {$user->email}", ['fields' => array_keys($data), 'roles_changed' => $roleIds !== null]);

        return $user->refresh()->load('roles');
    }

    public function setStatus(User $user, UserStatus $status, User $actor): User
    {
        $this->guardTarget($user, $actor);

        if ($status === UserStatus::Inactive) {
            $this->guardDeactivation($user, $actor);
        }

        $user->forceFill(['status' => $status])->save();

        if ($status === UserStatus::Inactive) {
            $user->tokens()->delete();
        }

        $this->logger->log('admins', 'status_changed', $user, "Status of {$user->email} set to {$status->value}", ['status' => $status->value]);

        return $user->load('roles');
    }

    public function delete(User $user, User $actor): void
    {
        $this->guardTarget($user, $actor);

        if ($user->is($actor)) {
            throw new DomainException(__('messages.cannot_modify_self'), 'cannot_modify_self');
        }

        $this->guardLastSuperAdmin($user);

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->delete();
        });

        $this->logger->log('admins', 'deleted', $user, "Deleted admin {$user->email}");
    }

    /**
     * @param  list<int>  $roleIds
     * @return Collection<int, Role>
     */
    private function resolveRoles(array $roleIds): Collection
    {
        return Role::query()->with('permissions')->whereIn('id', $roleIds)->get();
    }

    /**
     * Only a Super Admin may hand out the Super Admin role.
     *
     * @param  Collection<int, Role>  $roles
     */
    private function guardSuperAdminAssignment(Collection $roles, User $actor): void
    {
        $this->guardPermissionEscalation($roles, $actor);

        if ($roles->contains('name', SystemRole::SuperAdmin->value) && ! $actor->isSuperAdmin()) {
            throw new DomainException(__('messages.super_admin_only'), 'super_admin_only', 403);
        }
    }

    /**
     * A non-Super-Admin cannot assign a role holding permissions they do not hold themselves.
     *
     * @param  Collection<int, Role>  $roles
     */
    private function guardPermissionEscalation(Collection $roles, User $actor): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $held = $actor->getAllPermissions()->pluck('name');

        foreach ($roles as $role) {
            if ($role->permissions->pluck('name')->diff($held)->isNotEmpty()) {
                throw new DomainException(__('messages.cannot_grant_permission'), 'cannot_grant_permission', 403);
            }
        }
    }

    /**
     * Only a Super Admin may modify a Super Admin account, and nobody may modify an account that can do more
     * than they can: changing its password or e-mail would be a way to act as that person.
     */
    private function guardTarget(User $target, User $actor): void
    {
        if ($actor->isSuperAdmin() || $target->is($actor)) {
            return;
        }

        if ($target->isSuperAdmin()) {
            throw new DomainException(__('messages.super_admin_only'), 'super_admin_only', 403);
        }

        $held = $actor->getAllPermissions()->pluck('name');

        if ($target->getAllPermissions()->pluck('name')->diff($held)->isNotEmpty()) {
            throw new DomainException(__('messages.account_more_privileged'), 'account_more_privileged', 403);
        }
    }

    private function guardDeactivation(User $user, User $actor): void
    {
        if ($user->is($actor)) {
            throw new DomainException(__('messages.cannot_modify_self'), 'cannot_modify_self');
        }

        $this->guardLastSuperAdmin($user);
    }

    /**
     * The last active Super Admin must always remain.
     */
    private function guardLastSuperAdmin(User $user): void
    {
        if (! $user->isSuperAdmin() || ! $user->isActive()) {
            return;
        }

        $others = User::query()
            ->role(SystemRole::SuperAdmin->value)
            ->where('status', UserStatus::Active->value)
            ->whereKeyNot($user->getKey())
            ->count();

        if ($others === 0) {
            throw new DomainException(__('messages.last_super_admin'), 'last_super_admin');
        }
    }
}
