<?php

use App\Enums\SystemRole;
use App\Models\CertificateTemplate;
use App\Models\ExamResult;
use App\Models\FeeInvoice;
use App\Models\SalaryStructure;
use App\Models\User;
use Database\Seeders\ExamSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/helpers.php';
require_once __DIR__.'/../Fees/helpers.php';

beforeEach(function (): void {
    Queue::fake();
    $this->seed(ExamSeeder::class);
    $this->travelTo('2030-06-01 09:00:00');
});

it('prints a marksheet for the admin, the student and the guardian only', function () {
    $fx = printableExam();
    $own = ExamResult::query()->where('student_enrollment_id', $fx['students']['first']->id)->firstOrFail();
    $other = ExamResult::query()->where('student_enrollment_id', $fx['students']['second']->id)->firstOrFail();

    assertPdf($this->get("/api/v1/admin/results/records/{$own->id}/pdf"));
    assertPdf($this->get("/api/v1/admin/results/records/{$own->id}/pdf", ['Accept-Language' => 'bn']));

    studentLogin($fx['students']['first']->student);
    assertPdf($this->get("/api/v1/student/results/{$own->id}/pdf"));
    $this->getJson("/api/v1/student/results/{$other->id}/pdf")->assertNotFound();
    $this->getJson("/api/v1/admin/results/records/{$own->id}/pdf")->assertForbidden();

    $parent = guardianWithChild($fx);
    $child = $fx['students']['first']->student;
    $child->guardians()->attach($parent['guardian']->id, ['relation' => 'father', 'is_primary' => true, 'can_receive_email' => true]);
    Sanctum::actingAs($parent['user']);
    assertPdf($this->get("/api/v1/parent/children/{$child->id}/results/{$own->id}/pdf"));
    $this->getJson("/api/v1/parent/children/{$child->id}/results/{$other->id}/pdf")->assertNotFound();
    $this->getJson("/api/v1/parent/children/{$other->student_id}/results/{$other->id}/pdf")->assertNotFound();
});

it('hides an unpublished marksheet from the student', function () {
    $fx = printableExam(publish: false);
    $result = ExamResult::query()->where('student_enrollment_id', $fx['students']['first']->id)->firstOrFail();

    assertPdf($this->get("/api/v1/admin/results/records/{$result->id}/pdf"));
    studentLogin($fx['students']['first']->student);
    $this->getJson("/api/v1/student/results/{$result->id}/pdf")->assertNotFound();
});

it('prints certificates with the same visibility as the JSON endpoints', function () {
    $fx = routineFixture();
    $student = enrollStudent($fx, ['name' => 'Rahim', 'name_bn' => 'রহিম'])->student;
    $stranger = enrollStudent($fx)->student;
    signInAs(SystemRole::Admin);
    $id = $this->postJson('/api/v1/admin/certificates', [
        'certificate_template_id' => CertificateTemplate::query()->where('type', 'testimonial')->value('id'),
        'subject_type' => 'student', 'subject_id' => $student->id, 'issued_date' => '2030-03-01',
    ])->assertCreated()->json('data.id');

    assertPdf($this->get("/api/v1/admin/certificates/$id/pdf"));
    assertPdf($this->get("/api/v1/admin/certificates/$id/pdf", ['Accept-Language' => 'bn']));

    studentLogin($student);
    assertPdf($this->get("/api/v1/student/certificates/$id/pdf"));
    studentLogin($stranger);
    $this->getJson("/api/v1/student/certificates/$id/pdf")->assertNotFound();

    signInAs(SystemRole::Admin);
    $this->postJson("/api/v1/admin/certificates/$id/revoke", ['reason' => 'Wrong'])->assertOk();
    assertPdf($this->get("/api/v1/admin/certificates/$id/pdf"));
    studentLogin($student);
    $this->getJson("/api/v1/student/certificates/$id/pdf")->assertNotFound();
});

it('prints invoices and receipts of the own child only, receipts only once approved', function () {
    $fx = feeFixture();
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx))->assertCreated();
    $invoice = FeeInvoice::query()->where('student_id', $fx['first']->student_id)->firstOrFail();
    $foreign = FeeInvoice::query()->where('student_id', $fx['second']->student_id)->firstOrFail();
    $payment = $this->postJson('/api/v1/admin/payments', [
        'student_id' => $fx['first']->student_id, 'payment_date' => '2030-06-01', 'amount' => '400', 'method' => 'cash',
    ])->assertCreated()->json('data.id');

    assertPdf($this->get("/api/v1/admin/invoices/{$invoice->id}/pdf"));
    assertPdf($this->get("/api/v1/admin/invoices/{$invoice->id}/pdf", ['Accept-Language' => 'bn']));
    $this->getJson("/api/v1/admin/payments/$payment/receipt/pdf")->assertStatus(409)->assertJsonPath('code', 'payment_not_approved');
    $this->postJson("/api/v1/admin/payments/$payment/verify")->assertOk();
    $this->postJson("/api/v1/admin/payments/$payment/approve")->assertOk();
    assertPdf($this->get("/api/v1/admin/payments/$payment/receipt/pdf"));

    studentLogin($fx['first']->student);
    assertPdf($this->get("/api/v1/student/fees/invoices/{$invoice->id}/pdf"));
    assertPdf($this->get("/api/v1/student/fees/receipts/$payment/pdf"));
    $this->getJson("/api/v1/student/fees/invoices/{$foreign->id}/pdf")->assertNotFound();

    studentLogin($fx['second']->student);
    $this->getJson("/api/v1/student/fees/receipts/$payment/pdf")->assertNotFound();

    $parent = guardianWithChild($fx);
    $child = $fx['first']->student;
    $child->guardians()->attach($parent['guardian']->id, ['relation' => 'father', 'is_primary' => true, 'can_receive_email' => true]);
    Sanctum::actingAs($parent['user']);
    assertPdf($this->get("/api/v1/parent/children/{$child->id}/fees/invoices/{$invoice->id}/pdf"));
    assertPdf($this->get("/api/v1/parent/children/{$child->id}/fees/receipts/$payment/pdf"));
    $this->getJson("/api/v1/parent/children/{$child->id}/fees/invoices/{$foreign->id}/pdf")->assertNotFound();
});

it('prints a payslip only with the salary permission', function () {
    $teacher = makeTeacher(['name_bn' => 'করিম']);
    signInAs(SystemRole::Admin);
    SalaryStructure::query()->create([
        'teacher_id' => $teacher->id, 'basic_salary' => 20000, 'house_rent' => 8000, 'medical_allowance' => 1500,
        'other_allowance' => 500, 'effective_from' => '2030-01-01',
    ]);
    $this->postJson('/api/v1/admin/salary-adjustments', ['teacher_id' => $teacher->id, 'month' => '2030-03', 'type' => 'bonus', 'amount' => '1000'])->assertCreated();
    $this->postJson('/api/v1/admin/salary-sheets/generate', ['month' => '2030-03'])->assertOk();
    $sheet = $this->getJson('/api/v1/admin/salary-sheets')->json('data.0.id');
    $this->postJson('/api/v1/admin/salary-sheets/approve', ['ids' => [$sheet]])->assertOk();
    $this->postJson("/api/v1/admin/salary-sheets/$sheet/payments", ['amount' => '100', 'payment_date' => '2030-04-02', 'method' => 'bank', 'reference' => 'B-1'])->assertSuccessful();

    assertPdf($this->get("/api/v1/admin/salary-sheets/$sheet/pdf"));
    assertPdf($this->get("/api/v1/admin/salary-sheets/$sheet/pdf", ['Accept-Language' => 'bn']));

    signInWithPermissions(['reports.students.read']);
    $this->getJson("/api/v1/admin/salary-sheets/$sheet/pdf")->assertForbidden();
});

it('prints ID cards with photos from local storage', function () {
    Storage::fake('public');
    $fx = routineFixture();
    $student = enrollStudent($fx, ['name_bn' => 'রহিম'])->student;
    $student->attachImage(UploadedFile::fake()->image('p.jpg', 600, 700));
    $missing = enrollStudent($fx)->student->attachImage(UploadedFile::fake()->image('gone.jpg'));
    Storage::disk('public')->delete($missing->getPathRelativeToRoot());
    signInAs(SystemRole::Admin);

    $withPhoto = assertPdf($this->get("/api/v1/admin/id-cards/students/pdf?section_id={$fx['section']->id}"));
    expect($withPhoto)->toContain('/Subtype /Image');
    assertPdf($this->get("/api/v1/admin/id-cards/students/pdf?student_id={$student->id}", ['Accept-Language' => 'bn']));
    assertPdf($this->get('/api/v1/admin/id-cards/teachers/pdf'));
    assertPdf($this->get("/api/v1/admin/id-cards/teachers/pdf?teacher_id={$fx['teacher']->id}"));
    $this->getJson('/api/v1/admin/id-cards/students/pdf')->assertUnprocessable()->assertJsonValidationErrors('section_id');

    studentLogin($student);
    assertPdf($this->get('/api/v1/student/id-card/pdf'));
    $this->getJson('/api/v1/teacher/id-card/pdf')->assertForbidden();

    Sanctum::actingAs($fx['teacher']->user);
    assertPdf($this->get('/api/v1/teacher/id-card/pdf'));
    $this->getJson('/api/v1/student/id-card/pdf')->assertForbidden();
});

it('refuses documents to users without the permission', function () {
    Sanctum::actingAs(User::factory()->withRole(SystemRole::Teacher)->create());

    foreach (['results/records/1', 'certificates/1', 'payments/1/receipt', 'invoices/1', 'salary-sheets/1', 'id-cards/teachers'] as $path) {
        $this->getJson("/api/v1/admin/$path/pdf")->assertForbidden();
    }
});
