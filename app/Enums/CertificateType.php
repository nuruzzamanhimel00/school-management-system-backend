<?php

namespace App\Enums;

enum CertificateType: string
{
    case StudentIdCard = 'student_id_card';
    case TeacherIdCard = 'teacher_id_card';
    case Testimonial = 'testimonial';
    case TransferCertificate = 'transfer_certificate';
    case CharacterCertificate = 'character_certificate';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
