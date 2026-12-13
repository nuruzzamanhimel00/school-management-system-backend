<?php

return [

    /*
    | Directory with the default pages (pages/<slug>.json) and menus (menus.json). The seeder and the
    | reset action read it; tests point it at tests/Fixtures/cms.
    */
    'defaults_path' => database_path('seeders/data/cms'),

    /*
    | The fixed pages of the public website: slug => path after the locale segment. Pages are never
    | added or deleted from the panel, so this list also validates the default files.
    */
    'pages' => [
        'home' => '',
        'about' => '/about',
        'principal-message' => '/principal-message',
        'academics' => '/academics',
        'facilities' => '/facilities',
        'admission' => '/admission',
        'admission-apply' => '/admission/apply',
        'admission-track' => '/admission/track',
        'teachers' => '/teachers',
        'news' => '/news',
        'events' => '/events',
        'gallery' => '/gallery',
        'notices' => '/notices',
        'contact' => '/contact',
    ],

];
