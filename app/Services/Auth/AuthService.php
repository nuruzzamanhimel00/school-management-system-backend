<?php

namespace App\Services\Auth;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Support\ActivityLogger;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * Verify credentials and issue a Sanctum token.
     *
     * @return array{token: string, expires_at: CarbonInterface, user: User}
     */
    public function login(string $login, string $password, string $deviceName): array
    {
        $user = User::query()
            ->where(str_contains($login, '@') ? 'email' : 'phone', $login)
            ->first();

        // Hash even for an unknown login, so the response time does not reveal which accounts exist.
        $matches = Hash::check($password, $user->password ?? $this->dummyHash());

        if ($user === null || ! $matches) {
            $this->logger->log('auth', 'login_failed', null, null, ['login' => $login]);

            throw ValidationException::withMessages(['login' => [__('auth.failed')]]);
        }

        if (! $user->isActive()) {
            $this->logger->log('auth', 'login_blocked', $user, 'Inactive account', userId: $user->id);

            throw new DomainException(__('messages.account_inactive'), 'account_inactive', 403);
        }

        if ($user->panel() === null) {
            throw new DomainException(__('messages.no_role'), 'no_role', 403);
        }

        $minutes = (int) config('sanctum.expiration');
        $expiresAt = $minutes > 0 ? now()->addMinutes($minutes) : null;

        $token = $user->createToken(Str::limit($deviceName, 80, ''), ['*'], $expiresAt);
        $user->forceFill(['last_login_at' => now()])->save();

        $this->logger->log('auth', 'login', $user, null, userId: $user->id);

        return ['token' => $token->plainTextToken, 'expires_at' => $expiresAt ?? now()->addYear(), 'user' => $user];
    }

    private function dummyHash(): string
    {
        return (string) Cache::rememberForever('auth.dummy_hash', fn () => Hash::make(Str::random(32)));
    }

    /**
     * Revoke the token the request was made with (identified by its plain-text bearer value).
     */
    public function logout(User $user, ?string $bearer): void
    {
        if ($bearer !== null) {
            PersonalAccessToken::findToken($bearer)?->delete();
        }

        $this->logger->log('auth', 'logout', $user, userId: $user->id);
    }

    public function logoutAll(User $user): void
    {
        $user->tokens()->delete();
        $this->logger->log('auth', 'logout_all', $user, userId: $user->id);
    }

    /**
     * @param  array{name?: string, phone?: string|null, locale?: string}  $data
     */
    public function updateProfile(User $user, array $data, ?UploadedFile $avatar = null): User
    {
        $user->fill($data);

        if ($avatar !== null) {
            $path = $avatar->store('avatars', 'public');

            if ($path === false) {
                throw new DomainException(__('messages.upload_failed'), 'upload_failed', 500);
            }

            if ($user->avatar_path !== null) {
                Storage::disk('public')->delete($user->avatar_path);
            }

            $user->avatar_path = $path;
        }

        $user->save();

        $this->logger->log('auth', 'profile_updated', $user, userId: $user->id);

        return $user->refresh();
    }

    /**
     * Change the password and revoke every other token; the one in $bearer (the current session) survives.
     */
    public function changePassword(User $user, string $currentPassword, string $newPassword, ?string $bearer = null): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages(['current_password' => [__('auth.password')]]);
        }

        $keepId = $bearer !== null ? PersonalAccessToken::findToken($bearer)?->getKey() : null;

        DB::transaction(function () use ($user, $newPassword, $keepId): void {
            $user->forceFill(['password' => $newPassword, 'must_change_password' => false])->save();

            $user->tokens()
                ->when($keepId !== null, fn ($query) => $query->whereKeyNot($keepId))
                ->delete();
        });

        $this->logger->log('auth', 'password_changed', $user, userId: $user->id);
    }

    public function sendResetLink(string $email): void
    {
        // The result is deliberately ignored: the API never reveals whether the account exists.
        Password::sendResetLink(['email' => $email]);
    }

    public function resetPassword(string $email, string $token, string $password): void
    {
        $status = Password::reset(
            ['email' => $email, 'token' => $token, 'password' => $password],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'must_change_password' => false,
                ])->save();

                $user->tokens()->delete();

                $this->logger->log('auth', 'password_reset', $user, userId: $user->id);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => [__($status)]]);
        }
    }
}
