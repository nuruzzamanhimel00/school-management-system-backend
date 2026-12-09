<?php

use App\Enums\SystemRole;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function (): void {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function userWithRole(SystemRole|string $role, array $attributes = []): User
{
    return User::factory()->withRole($role)->create($attributes);
}

/**
 * Sign in as a user holding the given role (and optionally extra permissions) and return that user.
 *
 * @param  list<string>  $extraPermissions
 */
function signInAs(SystemRole|string $role, array $extraPermissions = [], array $attributes = []): User
{
    $user = userWithRole($role, $attributes);

    if ($extraPermissions !== []) {
        $user->givePermissionTo($extraPermissions);
    }

    Sanctum::actingAs($user);

    return $user;
}

/**
 * A custom role with exactly the given permissions, assigned to a new user who is signed in.
 *
 * @param  list<string>  $permissions
 */
function signInWithPermissions(array $permissions): User
{
    $role = Role::query()->create(['name' => 'custom_'.uniqid(), 'guard_name' => 'web', 'label_en' => 'Custom']);
    $role->givePermissionTo($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);

    Sanctum::actingAs($user);

    return $user;
}

pest()->extend(TestCase::class)->in('Unit');
