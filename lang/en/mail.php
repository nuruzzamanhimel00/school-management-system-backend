<?php

return [
    'greeting' => 'Hello :name,',
    'regards' => 'Regards,',
    'account_created' => [
        'subject' => 'Your :school account',
        'intro' => 'An account has been created for you as :role at :school.',
        'login' => 'Your login e-mail: :email',
        'action' => 'Set your password',
        'expires' => 'This link expires in :count minutes. If it has expired, use "Forgot password" on the sign-in page.',
        'outro' => 'If you did not expect this e-mail, you can ignore it.',
    ],
    'admission_confirmation' => [
        'subject' => 'Admission confirmed – :school',
        'title' => 'Admission confirmed: :name',
        'intro' => 'We are pleased to confirm the admission at :school. The details are below.',
        'student_id' => 'Student ID',
        'admission_no' => 'Admission no.',
        'class' => 'Class',
        'section' => 'Section',
        'roll' => 'Roll no.',
        'session' => 'Session',
    ],
    'student_absent' => [
        'subject' => ':name was absent on :date',
        'title' => 'Absence notice',
        'body' => ':name (class :class, section :section) was marked absent on :date.',
        'outro' => 'If this is unexpected, please contact the class teacher or the office.',
    ],
    'attendance_summary' => [
        'subject' => 'Attendance summary for :name – :month',
        'intro' => 'Here is the attendance summary of :name for :month.',
        'present' => 'Present',
        'absent' => 'Absent',
        'late' => 'Late',
        'half_day' => 'Half day',
        'leave' => 'Leave',
        'percentage' => 'Attendance',
    ],
    'notice' => [
        'subject' => 'New notice',
    ],
];
