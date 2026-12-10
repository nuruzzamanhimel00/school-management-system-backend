<?php

namespace App\Enums;

enum NoticeType: string
{
    case General = 'general';
    case Student = 'student';
    case Teacher = 'teacher';
    case Guardian = 'guardian';
    case Exam = 'exam';
    case Holiday = 'holiday';
    case Admission = 'admission';
    case Result = 'result';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
