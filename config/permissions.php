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
    | A value of '*' means every permission of that module; otherwise a list of permission names.
    */
    'role_defaults' => [
        'admin' => ['dashboard.overview.read', 'admins.accounts.read', 'settings.general.read', 'settings.general.update'],
        'principal' => ['dashboard.overview.read'],
        'vice_principal' => ['dashboard.overview.read'],
        'accountant' => ['dashboard.overview.read'],
        'teacher' => [],
        'student' => [],
        'guardian' => [],
    ],

];
