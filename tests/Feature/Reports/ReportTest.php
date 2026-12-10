<?php

use App\Enums\SystemRole;
use App\Exceptions\DomainException;
use App\Models\ClassTeacherAssignment;
use App\Models\Expense;
use App\Models\FeeInvoice;
use App\Models\FeeType;
use App\Models\Refund;
use App\Services\Reports\ReportData;
use App\Services\Reports\ReportFiles;
use Database\Seeders\ExamSeeder;
use Database\Seeders\FeeSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

require_once __DIR__.'/../Pdf/helpers.php';
require_once __DIR__.'/../Fees/helpers.php';

beforeEach(function (): void {
    Queue::fake();
    $this->seed(ExamSeeder::class);
    $this->travelTo('2030-06-05 09:00:00');
});

function reportSheet(TestResponse $response): Worksheet
{
    $response->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment; filename="')->toEndWith('.xlsx"');
    $bytes = (string) $response->getContent();
    expect(substr($bytes, 0, 2))->toBe('PK');

    $path = tempnam(sys_get_temp_dir(), 'rep');
    file_put_contents($path, $bytes);
    $sheet = IOFactory::createReader('Xlsx')->load($path)->getActiveSheet();
    unlink($path);

    return $sheet;
}

it('lists only the reports the user may run', function () {
    makeSession();

    signInAs(SystemRole::Admin);
    $this->getJson('/api/v1/admin/reports')->assertOk()->assertJsonCount(14, 'data')
        ->assertJsonPath('data.0.group', 'students')->assertJsonPath('data.0.report', 'list')->assertJsonPath('data.0.label', 'Student list')
        ->assertJsonPath('data.0.filters.0.type', 'session')->assertJsonPath('data.0.filters.0.options.0.label', '2030');
    $this->getJson('/api/v1/admin/reports', ['Accept-Language' => 'bn'])->assertJsonPath('data.0.label', 'শিক্ষার্থী তালিকা');

    signInAs(SystemRole::Accountant);
    $this->getJson('/api/v1/admin/reports')->assertOk()->assertJsonCount(4, 'data')->assertJsonPath('data.0.group', 'financial');
    $this->getJson('/api/v1/admin/reports/students/list')->assertForbidden();
    $this->getJson('/api/v1/admin/reports/financial/dues')->assertOk();

    signInAs(SystemRole::VicePrincipal);
    $this->getJson('/api/v1/admin/reports')->assertOk()->assertJsonCount(10, 'data');
    $this->getJson('/api/v1/admin/reports/financial/dues')->assertForbidden();

    signInAs(SystemRole::Teacher);
    $this->getJson('/api/v1/admin/reports')->assertForbidden();
    $this->getJson('/api/v1/admin/reports/students/list')->assertForbidden();
});

it('validates the filters and knows no other reports', function () {
    signInAs(SystemRole::Admin);

    $this->getJson('/api/v1/admin/reports/students/nothing')->assertNotFound();
    $this->getJson('/api/v1/admin/reports/students/admissions')->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
    $this->getJson('/api/v1/admin/reports/students/admissions?from=2030-02-01&to=2030-01-01')->assertUnprocessable()->assertJsonValidationErrors('to');
    $this->getJson('/api/v1/admin/reports/students/list?status=gone&section_id=999')->assertUnprocessable()->assertJsonValidationErrors(['status', 'section_id']);
    $this->getJson('/api/v1/admin/reports/students/list?format=csv')->assertUnprocessable()->assertJsonValidationErrors('format');
});

it('returns every report as a table, a PDF and an Excel file in both languages', function () {
    $this->seed(FeeSeeder::class);
    $exam = printableExam();
    $fx = $exam + ['types' => FeeType::query()->get()->keyBy('code')];
    feeStructure($fx, $fx['types']['TUI'], '1000.00', $fx['class']->id);
    ClassTeacherAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $fx['teacher']->id]);
    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx))->assertCreated();
    Expense::query()->create(['title' => 'Chalk', 'category' => 'supplies', 'amount' => '250.50', 'expense_date' => '2030-06-02', 'method' => 'cash']);

    $queries = [
        'students/list' => "section_id={$fx['section']->id}",
        'students/class-wise' => '',
        'students/admissions' => 'from=2000-01-01&to=2031-01-01',
        'attendance/daily' => 'date=2030-06-05',
        'attendance/monthly' => "month=2030-06&section_id={$fx['section']->id}",
        'attendance/teachers' => 'month=2030-06',
        'exams/results' => "exam_id={$exam['exam']->id}&school_class_id={$exam['class']->id}",
        'exams/merit-list' => "exam_id={$exam['exam']->id}&school_class_id={$exam['class']->id}",
        'financial/collection' => 'from=2030-01-01&to=2030-12-31',
        'financial/dues' => '',
        'financial/income' => 'year=2030',
        'financial/expense' => 'year=2030',
        'teachers/list' => '',
        'teachers/assignments' => '',
    ];

    foreach ($queries as $report => $query) {
        foreach (['en', 'bn'] as $locale) {
            $headers = ['Accept-Language' => $locale];
            $url = "/api/v1/admin/reports/$report?$query";

            $this->getJson($url, $headers)->assertOk()
                ->assertJsonStructure(['data' => ['title', 'filters', 'columns' => [['key', 'label', 'align']], 'rows', 'summary']]);
            assertPdf($this->get("$url&format=pdf", $headers));
            reportSheet($this->get("$url&format=xlsx", $headers));
        }
    }
});

it('counts collections, refunds, dues and expenses', function () {
    $fx = feeFixture();
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/invoices/generate', billPayload($fx))->assertCreated();
    $payment = $this->postJson('/api/v1/admin/payments', [
        'student_id' => $fx['first']->student_id, 'payment_date' => '2030-06-03', 'amount' => '400', 'method' => 'cash',
    ])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/admin/payments/$payment/verify")->assertOk();
    $this->postJson("/api/v1/admin/payments/$payment/approve")->assertOk();
    Refund::query()->create([
        'payment_id' => $payment, 'amount' => '50.00', 'reason' => 'Extra', 'status' => 'paid', 'requested_by' => auth()->id(), 'refunded_at' => '2030-06-04 10:00:00',
    ]);
    Expense::query()->create(['title' => 'Chalk', 'category' => 'supplies', 'amount' => '250.50', 'expense_date' => '2030-06-02', 'method' => 'cash']);

    $this->getJson('/api/v1/admin/reports/financial/collection?from=2030-06-01&to=2030-06-30')->assertOk()
        ->assertJsonPath('data.rows.0.amount', '400.00')->assertJsonPath('data.filters.0.value', '2030-06-01')
        ->assertJsonPath('data.summary.2.value', '400.00');
    $this->getJson('/api/v1/admin/reports/financial/income?year=2030')->assertOk()
        ->assertJsonPath('data.rows.5.month', 'June')->assertJsonPath('data.rows.5.net', '350.00')->assertJsonPath('data.summary.2.value', '350.00');
    $this->getJson('/api/v1/admin/reports/financial/dues')->assertOk()->assertJsonCount(2, 'data.rows')
        ->assertJsonPath('data.summary.2.value', FeeInvoice::query()->sum('due_total') == 1600 ? '1600.00' : '0');
    $this->getJson('/api/v1/admin/reports/financial/expense?year=2030')->assertOk()
        ->assertJsonPath('data.rows.5.supplies', '250.50')->assertJsonPath('data.rows.5.total', '250.50');

    $sheet = reportSheet($this->get('/api/v1/admin/reports/financial/collection?from=2030-06-01&to=2030-06-30&format=xlsx'));
    // Title, two filters, blank, headings, then the first payment.
    expect($sheet->getCell('F6')->getValue())->toEqual(400)
        ->and($sheet->getCell('F6')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and($sheet->getCell('E6')->getValue())->toBe('Cash');
});

it('never lets typed text become a spreadsheet formula and keeps marks numeric', function () {
    $fx = routineFixture();
    $exam = printableExam(fx: $fx);
    enrollStudent($fx, ['name' => '=HYPERLINK("http://example.test","x")', 'father_name' => '@SUM(1+1)'], 1);

    $sheet = reportSheet($this->get("/api/v1/admin/reports/students/list?section_id={$fx['section']->id}&format=xlsx"));
    // Title, one filter, blank, headings, then the student.
    expect($sheet->getCell('C5')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('C5')->getValue())->toBe('=HYPERLINK("http://example.test","x")')
        ->and($sheet->getCell('H5')->getDataType())->toBe(DataType::TYPE_STRING);

    $results = reportSheet($this->get("/api/v1/admin/reports/exams/results?exam_id={$exam['exam']->id}&school_class_id={$exam['class']->id}&format=xlsx"));
    // Title, two filters, blank, headings, then the first result.
    expect($results->getCell('E6')->getDataType())->toBe(DataType::TYPE_NUMERIC)->and($results->getCell('E6')->getValue())->toEqual(85);
});

it('refuses a PDF of a very long report', function () {
    $rows = array_fill(0, 2001, ['name' => 'x']);
    $report = new ReportData('Long', [], [['key' => 'name', 'label' => 'Name', 'type' => 'text']], $rows, []);

    expect(fn () => app(ReportFiles::class)->pdf($report, 'long'))
        ->toThrow(fn (DomainException $e) => expect($e->errorCode)->toBe('report_too_large')->and($e->status)->toBe(422));
});
