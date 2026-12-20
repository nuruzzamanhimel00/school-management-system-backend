<?php

namespace Database\Seeders;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\StudentStatus;
use App\Models\AcademicSession;
use App\Models\FeeInvoice;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\User;
use App\Services\Attendance\AttendanceCalendar;
use App\Services\Fees\InvoiceGenerator;
use App\Services\Fees\PaymentService;
use App\Services\Students\EnrollmentService;
use App\Services\Students\StudentIdentifiers;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Local-only history behind the dashboard graphs: admissions, tuition invoices and payments for the last six
 * months, and attendance up to today. It only adds rows, so it can be run again (for example to fill in a new
 * day). No e-mails are sent.
 */
class DashboardDemoSeeder extends Seeder
{
    /** New admissions wanted in each month of the window; the last one is the current month. */
    private const ADMISSIONS = [4, 6, 3, 5, 8, 4];

    /** Percentage of students who clear their dues in each of those months. */
    private const PAID_SHARE = [90, 75, 95, 70, 90, 50];

    private const NAMES = [
        ['Ayesha Rahman', 'আয়েশা রহমান', 'female'], ['Mahin Chowdhury', 'মাহিন চৌধুরী', 'male'], ['Tasnim Ahmed', 'তাসনিম আহমেদ', 'female'],
        ['Sakib Hasan', 'সাকিব হাসান', 'male'], ['Farzana Islam', 'ফারজানা ইসলাম', 'female'], ['Nayeem Uddin', 'নাঈম উদ্দিন', 'male'],
        ['Priya Das', 'প্রিয়া দাস', 'female'], ['Rakib Mia', 'রাকিব মিয়া', 'male'], ['Sumaiya Khatun', 'সুমাইয়া খাতুন', 'female'],
        ['Arafat Sarker', 'আরাফাত সরকার', 'male'],
    ];

    public function run(
        StudentIdentifiers $identifiers,
        EnrollmentService $enrollments,
        InvoiceGenerator $generator,
        PaymentService $payments,
        AttendanceCalendar $calendar,
    ): void {
        $session = AcademicSession::current();
        // Recorded as done by the usual demo office account, or by whichever admin was set up first.
        $admin = User::query()->where('email', 'admin@school.test')->first() ?? User::query()->adminSide()->orderBy('id')->first();

        if (app()->isProduction() || $session === null || $admin === null) {
            return;
        }

        $months = $this->months($session);

        $this->admissions($months, $session, $identifiers, $enrollments);
        $this->fees($months, $session, $generator, $payments, $admin);
        $this->studentAttendance($session, $calendar, $admin);
        $this->teacherAttendance($session, $calendar, $admin);
    }

    /**
     * The first day of each of the last six months that falls inside the session, oldest first, keyed by its
     * place in the six-month window.
     *
     * @return array<int, Carbon>
     */
    private function months(AcademicSession $session): array
    {
        $months = [];

        foreach (range(0, 5) as $index) {
            $month = Carbon::today()->startOfMonth()->subMonths(5 - $index);

            if ($month->gte(Carbon::parse($session->start_date)->startOfMonth())) {
                $months[$index] = $month;
            }
        }

        return $months;
    }

    /**
     * @param  array<int, Carbon>  $months
     */
    private function admissions(array $months, AcademicSession $session, StudentIdentifiers $identifiers, EnrollmentService $enrollments): void
    {
        $sections = Section::query()->whereHas('schoolClass', fn ($query) => $query->whereIn('level', [6, 7, 8]))
            ->with('schoolClass')->orderBy('school_class_id')->orderBy('name')->get();

        if ($sections->isEmpty()) {
            return;
        }

        $serial = 0;

        foreach ($months as $index => $month) {
            $existing = Student::query()->whereDate('admission_date', '>=', $month->toDateString())
                ->whereDate('admission_date', '<=', $month->copy()->endOfMonth()->toDateString())->count();
            $lastDay = min($month->daysInMonth, $month->isSameMonth(Carbon::today()) ? Carbon::today()->day : 31);

            for ($n = $existing; $n < self::ADMISSIONS[$index]; $n++, $serial++) {
                [$name, $nameBn, $gender] = self::NAMES[($index * 3 + $n) % count(self::NAMES)];
                $section = $sections[($index + $n) % $sections->count()];
                $phone = sprintf('0170%07d', $index * 100 + $n);

                $student = Student::query()->create([
                    'admission_no' => $identifiers->admissionNo(),
                    'student_uid' => $identifiers->studentUid(),
                    'name' => $name,
                    'name_bn' => $nameBn,
                    'date_of_birth' => sprintf('%d-%02d-15', $month->year - 6 - $section->schoolClass->level, $n % 12 + 1),
                    'gender' => $gender,
                    'father_name' => 'Md. Father of '.$name,
                    'father_phone' => $phone,
                    'mother_name' => 'Mst. Mother of '.$name,
                    'present_address' => 'Mirpur, Dhaka',
                    'permanent_address' => 'Mirpur, Dhaka',
                    'emergency_contact_name' => 'Md. Father of '.$name,
                    'emergency_contact_phone' => $phone,
                    'admission_date' => $month->copy()->day(1 + ($n * 5) % $lastDay)->toDateString(),
                    'status' => StudentStatus::Active->value,
                ]);

                $enrollments->enroll($student, $session->id, $section, null, $section->shift_id, $enrollments->nextRoll($session->id, $section->id));

                $guardian = Guardian::query()->create(['name' => 'Guardian of '.$name, 'phone' => $phone]);
                $student->guardians()->attach($guardian->id, ['relation' => 'father', 'is_primary' => true, 'can_receive_email' => false]);
            }
        }
    }

    /**
     * Month by month: bill tuition to everyone admitted by then, and let most of them pay what they owe.
     *
     * @param  array<int, Carbon>  $months
     */
    private function fees(array $months, AcademicSession $session, InvoiceGenerator $generator, PaymentService $payments, User $admin): void
    {
        $tuition = FeeType::query()->where('code', 'TUI')->value('id');

        if ($tuition === null) {
            return;
        }

        foreach ($months as $index => $month) {
            $key = $month->format('Y-m');
            $billed = FeeInvoice::query()->where('billing_month', $key)->pluck('student_id')->flip();
            $students = $this->activeEnrollments($session)
                ->filter(fn (StudentEnrollment $e) => $e->student->admission_date->lte($month->copy()->endOfMonth()));

            foreach ($students as $enrollment) {
                if ($billed->has($enrollment->student_id)) {
                    continue;
                }

                $generator->generate([
                    'academic_session_id' => $session->id,
                    'student_id' => $enrollment->student_id,
                    'fee_type_ids' => [$tuition],
                    'billing_month' => $key,
                    'issue_date' => $month->toDateString(),
                    'due_date' => $month->copy()->day(10)->toDateString(),
                ], $admin);
            }

            $current = $month->isSameMonth(Carbon::today());

            foreach ($students as $enrollment) {
                $id = $enrollment->student_id;
                $note = "Dashboard demo payment {$key}";

                // Students with a login keep this month's due, so their fee screen still has something to show.
                if (($id * 37 + $index * 11) % 100 >= self::PAID_SHARE[$index]
                    || ($current && $enrollment->student->user_id !== null)
                    || Payment::query()->where('student_id', $id)->where('note', $note)->exists()) {
                    continue;
                }

                $due = FeeInvoice::query()->where('student_id', $id)->where('billing_month', '<=', $key)
                    ->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial])->sum('due_total');

                if (Money::toCents((string) $due) <= 0) {
                    continue;
                }

                $day = $month->copy()->day(min($month->daysInMonth, 3 + $id % 20));
                $date = $current && ($id % 6 === 0 || $day->isFuture()) ? Carbon::today() : $day;

                $payments->create([
                    'student_id' => $id,
                    'payment_date' => $date->toDateString(),
                    'amount' => Money::fromCents(Money::toCents((string) $due)),
                    'method' => PaymentMethod::Cash->value,
                    'note' => $note,
                ], $admin, approveNow: true, notify: false);
            }
        }
    }

    /**
     * Every school day since the start of last month. One section is left unmarked today, so that taking
     * attendance can still be tried.
     */
    private function studentAttendance(AcademicSession $session, AttendanceCalendar $calendar, User $admin): void
    {
        $enrollments = $this->activeEnrollments($session);
        $unmarkedToday = Section::query()->whereHas('schoolClass', fn ($query) => $query->where('level', 6))->orderByDesc('name')->value('id');
        $rows = [];

        foreach ($this->schoolDays($session, $calendar) as $day) {
            $date = (new StudentAttendance)->fromDateTime($day);

            foreach ($enrollments as $enrollment) {
                if ($enrollment->student->admission_date->gt($day) || ($day->isToday() && $enrollment->section_id === $unmarkedToday)) {
                    continue;
                }

                $rows[] = [
                    'academic_session_id' => $session->id,
                    'student_enrollment_id' => $enrollment->id,
                    'student_id' => $enrollment->student_id,
                    'school_class_id' => $enrollment->school_class_id,
                    'section_id' => $enrollment->section_id,
                    'date' => $date,
                    'scope_key' => StudentAttendance::DAILY,
                    'status' => $this->status($enrollment->student_id, $day)->value,
                    'marked_by' => $admin->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        // The unique keys skip whatever is already marked.
        foreach (array_chunk($rows, 200) as $chunk) {
            StudentAttendance::query()->insertOrIgnore($chunk);
        }
    }

    /**
     * Today nobody is checked out yet, and the demo teacher login has no record, so "Check in" can be tried.
     */
    private function teacherAttendance(AcademicSession $session, AttendanceCalendar $calendar, User $admin): void
    {
        $teachers = Teacher::query()->with('user')->where('employment_status', 'active')->orderBy('id')->get();
        $rows = [];

        foreach ($this->schoolDays($session, $calendar) as $day) {
            $date = (new TeacherAttendance)->fromDateTime($day);

            foreach ($teachers as $teacher) {
                if ($day->isToday() && $teacher->user?->email === 'karim.hossain@school.test') {
                    continue;
                }

                $status = $this->status($teacher->id + 500, $day);
                $here = in_array($status, [AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::HalfDay], true);
                $late = $status === AttendanceStatus::Late;

                $rows[] = [
                    'teacher_id' => $teacher->id,
                    'date' => $date,
                    'status' => $status->value,
                    'check_in_at' => $here ? ($late ? '08:25' : '07:55') : null,
                    'check_out_at' => $here && ! $day->isToday() ? ($status === AttendanceStatus::HalfDay ? '12:00' : '15:05') : null,
                    'late_minutes' => $late ? 25 : 0,
                    'marked_by' => $admin->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            TeacherAttendance::query()->insertOrIgnore($chunk);
        }
    }

    /**
     * @return list<Carbon>
     */
    private function schoolDays(AcademicSession $session, AttendanceCalendar $calendar): array
    {
        $day = Carbon::today()->startOfMonth()->subMonth()->max(Carbon::parse($session->start_date));
        $days = [];

        for (; $day->lte(Carbon::today()); $day = $day->copy()->addDay()) {
            if (! $calendar->isOffDay($day)) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /** The same person and day always give the same answer, so a second run changes nothing. */
    private function status(int $personId, Carbon $day): AttendanceStatus
    {
        $roll = ($personId * 31 + $day->dayOfYear * 17) % 100;

        return match (true) {
            $roll < 6 => AttendanceStatus::Absent,
            $roll < 14 => AttendanceStatus::Late,
            $roll < 18 => AttendanceStatus::Leave,
            $roll < 21 => AttendanceStatus::HalfDay,
            default => AttendanceStatus::Present,
        };
    }

    /**
     * @return Collection<int, StudentEnrollment>
     */
    private function activeEnrollments(AcademicSession $session): Collection
    {
        return StudentEnrollment::query()->with('student')
            ->where('academic_session_id', $session->id)->where('status', EnrollmentStatus::Active)
            ->whereHas('student', fn ($query) => $query->where('status', StudentStatus::Active))
            ->orderBy('student_id')->get();
    }
}
