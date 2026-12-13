<?php

namespace App\Http\Resources\Auth;

use App\Models\Permission;
use App\Models\User;
use App\Support\InstitutionBranding;
use App\Support\SchoolPreferences;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the Next.js session layer needs: the user, role names, flat permission names and the panel.
 *
 * @mixin User
 */
class AuthSessionResource extends JsonResource
{
    public function __construct(User $resource, private readonly ?string $token = null, private readonly ?CarbonInterface $expiresAt = null)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('roles');

        $permissions = $this->isSuperAdmin()
            ? Permission::query()->orderBy('name')->pluck('name')
            : $this->getAllPermissions()->pluck('name')->sort()->values();

        return [
            'token' => $this->when($this->token !== null, $this->token),
            'expires_at' => $this->when($this->expiresAt !== null, fn () => $this->expiresAt?->toIso8601String()),
            'user' => new UserResource($this->resource),
            'roles' => $this->roles->pluck('name')->values(),
            'permissions' => $permissions->values(),
            'panel' => $this->panel()?->value,
            'locale' => $this->locale,
            'must_change_password' => $this->must_change_password,
            'school' => [...app(SchoolPreferences::class)->toArray(), 'logo_url' => app(InstitutionBranding::class)->url('logo')],
        ];
    }
}
