<?php

namespace App\Enums;

/**
 * How the admin form edits one CMS content slot.
 */
enum CmsContentType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Image = 'image';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
