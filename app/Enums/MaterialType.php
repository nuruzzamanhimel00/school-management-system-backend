<?php

namespace App\Enums;

/**
 * Kinds of lesson material and what each one needs (spec §7).
 */
enum MaterialType: string
{
    case Pdf = 'pdf';
    case Document = 'document';
    case Image = 'image';
    case Video = 'video';
    case Youtube = 'youtube';
    case Drive = 'drive';
    case Note = 'note';
    case LectureSheet = 'lecture_sheet';

    public function needsFile(): bool
    {
        return in_array($this, [self::Pdf, self::Document, self::Image, self::Video, self::LectureSheet], true);
    }

    public function isLink(): bool
    {
        return $this === self::Youtube || $this === self::Drive;
    }

    /**
     * Allowed file extensions ("mimes" rule).
     */
    public function mimes(): string
    {
        return match ($this) {
            self::Pdf => 'pdf',
            self::Document => 'pdf,doc,docx,ppt,pptx,xls,xlsx,txt',
            self::Image => 'jpg,jpeg,png,webp',
            self::Video => 'mp4,webm',
            self::LectureSheet => 'pdf,doc,docx',
            default => 'pdf,doc,docx,txt,jpg,jpeg,png',
        };
    }

    /**
     * @return list<string>
     */
    public function hosts(): array
    {
        return match ($this) {
            self::Youtube => ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be'],
            self::Drive => ['drive.google.com', 'docs.google.com'],
            default => [],
        };
    }
}
