<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\Chapter;
use App\Models\Homework;
use App\Models\Lesson;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\TeacherSubjectAssignment;
use Illuminate\Database\Seeder;

/**
 * Local-only sample data for B4: chapters, lessons (note + video link) and homework for Class 6, written by the
 * teachers already assigned to those sections. Run after AcademicDemoSeeder. No files and no e-mails.
 */
class LearningDemoSeeder extends Seeder
{
    private const TOPICS = [
        'ENG' => ['Unit 1: Going to a new school', ['Greetings and introductions', 'Asking for directions']],
        'MATH' => ['Chapter 1: Natural numbers', ['Place value', 'Prime numbers']],
        'BAN' => ['প্রথম অধ্যায়: গদ্য', ['সততার পুরস্কার']],
        'SCI' => ['Chapter 1: Scientific process', ['Measurement and units']],
    ];

    public function run(): void
    {
        $session = AcademicSession::current();
        $six = SchoolClass::query()->where('level', 6)->first();

        if ($session === null || $six === null || Chapter::query()->exists()) {
            return;
        }

        $sections = Section::query()->where('school_class_id', $six->id)->orderBy('name')->get();
        $subjects = Subject::query()->whereIn('code', array_keys(self::TOPICS))->get()->keyBy('code');

        foreach (self::TOPICS as $code => [$chapterTitle, $topics]) {
            $subject = $subjects->get($code);

            if ($subject === null) {
                continue;
            }

            $assignments = TeacherSubjectAssignment::query()->where('academic_session_id', $session->id)
                ->where('subject_id', $subject->id)->whereIn('section_id', $sections->pluck('id'))->with('teacher')->get();

            if ($assignments->isEmpty()) {
                continue;
            }

            $teacher = $assignments->firstOrFail()->teacher;
            $chapter = Chapter::query()->create(['school_class_id' => $six->id, 'subject_id' => $subject->id, 'title' => $chapterTitle, 'sort_order' => 1]);

            foreach ($topics as $i => $title) {
                $chapter->topics()->create(['title' => $title, 'sort_order' => $i + 1]);
            }

            $lesson = Lesson::query()->create([
                'academic_session_id' => $session->id, 'school_class_id' => $six->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id,
                'chapter_id' => $chapter->id, 'topic_id' => $chapter->topics()->first()?->id, 'title' => $topics[0],
                'description' => 'Read the class note before the next lesson.', 'status' => 'published', 'created_by' => $teacher->user_id,
            ]);
            $lesson->sections()->sync($assignments->where('teacher_id', $teacher->id)->pluck('section_id')->all());
            $lesson->materials()->create(['type' => 'note', 'title' => 'Class note', 'body' => 'Key points of today\'s class: '.implode(', ', $topics).'.', 'sort_order' => 1]);
            $lesson->materials()->create(['type' => 'youtube', 'title' => 'Video lesson', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'sort_order' => 2]);

            foreach ($assignments as $assignment) {
                Homework::query()->create([
                    'academic_session_id' => $session->id, 'school_class_id' => $six->id, 'section_id' => $assignment->section_id,
                    'subject_id' => $subject->id, 'teacher_id' => $assignment->teacher_id, 'type' => 'homework',
                    'title' => "Homework: {$topics[0]}", 'description' => 'Answer the questions at the end of the lesson in your notebook.',
                    'total_marks' => 10, 'due_at' => now()->addDays(7), 'allow_late' => false, 'status' => 'published',
                    'created_by' => $assignment->teacher->user_id,
                ]);
            }
        }
    }
}
