<?php

use App\Enums\SystemRole;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentPromotion;

/**
 * Class 1 (fixture) in session 2030 → next session 2031 with a class-2 section; the repeat section is another class-1 section.
 *
 * @return array<string, mixed>
 */
function promotionFixture(): array
{
    $fx = routineFixture();
    $next = AcademicSession::factory()->create(['name' => '2031', 'start_date' => '2031-01-01', 'end_date' => '2031-12-31', 'is_current' => false, 'status' => 'upcoming']);
    $classTwo = SchoolClass::factory()->create();
    $target = Section::factory()->create(['school_class_id' => $classTwo->id, 'name' => 'A']);
    $repeat = Section::factory()->create(['school_class_id' => $fx['class']->id, 'name' => 'R']);

    return $fx + ['next' => $next, 'classTwo' => $classTwo, 'target' => $target, 'repeat' => $repeat];
}

it('lists the students to review', function () {
    $fx = promotionFixture();
    enrollStudent($fx, ['name' => 'First']);
    enrollStudent($fx, ['name' => 'Second']);
    signInAs(SystemRole::Admin);

    $this->getJson("/api/v1/admin/students/promotion/preview?academic_session_id={$fx['session']->id}&school_class_id={$fx['class']->id}")
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.roll_no', 1);
});

it('promotes, repeats and graduates in one run and keeps the history', function () {
    $fx = promotionFixture();
    $promoted = enrollStudent($fx);
    $repeated = enrollStudent($fx);
    $graduated = enrollStudent($fx);
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/students/promotion', [
        'from_session_id' => $fx['session']->id, 'to_session_id' => $fx['next']->id, 'school_class_id' => $fx['class']->id,
        'to_school_class_id' => $fx['classTwo']->id, 'to_section_id' => $fx['target']->id, 'repeat_section_id' => $fx['repeat']->id,
        'items' => [
            ['student_id' => $promoted->student_id, 'outcome' => 'promoted'],
            ['student_id' => $repeated->student_id, 'outcome' => 'repeated'],
            ['student_id' => $graduated->student_id, 'outcome' => 'graduated'],
        ],
    ])->assertOk()->assertJsonPath('data.promoted', 1)->assertJsonPath('data.repeated', 1)->assertJsonPath('data.graduated', 1)->assertJsonCount(0, 'data.skipped');

    $newPromoted = StudentEnrollment::query()->where('student_id', $promoted->student_id)->where('academic_session_id', $fx['next']->id)->firstOrFail();
    $newRepeated = StudentEnrollment::query()->where('student_id', $repeated->student_id)->where('academic_session_id', $fx['next']->id)->firstOrFail();

    expect($newPromoted->section_id)->toBe($fx['target']->id)->and($newPromoted->roll_no)->toBe(1)
        ->and($newPromoted->promoted_from_enrollment_id)->toBe($promoted->id)
        ->and($newRepeated->section_id)->toBe($fx['repeat']->id)
        ->and(StudentEnrollment::query()->where('student_id', $graduated->student_id)->where('academic_session_id', $fx['next']->id)->exists())->toBeFalse()
        ->and($promoted->fresh()->status->value)->toBe('promoted')
        ->and($repeated->fresh()->status->value)->toBe('repeated')
        ->and($graduated->fresh()->status->value)->toBe('graduated')
        ->and(Student::query()->find($graduated->student_id)->status->value)->toBe('graduated')
        ->and(StudentPromotion::query()->count())->toBe(3);
});

it('does not promote a student twice and reports skipped ones', function () {
    $fx = promotionFixture();
    $one = enrollStudent($fx);
    signInAs(SystemRole::Admin);

    $payload = [
        'from_session_id' => $fx['session']->id, 'to_session_id' => $fx['next']->id, 'school_class_id' => $fx['class']->id,
        'to_school_class_id' => $fx['classTwo']->id, 'to_section_id' => $fx['target']->id,
        'items' => [['student_id' => $one->student_id, 'outcome' => 'promoted'], ['student_id' => 99999, 'outcome' => 'promoted']],
    ];

    $this->postJson('/api/v1/admin/students/promotion', $payload)->assertOk()->assertJsonPath('data.promoted', 1)->assertJsonPath('data.skipped.0.reason', 'not_enrolled_in_source');

    // The old enrollment is no longer active, so a second run finds nothing to move.
    $this->postJson('/api/v1/admin/students/promotion', $payload)->assertOk()->assertJsonPath('data.promoted', 0);
    expect(StudentEnrollment::query()->where('academic_session_id', $fx['next']->id)->count())->toBe(1);
});

it('validates the target of a promotion', function () {
    $fx = promotionFixture();
    $one = enrollStudent($fx);
    signInAs(SystemRole::Admin);

    $base = ['from_session_id' => $fx['session']->id, 'school_class_id' => $fx['class']->id, 'items' => [['student_id' => $one->student_id, 'outcome' => 'promoted']]];

    $this->postJson('/api/v1/admin/students/promotion', $base + ['to_session_id' => $fx['session']->id, 'to_school_class_id' => $fx['classTwo']->id, 'to_section_id' => $fx['target']->id])
        ->assertUnprocessable()->assertJsonPath('code', 'promotion_sessions');

    // The target section belongs to class two, not to the class given as target.
    $this->postJson('/api/v1/admin/students/promotion', $base + ['to_session_id' => $fx['next']->id, 'to_school_class_id' => $fx['class']->id, 'to_section_id' => $fx['target']->id])
        ->assertUnprocessable()->assertJsonPath('code', 'section_class_mismatch');

    // A "promoted" student without a target section cannot be placed anywhere, and nothing is saved.
    $this->postJson('/api/v1/admin/students/promotion', $base + ['to_session_id' => $fx['next']->id])->assertUnprocessable()->assertJsonPath('code', 'promotion_target_class');
    expect(StudentEnrollment::query()->where('academic_session_id', $fx['next']->id)->count())->toBe(0)->and($one->fresh()->status->value)->toBe('active');
});
