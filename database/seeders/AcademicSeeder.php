<?php

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\ClassSubject;
use App\Models\Department;
use App\Models\Period;
use App\Models\SchoolClass;
use App\Models\Shift;
use App\Models\Subject;
use Illuminate\Database\Seeder;

/**
 * Reference data every Bangladeshi school/college needs (idempotent): shifts and periods, groups, Class 1–12,
 * the usual NCTB subjects with class-wise assignment, and teaching departments. Safe to run in production.
 */
class AcademicSeeder extends Seeder
{
    /** Class names in Bangla, index = level. */
    private const CLASS_BN = [1 => 'প্রথম শ্রেণি', 'দ্বিতীয় শ্রেণি', 'তৃতীয় শ্রেণি', 'চতুর্থ শ্রেণি', 'পঞ্চম শ্রেণি', 'ষষ্ঠ শ্রেণি', 'সপ্তম শ্রেণি', 'অষ্টম শ্রেণি', 'নবম শ্রেণি', 'দশম শ্রেণি', 'একাদশ শ্রেণি', 'দ্বাদশ শ্রেণি'];

    /** code => [name, name_bn, type] */
    private const SUBJECTS = [
        'BAN' => ['Bangla', 'বাংলা', 'theory'],
        'ENG' => ['English', 'ইংরেজি', 'theory'],
        'MATH' => ['Mathematics', 'গণিত', 'theory'],
        'SCI' => ['General Science', 'সাধারণ বিজ্ঞান', 'theory_practical'],
        'BGS' => ['Bangladesh & Global Studies', 'বাংলাদেশ ও বিশ্বপরিচয়', 'theory'],
        'IRE' => ['Religion & Moral Education', 'ধর্ম ও নৈতিক শিক্ষা', 'theory'],
        'ICT' => ['Information & Communication Technology', 'তথ্য ও যোগাযোগ প্রযুক্তি', 'theory_practical'],
        'PHY' => ['Physics', 'পদার্থবিজ্ঞান', 'theory_practical'],
        'CHE' => ['Chemistry', 'রসায়ন', 'theory_practical'],
        'BIO' => ['Biology', 'জীববিজ্ঞান', 'theory_practical'],
        'HM' => ['Higher Mathematics', 'উচ্চতর গণিত', 'theory'],
        'ACC' => ['Accounting', 'হিসাববিজ্ঞান', 'theory'],
        'FIN' => ['Finance & Banking', 'ফিন্যান্স ও ব্যাংকিং', 'theory'],
        'BOM' => ['Business Organization & Management', 'ব্যবসায় সংগঠন ও ব্যবস্থাপনা', 'theory'],
        'HIS' => ['History', 'ইতিহাস', 'theory'],
        'CIV' => ['Civics', 'পৌরনীতি', 'theory'],
        'ECO' => ['Economics', 'অর্থনীতি', 'theory'],
        'GEO' => ['Geography', 'ভূগোল', 'theory'],
    ];

    public function run(): void
    {
        $shifts = $this->shifts();
        $groups = $this->groups();
        $classes = $this->classes($groups);
        $subjects = $this->subjects();
        $this->classSubjects($classes, $groups, $subjects);
        $this->periods($shifts);

        foreach ([['Bangla', 'বাংলা'], ['English', 'ইংরেজি'], ['Mathematics', 'গণিত'], ['Science', 'বিজ্ঞান'], ['Social Science', 'সমাজবিজ্ঞান'], ['Religion', 'ধর্ম'], ['ICT', 'আইসিটি'], ['Commerce', 'ব্যবসায় শিক্ষা']] as [$name, $bn]) {
            Department::query()->firstOrCreate(['name' => $name], ['name_bn' => $bn, 'is_active' => true]);
        }
    }

    /**
     * @return array<string, Shift>
     */
    private function shifts(): array
    {
        $morning = Shift::query()->firstOrCreate(['name' => 'Morning'], ['name_bn' => 'সকাল', 'start_time' => '08:00:00', 'end_time' => '13:00:00']);
        $day = Shift::query()->firstOrCreate(['name' => 'Day'], ['name_bn' => 'দিন', 'start_time' => '12:00:00', 'end_time' => '17:00:00']);

        return ['morning' => $morning, 'day' => $day];
    }

    /**
     * @return array<string, AcademicGroup>
     */
    private function groups(): array
    {
        $groups = [];

        foreach (['science' => ['Science', 'বিজ্ঞান'], 'commerce' => ['Commerce', 'ব্যবসায় শিক্ষা'], 'humanities' => ['Humanities', 'মানবিক']] as $key => [$name, $bn]) {
            $groups[$key] = AcademicGroup::query()->firstOrCreate(['name' => $name], ['name_bn' => $bn, 'is_active' => true]);
        }

        return $groups;
    }

    /**
     * @param  array<string, AcademicGroup>  $groups
     * @return array<int, SchoolClass>
     */
    private function classes(array $groups): array
    {
        $classes = [];

        foreach (range(1, 12) as $level) {
            $class = SchoolClass::query()->firstOrCreate(['level' => $level], [
                'name' => "Class $level",
                'name_bn' => self::CLASS_BN[$level],
                'stage' => $level >= 11 ? 'college' : 'school',
                'sort_order' => $level,
                'is_active' => true,
            ]);

            if ($level >= 9) {
                $class->groups()->syncWithoutDetaching(array_map(fn (AcademicGroup $group) => $group->id, $groups));
            }

            $classes[$level] = $class;
        }

        return $classes;
    }

    /**
     * @return array<string, Subject>
     */
    private function subjects(): array
    {
        $subjects = [];

        foreach (self::SUBJECTS as $code => [$name, $bn, $type]) {
            $subjects[$code] = Subject::query()->firstOrCreate(['code' => $code], ['name' => $name, 'name_bn' => $bn, 'type' => $type, 'is_active' => true]);
        }

        return $subjects;
    }

    /**
     * @param  array<int, SchoolClass>  $classes
     * @param  array<string, AcademicGroup>  $groups
     * @param  array<string, Subject>  $subjects
     */
    private function classSubjects(array $classes, array $groups, array $subjects): void
    {
        $assign = function (SchoolClass $class, string $code, ?AcademicGroup $group = null, bool $optional = false, int $order = 0) use ($subjects): void {
            ClassSubject::query()->firstOrCreate(
                ['school_class_id' => $class->id, 'subject_id' => $subjects[$code]->id, 'academic_group_id' => $group?->id],
                ['is_optional' => $optional, 'full_marks' => 100, 'pass_marks' => 33, 'sort_order' => $order, 'is_active' => true],
            );
        };

        foreach ($classes as $level => $class) {
            $common = $level <= 8 ? ['BAN', 'ENG', 'MATH', 'SCI', 'BGS', 'IRE'] : ['BAN', 'ENG', 'MATH', 'ICT', 'IRE'];

            if ($level >= 6 && $level <= 8) {
                $common[] = 'ICT';
            }

            foreach ($common as $order => $code) {
                $assign($class, $code, null, false, $order + 1);
            }

            if ($level >= 9) {
                foreach (['PHY', 'CHE', 'BIO'] as $order => $code) {
                    $assign($class, $code, $groups['science'], false, 10 + $order);
                }

                $assign($class, 'HM', $groups['science'], true, 13);

                foreach (['ACC', 'FIN', 'BOM'] as $order => $code) {
                    $assign($class, $code, $groups['commerce'], false, 10 + $order);
                }

                foreach (['HIS', 'CIV', 'ECO', 'GEO'] as $order => $code) {
                    $assign($class, $code, $groups['humanities'], false, 10 + $order);
                }
            }
        }
    }

    /**
     * @param  array<string, Shift>  $shifts
     */
    private function periods(array $shifts): void
    {
        $layouts = [
            'morning' => [['08:00', '08:40'], ['08:40', '09:20'], ['09:20', '10:00'], ['10:00', '10:30', true], ['10:30', '11:10'], ['11:10', '11:50'], ['11:50', '12:30']],
            'day' => [['12:00', '12:40'], ['12:40', '13:20'], ['13:20', '14:00'], ['14:00', '14:30', true], ['14:30', '15:10'], ['15:10', '15:50'], ['15:50', '16:30']],
        ];

        foreach ($layouts as $key => $rows) {
            $order = 0;

            foreach ($rows as $row) {
                $order++;
                $isBreak = $row[2] ?? false;

                Period::query()->firstOrCreate(
                    ['shift_id' => $shifts[$key]->id, 'sort_order' => $order],
                    ['name' => $isBreak ? 'Break' : 'Period '.($order - (collect($rows)->take($order)->filter(fn ($r) => $r[2] ?? false)->count())), 'start_time' => $row[0].':00', 'end_time' => $row[1].':00', 'is_break' => $isBreak],
                );
            }
        }
    }
}
