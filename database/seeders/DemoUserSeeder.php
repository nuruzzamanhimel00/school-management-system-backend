<?php

namespace Database\Seeders;

use App\Enums\SystemRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Development-only accounts, one per admin-side role, all with the password "Password@123".
 */
class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['admin.demo@school.test', 'Demo Admin', SystemRole::Admin],
            ['principal@school.test', 'Demo Principal', SystemRole::Principal],
            ['vice.principal@school.test', 'Demo Vice Principal', SystemRole::VicePrincipal],
            ['accountant@school.test', 'Demo Accountant', SystemRole::Accountant],
        ];

        foreach ($accounts as [$email, $name, $role]) {
            $user = User::query()->firstOrCreate(['email' => $email], [
                'name' => $name,
                'password' => 'Password@123',
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]);

            if (! $user->hasRole($role->value)) {
                $user->assignRole($role->value);
            }
        }
    }
}
