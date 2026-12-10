<?php

namespace Database\Seeders;

use App\Models\Expense;
use App\Models\SalarySheet;
use App\Models\SalaryStructure;
use App\Models\SchoolEvent;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Salary\SalaryPaymentService;
use App\Services\Salary\SalarySheetService;
use Illuminate\Database\Seeder;

/**
 * Local-only sample data for B6: salary structures for the demo teachers, last month approved and paid,
 * a few expenses and some published school events. Run after AcademicDemoSeeder. Safe to run again.
 */
class SalaryEventDemoSeeder extends Seeder
{
    public function run(SalarySheetService $sheets, SalaryPaymentService $payments): void
    {
        $admin = User::query()->where('email', 'admin@school.test')->first();

        if ($admin === null) {
            return;
        }

        $this->salaries($admin, $sheets, $payments);
        $this->expenses($admin);
        $this->events($admin);
    }

    private function salaries(User $admin, SalarySheetService $sheets, SalaryPaymentService $payments): void
    {
        if (SalaryStructure::query()->exists()) {
            return;
        }

        foreach (Teacher::query()->where('employment_status', 'active')->orderBy('employee_id')->get() as $index => $teacher) {
            $basic = 22000 + ($index % 4) * 2000;

            SalaryStructure::query()->create([
                'teacher_id' => $teacher->id,
                'basic_salary' => $basic,
                'house_rent' => $basic * 0.4,
                'medical_allowance' => 1500,
                'other_allowance' => 500,
                'effective_from' => now()->startOfYear()->toDateString(),
            ]);
        }

        $month = now()->subMonthNoOverflow()->format('Y-m');
        $sheets->generate($month, null);
        $ids = array_values(SalarySheet::query()->where('month', $month)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());

        if ($ids === []) {
            return;
        }

        $sheets->approve($ids, $admin);

        foreach (SalarySheet::query()->whereIn('id', $ids)->get() as $sheet) {
            $payments->pay($sheet->id, ['amount' => $sheet->net, 'payment_date' => now()->startOfMonth()->toDateString(), 'method' => 'bank'], $admin);
        }
    }

    private function expenses(User $admin): void
    {
        $expenses = [
            ['Electricity bill', 'utilities', 8500, 'bank'],
            ['Whiteboard markers and chalk', 'supplies', 1200, 'cash'],
            ['Classroom bench repair', 'maintenance', 3400, 'cash'],
        ];

        foreach ($expenses as $offset => [$title, $category, $amount, $method]) {
            Expense::query()->firstOrCreate(['title' => $title], [
                'category' => $category,
                'amount' => $amount,
                'expense_date' => now()->subDays($offset + 1)->toDateString(),
                'method' => $method,
                'created_by' => $admin->id,
            ]);
        }
    }

    private function events(User $admin): void
    {
        $events = [
            ['Annual Sports Day', 'বার্ষিক ক্রীড়া প্রতিযোগিতা', 'sports', 14, 'School playground', 'Track and field events for all classes. Guardians are welcome.', 'সব শ্রেণির জন্য দৌড় ও মাঠের খেলা। অভিভাবকগণ আমন্ত্রিত।'],
            ['Cultural Evening', 'সাংস্কৃতিক সন্ধ্যা', 'cultural', 30, 'Auditorium', 'Songs, recitation and drama by the students.', 'শিক্ষার্থীদের গান, আবৃত্তি ও নাটক।'],
            ['Science Fair', 'বিজ্ঞান মেলা', 'educational', -20, 'Science building', 'Projects made by classes six to ten.', 'ষষ্ঠ থেকে দশম শ্রেণির শিক্ষার্থীদের প্রকল্প প্রদর্শনী।'],
        ];

        foreach ($events as [$title, $titleBn, $category, $days, $location, $description, $descriptionBn]) {
            SchoolEvent::query()->firstOrCreate(['title' => $title], [
                'title_bn' => $titleBn,
                'description' => $description,
                'description_bn' => $descriptionBn,
                'category' => $category,
                'start_at' => now()->addDays($days)->setTime(10, 0),
                'end_at' => now()->addDays($days)->setTime(14, 0),
                'location' => $location,
                'is_public' => true,
                'is_published' => true,
                'created_by' => $admin->id,
            ]);
        }
    }
}
