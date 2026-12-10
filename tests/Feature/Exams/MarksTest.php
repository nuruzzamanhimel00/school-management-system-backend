<?php

use App\Enums\SystemRole;
use App\Models\ActivityLog;
use App\Models\ExamMark;
use Database\Seeders\ExamSeeder;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    $this->seed(ExamSeeder::class);
    $this->fx = examFixture();
    $this->one = enrollStudent($this->fx, roll: 1);
    $this->two = enrollStudent($this->fx, roll: 2);
    $this->query = "exam_subject_id={$this->fx['paper']->id}&section_id={$this->fx['section']->id}";
    $this->target = ['exam_subject_id' => $this->fx['paper']->id, 'section_id' => $this->fx['section']->id];
});

it('lets the subject teacher enter and submit marks', function () {
    Sanctum::actingAs($this->fx['teacher']->user);

    $this->getJson('/api/v1/teacher/marks/exams')->assertOk()->assertJsonPath('data.0.id', $this->fx['exam']->id);
    $this->getJson("/api/v1/teacher/marks/papers?exam_id={$this->fx['exam']->id}")->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.candidates', 2)->assertJsonPath('data.0.entered', 0)->assertJsonPath('data.0.status', 'none');
    $this->getJson("/api/v1/teacher/marks/grid?{$this->query}")->assertOk()
        ->assertJsonPath('data.can_edit', true)->assertJsonPath('data.students.0.status', null)->assertJsonPath('data.students.0.total', null);

    // Draft save with only one of the two components.
    $this->putJson('/api/v1/teacher/marks', $this->target + ['marks' => [['student_enrollment_id' => $this->one->id, 'written' => 55.5]]])
        ->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.students.0.total', '55.50');

    $this->putJson('/api/v1/teacher/marks', $this->target + ['submit' => true, 'marks' => [['student_enrollment_id' => $this->two->id, 'is_absent' => true]]])
        ->assertStatus(422)->assertJsonPath('code', 'marks_incomplete');
    expect(ExamMark::query()->count())->toBe(1);

    $this->putJson('/api/v1/teacher/marks', $this->target + ['submit' => true, 'marks' => [
        ['student_enrollment_id' => $this->one->id, 'written' => 55.5, 'mcq' => 20],
        ['student_enrollment_id' => $this->two->id, 'is_absent' => true, 'written' => 10],
    ]])->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.can_edit', false)
        ->assertJsonPath('data.students.0.total', '75.50')->assertJsonPath('data.students.1.total', '0.00')->assertJsonPath('data.students.1.written', null);

    $this->putJson('/api/v1/teacher/marks', $this->target + ['marks' => [['student_enrollment_id' => $this->one->id, 'written' => 60]]])
        ->assertStatus(409)->assertJsonPath('code', 'marks_locked');
});

it('validates marks against the component maxima', function () {
    Sanctum::actingAs($this->fx['teacher']->user);

    $this->putJson('/api/v1/teacher/marks', $this->target + ['marks' => [['student_enrollment_id' => $this->one->id, 'written' => 71]]])
        ->assertStatus(422)->assertJsonValidationErrors('marks.0.written');
    $this->putJson('/api/v1/teacher/marks', $this->target + ['marks' => [['student_enrollment_id' => $this->one->id, 'viva' => 5]]])
        ->assertStatus(422)->assertJsonValidationErrors('marks.0.viva');
    $this->putJson('/api/v1/teacher/marks', $this->target + ['marks' => [['student_enrollment_id' => 999999, 'written' => 5]]])
        ->assertStatus(422)->assertJsonValidationErrors('marks.0.student_enrollment_id');
    expect(ExamMark::query()->count())->toBe(0);
});

it('keeps teachers to their own papers and scheduled exams', function () {
    actingAsTeacher();
    $this->getJson("/api/v1/teacher/marks/grid?{$this->query}")->assertStatus(403)->assertJsonPath('code', 'not_your_subject');
    $this->getJson('/api/v1/teacher/marks/exams')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/teacher/marks/papers?exam_id={$this->fx['exam']->id}")->assertOk()->assertJsonCount(0, 'data');

    Sanctum::actingAs($this->fx['teacher']->user);
    $this->fx['exam']->forceFill(['status' => 'draft'])->save();
    $this->putJson('/api/v1/teacher/marks', $this->target + ['marks' => []])->assertStatus(409)->assertJsonPath('code', 'exam_not_scheduled');

    $this->fx['exam']->forceFill(['status' => 'published'])->save();
    $this->putJson('/api/v1/teacher/marks', $this->target + ['marks' => []])->assertStatus(409)->assertJsonPath('code', 'exam_published');
});

it('verifies, approves and reopens marks with an audit trail', function () {
    signInAs(SystemRole::Admin);
    $this->putJson('/api/v1/admin/marks', $this->target + ['submit' => true, 'marks' => [
        ['student_enrollment_id' => $this->one->id, 'written' => 50, 'mcq' => 20],
        ['student_enrollment_id' => $this->two->id, 'is_absent' => true],
    ]])->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.can_edit', true);

    $this->postJson('/api/v1/admin/marks/approve', $this->target)->assertStatus(409)->assertJsonPath('code', 'marks_wrong_status');
    $this->postJson('/api/v1/admin/marks/verify', $this->target)->assertOk()->assertJsonPath('data.status', 'verified')->assertJsonPath('data.can_edit', false);
    $this->putJson('/api/v1/admin/marks', $this->target + ['marks' => [['student_enrollment_id' => $this->one->id, 'written' => 10, 'mcq' => 1]]])
        ->assertStatus(409)->assertJsonPath('code', 'marks_locked');
    $this->postJson('/api/v1/admin/marks/approve', $this->target)->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson('/api/v1/admin/marks/reopen', $this->target)->assertOk()->assertJsonPath('data.status', 'draft');

    expect(ActivityLog::query()->where('module', 'exams')->whereIn('action', ['marks_submitted', 'marks_verified', 'marks_approved', 'marks_reopened'])->count())->toBe(4)
        ->and(ExamMark::query()->whereNotNull('approved_by')->count())->toBe(0);
});

it('separates the marks permissions', function () {
    signInWithPermissions(['exams.marks.read']);
    $this->getJson('/api/v1/admin/marks/exams')->assertOk();
    $this->getJson("/api/v1/admin/marks/grid?{$this->query}")->assertOk()->assertJsonPath('data.can_edit', false);
    $this->putJson('/api/v1/admin/marks', $this->target + ['marks' => []])->assertForbidden();
    $this->postJson('/api/v1/admin/marks/verify', $this->target)->assertForbidden();
});
