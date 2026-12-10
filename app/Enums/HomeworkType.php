<?php

namespace App\Enums;

/**
 * Kind of homework.
 */
enum HomeworkType: string
{
    case Homework = 'homework';
    case Assignment = 'assignment';
}
