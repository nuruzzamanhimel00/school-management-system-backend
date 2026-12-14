<?php

use App\Enums\SystemRole;
use App\Models\ActivityLog;
use App\Models\ClassTeacherAssignment;
use App\Models\Department;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

function teacherPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Rahim Uddin',
        'email' => 'rahim@school.test',
        'password' => 'Password@123',
        'phone' => '01712345678',
        'gender' => 'male',
        'joining_date' => '2024-01-01',
        'designation' => 'Assistant Teacher',
        'teacher_type' => 'full_time',
    ], $overrides);
}

it('requires teacher permissions', function () {
    signInAs(SystemRole::Accountant);

    $this->getJson('/api/v1/admin/teachers')->assertForbidden();
    $this->postJson('/api/v1/admin/teachers', teacherPayload())->assertForbidden();
});

it('creates a teacher with a login account, role and generated employee id', function () {
    signInAs(SystemRole::Admin);
    $department = Department::factory()->create();

    $response = $this->postJson('/api/v1/admin/teachers', teacherPayload([
        'department_id' => $department->id,
        'qualifications' => [['degree' => 'M.Sc', 'institution' => 'DU', 'passing_year' => 2018, 'result' => 'First class']],
        'experiences' => [['organization' => 'ABC School', 'designation' => 'Teacher', 'from_date' => '2018-01-01', 'to_date' => '2023-12-31']],
    ]))->assertCreated();

    $year = now()->year;
    $response->assertJsonPath('data.employee_id', "TCH-$year-0001")
        ->assertJsonPath('data.name', 'Rahim Uddin')
        ->assertJsonPath('data.account_status', 'active')
        ->assertJsonPath('data.department.id', $department->id)
        ->assertJsonCount(1, 'data.qualifications')
        ->assertJsonCount(1, 'data.experiences')
        ->assertJsonMissingPath('data.password');

    $user = User::query()->where('email', 'rahim@school.test')->firstOrFail();
    expect($user->hasRole('teacher'))->toBeTrue()->and($user->must_change_password)->toBeTrue();

    $this->postJson('/api/v1/admin/teachers', teacherPayload(['email' => 'second@school.test', 'phone' => '01812345678']))->assertCreated()->assertJsonPath('data.employee_id', "TCH-$year-0002");
    expect(ActivityLog::query()->where('module', 'teachers')->where('action', 'created')->count())->toBe(2);

    // The new teacher can sign in and reaches the teacher panel only.
    $this->postJson('/api/v1/auth/login', ['login' => 'rahim@school.test', 'password' => 'Password@123'])->assertOk()->assertJsonPath('data.panel', 'teacher');
});

it('validates teacher data', function () {
    signInAs(SystemRole::Admin);
    makeTeacher(['employee_id' => 'EMP-1']);

    $this->postJson('/api/v1/admin/teachers', teacherPayload(['phone' => '12345', 'nid' => '123', 'password' => 'short', 'employee_id' => 'EMP-1', 'gender' => 'x', 'joining_date' => 'tomorrow']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone', 'nid', 'password', 'employee_id', 'gender', 'joining_date']);

    $existing = User::query()->first();
    $this->postJson('/api/v1/admin/teachers', teacherPayload(['email' => $existing->email]))->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('accepts a manual employee id and +88 phone numbers', function () {
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/teachers', teacherPayload(['employee_id' => 'T-900', 'phone' => '+8801912345678', 'nid' => '1234567890123']))
        ->assertCreated()->assertJsonPath('data.employee_id', 'T-900');
});

it('lists teachers with search, filters and name sorting', function () {
    signInAs(SystemRole::Admin);
    makeTeacher(['employee_id' => 'T-1', 'designation' => 'Head', 'gender' => 'female'])->user->update(['name' => 'Zara']);
    makeTeacher(['employee_id' => 'T-2', 'gender' => 'male'])->user->update(['name' => 'Adam']);
    makeTeacher(['employee_id' => 'T-3', 'employment_status' => 'resigned', 'gender' => 'male'])->user->update(['name' => 'Mona']);

    $this->getJson('/api/v1/admin/teachers?sort=name')->assertJsonPath('data.0.name', 'Adam')->assertJsonPath('data.2.name', 'Zara');
    $this->getJson('/api/v1/admin/teachers?search=zar')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/teachers?search=T-2')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/teachers?filter[employment_status]=resigned')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Mona');
    $this->getJson('/api/v1/admin/teachers?filter[gender]=female')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/options/teachers')->assertJsonCount(2, 'data');
});

it('updates a teacher, replaces qualifications and switches the login off on resignation', function () {
    signInAs(SystemRole::Admin);
    $teacher = makeTeacher();
    $teacher->qualifications()->create(['degree' => 'Old', 'institution' => 'X']);
    $token = $teacher->user->createToken('t');

    $payload = teacherPayload(['email' => $teacher->user->email, 'employee_id' => $teacher->employee_id, 'qualifications' => [['degree' => 'New', 'institution' => 'Y']], 'password' => null]);

    $this->putJson("/api/v1/admin/teachers/{$teacher->id}", $payload + ['employment_status' => 'on_leave'])
        ->assertOk()->assertJsonPath('data.qualifications.0.degree', 'New')->assertJsonPath('data.employment_status', 'on_leave')->assertJsonPath('data.account_status', 'active');

    expect($teacher->qualifications()->count())->toBe(1);

    $this->putJson("/api/v1/admin/teachers/{$teacher->id}", $payload + ['employment_status' => 'resigned'])
        ->assertOk()->assertJsonPath('data.account_status', 'inactive');

    expect($teacher->user->fresh()->tokens()->count())->toBe(0)->and($token->accessToken->exists())->toBeFalse();

    $this->putJson("/api/v1/admin/teachers/{$teacher->id}", $payload + ['employment_status' => 'active'])->assertOk()->assertJsonPath('data.account_status', 'active');
});

it('resets a teacher password, forces a change and revokes tokens', function () {
    signInAs(SystemRole::Admin);
    $teacher = makeTeacher();
    $teacher->user->createToken('t');

    $this->postJson("/api/v1/admin/teachers/{$teacher->id}/reset-password", ['password' => 'NewPassword@1'])->assertNoContent();

    $user = $teacher->user->fresh();
    expect($user->tokens()->count())->toBe(0)->and($user->must_change_password)->toBeTrue()->and(Hash::check('NewPassword@1', $user->password))->toBeTrue();

    $this->postJson("/api/v1/admin/teachers/{$teacher->id}/reset-password", ['password' => 'x'])->assertUnprocessable();
});

it('deletes an unassigned teacher with their account but protects assigned ones', function () {
    signInAs(SystemRole::Admin);
    $free = makeTeacher();
    $busy = makeTeacher();
    ClassTeacherAssignment::query()->create(['academic_session_id' => makeSession()->id, 'section_id' => Section::factory()->create()->id, 'teacher_id' => $busy->id]);

    $this->deleteJson("/api/v1/admin/teachers/{$busy->id}")->assertConflict()->assertJsonPath('code', 'in_use');
    $this->deleteJson("/api/v1/admin/teachers/{$free->id}")->assertNoContent();

    expect(Teacher::query()->find($free->id))->toBeNull()->and(User::query()->find($free->user_id))->toBeNull()
        ->and(Teacher::query()->withTrashed()->find($free->id))->not->toBeNull();
});

it('uploads a teacher photo to the public disk', function () {
    Storage::fake('public');
    signInAs(SystemRole::Admin);
    $teacher = makeTeacher();

    $url = $this->post("/api/v1/admin/teachers/{$teacher->id}/photo", ['photo' => UploadedFile::fake()->image('me.jpg', 200, 200)], ['Accept' => 'application/json'])
        ->assertOk()->json('data.photo_url');

    expect($url)->not->toBeNull();
    Storage::disk('public')->assertExists($teacher->fresh()->image()->getPathRelativeToRoot());

    $this->post("/api/v1/admin/teachers/{$teacher->id}/photo", ['photo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
});

it('stores teacher documents privately and serves them through an authorised download', function () {
    Storage::fake('local');
    signInAs(SystemRole::Admin);
    $teacher = makeTeacher();

    $doc = $this->post("/api/v1/admin/teachers/{$teacher->id}/documents", ['file' => UploadedFile::fake()->create('nid.pdf', 50, 'application/pdf'), 'type' => 'nid'], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.type', 'nid')->json('data');

    $this->getJson("/api/v1/admin/teachers/{$teacher->id}")->assertJsonCount(1, 'data.documents');
    $this->get("/api/v1/admin/teachers/{$teacher->id}/documents/{$doc['id']}/download")->assertOk()->assertDownload('nid.pdf');

    // A document of another teacher cannot be reached through this teacher.
    $other = makeTeacher();
    $this->get("/api/v1/admin/teachers/{$other->id}/documents/{$doc['id']}/download")->assertNotFound();

    $this->deleteJson("/api/v1/admin/teachers/{$teacher->id}/documents/{$doc['id']}")->assertNoContent();
    $this->getJson("/api/v1/admin/teachers/{$teacher->id}")->assertJsonCount(0, 'data.documents');
});

it('shows the teacher-wise routine week to routine readers only', function () {
    $teacher = makeTeacher();
    signInAs(SystemRole::Admin);

    $this->getJson("/api/v1/admin/teachers/{$teacher->id}/routine")->assertOk()->assertJsonPath('data.session', null)->assertJsonStructure(['data' => ['week_start', 'week_end', 'days', 'items']]);

    signInAs(SystemRole::Accountant);
    $this->getJson("/api/v1/admin/teachers/{$teacher->id}/routine")->assertForbidden();
});

it('skips generated employee ids that are already taken by hand-entered ones', function () {
    $year = now()->year;
    signInAs(SystemRole::Admin);
    makeTeacher(['employee_id' => "TCH-$year-0001"]);

    $this->postJson('/api/v1/admin/teachers', teacherPayload())
        ->assertCreated()
        ->assertJsonPath('data.employee_id', "TCH-$year-0002");
});

it('uploads and removes a teacher photo', function () {
    $teacher = makeTeacher();
    signInAs(SystemRole::Admin);

    $uploaded = $this->post("/api/v1/admin/teachers/{$teacher->id}/photo", [
        'photo' => UploadedFile::fake()->image('portrait.jpg'),
    ], ['Accept' => 'application/json'])->assertOk();

    expect($uploaded->json('data.photo_url'))->toContain('/storage/media/');

    $this->deleteJson("/api/v1/admin/teachers/{$teacher->id}/photo")
        ->assertOk()
        ->assertJsonPath('data.photo_url', null);
});
