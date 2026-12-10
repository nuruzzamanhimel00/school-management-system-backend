<?php

namespace App\Enums;

/**
 * Stored lesson status; "scheduled" is derived from a future publish_at.
 */
enum LessonStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';
}
