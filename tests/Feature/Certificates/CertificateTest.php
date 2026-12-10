<?php

use App\Enums\SystemRole;
use App\Models\CertificateTemplate;
use App\Models\StudentTransfer;
use App\Models\User;
use Database\Seeders\ExamSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(ExamSeeder::class);
});

function templateId(string $type): int
{
    return (int) CertificateTemplate::query()->where('type', $type)->value('id');
}

/** @return array<string, mixed> */
function issuePayload(string $type, int $studentId, array $extra = []): array
{
    return $extra + ['certificate_template_id' => templateId($type), 'subject_type' => 'student', 'subject_id' => $studentId, 'issued_date' => '2030-03-01'];
}

it('rejects unknown placeholders and protects templates in use', function () {
    $fx = routineFixture();
    $student = enrollStudent($fx)->student;
    signInAs(SystemRole::Admin);
    $payload = ['type' => 'testimonial', 'name' => 'Short', 'title' => 'Short', 'body' => 'Dear {{name}}, {{salary}}'];

    $this->postJson('/api/v1/admin/certificate-templates', $payload)->assertStatus(422)->assertJsonValidationErrors('body');
    $this->postJson('/api/v1/admin/certificate-templates', ['body' => 'Dear {{ name }}'] + $payload)->assertCreated();
    $this->getJson('/api/v1/admin/certificate-templates/placeholders')->assertOk()->assertJsonPath('data.testimonial.0', 'name');

    $this->postJson('/api/v1/admin/certificates', issuePayload('testimonial', $student->id))->assertCreated();
    $this->deleteJson('/api/v1/admin/certificate-templates/'.templateId('testimonial'))->assertStatus(409)->assertJsonPath('code', 'in_use');
});

it('issues numbered certificates whose wording never changes', function () {
    $fx = routineFixture();
    $student = enrollStudent($fx, ['name' => 'Rahim Uddin'])->student;
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/certificates', issuePayload('testimonial', $student->id))->assertCreated()
        ->assertJsonPath('data.certificate_no', 'TST-2030-0001')->assertJsonPath('data.holder.id_no', $student->student_uid);
    $id = $this->postJson('/api/v1/admin/certificates', issuePayload('testimonial', $student->id))->assertCreated()
        ->assertJsonPath('data.certificate_no', 'TST-2030-0002')->json('data.id');

    $student->forceFill(['name' => 'Changed Name'])->save();
    expect($this->getJson("/api/v1/admin/certificates/$id")->json('data.body'))->toContain('Rahim Uddin')->not->toContain('{{');

    $this->getJson('/api/v1/admin/certificates?search=0002')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/admin/certificates?search=Changed&filter[type]=testimonial')->assertJsonPath('meta.total', 2);
    $this->postJson('/api/v1/admin/certificates', issuePayload('testimonial', $student->id, ['subject_type' => 'teacher']))
        ->assertStatus(422)->assertJsonPath('code', 'students_only');
});

it('issues one live transfer certificate after an outward transfer', function () {
    $fx = routineFixture();
    $student = enrollStudent($fx)->student;
    signInAs(SystemRole::Admin);
    $payload = issuePayload('transfer_certificate', $student->id);

    $this->postJson('/api/v1/admin/certificates', $payload)->assertStatus(422)->assertJsonPath('code', 'student_not_transferred');
    $this->postJson("/api/v1/admin/students/{$student->id}/transfer", ['type' => 'out', 'transfer_date' => '2030-02-20', 'destination_school' => 'City School', 'reason' => 'Family moved'])->assertOk();

    $response = $this->postJson('/api/v1/admin/certificates', $payload)->assertCreated()->assertJsonPath('data.certificate_no', 'TC-2030-0001');
    expect($response->json('data.body'))->toContain('City School')->toContain('20/02/2030');
    $id = $response->json('data.id');
    expect(StudentTransfer::query()->value('certificate_id'))->toBe($id);

    $this->postJson('/api/v1/admin/certificates', $payload)->assertStatus(409)->assertJsonPath('code', 'certificate_exists');
    $this->postJson("/api/v1/admin/certificates/$id/revoke", ['reason' => 'Wrong date'])->assertOk()->assertJsonPath('data.status', 'revoked');
    $this->postJson("/api/v1/admin/certificates/$id/revoke", ['reason' => 'Again'])->assertStatus(409);
    expect(StudentTransfer::query()->value('certificate_id'))->toBeNull();
    $this->postJson('/api/v1/admin/certificates', $payload)->assertCreated()->assertJsonPath('data.certificate_no', 'TC-2030-0002');
});

it('shows students and parents only their own valid certificates, ID card and documents', function () {
    Storage::fake('local');
    $fx = routineFixture();
    ['user' => $parent, 'student' => $child] = guardianWithChild($fx);
    $other = enrollStudent($fx)->student;
    $user = User::factory()->withRole(SystemRole::Student)->create();
    $child->forceFill(['user_id' => $user->id])->save();
    $admin = signInAs(SystemRole::Admin);

    $mine = $this->postJson('/api/v1/admin/certificates', issuePayload('character_certificate', $child->id))->assertCreated()->json('data.id');
    $revoked = $this->postJson('/api/v1/admin/certificates', issuePayload('testimonial', $child->id))->json('data.id');
    $this->postJson("/api/v1/admin/certificates/$revoked/revoke", ['reason' => 'Mistake'])->assertOk();
    $theirs = $this->postJson('/api/v1/admin/certificates', issuePayload('testimonial', $other->id))->json('data.id');
    $this->postJson("/api/v1/admin/students/{$child->id}/documents", ['file' => UploadedFile::fake()->create('birth.pdf', 10, 'application/pdf'), 'type' => 'birth_certificate'])->assertCreated();
    $this->postJson("/api/v1/admin/students/{$other->id}/documents", ['file' => UploadedFile::fake()->create('other.pdf', 10, 'application/pdf'), 'type' => 'birth_certificate'])->assertCreated();

    $this->getJson("/api/v1/admin/id-cards/students?section_id={$fx['section']->id}")->assertOk()->assertJsonCount(2, 'data.cards');
    $this->getJson("/api/v1/admin/id-cards/students?student_id={$child->id}")->assertJsonPath('data.cards.0.id_no', $child->student_uid);
    $this->getJson("/api/v1/admin/id-cards/teachers?teacher_id={$fx['teacher']->id}")->assertJsonPath('data.cards.0.id_no', $fx['teacher']->employee_id);
    $this->getJson('/api/v1/admin/id-cards/students')->assertStatus(422);

    Sanctum::actingAs($user);
    $this->getJson('/api/v1/student/certificates')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine);
    $this->getJson("/api/v1/student/certificates/$revoked")->assertNotFound();
    $this->getJson("/api/v1/student/certificates/$theirs")->assertNotFound();
    $this->getJson('/api/v1/student/id-card')->assertJsonPath('data.cards.0.section.name', 'A');
    $documents = $this->getJson('/api/v1/student/documents')->assertJsonCount(1, 'data')->json('data');
    $this->get($documents[0]['download_url'])->assertOk()->assertDownload('birth.pdf');
    $this->getJson('/api/v1/student/documents/'.($documents[0]['id'] + 1).'/download')->assertNotFound();

    Sanctum::actingAs($parent);
    $this->getJson("/api/v1/parent/children/{$child->id}/certificates")->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/parent/children/{$child->id}/certificates/$mine")->assertOk();
    $this->getJson("/api/v1/parent/children/{$child->id}/certificates/$theirs")->assertNotFound();
    $this->getJson("/api/v1/parent/children/{$other->id}/certificates")->assertNotFound();

    Sanctum::actingAs($fx['teacher']->user);
    $this->getJson('/api/v1/teacher/id-card')->assertOk()->assertJsonPath('data.cards.0.id_no', $fx['teacher']->employee_id);
    $this->getJson('/api/v1/admin/certificates')->assertForbidden();

    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/certificates')->assertJsonPath('meta.total', 3);
});
