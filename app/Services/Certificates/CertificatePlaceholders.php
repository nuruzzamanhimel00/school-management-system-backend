<?php

namespace App\Services\Certificates;

use App\Enums\CertificateType;

/**
 * The `{{placeholders}}` a template may use, per certificate type, and their substitution. Templates are
 * plain text: values are inserted as they are and escaped by whoever displays them.
 */
class CertificatePlaceholders
{
    private const STUDENT = [
        'name', 'father_name', 'mother_name', 'student_uid', 'admission_no', 'date_of_birth', 'class', 'section',
        'roll_no', 'session', 'institution_name', 'certificate_no', 'issued_date', 'remarks',
    ];

    private const PATTERN = '/\{\{(.*?)\}\}/s';

    /**
     * @return array<string, list<string>> type => placeholder names
     */
    public static function all(): array
    {
        $all = [];

        foreach (CertificateType::cases() as $type) {
            $all[$type->value] = self::for($type);
        }

        return $all;
    }

    /**
     * @return list<string>
     */
    public static function for(CertificateType $type): array
    {
        return match ($type) {
            CertificateType::Testimonial, CertificateType::CharacterCertificate => self::STUDENT,
            CertificateType::TransferCertificate => [...self::STUDENT, 'transfer_date', 'destination_school', 'transfer_reason'],
            CertificateType::StudentIdCard => ['name', 'student_uid', 'class', 'section', 'roll_no', 'session', 'institution_name'],
            CertificateType::TeacherIdCard => ['name', 'employee_id', 'designation', 'institution_name'],
        };
    }

    /**
     * Placeholders in the text that this type does not offer.
     *
     * @return list<string>
     */
    public static function unknown(CertificateType $type, string $text): array
    {
        preg_match_all(self::PATTERN, $text, $matches);
        $names = array_map('trim', $matches[1]);

        return array_values(array_unique(array_diff($names, self::for($type))));
    }

    /**
     * @param  array<string, string>  $values
     */
    public static function render(string $text, array $values): string
    {
        return (string) preg_replace_callback(self::PATTERN, fn (array $match): string => $values[trim($match[1])] ?? '—', $text);
    }
}
