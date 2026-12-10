<?php

namespace App\Models;

use App\Enums\Locale;
use App\Enums\Panel;
use App\Enums\SystemRole;
use App\Enums\UserStatus;
use App\Models\Concerns\HasImage;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property UserStatus $status
 * @property string $locale
 * @property bool $must_change_password
 * @property Carbon|null $last_login_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'email', 'phone', 'password', 'status', 'locale', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasMedia
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasImage, HasRoles, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'must_change_password' => 'boolean',
        ];
    }

    /**
     * @return HasOne<Teacher, $this>
     */
    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    /**
     * @return HasOne<Student, $this>
     */
    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /**
     * @return HasOne<Guardian, $this>
     */
    public function guardian(): HasOne
    {
        return $this->hasOne(Guardian::class);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(SystemRole::SuperAdmin->value);
    }

    /**
     * The panel this user belongs to: any admin-side role wins, otherwise the first system panel role.
     */
    public function panel(): ?Panel
    {
        $names = $this->roles->pluck('name');

        if ($names->isEmpty()) {
            return null;
        }

        $nonAdminRoles = [SystemRole::Teacher->value, SystemRole::Student->value, SystemRole::Guardian->value];

        if ($names->contains(fn (string $name): bool => ! in_array($name, $nonAdminRoles, true))) {
            return Panel::Admin;
        }

        return SystemRole::from($names->first())->panel();
    }

    public function preferredLocale(): Locale
    {
        return Locale::tryFrom($this->locale) ?? Locale::English;
    }

    /**
     * Users that belong to the admin panel (hold at least one admin-side role).
     *
     * @param  Builder<User>  $query
     */
    public function scopeAdminSide(Builder $query): void
    {
        $query->whereHas('roles', fn (Builder $roles) => $roles->whereNotIn('name', [
            SystemRole::Teacher->value,
            SystemRole::Student->value,
            SystemRole::Guardian->value,
        ]));
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function imageCollection(): string
    {
        return 'avatar';
    }
}
