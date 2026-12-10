<?php

namespace Database\Seeders;

use App\Enums\FeeFrequency;
use App\Models\FeeType;
use Illuminate\Database\Seeder;

/**
 * The fee types of spec §12 (editable). Safe to run more than once.
 */
class FeeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['ADM', 'Admission Fee', 'ভর্তি ফি', FeeFrequency::OneTime],
            ['TUI', 'Monthly Tuition Fee', 'মাসিক বেতন', FeeFrequency::Monthly],
            ['SES', 'Session Fee', 'সেশন ফি', FeeFrequency::Yearly],
            ['REG', 'Registration Fee', 'রেজিস্ট্রেশন ফি', FeeFrequency::OneTime],
            ['EXAM', 'Examination Fee', 'পরীক্ষার ফি', FeeFrequency::PerExam],
            ['DEV', 'Development Fee', 'উন্নয়ন ফি', FeeFrequency::Yearly],
            ['LAB', 'Laboratory Fee', 'ল্যাবরেটরি ফি', FeeFrequency::Yearly],
            ['SPT', 'Sports Fee', 'ক্রীড়া ফি', FeeFrequency::Yearly],
            ['OTH', 'Other Fees', 'অন্যান্য ফি', FeeFrequency::Other],
        ];

        foreach ($types as [$code, $name, $nameBn, $frequency]) {
            FeeType::query()->firstOrCreate(['code' => $code], ['name' => $name, 'name_bn' => $nameBn, 'frequency' => $frequency]);
        }
    }
}
