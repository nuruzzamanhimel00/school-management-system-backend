<?php

namespace App\Enums;

/**
 * The fixed content blocks of the public website (spec §15).
 */
enum WebsiteSectionKey: string
{
    case HomeHero = 'home_hero';
    case About = 'about';
    case PrincipalMessage = 'principal_message';
    case AcademicInfo = 'academic_info';
    case AdmissionInfo = 'admission_info';
    case Contact = 'contact';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
