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

    /*
    | Human labels for the generic actions (named extras such as approve/publish are added per module).
    */
    'action_labels' => [
        'read' => ['en' => 'View', 'bn' => 'দেখা'],
        'create' => ['en' => 'Create', 'bn' => 'তৈরি'],
        'update' => ['en' => 'Edit', 'bn' => 'সম্পাদনা'],
        'delete' => ['en' => 'Delete', 'bn' => 'মুছে ফেলা'],
    ],

    /*
    | Default grants per system role (Super Admin holds everything implicitly via Gate::before).
    | Entries are permission names or fnmatch patterns such as 'academic.*' or 'teachers.*.read'.
    */
    'role_defaults' => [
        'admin' => ['dashboard.overview.read', 'admins.accounts.read', 'settings.general.read', 'settings.general.update', 'academic.*', 'teachers.*', 'routines.*'],
        'principal' => ['dashboard.overview.read', 'academic.*.read', 'teachers.*.read', 'teachers.leaves.update', 'routines.*.read'],
        'vice_principal' => ['dashboard.overview.read', 'academic.*.read', 'teachers.*.read', 'teachers.leaves.update', 'routines.*.read'],
        'accountant' => ['dashboard.overview.read'],
        'teacher' => [],
        'student' => [],
        'guardian' => [],
    ],

];
