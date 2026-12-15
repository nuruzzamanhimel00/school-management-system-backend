<?php

namespace Database\Seeders;

use App\Enums\AdmissionSource;
use App\Enums\AdmissionStatus;
use App\Enums\AttendanceStatus;
use App\Enums\CalendarEventType;
use App\Enums\EnrollmentStatus;
use App\Enums\HolidayType;
use App\Enums\PromotionOutcome;
use App\Enums\SessionStatus;
use App\Enums\StudentStatus;
use App\Enums\SystemRole;
use App\Enums\TransferType;
use App\Enums\Weekday;
use App\Models\AcademicGroup;
use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\CalendarEvent;
use App\Models\Classroom;
use App\Models\ClassRoutine;
use App\Models\ClassTeacherAssignment;
use App\Models\Guardian;
use App\Models\Holiday;
use App\Models\RoutineCancellation;
use App\Models\RoutineSubstitution;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentAttendanceCorrection;
use App\Models\StudentEnrollment;
use App\Models\StudentPromotion;
use App\Models\StudentTransfer;
use App\Models\Subject;
use App\Models\Syllabus;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\TeacherExperience;
use App\Models\TeacherQualification;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use App\Services\Attendance\AttendanceCalendar;
use App\Services\Documents\DocumentService;
use App\Services\Students\EnrollmentService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Expands academic, teacher, student, attendance, routine, syllabus and admission demo data across
 * Classes 5-10 with historical 2025 promotion records, pagination-ready volume and status variety.
 * Safe to run repeatedly against an existing database.
 */
class ComprehensiveAcademicDemoSeeder extends Seeder
{
    public function run(EnrollmentService $enrollments, AttendanceCalendar $calendar, DocumentService $documents): void
    {
        $session = AcademicSession::current();
        $admin = User::query()->where('email', 'admin@school.test')->first();

        if ($session === null || $admin === null) {
            return;
        }

        $closed2025 = AcademicSession::query()->firstOrCreate(
            ['name' => '2025'],
            [
                'start_date' => '2025-01-01',
                'end_date' => '2025-12-31',
                'is_current' => false,
                'status' => SessionStatus::Closed->value,
            ],
        );

        $this->seedTeacherCredentials();
        $this->seedMultiClassStudents($session, $enrollments, $admin);
        $this->seedHistoricalPromotions($closed2025, $session, $enrollments, $admin);
        $this->seedTransfers($session, $admin);
        $this->seedAssignmentsAndRoutines($session);
        $this->seedSubstitutionsAndCancellations($session, $calendar, $admin);
        $this->seedSyllabi($session, $admin, $documents);
        $this->seedHolidaysAndCalendarEvents($session, $admin);
        $this->seedAttendanceHistoryAndCorrections($session, $calendar, $admin);
        $this->seedAdmissionApplications($session, $admin);
    }

    private function seedTeacherCredentials(): void
    {
        $qualifications = [
            ['B.Ed. (First Class)', 'Govt. Teachers Training College, Dhaka', 'National University', 2015, 'First Class'],
            ['Master of Arts / Science', 'University of Dhaka', 'University of Dhaka', 2013, 'CGPA 3.68'],
        ];

        foreach (Teacher::query()->orderBy('id')->get() as $index => $teacher) {
            foreach ($qualifications as $qIdx => [$degree, $inst, $board, $year, $result]) {
                TeacherQualification::query()->firstOrCreate(
                    ['teacher_id' => $teacher->id, 'degree' => $degree],
                    [
                        'institution' => $inst,
                        'board_or_university' => $board,
                        'passing_year' => max(2005, $year - ($index % 5) - $qIdx),
                        'result' => $result,
                    ],
                );
            }

            TeacherExperience::query()->firstOrCreate(
                ['teacher_id' => $teacher->id, 'organization' => 'Ideal Laboratory School & College'],
                [
                    'designation' => $index % 2 === 0 ? 'Assistant Teacher' : 'Lecturer',
                    'from_date' => '2014-02-01',
                    'to_date' => $teacher->joining_date->copy()->subMonth()->toDateString(),
                    'description' => 'Taught national curriculum subjects and mentored co-curricular clubs.',
                ],
            );
        }
    }

    private function seedMultiClassStudents(AcademicSession $session, EnrollmentService $enrollments, User $admin): void
    {
        $morning = Shift::query()->where('name', 'Morning')->first();

        if ($morning === null) {
            return;
        }

        // Ensure Class 5 has an archived section for 2025 historical promotion links
        $five = SchoolClass::query()->where('level', 5)->first();
        if ($five !== null) {
            Section::query()->firstOrCreate(
                ['school_class_id' => $five->id, 'shift_id' => $morning->id, 'name' => 'A'],
                ['capacity' => 40, 'is_active' => true],
            );
        }

        $groups = AcademicGroup::query()->pluck('id', 'name');
        $classes = SchoolClass::query()->whereIn('level', [6, 7, 8, 9, 10])->get()->keyBy('level');

        $guardian3User = $this->ensureUser('guardian3@school.test', 'Kamrul Islam', '01811000003', SystemRole::Guardian);
        $guardian3 = Guardian::query()->firstOrCreate(
            ['user_id' => $guardian3User->id],
            ['name' => $guardian3User->name, 'phone' => '01811000003', 'email' => $guardian3User->email, 'occupation' => 'Engineer'],
        );

        // Also link student2@school.test to an existing active Class 6B student (index 6 in StudentDemoSeeder)
        $class6BStudent = Student::query()->where('student_uid', 'STD-2026-00007')->first();
        if ($class6BStudent !== null && $class6BStudent->user_id === null) {
            $student2User = $this->ensureUser('student2@school.test', $class6BStudent->name, null, SystemRole::Student);
            $class6BStudent->forceFill(['user_id' => $student2User->id])->save();
        }

        // 10 additional students across Classes 7, 8, 9 (Science & Commerce) and 10 (bringing total to 22 for pagination > 15)
        $specs = [
            // uid, adm, name, name_bn, gender, level, sectionName, groupName, guardianRef, studentEmail, status
            ['STD-2026-00013', 'ADM-2026-0013', 'Mehedi Hasan', 'মেহেদী হাসান', 'male', 7, 'A', null, $guardian3, null, StudentStatus::Active],
            ['STD-2026-00014', 'ADM-2026-0014', 'Farzana Yasmin', 'ফারজানা ইয়াসমিন', 'female', 7, 'B', null, null, null, StudentStatus::Active],
            ['STD-2026-00015', 'ADM-2026-0015', 'Nayeem Uddin', 'নাঈম উদ্দিন', 'male', 8, 'A', null, $guardian3, null, StudentStatus::Active],
            ['STD-2026-00016', 'ADM-2026-0016', 'Tasnim Tabassum', 'তাসনিম তাবাসসুম', 'female', 8, 'B', null, null, null, StudentStatus::Active],
            ['STD-2026-00017', 'ADM-2026-0017', 'Shakib Al Mamun', 'শাকিব আল মামুন', 'male', 9, 'A', 'Science', $guardian3, 'student3@school.test', StudentStatus::Active],
            ['STD-2026-00018', 'ADM-2026-0018', 'Maliha Chowdhury', 'মালিহা চৌধুরী', 'female', 9, 'A', 'Science', null, null, StudentStatus::Active],
            ['STD-2026-00019', 'ADM-2026-0019', 'Zahinul Islam', 'জাহিনুল ইসলাম', 'male', 9, 'B', 'Commerce', null, null, StudentStatus::Active],
            ['STD-2026-00020', 'ADM-2026-0020', 'Nadia Sultana', 'নাদিয়া সুলতানা', 'female', 10, 'A', 'Science', null, null, StudentStatus::Active],
            ['STD-2026-00021', 'ADM-2026-0021', 'Ashikur Rahman', 'আশিকুর রহমান', 'male', 10, 'B', 'Commerce', null, null, StudentStatus::Inactive],
            ['STD-2026-00022', 'ADM-2026-0022', 'Samira Kabir', 'সামিরা কবির', 'female', 7, 'A', null, null, null, StudentStatus::Active],
        ];

        foreach ($specs as $idx => [$uid, $adm, $name, $nameBn, $gender, $level, $secName, $groupName, $guardian, $studentEmail, $status]) {
            $student = Student::query()->where('student_uid', $uid)->first();

            if ($student === null) {
                $class = $classes->get($level);
                $section = $class !== null
                    ? Section::query()->where('school_class_id', $class->id)->where('name', $secName)->first()
                    : null;

                if ($class === null || $section === null) {
                    continue;
                }

                $userId = null;
                if ($studentEmail !== null) {
                    $userId = $this->ensureUser($studentEmail, $name, null, SystemRole::Student)->id;
                }

                $student = Student::query()->create([
                    'user_id' => $userId,
                    'admission_no' => $adm,
                    'student_uid' => $uid,
                    'name' => $name,
                    'name_bn' => $nameBn,
                    'date_of_birth' => sprintf('%d-%02d-%02d', 2026 - ($level + 6), ($idx % 12) + 1, ($idx % 20) + 5),
                    'gender' => $gender,
                    'blood_group' => ['A+', 'B+', 'O+', 'AB+'][$idx % 4],
                    'religion' => 'Islam',
                    'father_name' => 'Md. '.explode(' ', $name)[0].' Sr.',
                    'father_phone' => '019'.str_pad((string) (22000100 + $idx), 8, '0', STR_PAD_LEFT),
                    'mother_name' => 'Mst. Begum '.($idx + 13),
                    'present_address' => 'Dhanmondi, Dhaka',
                    'permanent_address' => 'Dhanmondi, Dhaka',
                    'emergency_contact_name' => 'Md. Guardian '.($idx + 13),
                    'emergency_contact_phone' => '019'.str_pad((string) (22000100 + $idx), 8, '0', STR_PAD_LEFT),
                    'admission_date' => '2026-01-'.str_pad((string) (($idx % 15) + 6), 2, '0', STR_PAD_LEFT),
                    'status' => $status->value,
                ]);

                $groupId = $groupName !== null ? ($groups->get($groupName) ?? null) : null;
                $roll = $enrollments->nextRoll($session->id, $section->id);
                $enrollment = $enrollments->enroll($student, $session->id, $section, $groupId, $section->shift_id, $roll);

                if ($status === StudentStatus::Inactive) {
                    $enrollment->forceFill(['status' => EnrollmentStatus::Dropped])->save();
                }

                $linkedGuardian = $guardian ?? Guardian::query()->firstOrCreate(
                    ['phone' => '018'.str_pad((string) (33000000 + $idx), 8, '0', STR_PAD_LEFT)],
                    ['name' => 'Guardian of '.$name, 'occupation' => 'Service'],
                );

                $student->guardians()->syncWithoutDetaching([
                    $linkedGuardian->id => [
                        'relation' => 'father',
                        'is_primary' => true,
                        'can_receive_email' => $linkedGuardian->email !== null,
                    ],
                ]);
            }
        }
    }

    private function seedHistoricalPromotions(AcademicSession $closed2025, AcademicSession $current2026, EnrollmentService $enrollments, User $admin): void
    {
        $five = SchoolClass::query()->where('level', 5)->first();
        $fiveSec = $five !== null ? Section::query()->where('school_class_id', $five->id)->first() : null;

        if ($five === null || $fiveSec === null) {
            return;
        }

        // Link first 4 Class 6 students back to historical 2025 Class 5 enrollments with PromotionOutcome::Promoted
        $class6Enrollments = StudentEnrollment::query()
            ->with('student')
            ->where('academic_session_id', $current2026->id)
            ->orderBy('id')
            ->take(4)
            ->get();

        foreach ($class6Enrollments as $idx => $toEnrollment) {
            $fromEnrollment = StudentEnrollment::query()->firstOrCreate(
                ['academic_session_id' => $closed2025->id, 'student_id' => $toEnrollment->student_id],
                [
                    'school_class_id' => $five->id,
                    'section_id' => $fiveSec->id,
                    'shift_id' => $fiveSec->shift_id,
                    'roll_no' => $idx + 1,
                    'status' => EnrollmentStatus::Promoted->value,
                ],
            );

            if ($toEnrollment->promoted_from_enrollment_id === null) {
                $toEnrollment->forceFill(['promoted_from_enrollment_id' => $fromEnrollment->id])->save();
            }

            StudentPromotion::query()->firstOrCreate(
                ['student_id' => $toEnrollment->student_id, 'from_enrollment_id' => $fromEnrollment->id],
                [
                    'to_enrollment_id' => $toEnrollment->id,
                    'outcome' => PromotionOutcome::Promoted->value,
                    'promoted_by' => $admin->id,
                    'promoted_at' => '2025-12-28 11:00:00',
                    'remarks' => 'Annual promotion from Class 5 to Class 6.',
                ],
            );
        }
    }

    private function seedTransfers(AcademicSession $session, User $admin): void
    {
        $studentOut = Student::query()->where('student_uid', 'STD-2026-00022')->first();

        if ($studentOut !== null && ! StudentTransfer::query()->where('student_id', $studentOut->id)->exists()) {
            $enr = StudentEnrollment::query()->where('student_id', $studentOut->id)->where('academic_session_id', $session->id)->first();
            if ($enr !== null) {
                DB::transaction(function () use ($studentOut, $enr, $admin): void {
                    $enr->forceFill(['status' => EnrollmentStatus::Transferred])->save();
                    $studentOut->forceFill(['status' => StudentStatus::Transferred])->save();

                    StudentTransfer::query()->create([
                        'student_id' => $studentOut->id,
                        'type' => TransferType::Out->value,
                        'from_section_id' => $enr->section_id,
                        'to_section_id' => null,
                        'transfer_date' => '2026-02-15',
                        'reason' => 'Family relocated to Chattogram.',
                        'destination_school' => 'Chattogram Collegiate School',
                        'created_by' => $admin->id,
                    ]);
                });
            }
        }

        // One internal section transfer history record for Class 6
        $internalStudent = Student::query()->where('student_uid', 'STD-2026-00011')->first();
        $six = SchoolClass::query()->where('level', 6)->first();
        if ($internalStudent !== null && $six !== null && ! StudentTransfer::query()->where('student_id', $internalStudent->id)->exists()) {
            $sections = Section::query()->where('school_class_id', $six->id)->orderBy('name')->get();
            if ($sections->count() >= 2) {
                StudentTransfer::query()->create([
                    'student_id' => $internalStudent->id,
                    'type' => TransferType::Internal->value,
                    'from_section_id' => $sections[0]->id,
                    'to_section_id' => $sections[1]->id,
                    'transfer_date' => '2026-01-18',
                    'reason' => 'Balanced section capacity.',
                    'created_by' => $admin->id,
                ]);
            }
        }
    }

    private function seedAssignmentsAndRoutines(AcademicSession $session): void
    {
        $teachers = Teacher::query()->orderBy('id')->get()->values();
        $morning = Shift::query()->where('name', 'Morning')->first();
        $periods = $morning?->periods()->where('is_break', false)->orderBy('sort_order')->get() ?? collect();
        $rooms = Classroom::query()->orderBy('name')->get()->values();
        $subjects = Subject::query()->whereIn('code', ['BAN', 'ENG', 'MATH', 'SCI', 'ICT'])->get()->keyBy('code');

        if ($teachers->count() < 12 || $periods->count() < 4 || $subjects->count() < 4) {
            return;
        }

        // Expand Class 6 routine to Sun-Thu (Weekday enum: 0=Saturday, 1=Sunday … 5=Thursday, 6=Friday)
        $six = SchoolClass::query()->where('level', 6)->first();
        if ($six !== null) {
            $sixSections = Section::query()->where('school_class_id', $six->id)->orderBy('name')->get();
            $codes = ['BAN', 'ENG', 'MATH', 'SCI'];
            $teacherByCode = ['BAN' => 0, 'ENG' => 1, 'MATH' => 2, 'SCI' => 3];

            foreach ($sixSections as $s => $section) {
                foreach ([1, 2, 3, 4, 5] as $day) {
                    foreach ($periods->take(4)->values() as $p => $period) {
                        $code = $codes[($p + $s + $day) % 4];
                        ClassRoutine::query()->firstOrCreate(
                            ['academic_session_id' => $session->id, 'section_id' => $section->id, 'period_id' => $period->id, 'day_of_week' => $day],
                            ['subject_id' => $subjects[$code]->id, 'teacher_id' => $teachers[$teacherByCode[$code]]->id, 'classroom_id' => $rooms[$s]->id ?? null, 'is_active' => true],
                        );
                    }
                }
            }
        }

        // Assign class teachers, subject teachers & routines for Classes 7, 8, 9, 10 using teachers[4..11]
        $upperSections = Section::query()
            ->whereHas('schoolClass', fn ($q) => $q->whereBetween('level', [7, 10]))
            ->orderBy('school_class_id')
            ->orderBy('name')
            ->get();

        $upperTeacherMap = ['BAN' => 5, 'ENG' => 4, 'MATH' => 6, 'SCI' => 7];

        foreach ($upperSections as $idx => $section) {
            $ct = $teachers[($idx + 4) % $teachers->count()];
            ClassTeacherAssignment::query()->firstOrCreate(
                ['academic_session_id' => $session->id, 'section_id' => $section->id],
                ['teacher_id' => $ct->id],
            );

            foreach ($upperTeacherMap as $code => $tIdx) {
                if (! $subjects->has($code)) {
                    continue;
                }

                TeacherSubjectAssignment::query()->firstOrCreate(
                    ['academic_session_id' => $session->id, 'section_id' => $section->id, 'subject_id' => $subjects[$code]->id],
                    ['teacher_id' => $teachers[$tIdx]->id],
                );
            }

            // Populate Sun-Thu periods cleanly avoiding teacher/room collision for Class 9A
            if ($idx < 4) {
                $codes = ['BAN', 'ENG', 'MATH', 'SCI'];
                foreach ([1, 2, 3, 4, 5] as $day) {
                    foreach ($periods->take(4)->values() as $p => $period) {
                        $code = $codes[($p + $idx + $day) % 4];
                        $room = $rooms[($idx + 2) % $rooms->count()];

                        ClassRoutine::query()->firstOrCreate(
                            ['academic_session_id' => $session->id, 'section_id' => $section->id, 'period_id' => $period->id, 'day_of_week' => $day],
                            ['subject_id' => $subjects[$code]->id, 'teacher_id' => $teachers[$upperTeacherMap[$code]]->id, 'classroom_id' => $room->id ?? null, 'is_active' => true],
                        );
                    }
                }
            }
        }
    }

    private function seedSubstitutionsAndCancellations(AcademicSession $session, AttendanceCalendar $calendar, User $admin): void
    {
        $routines = ClassRoutine::query()
            ->where('academic_session_id', $session->id)
            ->orderBy('id')
            ->get();
        $spareTeacher = Teacher::query()->orderByDesc('id')->first();

        if ($routines->isEmpty() || $spareTeacher === null) {
            return;
        }

        $subCreated = 0;
        $cancelCreated = 0;

        foreach ($routines as $routine) {
            $date = $this->nextMatchingDate($routine->day_of_week, $calendar);

            if ($date === null) {
                continue;
            }

            if ($subCreated < 3 && $routine->teacher_id !== $spareTeacher->id) {
                $busy = ClassRoutine::query()
                    ->where('academic_session_id', $session->id)
                    ->where('day_of_week', $routine->day_of_week)
                    ->where('period_id', $routine->period_id)
                    ->where('teacher_id', $spareTeacher->id)
                    ->exists();

                if (! $busy && ! RoutineCancellation::query()->where('class_routine_id', $routine->id)->whereDate('date', $date)->exists()) {
                    RoutineSubstitution::query()->firstOrCreate(
                        ['class_routine_id' => $routine->id, 'date' => $date],
                        [
                            'substitute_teacher_id' => $spareTeacher->id,
                            'reason' => ['Assigned teacher on training leave', 'Official examination meeting', 'Medical leave coverage'][$subCreated],
                            'created_by' => $admin->id,
                        ],
                    );
                    $subCreated++;
                    continue;
                }
            }

            if ($cancelCreated < 3 && ! RoutineSubstitution::query()->where('class_routine_id', $routine->id)->whereDate('date', $date)->exists()) {
                RoutineCancellation::query()->firstOrCreate(
                    ['class_routine_id' => $routine->id, 'date' => $date],
                    [
                        'reason' => ['Science lab maintenance work', 'Inter-house debate rehearsal', 'Monthly faculty briefing'][$cancelCreated],
                        'created_by' => $admin->id,
                    ],
                );
                $cancelCreated++;
            }

            if ($subCreated >= 3 && $cancelCreated >= 3) {
                break;
            }
        }
    }

    private function seedSyllabi(AcademicSession $session, User $admin, DocumentService $documents): void
    {
        $classes = SchoolClass::query()->whereBetween('level', [6, 9])->orderBy('level')->get();
        $subjects = Subject::query()->whereIn('code', ['BAN', 'ENG', 'MATH', 'SCI'])->get()->keyBy('code');

        foreach ($classes as $class) {
            foreach (['BAN' => 'Bangla First & Second Paper', 'ENG' => 'English for Today & Grammar'] as $code => $label) {
                $subject = $subjects->get($code);

                if ($subject === null) {
                    continue;
                }

                $syllabus = Syllabus::query()->firstOrCreate(
                    ['academic_session_id' => $session->id, 'school_class_id' => $class->id, 'subject_id' => $subject->id],
                    [
                        'title' => "{$class->name} — {$label} Annual Syllabus",
                        'nctb_reference' => "NCTB-2026-{$class->level}-{$code}",
                        'description' => "Complete term-by-term breakdown, chapter distribution, and mark allocation for {$class->name}.",
                        'created_by' => $admin->id,
                    ],
                );

                // Attach one downloadable PDF file to the first 2 syllabi if none attached yet
                if ($syllabus->documents()->doesntExist() && $class->level === 6) {
                    $this->attachSamplePdf($documents, $syllabus, 'syllabus', "{$class->name} {$code} Syllabus.pdf", $admin);
                }
            }
        }
    }

    private function seedHolidaysAndCalendarEvents(AcademicSession $session, User $admin): void
    {
        $holidays = [
            ['Shaheed Dibosh & International Mother Language Day', 'শহীদ দিবস ও আন্তর্জাতিক মাতৃভাষা দিবস', '2026-02-21', '2026-02-21', HolidayType::Public],
            ['Independence & National Day', 'স্বাধীনতা ও জাতীয় দিবস', '2026-03-26', '2026-03-26', HolidayType::Public],
            ['Pahela Boishakh', 'পহেলা বৈশাখ', '2026-04-14', '2026-04-14', HolidayType::Public],
            ['Summer Vacation', 'গ্রীষ্মকালীন ছুটি', '2026-05-17', '2026-05-24', HolidayType::Institution],
            ['National Mourning Day', 'জাতীয় শোক দিবস', '2026-08-15', '2026-08-15', HolidayType::Public],
            ['Winter Recess', 'শীতকালীন অবকাশ', '2026-12-22', '2026-12-28', HolidayType::Institution],
        ];

        foreach ($holidays as [$title, $bn, $start, $end, $type]) {
            Holiday::query()->firstOrCreate(
                ['title' => $title, 'start_date' => $start],
                [
                    'title_bn' => $bn,
                    'end_date' => $end,
                    'type' => $type->value,
                    'academic_session_id' => $session->id,
                ],
            );
        }

        $events = [
            ['Orientation Ceremony', 'নবীন বরণ অনুষ্ঠান', CalendarEventType::Event, '2026-01-12', '2026-01-12', 'Welcoming students to the 2026 academic session.'],
            ['First Term Class Test Week', 'প্রথম শ্রেণি পরীক্ষা সপ্তাহ', CalendarEventType::Exam, '2026-03-08', '2026-03-12', 'Weekly & class tests for Classes 6 to 10.'],
            ['Half Yearly Examination', 'অর্ধ-বার্ষিক পরীক্ষা', CalendarEventType::Exam, '2026-06-07', '2026-06-11', 'Mid-year written and practical assessments.'],
            ['Inter-Class Debate Competition', 'আন্তঃশ্রেণি বিতর্ক প্রতিযোগিতা', CalendarEventType::Event, '2026-07-22', '2026-07-22', 'Bangla and English parliamentary debate finals.'],
            ['Parent-Teacher Academic Review', 'অভিভাবক ও শিক্ষক মতবিনিময়', CalendarEventType::Other, '2026-09-10', '2026-09-10', 'Mid-term performance review with guardians.'],
            ['Annual Examination', 'বার্ষিক পরীক্ষা', CalendarEventType::Exam, '2026-12-13', '2026-12-20', 'Final year-end examinations across all classes.'],
        ];

        foreach ($events as [$title, $bn, $type, $start, $end, $desc]) {
            CalendarEvent::query()->firstOrCreate(
                ['title' => $title, 'academic_session_id' => $session->id],
                [
                    'title_bn' => $bn,
                    'type' => $type->value,
                    'start_date' => $start,
                    'end_date' => $end,
                    'description' => $desc,
                    'created_by' => $admin->id,
                ],
            );
        }
    }

    private function seedAttendanceHistoryAndCorrections(AcademicSession $session, AttendanceCalendar $calendar, User $admin): void
    {
        $markedDates = [];
        $cursor = now()->startOfDay();

        for ($tries = 0; $tries < 40 && count($markedDates) < 10; $tries++) {
            if (! $calendar->isOffDay($cursor) && $cursor->gte($session->start_date) && $cursor->lte($session->end_date)) {
                $markedDates[] = $cursor->toDateString();
            }
            $cursor->subDay();
        }

        $statuses = [
            AttendanceStatus::Present,
            AttendanceStatus::Present,
            AttendanceStatus::Present,
            AttendanceStatus::Present,
            AttendanceStatus::Late,
            AttendanceStatus::Present,
            AttendanceStatus::Absent,
            AttendanceStatus::HalfDay,
            AttendanceStatus::Leave,
            AttendanceStatus::Present,
        ];

        $enrollments = StudentEnrollment::query()
            ->where('academic_session_id', $session->id)
            ->where('status', EnrollmentStatus::Active->value)
            ->get();

        foreach ($markedDates as $dIdx => $date) {
            foreach ($enrollments as $eIdx => $enrollment) {
                $status = $statuses[($dIdx + $eIdx) % count($statuses)];

                StudentAttendance::query()->firstOrCreate(
                    [
                        'student_enrollment_id' => $enrollment->id,
                        'date' => $date,
                        'scope_key' => StudentAttendance::scopeKey(null),
                    ],
                    [
                        'academic_session_id' => $session->id,
                        'school_class_id' => $enrollment->school_class_id,
                        'section_id' => $enrollment->section_id,
                        'student_id' => $enrollment->student_id,
                        'status' => $status->value,
                        'remarks' => $status === AttendanceStatus::Late ? 'Traffic delay' : ($status === AttendanceStatus::Leave ? 'Approved leave' : null),
                        'marked_by' => $admin->id,
                    ],
                );
            }
        }

        // Seed 3 student attendance corrections for audit trail
        if (! StudentAttendanceCorrection::query()->exists()) {
            $absentRows = StudentAttendance::query()->where('status', AttendanceStatus::Absent->value)->take(3)->get();
            foreach ($absentRows as $cIdx => $att) {
                $newStatus = $cIdx === 0 ? AttendanceStatus::Late : AttendanceStatus::Present;
                StudentAttendanceCorrection::query()->create([
                    'student_attendance_id' => $att->id,
                    'old_status' => AttendanceStatus::Absent->value,
                    'new_status' => $newStatus->value,
                    'reason' => $cIdx === 0 ? 'Student arrived after assembly with guardian slip.' : 'Roll call oversight corrected by class teacher.',
                    'corrected_by' => $admin->id,
                    'created_at' => now()->subDays($cIdx + 1),
                ]);
                $att->forceFill(['status' => $newStatus->value])->save();
            }
        }

        // Ensure 10 days of TeacherAttendance (including today if working day)
        $teachers = Teacher::query()->where('employment_status', 'active')->get();
        foreach ($markedDates as $dIdx => $date) {
            foreach ($teachers as $tIdx => $teacher) {
                $st = match (($dIdx + $tIdx) % 10) {
                    8 => AttendanceStatus::Late,
                    9 => AttendanceStatus::Leave,
                    default => AttendanceStatus::Present,
                };
                TeacherAttendance::query()->firstOrCreate(
                    ['teacher_id' => $teacher->id, 'date' => $date],
                    [
                        'status' => $st->value,
                        'check_in_at' => $st === AttendanceStatus::Leave ? null : Carbon::parse("$date ".($st === AttendanceStatus::Late ? '08:22:00' : '07:50:00')),
                        'check_out_at' => $st === AttendanceStatus::Leave ? null : Carbon::parse("$date 14:10:00"),
                        'late_minutes' => $st === AttendanceStatus::Late ? 22 : 0,
                        'remarks' => $st === AttendanceStatus::Late ? 'Delayed transit' : null,
                        'marked_by' => $admin->id,
                    ],
                );
            }
        }
    }

    private function seedAdmissionApplications(AcademicSession $session, User $admin): void
    {
        $classes = SchoolClass::query()->whereIn('level', [6, 7, 8, 9])->get()->keyBy('level');
        $apps = [
            ['APP-2026-0002', AdmissionSource::Online, AdmissionStatus::UnderReview, 6, 'Sabbir Ahmed', 'সাব্বির আহমেদ', 'male', 'sabbir@example.test', 'Under verification of birth certificate.'],
            ['APP-2026-0003', AdmissionSource::Online, AdmissionStatus::Approved, 7, 'Sumaiya Akter', 'সুমাইয়া আক্তার', 'female', 'sumaiya@example.test', 'Approved after admission assessment.'],
            ['APP-2026-0004', AdmissionSource::Offline, AdmissionStatus::Rejected, 8, 'Rashedul Islam', 'রাশেদুল ইসলাম', 'male', 'rashed@example.test', 'Incomplete previous academic transcript.'],
            ['APP-2026-0005', AdmissionSource::Online, AdmissionStatus::Enrolled, 9, 'Mahiya Rahman', 'মাহিয়া রহমান', 'female', 'mahiya@example.test', 'Admitted to Class 9 Science.'],
            ['APP-2026-0006', AdmissionSource::Online, AdmissionStatus::Pending, 7, 'Tanjim Hasan', 'তানজিম হাসান', 'male', 'tanjim@example.test', null],
        ];

        foreach ($apps as $idx => [$appNo, $source, $status, $level, $name, $nameBn, $gender, $email, $note]) {
            $class = $classes->get($level);
            if ($class === null) {
                continue;
            }

            AdmissionApplication::query()->firstOrCreate(
                ['application_no' => $appNo],
                [
                    'source' => $source->value,
                    'status' => $status->value,
                    'academic_session_id' => $session->id,
                    'school_class_id' => $class->id,
                    'applicant_name' => $name,
                    'name_bn' => $nameBn,
                    'applicant_email' => $email,
                    'date_of_birth' => sprintf('%d-05-%02d', 2026 - ($level + 6), 10 + $idx),
                    'gender' => $gender,
                    'blood_group' => 'O+',
                    'religion' => 'Islam',
                    'father_name' => 'Md. Father of '.$name,
                    'father_phone' => '0175500000'.($idx + 2),
                    'mother_name' => 'Mst. Mother of '.$name,
                    'guardian_name' => 'Md. Father of '.$name,
                    'guardian_relation' => 'father',
                    'guardian_phone' => '0175500000'.($idx + 2),
                    'guardian_email' => $email,
                    'present_address' => 'Mirpur DOHS, Dhaka',
                    'permanent_address' => 'Mirpur DOHS, Dhaka',
                    'previous_school' => 'Dhaka Model High School',
                    'previous_class' => 'Class '.($level - 1),
                    'previous_result' => 'GPA 4.85',
                    'reviewed_by' => $status !== AdmissionStatus::Pending ? $admin->id : null,
                    'reviewed_at' => $status !== AdmissionStatus::Pending ? now()->subDays($idx + 1) : null,
                    'review_note' => $note,
                ],
            );
        }
    }

    private function nextMatchingDate(int $dayOfWeek, AttendanceCalendar $calendar): ?string
    {
        $date = now()->startOfDay()->addDay();
        for ($i = 0; $i < 21; $i++) {
            if (Weekday::fromDate($date)->value === $dayOfWeek && ! $calendar->isOffDay($date)) {
                return $date->toDateString();
            }
            $date->addDay();
        }

        return null;
    }

    private function ensureUser(string $email, string $name, ?string $phone, SystemRole $role): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'phone' => $phone,
                'password' => 'Password@123',
                'status' => 'active',
                'email_verified_at' => now(),
            ],
        );

        if (! $user->hasRole($role->value)) {
            $user->assignRole($role->value);
        }

        return $user;
    }

    private function attachSamplePdf(DocumentService $documents, Syllabus $owner, string $type, string $filename, User $actor): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pdf_');
        if ($tmp === false) {
            return;
        }

        file_put_contents($tmp, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $file = new UploadedFile($tmp, $filename, 'application/pdf', null, true);

        try {
            $documents->store($owner, $file, $type, pathinfo($filename, PATHINFO_FILENAME), $actor);
        } finally {
            @unlink($tmp);
        }
    }
}
