<?php

use App\Enums\SystemRole;
use App\Models\TeacherAttendance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    routineFixture(); // the current session the calendar checks against (2030)
    $this->travelTo('2030-01-08 09:05:00'); // a Tuesday; working hours default to 08:00–15:00, 10 minutes grace
});

it('requires teacher attendance permissions', function () {
    signInAs(SystemRole::Accountant);
    $this->getJson('/api/v1/admin/attendance/teachers/sheet')->assertForbidden();

    signInAs(SystemRole::Teacher);
    $this->postJson('/api/v1/admin/attendance/teachers', [])->assertForbidden();
});

it('marks teachers manually, computing late and early minutes', function () {
    $a = makeTeacher();
    $b = makeTeacher();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/attendance/teachers', ['date' => '2030-01-08', 'entries' => [
        ['teacher_id' => $a->id, 'status' => 'present', 'check_in_at' => '08:30', 'check_out_at' => '14:00'],
        ['teacher_id' => $b->id, 'status' => 'absent', 'check_in_at' => '08:30'],
    ]])->assertOk()->assertJsonPath('data.saved', 2);

    $row = TeacherAttendance::query()->where('teacher_id', $a->id)->firstOrFail();
    expect($row->late_minutes)->toBe(30)->and($row->early_leave_minutes)->toBe(60)
        ->and(TeacherAttendance::query()->where('teacher_id', $b->id)->firstOrFail()->check_in_at)->toBeNull();

    $this->getJson('/api/v1/admin/attendance/teachers/sheet?date=2030-01-08')->assertOk()->assertJsonPath('data.working_hours.start', '08:00')
        ->assertJsonFragment(['status' => 'absent'])->assertJsonFragment(['check_in_at' => '08:30']);

    // Re-saving the day updates, never duplicates.
    $this->postJson('/api/v1/admin/attendance/teachers', ['date' => '2030-01-08', 'entries' => [['teacher_id' => $b->id, 'status' => 'leave']]])->assertOk();
    expect(TeacherAttendance::query()->count())->toBe(2);
});

it('rejects an unknown teacher, a bad time range and off days', function () {
    $a = makeTeacher();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/attendance/teachers', ['date' => '2030-01-08', 'entries' => [['teacher_id' => 99999, 'status' => 'present']]])->assertUnprocessable();
    $this->postJson('/api/v1/admin/attendance/teachers', ['date' => '2030-01-08', 'entries' => [['teacher_id' => $a->id, 'status' => 'present', 'check_in_at' => '10:00', 'check_out_at' => '09:00']]])
        ->assertUnprocessable()->assertJsonValidationErrors('entries.0.check_out_at');
    $this->postJson('/api/v1/admin/attendance/teachers', ['date' => '2030-01-04', 'entries' => [['teacher_id' => $a->id, 'status' => 'present']]])->assertUnprocessable()->assertJsonPath('code', 'attendance_holiday');
    expect(TeacherAttendance::query()->count())->toBe(0);
});

it('lets a teacher check in once a day and check out again, keeping the last time', function () {
    $teacher = actingAsTeacher();

    $this->postJson('/api/v1/teacher/attendance/check-out')->assertUnprocessable()->assertJsonPath('code', 'attendance_not_checked_in');
    $this->postJson('/api/v1/teacher/attendance/check-in')->assertOk()->assertJsonPath('data.status', 'late')->assertJsonPath('data.check_in_at', '09:05')->assertJsonPath('data.late_minutes', 65);
    $this->postJson('/api/v1/teacher/attendance/check-in')->assertUnprocessable()->assertJsonPath('code', 'attendance_already_checked_in');

    $this->travelTo('2030-01-08 14:30:00');
    $this->postJson('/api/v1/teacher/attendance/check-out')->assertOk()->assertJsonPath('data.check_out_at', '14:30')->assertJsonPath('data.early_leave_minutes', 30);

    $this->travelTo('2030-01-08 15:20:00');
    $this->postJson('/api/v1/teacher/attendance/check-out')->assertOk()->assertJsonPath('data.check_out_at', '15:20')->assertJsonPath('data.early_leave_minutes', 0);

    $this->getJson('/api/v1/teacher/attendance/me?month=2030-01')->assertOk()->assertJsonCount(1, 'data.days')
        ->assertJsonPath('data.days.0.check_in_at', '09:05')->assertJsonPath('data.days.0.check_out_at', '15:20')->assertJsonPath('data.days.0.early_leave_minutes', 0);
    expect(TeacherAttendance::query()->where('teacher_id', $teacher->id)->count())->toBe(1);
});

it('builds the monthly teacher register', function () {
    $a = makeTeacher();
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/attendance/teachers', ['date' => '2030-01-07', 'entries' => [['teacher_id' => $a->id, 'status' => 'present', 'check_in_at' => '08:00']]])->assertOk();
    $this->postJson('/api/v1/admin/attendance/teachers', ['date' => '2030-01-08', 'entries' => [['teacher_id' => $a->id, 'status' => 'absent']]])->assertOk();

    $rows = collect($this->getJson('/api/v1/admin/attendance/teachers/monthly?month=2030-01')->assertOk()->json('data.teachers'))->keyBy('teacher_id');
    expect($rows[$a->id]['counts']['present'])->toBe(1)->and($rows[$a->id]['counts']['absent'])->toBe(1)->and($rows[$a->id]['percentage'])->toBe(50);
});

it('records check-ins in school time, not UTC', function () {
    actingAsTeacher();
    $this->travelTo(Carbon::parse('2030-01-08 02:20:00', 'UTC'));

    $this->postJson('/api/v1/teacher/attendance/check-in')->assertOk()->assertJsonPath('data.check_in_at', '08:20')->assertJsonPath('data.late_minutes', 20);
});
