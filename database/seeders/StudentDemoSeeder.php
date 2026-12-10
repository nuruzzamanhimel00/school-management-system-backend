<?php

namespace Database\Seeders;

use App\Enums\SystemRole;
use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\Guardian;
use App\Models\Notice;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\User;
use App\Services\Attendance\AttendanceCalendar;
use App\Services\Students\EnrollmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Local-only sample data for B3: twelve Class 6 students (sections A and B) with guardians (two guardian
 * logins, password "Password@123"; one of them has two children), recent attendance, notices and one
 * pending admission application. Run after AcademicDemoSeeder. No e-mails are queued.
 */
class StudentDemoSeeder extends Seeder
{
    private const FIRST_NAMES = ['Rafi', 'Tanvir', 'Sadia', 'Nusrat', 'Imran', 'Mim', 'Arif', 'Lima', 'Sohan', 'Rima', 'Fahim', 'Jannat'];

    public function run(EnrollmentService $enrollments, AttendanceCalendar $calendar): void
    {
        $session = AcademicSession::current();
        $six = SchoolClass::query()->where('level', 6)->first();

        if ($session === null || $six === null || Student::query()->exists()) {
            return;
        }

        $sections = Section::query()->where('school_class_id', $six->id)->orderBy('name')->take(2)->get();

        if ($sections->count() < 2) {
            return;
        }

        $guardianUsers = [
            1 => $this->guardianUser('guardian1@school.test', 'Abdul Karim', '01811000001'),
            2 => $this->guardianUser('guardian2@school.test', 'Mahmuda Begum', '01811000002'),
        ];

        $i = 0;

        foreach ($sections as $s => $section) {
            foreach (range(1, 6) as $n) {
                $name = self::FIRST_NAMES[$i].' '.($i % 2 === 0 ? 'Hossain' : 'Akter');
                $student = Student::query()->create([
                    'admission_no' => sprintf('ADM-2026-%04d', $i + 1),
                    'student_uid' => sprintf('STD-2026-%05d', $i + 1),
                    'name' => $name,
                    'date_of_birth' => '2014-0'.(($i % 9) + 1).'-1'.($i % 9),
                    'gender' => $i % 2 === 0 ? 'male' : 'female',
                    'father_name' => 'Md. Father '.($i + 1),
                    'father_phone' => '019'.str_pad((string) (11000100 + $i), 8, '0', STR_PAD_LEFT),
                    'mother_name' => 'Mst. Mother '.($i + 1),
                    'present_address' => 'Mirpur, Dhaka',
                    'permanent_address' => 'Mirpur, Dhaka',
                    'emergency_contact_name' => 'Md. Father '.($i + 1),
                    'emergency_contact_phone' => '019'.str_pad((string) (11000100 + $i), 8, '0', STR_PAD_LEFT),
                    'admission_date' => '2026-01-05',
                    'status' => 'active',
                ]);

                $enrollments->enroll($student, $session->id, $section, null, $section->shift_id, $n);

                // The first child of each section belongs to guardian 1 (siblings), the second to guardian 2.
                $parentIndex = $n === 1 ? 1 : ($n === 2 && $s === 0 ? 2 : null);
                $guardian = $parentIndex !== null
                    ? $this->guardian($guardianUsers[$parentIndex])
                    : Guardian::query()->create(['name' => 'Guardian of '.$name, 'phone' => '018'.str_pad((string) (22000000 + $i), 8, '0', STR_PAD_LEFT)]);

                $student->guardians()->attach($guardian->id, ['relation' => 'father', 'is_primary' => true, 'can_receive_email' => $guardian->email !== null]);
                $i++;
            }
        }

        $this->attendance($session, $sections[0], $calendar);
        $this->teacherAttendance($calendar);
        $this->notices($six, $sections[0]);

        AdmissionApplication::query()->create([
            'application_no' => 'APP-2026-0001', 'source' => 'offline', 'status' => 'pending',
            'academic_session_id' => $session->id, 'school_class_id' => $six->id,
            'applicant_name' => 'Zahid Hasan', 'date_of_birth' => '2014-03-12', 'gender' => 'male',
            'father_name' => 'Md. Nurul Hasan', 'mother_name' => 'Rahela Khatun',
            'guardian_name' => 'Md. Nurul Hasan', 'guardian_relation' => 'father', 'guardian_phone' => '01711555555',
            'present_address' => 'Uttara, Dhaka', 'permanent_address' => 'Uttara, Dhaka',
            'previous_school' => 'Uttara Model School', 'previous_class' => 'Class 5', 'previous_result' => 'GPA 5.00',
        ]);
    }

    private function guardianUser(string $email, string $name, string $phone): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], [
            'name' => $name, 'password' => 'Password@123', 'status' => 'active', 'email_verified_at' => now(), 'phone' => $phone,
        ]);

        if (! $user->hasRole(SystemRole::Guardian->value)) {
            $user->assignRole(SystemRole::Guardian->value);
        }

        return $user;
    }

    private function guardian(User $user): Guardian
    {
        return Guardian::query()->firstOrCreate(['user_id' => $user->id], [
            'name' => $user->name, 'phone' => (string) $user->phone, 'email' => $user->email, 'occupation' => 'Business',
        ]);
    }

    /**
     * The last ten working days of section A: mostly present, a deterministic sprinkle of absent/late.
     */
    private function attendance(AcademicSession $session, Section $section, AttendanceCalendar $calendar): void
    {
        $enrollments = StudentEnrollment::query()->where('section_id', $section->id)->where('academic_session_id', $session->id)->orderBy('roll_no')->get();
        $day = Carbon::today();
        $done = 0;

        while ($done < 10 && $day->gte($session->start_date)) {
            if (! $calendar->isOffDay($day)) {
                foreach ($enrollments as $k => $enrollment) {
                    $status = ($k + $done) % 7 === 0 ? 'absent' : (($k + $done) % 5 === 0 ? 'late' : 'present');

                    StudentAttendance::query()->create([
                        'academic_session_id' => $session->id, 'student_enrollment_id' => $enrollment->id, 'student_id' => $enrollment->student_id,
                        'school_class_id' => $section->school_class_id, 'section_id' => $section->id, 'date' => $day->toDateString(),
                        'scope_key' => StudentAttendance::DAILY, 'status' => $status,
                    ]);
                }

                $done++;
            }

            $day = $day->copy()->subDay();
        }
    }

    private function teacherAttendance(AttendanceCalendar $calendar): void
    {
        $day = Carbon::today();
        $done = 0;

        while ($done < 5) {
            if (! $calendar->isOffDay($day)) {
                foreach (Teacher::query()->orderBy('id')->get() as $k => $teacher) {
                    $late = ($k + $done) % 4 === 0;
                    TeacherAttendance::query()->create([
                        'teacher_id' => $teacher->id, 'date' => $day->toDateString(), 'status' => $late ? 'late' : 'present',
                        'check_in_at' => $late ? '08:25' : '07:55', 'check_out_at' => '15:05', 'late_minutes' => $late ? 25 : 0,
                    ]);
                }

                $done++;
            }

            $day = $day->copy()->subDay();
        }
    }

    private function notices(SchoolClass $class, Section $section): void
    {
        $admin = User::query()->where('email', 'admin@school.test')->first();
        $base = ['created_by' => $admin?->id, 'is_published' => true, 'published_at' => now()];

        Notice::query()->create($base + [
            'title' => 'Welcome to the new session', 'title_bn' => 'নতুন শিক্ষাবর্ষে স্বাগতম',
            'body' => 'Classes begin as per the routine. Please be on time.', 'body_bn' => 'রুটিন অনুযায়ী ক্লাস শুরু হবে। অনুগ্রহ করে সময়মতো উপস্থিত থাকুন।',
            'type' => 'general', 'audience' => 'all', 'is_public' => true,
        ]);
        Notice::query()->create($base + [
            'title' => 'Class 6 – half-yearly exam routine', 'title_bn' => 'ষষ্ঠ শ্রেণি – অর্ধবার্ষিক পরীক্ষার রুটিন',
            'body' => 'The half-yearly examination starts next month. The routine is available at the office.', 'body_bn' => 'আগামী মাসে অর্ধবার্ষিক পরীক্ষা শুরু হবে। রুটিন অফিসে পাওয়া যাবে।',
            'type' => 'exam', 'audience' => 'class', 'school_class_id' => $class->id,
        ]);
        Notice::query()->create($base + [
            'title' => 'Teachers meeting on Sunday', 'body' => 'All teachers are requested to attend the monthly meeting at 11:00.',
            'type' => 'teacher', 'audience' => 'teachers',
        ]);
        Notice::query()->create([
            'title' => 'Parents meeting (scheduled)', 'body' => 'Parents of Class 6 – A are invited to meet the class teacher.',
            'type' => 'guardian', 'audience' => 'section', 'school_class_id' => $class->id, 'section_id' => $section->id,
            'is_published' => false, 'publish_at' => now()->addDays(3), 'created_by' => $admin?->id,
        ]);
    }
}
