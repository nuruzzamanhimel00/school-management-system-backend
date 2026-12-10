<?php

namespace App\Enums;

/**
 * Stored homework status; "scheduled" is derived from a future publish_at.
 */
enum HomeworkStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Closed = 'closed';
}
