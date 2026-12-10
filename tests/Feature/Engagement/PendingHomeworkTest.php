<?php

use App\Enums\SystemRole;
use App\Models\Homework;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('counts open homework of the student on the dashboard', function () {
    $fx = routineFixture();
    $user = User::factory()->withRole(SystemRole::Student)->create();
    enrollStudent($fx, ['user_id' => $user->id]);

    Homework::query()->create([
        'academic_session_id' => $fx['session']->id, 'school_class_id' => $fx['class']->id, 'section_id' => $fx['section']->id,
        'subject_id' => $fx['subject']->id, 'teacher_id' => $fx['teacher']->id, 'type' => 'homework', 'title' => 'Chapter 1',
        'due_at' => now()->addWeek(), 'allow_late' => false, 'status' => 'published',
    ]);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/student/dashboard')->assertOk()->assertJsonPath('data.pending_homework', 1);
});
