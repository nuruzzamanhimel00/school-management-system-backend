<?php

namespace App\Services\Accounts;

use App\Enums\SystemRole;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Services\Mail\EmailService;
use Illuminate\Support\Str;

/**
 * Creates login accounts for students and guardians. Unless the admin typed a password, the account gets
 * a random one and the "account created" e-mail carries a set-password link — no password is ever mailed.
 */
class AccountProvisioner
{
    public function __construct(private readonly EmailService $emails) {}

    /**
     * @throws DomainException when the e-mail already belongs to an account that must not be reused
     */
    public function create(string $name, string $email, ?string $phone, SystemRole $role, ?string $password = null): User
    {
        if (User::query()->withTrashed()->where('email', $email)->exists()) {
            throw new DomainException(__('messages.account_email_taken', ['email' => $email]), 'account_email_taken', 422);
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            // users.phone is unique; siblings/relatives often share a number, so it is only stored when free.
            'phone' => $phone !== null && ! User::query()->withTrashed()->where('phone', $phone)->exists() ? $phone : null,
            'password' => $password ?: Str::random(40),
            'status' => UserStatus::Active,
            'locale' => 'en',
            'must_change_password' => true,
        ]);
        $user->assignRole($role->value);

        return $user;
    }

    /**
     * Queue the "account created" e-mail (call after the surrounding transaction has committed).
     */
    public function notify(User $user, SystemRole $role): void
    {
        $this->emails->queueToUser('account_created', $user, ['user_id' => $user->id, 'role' => $role->value]);
    }
}
