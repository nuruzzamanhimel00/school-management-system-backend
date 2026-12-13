<?php

namespace App\Services\Cms;

use App\Exceptions\DomainException;
use App\Models\CmsMenuItem;
use App\Models\CmsPage;
use App\Models\CmsPageContent;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * "Reset CMS content": throws every edit and uploaded picture away and seeds the defaults again.
 */
class CmsResetService
{
    public function __construct(
        private readonly CmsDefaultsLoader $loader,
        private readonly CmsSeedService $seeder,
        private readonly ActivityLogger $logger,
    ) {}

    public function reset(): void
    {
        // Read and validate the files first: a broken file must fail before anything is deleted.
        $defaults = $this->loader->load();

        if ($defaults['pages'] === []) {
            throw new DomainException(__('cms.defaults_missing'), 'cms_defaults_missing', 500);
        }

        DB::transaction(function () use ($defaults): void {
            // Deleting through the models lets Media Library remove the uploaded files too.
            CmsPageContent::query()->each(fn (CmsPageContent $content) => $content->delete());
            CmsPage::query()->each(fn (CmsPage $page) => $page->delete());
            CmsMenuItem::query()->delete();

            $this->seeder->seedFrom($defaults, importLegacy: false);
        });

        $this->logger->log('cms', 'reset', null, 'Reset the CMS pages and menus to the defaults');
    }
}
