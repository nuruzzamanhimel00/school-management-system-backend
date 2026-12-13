<?php

/*
|--------------------------------------------------------------------------
| Permission catalog
|--------------------------------------------------------------------------
|
| The single source of truth for permissions: module → submodule → actions.
| Permission names are "module.submodule.action". PermissionSeeder syncs this
| file into the database; the role matrix screen reads it via the API.
| Each batch appends the modules it builds.
|
*/

return [

    'dashboard' => [
        'label_en' => 'Dashboard',
        'label_bn' => 'ড্যাশবোর্ড',
        'submodules' => [
            'overview' => [
                'label_en' => 'Overview',
                'label_bn' => 'সারসংক্ষেপ',
                'actions' => ['read'],
            ],
        ],
    ],

    'admins' => [
        'label_en' => 'Administration',
        'label_bn' => 'প্রশাসন',
        'submodules' => [
            'accounts' => [
                'label_en' => 'Admin accounts',
                'label_bn' => 'অ্যাডমিন অ্যাকাউন্ট',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'roles' => [
                'label_en' => 'Roles & permissions',
                'label_bn' => 'রোল ও পারমিশন',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
        ],
    ],

    'settings' => [
        'label_en' => 'System settings',
        'label_bn' => 'সিস্টেম সেটিংস',
        'submodules' => [
            'general' => [
                'label_en' => 'Settings',
                'label_bn' => 'সেটিংস',
                'actions' => ['read', 'update'],
            ],
        ],
    ],

    'logs' => [
        'label_en' => 'Logs',
        'label_bn' => 'লগ',
        'submodules' => [
            'activity' => [
                'label_en' => 'Activity logs',
                'label_bn' => 'কার্যকলাপ লগ',
                'actions' => ['read'],
            ],
        ],
    ],

    'academic' => [
        'label_en' => 'Academic management',
        'label_bn' => 'একাডেমিক ব্যবস্থাপনা',
        'submodules' => [
            'sessions' => [
                'label_en' => 'Academic sessions',
                'label_bn' => 'শিক্ষাবর্ষ',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'shifts' => [
                'label_en' => 'Shifts',
                'label_bn' => 'শিফট',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'departments' => [
                'label_en' => 'Departments',
                'label_bn' => 'বিভাগ',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'groups' => [
                'label_en' => 'Groups',
                'label_bn' => 'গ্রুপ',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'classes' => [
                'label_en' => 'Classes',
                'label_bn' => 'শ্রেণি',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'sections' => [
                'label_en' => 'Sections',
                'label_bn' => 'শাখা',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'classrooms' => [
                'label_en' => 'Classrooms',
                'label_bn' => 'শ্রেণিকক্ষ',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'subjects' => [
                'label_en' => 'Subjects',
                'label_bn' => 'বিষয়',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'class_subjects' => [
                'label_en' => 'Class subjects',
                'label_bn' => 'শ্রেণিভিত্তিক বিষয়',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'assignments' => [
                'label_en' => 'Teacher assignments',
                'label_bn' => 'শিক্ষক নিয়োগ/দায়িত্ব',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'periods' => [
                'label_en' => 'Periods',
                'label_bn' => 'পিরিয়ড',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'calendar' => [
                'label_en' => 'Calendar & holidays',
                'label_bn' => 'ক্যালেন্ডার ও ছুটি',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'syllabi' => [
                'label_en' => 'Syllabus',
                'label_bn' => 'সিলেবাস',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
        ],
    ],

    'teachers' => [
        'label_en' => 'Teachers',
        'label_bn' => 'শিক্ষক',
        'submodules' => [
            'profiles' => [
                'label_en' => 'Teacher profiles',
                'label_bn' => 'শিক্ষক প্রোফাইল',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'leaves' => [
                'label_en' => 'Teacher leave',
                'label_bn' => 'শিক্ষকের ছুটি',
                'actions' => ['read', 'update'],
            ],
        ],
    ],

    'routines' => [
        'label_en' => 'Routine',
        'label_bn' => 'রুটিন',
        'submodules' => [
            'schedule' => [
                'label_en' => 'Class routine',
                'label_bn' => 'ক্লাস রুটিন',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'substitutions' => [
                'label_en' => 'Substitutions',
                'label_bn' => 'বদলি শিক্ষক',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'cancellations' => [
                'label_en' => 'Class cancellations',
                'label_bn' => 'ক্লাস বাতিল',
                'actions' => ['read', 'create', 'delete'],
            ],
        ],
    ],

    'students' => [
        'label_en' => 'Students',
        'label_bn' => 'শিক্ষার্থী',
        'submodules' => [
            'admissions' => [
                'label_en' => 'Admission applications',
                'label_bn' => 'ভর্তি আবেদন',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'profiles' => [
                'label_en' => 'Student profiles',
                'label_bn' => 'শিক্ষার্থী প্রোফাইল',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'promotions' => [
                'label_en' => 'Promotion',
                'label_bn' => 'পদোন্নতি',
                'actions' => ['read', 'create'],
            ],
            'leaves' => [
                'label_en' => 'Student leave',
                'label_bn' => 'শিক্ষার্থীর ছুটি',
                'actions' => ['read', 'update'],
            ],
        ],
    ],

    'guardians' => [
        'label_en' => 'Guardians',
        'label_bn' => 'অভিভাবক',
        'submodules' => [
            'profiles' => [
                'label_en' => 'Guardian profiles',
                'label_bn' => 'অভিভাবক প্রোফাইল',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
        ],
    ],

    'attendance' => [
        'label_en' => 'Attendance',
        'label_bn' => 'উপস্থিতি',
        'submodules' => [
            'students' => [
                'label_en' => 'Student attendance',
                'label_bn' => 'শিক্ষার্থীর উপস্থিতি',
                'actions' => ['read', 'create', 'update'],
            ],
            'teachers' => [
                'label_en' => 'Teacher attendance',
                'label_bn' => 'শিক্ষকের উপস্থিতি',
                'actions' => ['read', 'create', 'update'],
            ],
        ],
    ],

    'communication' => [
        'label_en' => 'Notices & email',
        'label_bn' => 'নোটিশ ও ইমেইল',
        'submodules' => [
            'notices' => [
                'label_en' => 'Notices',
                'label_bn' => 'নোটিশ',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'emails' => [
                'label_en' => 'Send email',
                'label_bn' => 'ইমেইল পাঠানো',
                'actions' => ['create'],
            ],
            'email_logs' => [
                'label_en' => 'Email logs',
                'label_bn' => 'ইমেইল লগ',
                'actions' => ['read', 'update'],
            ],
            'failed_jobs' => [
                'label_en' => 'Failed email jobs',
                'label_bn' => 'ব্যর্থ ইমেইল জব',
                'actions' => ['read', 'update', 'delete'],
            ],
            'complaints' => [
                'label_en' => 'Complaints & feedback',
                'label_bn' => 'অভিযোগ ও মতামত',
                'actions' => ['read', 'update'],
            ],
            'meetings' => [
                'label_en' => 'Parent-teacher meetings',
                'label_bn' => 'অভিভাবক-শিক্ষক সভা',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
        ],
    ],

    'lessons' => [
        'label_en' => 'Lessons & homework',
        'label_bn' => 'পাঠ ও বাড়ির কাজ',
        'submodules' => [
            'lessons' => [
                'label_en' => 'Lessons',
                'label_bn' => 'পাঠ',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'homeworks' => [
                'label_en' => 'Homework',
                'label_bn' => 'বাড়ির কাজ',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
        ],
    ],

    'exams' => [
        'label_en' => 'Examinations',
        'label_bn' => 'পরীক্ষা',
        'submodules' => [
            'setup' => [
                'label_en' => 'Exam setup',
                'label_bn' => 'পরীক্ষা সেটআপ',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'marks' => [
                'label_en' => 'Marks',
                'label_bn' => 'নম্বর',
                'actions' => ['read', 'update', 'verify', 'approve'],
            ],
        ],
    ],

    'results' => [
        'label_en' => 'Results',
        'label_bn' => 'ফলাফল',
        'submodules' => [
            'grading' => [
                'label_en' => 'Grade scales',
                'label_bn' => 'গ্রেড পদ্ধতি',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'processing' => [
                'label_en' => 'Result processing',
                'label_bn' => 'ফলাফল প্রস্তুত',
                'actions' => ['read', 'create', 'approve', 'publish'],
            ],
        ],
    ],

    'certificates' => [
        'label_en' => 'Certificates & ID cards',
        'label_bn' => 'সনদ ও পরিচয়পত্র',
        'submodules' => [
            'templates' => [
                'label_en' => 'Certificate templates',
                'label_bn' => 'সনদের টেমপ্লেট',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'issued' => [
                'label_en' => 'Certificates',
                'label_bn' => 'সনদ',
                'actions' => ['read', 'create', 'update'],
            ],
            'id_cards' => [
                'label_en' => 'ID cards',
                'label_bn' => 'পরিচয়পত্র',
                'actions' => ['read'],
            ],
        ],
    ],

    'fees' => [
        'label_en' => 'Fees & accounts',
        'label_bn' => 'ফি ও হিসাব',
        'submodules' => [
            'setup' => [
                'label_en' => 'Fee setup',
                'label_bn' => 'ফি সেটআপ',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'invoices' => [
                'label_en' => 'Invoices & dues',
                'label_bn' => 'ইনভয়েস ও বকেয়া',
                'actions' => ['read', 'create', 'update'],
            ],
            'payments' => [
                'label_en' => 'Payments',
                'label_bn' => 'পেমেন্ট',
                'actions' => ['read', 'create', 'verify', 'approve'],
            ],
            'refunds' => [
                'label_en' => 'Refunds',
                'label_bn' => 'ফেরত',
                'actions' => ['read', 'create', 'approve'],
            ],
            'expenses' => [
                'label_en' => 'Expenses',
                'label_bn' => 'খরচ',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
        ],
    ],

    'salary' => [
        'label_en' => 'Teacher salary',
        'label_bn' => 'শিক্ষকের বেতন',
        'submodules' => [
            'structures' => [
                'label_en' => 'Salary structures',
                'label_bn' => 'বেতন কাঠামো',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'sheets' => [
                'label_en' => 'Salary sheets',
                'label_bn' => 'বেতন শিট',
                'actions' => ['read', 'create', 'approve'],
            ],
            'payments' => [
                'label_en' => 'Salary payments',
                'label_bn' => 'বেতন পরিশোধ',
                'actions' => ['read', 'create'],
            ],
        ],
    ],

    'events' => [
        'label_en' => 'Events',
        'label_bn' => 'অনুষ্ঠান',
        'submodules' => [
            'events' => [
                'label_en' => 'School events',
                'label_bn' => 'প্রতিষ্ঠানের অনুষ্ঠান',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
        ],
    ],

    'online_exams' => [
        'label_en' => 'Online exams & live classes',
        'label_bn' => 'অনলাইন পরীক্ষা ও লাইভ ক্লাস',
        'submodules' => [
            'questions' => [
                'label_en' => 'Question bank',
                'label_bn' => 'প্রশ্ন ব্যাংক',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'exams' => [
                'label_en' => 'Online exams',
                'label_bn' => 'অনলাইন পরীক্ষা',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'live_classes' => [
                'label_en' => 'Live classes',
                'label_bn' => 'লাইভ ক্লাস',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
        ],
    ],

    'reports' => [
        'label_en' => 'Reports',
        'label_bn' => 'রিপোর্ট',
        'submodules' => [
            'students' => [
                'label_en' => 'Student reports',
                'label_bn' => 'শিক্ষার্থী রিপোর্ট',
                'actions' => ['read'],
            ],
            'attendance' => [
                'label_en' => 'Attendance reports',
                'label_bn' => 'উপস্থিতি রিপোর্ট',
                'actions' => ['read'],
            ],
            'exams' => [
                'label_en' => 'Examination reports',
                'label_bn' => 'পরীক্ষার রিপোর্ট',
                'actions' => ['read'],
            ],
            'financial' => [
                'label_en' => 'Financial reports',
                'label_bn' => 'আর্থিক রিপোর্ট',
                'actions' => ['read'],
            ],
            'teachers' => [
                'label_en' => 'Teacher reports',
                'label_bn' => 'শিক্ষক রিপোর্ট',
                'actions' => ['read'],
            ],
        ],
    ],

    'website' => [
        'label_en' => 'Website',
        'label_bn' => 'ওয়েবসাইট',
        'submodules' => [
            'content' => [
                'label_en' => 'Pages',
                'label_bn' => 'পাতার বিষয়বস্তু',
                'actions' => ['read', 'update'],
            ],
            'news' => [
                'label_en' => 'News',
                'label_bn' => 'সংবাদ',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'gallery' => [
                'label_en' => 'Photo gallery',
                'label_bn' => 'ফটো গ্যালারি',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            'messages' => [
                'label_en' => 'Contact messages',
                'label_bn' => 'যোগাযোগ বার্তা',
                'actions' => ['read', 'update', 'delete'],
            ],
            'circulars' => [
                'label_en' => 'Admission circulars',
                'label_bn' => 'ভর্তি বিজ্ঞপ্তি',
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
        ],
    ],

    'cms' => [
        'label_en' => 'Page & Nav',
        'label_bn' => 'পেজ ও নেভিগেশন',
        'submodules' => [
            'pages' => [
                'label_en' => 'Website pages',
                'label_bn' => 'ওয়েবসাইট পেজ',
                'actions' => ['read', 'update', 'reset'],
            ],
            'nav' => [
                'label_en' => 'Navigation',
                'label_bn' => 'নেভিগেশন',
                'actions' => ['read', 'update'],
            ],
        ],
    ],

    /*
    | Human labels for the generic actions (named extras such as approve/publish are added per module).
    */
    'action_labels' => [
        'read' => ['en' => 'View', 'bn' => 'দেখা'],
        'create' => ['en' => 'Create', 'bn' => 'তৈরি'],
        'update' => ['en' => 'Edit', 'bn' => 'সম্পাদনা'],
        'delete' => ['en' => 'Delete', 'bn' => 'মুছে ফেলা'],
        'verify' => ['en' => 'Verify', 'bn' => 'যাচাই'],
        'approve' => ['en' => 'Approve', 'bn' => 'অনুমোদন'],
        'publish' => ['en' => 'Publish', 'bn' => 'প্রকাশ'],
        'reset' => ['en' => 'Reset', 'bn' => 'রিসেট'],
    ],

    /*
    | Default grants per system role (Super Admin holds everything implicitly via Gate::before).
    | Entries are permission names or fnmatch patterns such as 'academic.*' or 'teachers.*.read'.
    */
    'role_defaults' => [
        'admin' => ['dashboard.overview.read', 'admins.accounts.read', 'settings.general.read', 'settings.general.update', 'academic.*', 'teachers.*', 'routines.*', 'students.*', 'guardians.*', 'attendance.*', 'communication.*', 'lessons.*', 'exams.*', 'results.*', 'certificates.*', 'fees.*', 'salary.*', 'events.*', 'online_exams.*', 'reports.*', 'website.*'],
        'principal' => ['dashboard.overview.read', 'academic.*.read', 'teachers.*.read', 'teachers.leaves.update', 'routines.*.read', 'students.*.read', 'guardians.*.read', 'attendance.*.read', 'communication.notices.read', 'communication.email_logs.read', 'communication.complaints.read', 'communication.meetings.read', 'students.leaves.update', 'lessons.*.read', 'exams.*.read', 'exams.marks.verify', 'exams.marks.approve', 'results.*.read', 'results.processing.approve', 'certificates.*.read', 'results.processing.publish', 'certificates.issued.create', 'fees.*.read', 'fees.refunds.approve', 'salary.*.read', 'salary.sheets.approve', 'events.*', 'online_exams.*.read', 'reports.*', 'website.*.read', 'website.content.update', 'website.news.*', 'website.gallery.*'],
        'vice_principal' => ['dashboard.overview.read', 'academic.*.read', 'teachers.*.read', 'teachers.leaves.update', 'routines.*.read', 'students.*.read', 'guardians.*.read', 'attendance.*.read', 'communication.notices.read', 'communication.email_logs.read', 'communication.complaints.read', 'communication.meetings.read', 'students.leaves.update', 'lessons.*.read', 'exams.*.read', 'exams.marks.verify', 'exams.marks.approve', 'results.*.read', 'results.processing.approve', 'certificates.*.read', 'events.events.read', 'events.events.create', 'events.events.update', 'online_exams.*.read', 'reports.students.read', 'reports.attendance.read', 'reports.exams.read', 'reports.teachers.read', 'website.*.read'],
        'accountant' => ['dashboard.overview.read', 'students.profiles.read', 'guardians.profiles.read', 'academic.sessions.read', 'academic.classes.read', 'academic.sections.read', 'academic.groups.read', 'fees.*', 'salary.structures.*', 'salary.sheets.read', 'salary.sheets.create', 'salary.payments.*', 'events.events.read', 'reports.financial.read'],
        'teacher' => [],
        'student' => [],
        'guardian' => [],
    ],

];
