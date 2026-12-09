<?php

namespace App\Enums;

/**
 * The eight roles seeded with the system (spec §20). They cannot be deleted or renamed.
 */
enum SystemRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Principal = 'principal';
    case VicePrincipal = 'vice_principal';
    case Accountant = 'accountant';
    case Teacher = 'teacher';
    case Student = 'student';
    case Guardian = 'guardian';

    public function labelEn(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Admin',
            self::Principal => 'Principal',
            self::VicePrincipal => 'Vice Principal',
            self::Accountant => 'Accountant',
            self::Teacher => 'Teacher',
            self::Student => 'Student',
            self::Guardian => 'Parent / Guardian',
        };
    }

    public function labelBn(): string
    {
        return match ($this) {
            self::SuperAdmin => 'সুপার অ্যাডমিন',
            self::Admin => 'অ্যাডমিন',
            self::Principal => 'অধ্যক্ষ / প্রধান শিক্ষক',
            self::VicePrincipal => 'উপাধ্যক্ষ / সহকারী প্রধান শিক্ষক',
            self::Accountant => 'হিসাবরক্ষক',
            self::Teacher => 'শিক্ষক',
            self::Student => 'শিক্ষার্থী',
            self::Guardian => 'অভিভাবক',
        };
    }

    public function panel(): Panel
    {
        return match ($this) {
            self::Teacher => Panel::Teacher,
            self::Student => Panel::Student,
            self::Guardian => Panel::Parent,
            default => Panel::Admin,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
