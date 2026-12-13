<?php

namespace Database\Seeders;

use App\Services\Cms\CmsSeedService;
use Illuminate\Database\Seeder;

/**
 * Creates the fixed CMS pages, contents and menu items from database/seeders/data/cms. Idempotent: it only
 * adds what is missing and never overwrites edited rows. A page created now takes over its old website section.
 */
class CmsDefaultsSeeder extends Seeder
{
    public function run(CmsSeedService $seeder): void
    {
        $seeder->seed(importLegacy: true);
    }
}
