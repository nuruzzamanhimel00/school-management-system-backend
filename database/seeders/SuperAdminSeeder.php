<?php

namespace Database\Seeders;

use App\Enums\SystemRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates the first Super Admin from SEED_ADMIN_EMAIL / SEED_ADMIN_PASSWORD.
 * Local and testing environments fall back to documented development credentials.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $development = app()->environment(['local', 'testing']);

        $email = config('school.seed_admin.email') ?? ($development ? 'admin@school.test' : null);
        $password = config('school.seed_admin.password') ?? ($development ? 'Password@123' : null);

        if (! $email || ! $password) {
            $this->command?->warn('SEED_ADMIN_EMAIL / SEED_ADMIN_PASSWORD are not set; no Super Admin was created.');

            return;
        }

        $user = User::query()->firstOrCreate(['email' => $email], [
            'name' => 'Super Admin',
            'password' => $password,
            'status' => UserStatus::Active,
            'email_verified_at' => now(),
            // Outside development the password came from the environment file, so it must be replaced.
            'must_change_password' => ! $development,
        ]);

        if (! $user->hasRole(SystemRole::SuperAdmin->value)) {
            $user->assignRole(SystemRole::SuperAdmin->value);
        }
    }
}
