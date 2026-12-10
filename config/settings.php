<?php

/*
|--------------------------------------------------------------------------
| System settings schema
|--------------------------------------------------------------------------
|
| group → key → {default, rules, encrypted?, keep_empty?}. SettingsRepository only
| reads and writes keys declared here; the settings API validates with these rules.
| `keep_empty` stores a cleared value as "" instead of falling back to the default.
|
*/

return [

    'institution' => [
        'name' => ['default' => '', 'rules' => ['nullable', 'string', 'max:160']],
        'name_bn' => ['default' => '', 'rules' => ['nullable', 'string', 'max:160']],
        'short_name' => ['default' => '', 'rules' => ['nullable', 'string', 'max:40']],
        'eiin' => ['default' => '', 'rules' => ['nullable', 'string', 'max:20']],
        'address' => ['default' => '', 'rules' => ['nullable', 'string', 'max:500']],
        'phone' => ['default' => '', 'rules' => ['nullable', 'string', 'max:30']],
        'email' => ['default' => '', 'rules' => ['nullable', 'email', 'max:160']],
        'website' => ['default' => '', 'rules' => ['nullable', 'url', 'max:200']],
    ],

    'academic' => [
        'working_days' => ['default' => 'sun,mon,tue,wed,thu', 'rules' => ['nullable', 'string', 'max:40', 'regex:/^\\s*(sun|mon|tue|wed|thu|fri|sat)(\\s*,\\s*(sun|mon|tue|wed|thu|fri|sat))*\\s*$/i'], 'keep_empty' => true],
        'weekend_days' => ['default' => 'fri,sat', 'rules' => ['nullable', 'string', 'max:40', 'regex:/^\\s*(sun|mon|tue|wed|thu|fri|sat)(\\s*,\\s*(sun|mon|tue|wed|thu|fri|sat))*\\s*$/i'], 'keep_empty' => true],
        'period_minutes' => ['default' => '45', 'rules' => ['nullable', 'integer', 'min:10', 'max:180']],
        'teacher_start_time' => ['default' => '08:00', 'rules' => ['nullable', 'date_format:H:i']],
        'teacher_end_time' => ['default' => '15:00', 'rules' => ['nullable', 'date_format:H:i']],
        'late_grace_minutes' => ['default' => '10', 'rules' => ['nullable', 'integer', 'min:0', 'max:120']],
    ],

    'general' => [
        'timezone' => ['default' => 'Asia/Dhaka', 'rules' => ['required', 'timezone:all']],
        'date_format' => ['default' => 'DD/MM/YYYY', 'rules' => ['required', 'in:DD/MM/YYYY,YYYY-MM-DD,MM/DD/YYYY']],
        'currency' => ['default' => 'BDT', 'rules' => ['required', 'string', 'regex:/^[A-Z]{3}$/']],
        'default_locale' => ['default' => 'en', 'rules' => ['required', 'in:en,bn']],
    ],

    'seo' => [
        'meta_title' => ['default' => '', 'rules' => ['nullable', 'string', 'max:160']],
        'meta_description' => ['default' => '', 'rules' => ['nullable', 'string', 'max:300']],
        'meta_keywords' => ['default' => '', 'rules' => ['nullable', 'string', 'max:300']],
    ],

    'mail' => [
        'host' => ['default' => '', 'rules' => ['nullable', 'string', 'max:160']],
        'port' => ['default' => '587', 'rules' => ['nullable', 'integer', 'min:1', 'max:65535']],
        'username' => ['default' => '', 'rules' => ['nullable', 'string', 'max:160']],
        'password' => ['default' => '', 'rules' => ['nullable', 'string', 'max:255'], 'encrypted' => true],
        'encryption' => ['default' => 'tls', 'rules' => ['nullable', 'in:tls,ssl,none']],
        'from_address' => ['default' => '', 'rules' => ['nullable', 'email', 'max:160']],
        'from_name' => ['default' => '', 'rules' => ['nullable', 'string', 'max:160']],
    ],

];
