<?php

namespace App\Enums;

/**
 * A student submission: waiting, checked (locked) or returned for another attempt.
 */
enum SubmissionStatus: string
{
    case Submitted = 'submitted';
    case Checked = 'checked';
    case Returned = 'returned';
}
