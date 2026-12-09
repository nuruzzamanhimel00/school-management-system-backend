<?php

namespace Database\Seeders;

use App\Enums\SystemRole;
use App\Models\AcademicSession;
use App\Models\CalendarEvent;
use App\Models\Classroom;
use App\Models\ClassRoutine;
use App\Models\ClassTeacherAssignment;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Shift;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local-only sample data: a current session, rooms, sections, four teachers (password "Password@123"),
 * assignments, a few routine entries and holidays. Run after AcademicSeeder.
 */
class AcademicDemoSeeder extends Seeder
{
    public function run(): void
    {
        $session = AcademicSession::query()->firstOrCreate(['name' => '2026'], [
            'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true, 'status' => 'active',
        ]);

        if (AcademicSession::query()->where('is_current', true)->doesntExist()) {
            $session->update(['is_current' => true, 'status' => 'active']);
        }

        foreach (range(101, 110) as $room) {
            Classroom::query()->firstOrCreate(['name' => "Room $room"], ['room_no' => (string) $room, 'building' => 'Main building', 'capacity' => 40, 'is_active' => true]);
        }

        $morning = Shift::query()->where('name', 'Morning')->firstOrFail();

        foreach (SchoolClass::query()->whereBetween('level', [6, 10])->get() as $class) {
            foreach (['A', 'B'] as $name) {
                Section::query()->firstOrCreate(
                    ['school_class_id' => $class->id, 'shift_id' => $morning->id, 'name' => $name],
                    ['capacity' => 40, 'is_active' => true],
                );
            }
        }

        $teachers = $this->teachers();
        $six = SchoolClass::query()->where('level', 6)->firstOrFail();
        $sections = Section::query()->where('school_class_id', $six->id)->orderBy('name')->get();
        $subjects = Subject::query()->whereIn('code', ['BAN', 'ENG', 'MATH', 'SCI'])->get()->keyBy('code');
        $periods = $morning->periods()->where('is_break', false)->orderBy('sort_order')->get();
        $rooms = Classroom::query()->orderBy('name')->take(2)->get();

        foreach ($sections as $i => $section) {
            ClassTeacherAssignment::query()->firstOrCreate(['academic_session_id' => $session->id, 'section_id' => $section->id], ['teacher_id' => $teachers[$i]->id]);

            foreach (['BAN' => 0, 'ENG' => 1, 'MATH' => 2, 'SCI' => 3] as $code => $teacherIndex) {
                TeacherSubjectAssignment::query()->firstOrCreate(
                    ['academic_session_id' => $session->id, 'section_id' => $section->id, 'subject_id' => $subjects[$code]->id],
                    ['teacher_id' => $teachers[$teacherIndex]->id],
                );
            }
        }

        // Sunday–Tuesday, first four periods: one subject per period, rotated per section so teachers never clash.
        $codes = ['BAN', 'ENG', 'MATH', 'SCI'];
        $teacherByCode = ['BAN' => 0, 'ENG' => 1, 'MATH' => 2, 'SCI' => 3];

        foreach ($sections as $s => $section) {
            foreach ([1, 2, 3] as $day) {
                foreach ($periods->take(4)->values() as $p => $period) {
                    $code = $codes[($p + $s + $day) % 4];

                    ClassRoutine::query()->firstOrCreate(
                        ['academic_session_id' => $session->id, 'section_id' => $section->id, 'period_id' => $period->id, 'day_of_week' => $day],
                        ['subject_id' => $subjects[$code]->id, 'teacher_id' => $teachers[$teacherByCode[$code]]->id, 'classroom_id' => $rooms[$s]->id ?? null, 'is_active' => true],
                    );
                }
            }
        }

        foreach ([['International Mother Language Day', 'আন্তর্জাতিক মাতৃভাষা দিবস', '2026-02-21'], ['Independence Day', 'স্বাধীনতা দিবস', '2026-03-26'], ['Victory Day', 'বিজয় দিবস', '2026-12-16']] as [$title, $bn, $date]) {
            Holiday::query()->firstOrCreate(['title' => $title, 'start_date' => $date], ['title_bn' => $bn, 'end_date' => $date, 'type' => 'public', 'academic_session_id' => $session->id]);
        }

        CalendarEvent::query()->firstOrCreate(['title' => 'Annual Sports Day', 'academic_session_id' => $session->id], ['title_bn' => 'বার্ষিক ক্রীড়া প্রতিযোগিতা', 'type' => 'event', 'start_date' => '2026-02-10']);
    }

    /**
     * @return list<Teacher>
     */
    private function teachers(): array
    {
        $list = [];
        $departments = Department::query()->pluck('id', 'name');

        foreach ([
            ['karim.hossain@school.test', 'Karim Hossain', 'Bangla', 'male', '01711000001', 'TCH-2026-0001'],
            ['nasrin.akter@school.test', 'Nasrin Akter', 'English', 'female', '01711000002', 'TCH-2026-0002'],
            ['rafiq.ahmed@school.test', 'Rafiq Ahmed', 'Mathematics', 'male', '01711000003', 'TCH-2026-0003'],
            ['salma.khatun@school.test', 'Salma Khatun', 'Science', 'female', '01711000004', 'TCH-2026-0004'],
        ] as [$email, $name, $department, $gender, $phone, $employeeId]) {
            $teacher = Teacher::query()->where('employee_id', $employeeId)->first();

            if ($teacher === null) {
                $user = User::query()->firstOrCreate(['email' => $email], [
                    'name' => $name, 'password' => 'Password@123', 'status' => 'active', 'email_verified_at' => now(), 'phone' => $phone,
                ]);

                if (! $user->hasRole(SystemRole::Teacher->value)) {
                    $user->assignRole(SystemRole::Teacher->value);
                }

                $teacher = Teacher::query()->create([
                    'user_id' => $user->id, 'employee_id' => $employeeId, 'gender' => $gender, 'phone' => $phone, 'joining_date' => '2020-01-01',
                    'designation' => 'Assistant Teacher', 'department_id' => $departments[$department] ?? null,
                    'teacher_type' => 'full_time', 'employment_status' => 'active',
                ]);
            }

            $list[] = $teacher;
        }

        return $list;
    }
}
