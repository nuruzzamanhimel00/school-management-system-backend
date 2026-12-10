<?php

use App\Enums\SystemRole;
use App\Models\AcademicSession;
use App\Models\ClassSubject;
use App\Models\Guardian;
use App\Models\Period;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Students\EnrollmentService;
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

/*
|--------------------------------------------------------------------------
| Academic / routine fixtures (B2)
|--------------------------------------------------------------------------
*/

/**
 * @param  array<string, mixed>  $attributes
 */
function makeSession(array $attributes = []): AcademicSession
{
    return AcademicSession::factory()->create(array_merge([
        'name' => '2030', 'start_date' => '2030-01-01', 'end_date' => '2030-12-31', 'is_current' => true, 'status' => 'active',
    ], $attributes));
}

/**
 * A teacher with a login; the teacher is NOT signed in.
 *
 * @param  array<string, mixed>  $attributes
 */
function makeTeacher(array $attributes = []): Teacher
{
    return Teacher::factory()->create($attributes);
}

/**
 * Sign in as a freshly created teacher (with profile) and return the profile.
 */
function actingAsTeacher(array $attributes = []): Teacher
{
    $teacher = makeTeacher($attributes);
    Sanctum::actingAs($teacher->user);

    return $teacher;
}

/**
 * Session 2030 + Morning shift with periods 08:00–08:40 and 08:40–09:20, class/section A, one subject
 * assigned to the class and one teacher. 2030-01-06 is a Sunday (day_of_week 1).
 *
 * @return array{session: AcademicSession, shift: Shift, class: SchoolClass, section: Section, subject: Subject, p1: Period, p2: Period, teacher: Teacher}
 */
function routineFixture(): array
{
    $session = makeSession();
    $shift = Shift::factory()->create(['name' => 'Morning', 'start_time' => '08:00:00', 'end_time' => '13:00:00']);
    $class = SchoolClass::factory()->create();
    $section = Section::factory()->create(['school_class_id' => $class->id, 'shift_id' => $shift->id, 'name' => 'A']);
    $subject = Subject::factory()->create();
    ClassSubject::query()->create(['school_class_id' => $class->id, 'subject_id' => $subject->id]);
    $p1 = Period::factory()->create(['shift_id' => $shift->id, 'sort_order' => 1, 'start_time' => '08:00:00', 'end_time' => '08:40:00']);
    $p2 = Period::factory()->create(['shift_id' => $shift->id, 'sort_order' => 2, 'start_time' => '08:40:00', 'end_time' => '09:20:00']);

    return ['session' => $session, 'shift' => $shift, 'class' => $class, 'section' => $section, 'subject' => $subject, 'p1' => $p1, 'p2' => $p2, 'teacher' => makeTeacher()];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function routinePayload(array $fx, array $overrides = []): array
{
    return array_merge([
        'section_id' => $fx['section']->id,
        'period_id' => $fx['p1']->id,
        'day_of_week' => 1,
        'subject_id' => $fx['subject']->id,
        'teacher_id' => $fx['teacher']->id,
    ], $overrides);
}

/*
|--------------------------------------------------------------------------
| Students / attendance fixtures (B3)
|--------------------------------------------------------------------------
*/

/**
 * Enroll a new student (factory) into the fixture's section for the fixture's session.
 *
 * @param  array{session: AcademicSession, section: Section}  $fx
 * @param  array<string, mixed>  $attributes
 */
function enrollStudent(array $fx, array $attributes = [], ?int $roll = null): StudentEnrollment
{
    $student = Student::factory()->create($attributes);

    return app(EnrollmentService::class)->enroll($student, $fx['session']->id, $fx['section'], null, null, $roll);
}

/**
 * The admission form as the API expects it (class/session from the fixture).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function admissionPayload(array $fx, array $overrides = []): array
{
    return array_merge([
        'academic_session_id' => $fx['session']->id,
        'school_class_id' => $fx['class']->id,
        'applicant_name' => 'Rahim Uddin',
        'date_of_birth' => '2016-03-04',
        'gender' => 'male',
        'father_name' => 'Karim Uddin',
        'mother_name' => 'Rahima Begum',
        'guardian_name' => 'Karim Uddin',
        'guardian_relation' => 'father',
        'guardian_phone' => '01712345678',
        'present_address' => 'Dhaka',
        'permanent_address' => 'Dhaka',
    ], $overrides);
}

/**
 * A guardian with a login who is linked to one student of the fixture's section; the guardian is NOT signed in.
 *
 * @param  array{session: AcademicSession, section: Section}  $fx
 * @return array{guardian: Guardian, user: User, student: Student}
 */
function guardianWithChild(array $fx, string $email = 'parent@school.test'): array
{
    $user = User::factory()->withRole(SystemRole::Guardian)->create(['email' => $email]);
    $guardian = Guardian::factory()->create(['user_id' => $user->id, 'email' => $email]);
    $student = enrollStudent($fx)->student;
    $student->guardians()->attach($guardian->id, ['relation' => 'father', 'is_primary' => true, 'can_receive_email' => true]);

    return ['guardian' => $guardian, 'user' => $user, 'student' => $student];
}
