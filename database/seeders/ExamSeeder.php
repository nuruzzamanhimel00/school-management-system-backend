<?php

namespace Database\Seeders;

use App\Enums\CertificateType;
use App\Models\CertificateTemplate;
use App\Models\ExamType;
use App\Models\GradeScale;
use Illuminate\Database\Seeder;

/**
 * Reference data for B5: exam types, the standard Bangladesh GPA scale (to be confirmed by the
 * institution; editable) and starter certificate templates. Safe to run more than once.
 */
class ExamSeeder extends Seeder
{
    public function run(): void
    {
        $this->examTypes();
        $this->gradeScale();
        $this->templates();
    }

    private function examTypes(): void
    {
        $types = [
            ['CT', 'Class Test', 'শ্রেণি পরীক্ষা'],
            ['WT', 'Weekly Test', 'সাপ্তাহিক পরীক্ষা'],
            ['MT', 'Monthly Test', 'মাসিক পরীক্ষা'],
            ['HY', 'Half Yearly Examination', 'অর্ধ-বার্ষিক পরীক্ষা'],
            ['AN', 'Annual Examination', 'বার্ষিক পরীক্ষা'],
            ['PRE', 'Pre-Test', 'প্রাক-নির্বাচনী পরীক্ষা'],
            ['TEST', 'Test Examination', 'নির্বাচনী পরীক্ষা'],
            ['MOD', 'Model Test', 'মডেল টেস্ট'],
            ['PR', 'Practical Examination', 'ব্যবহারিক পরীক্ষা'],
            ['VV', 'Viva Examination', 'মৌখিক পরীক্ষা'],
        ];

        foreach ($types as $index => [$code, $name, $nameBn]) {
            ExamType::query()->firstOrCreate(['code' => $code], ['name' => $name, 'name_bn' => $nameBn, 'sort_order' => $index + 1]);
        }
    }

    private function gradeScale(): void
    {
        if (GradeScale::query()->exists()) {
            return;
        }

        $scale = GradeScale::query()->create(['name' => 'Bangladesh GPA 5.00', 'is_default' => true, 'optional_subject_threshold_point' => 2, 'is_active' => true]);

        foreach ([
            ['A+', 80, 100, 5, 'Outstanding'],
            ['A', 70, 79.99, 4, 'Excellent'],
            ['A-', 60, 69.99, 3.5, 'Very good'],
            ['B', 50, 59.99, 3, 'Good'],
            ['C', 40, 49.99, 2, 'Satisfactory'],
            ['D', 33, 39.99, 1, 'Pass'],
            ['F', 0, 32.99, 0, 'Fail'],
        ] as [$grade, $min, $max, $point, $remark]) {
            $scale->ranges()->create(['grade' => $grade, 'min_percent' => $min, 'max_percent' => $max, 'grade_point' => $point, 'remark' => $remark]);
        }
    }

    private function templates(): void
    {
        $templates = [
            [CertificateType::Testimonial, 'Testimonial', 'প্রশংসাপত্র',
                'This is to certify that {{name}}, child of {{father_name}} and {{mother_name}}, student ID {{student_uid}}, is a student of class {{class}} (section {{section}}) of {{institution_name}} in the {{session}} session. To the best of my knowledge, the student bears a good moral character and did not take part in any activity against the discipline of the institution. I wish the student every success in life.',
                'এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, {{name}}, পিতা: {{father_name}}, মাতা: {{mother_name}}, শিক্ষার্থী আইডি {{student_uid}}, {{institution_name}}-এর {{session}} শিক্ষাবর্ষে {{class}} শ্রেণির ({{section}} শাখা) শিক্ষার্থী। আমার জানা মতে তার স্বভাব-চরিত্র ভালো এবং সে প্রতিষ্ঠানের শৃঙ্খলা বিরোধী কোনো কাজে অংশ নেয়নি। আমি তার সার্বিক সাফল্য কামনা করি।'],
            [CertificateType::TransferCertificate, 'Transfer Certificate', 'ছাড়পত্র',
                'This is to certify that {{name}}, child of {{father_name}} and {{mother_name}}, date of birth {{date_of_birth}}, student ID {{student_uid}}, was a student of class {{class}} of {{institution_name}}. The student left the institution on {{transfer_date}} to join {{destination_school}}. Reason: {{transfer_reason}}.',
                'এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, {{name}}, পিতা: {{father_name}}, মাতা: {{mother_name}}, জন্ম তারিখ {{date_of_birth}}, শিক্ষার্থী আইডি {{student_uid}}, {{institution_name}}-এর {{class}} শ্রেণির শিক্ষার্থী ছিল। সে {{transfer_date}} তারিখে {{destination_school}}-এ ভর্তির উদ্দেশ্যে এ প্রতিষ্ঠান ত্যাগ করেছে। কারণ: {{transfer_reason}}।'],
            [CertificateType::CharacterCertificate, 'Character Certificate', 'চারিত্রিক সনদ',
                'This is to certify that {{name}}, student ID {{student_uid}}, of class {{class}} of {{institution_name}} is known to be of good moral character.',
                'এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, {{name}}, শিক্ষার্থী আইডি {{student_uid}}, {{institution_name}}-এর {{class}} শ্রেণির শিক্ষার্থী এবং তার চরিত্র ভালো।'],
        ];

        foreach ($templates as [$type, $title, $titleBn, $body, $bodyBn]) {
            CertificateTemplate::query()->firstOrCreate(
                ['type' => $type, 'name' => $title],
                ['title' => $title, 'title_bn' => $titleBn, 'body' => $body, 'body_bn' => $bodyBn, 'signatory_title' => 'Principal', 'is_active' => true],
            );
        }
    }
}
