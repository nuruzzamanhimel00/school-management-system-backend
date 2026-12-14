<?php

use App\Enums\SystemRole;
use App\Models\ActivityLog;
use App\Models\CmsMenuItem;
use App\Models\CmsPage;
use App\Models\CmsPageContent;
use App\Models\WebsiteSection;
use App\Services\Cms\CmsDefaultsLoader;
use App\Services\Cms\CmsSeedService;
use App\Support\PermissionCatalog;
use Database\Seeders\CmsDefaultsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['cms.defaults_path' => base_path('tests/Fixtures/cms')]);
    Storage::fake('public');
});

/** Seeds the fixture defaults and returns the page for convenience. */
function seedCms(): void
{
    test()->seed(CmsDefaultsSeeder::class);
}

function cmsContent(string $page, string $key): CmsPageContent
{
    return CmsPageContent::query()->where('key', $key)
        ->whereHas('page', fn ($query) => $query->where('slug', $page))->firstOrFail();
}

function menuId(string $key): int
{
    return CmsMenuItem::query()->where('key', $key)->firstOrFail()->id;
}

/** @return list<string> */
function mediaFiles(): array
{
    return Storage::disk('public')->allFiles('media');
}

// --- seeding ---------------------------------------------------------------------------------------------

it('seeds pages, contents and menu items and can run again without duplicates', function () {
    seedCms();
    seedCms();

    expect(CmsPage::query()->count())->toBe(3)
        ->and(CmsPageContent::query()->count())->toBe(8)
        ->and(CmsMenuItem::query()->count())->toBe(9)
        ->and(CmsPage::query()->where('slug', 'home')->value('is_locked'))->toBeTrue()
        ->and(CmsPage::query()->where('slug', 'home')->value('path'))->toBe('')
        ->and(CmsMenuItem::query()->where('key', 'header.about.principal')->first()->parent_id)->toBe(menuId('header.about'));
});

it('never overwrites rows that were edited', function () {
    seedCms();

    CmsPage::query()->where('slug', 'about')->update(['title' => 'Edited', 'is_active' => false]);
    cmsContent('about', 'intro')->update(['value' => 'Edited intro']);
    CmsMenuItem::query()->where('key', 'header.about')->update(['label' => 'Edited label', 'is_active' => false]);

    seedCms();

    expect(CmsPage::query()->where('slug', 'about')->first())->title->toBe('Edited')->is_active->toBeFalse()
        ->and(cmsContent('about', 'intro')->value)->toBe('Edited intro')
        ->and(CmsMenuItem::query()->where('key', 'header.about')->first())->label->toBe('Edited label')->is_active->toBeFalse();
});

it('adds only what is missing when a default file gains content', function () {
    seedCms();
    cmsContent('about', 'intro')->delete();

    seedCms();

    expect(cmsContent('about', 'intro')->value)->toBe('A caring school.');
});

it('imports the old website section into a newly created page once', function () {
    $section = WebsiteSection::query()->create([
        'key' => 'about', 'title' => 'Old about', 'title_bn' => 'পুরনো', 'content' => 'Old text', 'content_bn' => 'পুরনো লেখা',
        'meta_title' => 'Old meta', 'meta_description' => '', 'sort_order' => 1, 'is_active' => true,
    ]);
    $section->attachImage(UploadedFile::fake()->image('about.jpg'));

    seedCms();

    $page = CmsPage::query()->where('slug', 'about')->first();
    expect($page)->title->toBe('Old about')->title_bn->toBe('পুরনো')->meta_title->toBe('Old meta')
        ->and($page->meta_description)->toBeNull()
        ->and(cmsContent('about', 'body')->value)->toBe('Old text')
        ->and(cmsContent('about', 'body')->value_bn)->toBe('পুরনো লেখা')
        ->and(cmsContent('about', 'body_image')->imageUrl())->not->toBeNull()
        // The old section keeps its own picture.
        ->and($section->refresh()->imageUrl())->not->toBeNull()
        // Pages without an old section keep the default title.
        ->and(CmsPage::query()->where('slug', 'contact')->value('title'))->toBe('Contact');

    CmsPage::query()->where('slug', 'about')->update(['title' => 'New title']);
    seedCms();

    expect(CmsPage::query()->where('slug', 'about')->value('title'))->toBe('New title');
});

it('explains which defaults file is broken', function () {
    $dir = sys_get_temp_dir().'/cms-bad-'.uniqid();
    File::ensureDirectoryExists("$dir/pages");
    config(['cms.defaults_path' => $dir]);

    try {
        File::put("$dir/pages/about.json", '{ not json');
        expect(fn () => app(CmsDefaultsLoader::class)->pages())->toThrow(RuntimeException::class, 'about.json is not valid JSON');

        File::put("$dir/pages/about.json", json_encode(['slug' => 'about', 'path' => '/about', 'sort_order' => 1, 'is_locked' => false, 'title' => 'About', 'contents' => [
            ['key' => 'photo', 'type' => 'image', 'group' => 'G', 'label' => 'L', 'sort_order' => 1],
        ]]));
        expect(fn () => app(CmsSeedService::class)->seed(false))->toThrow(RuntimeException::class, 'must end with _image');
        expect(CmsPage::query()->count())->toBe(0);

        File::put("$dir/pages/about.json", json_encode(['slug' => 'nope', 'path' => '/x', 'sort_order' => 1, 'is_locked' => false, 'title' => 'X', 'contents' => []]));
        expect(fn () => app(CmsDefaultsLoader::class)->pages())->toThrow(RuntimeException::class, 'about.json is invalid');
    } finally {
        File::deleteDirectory($dir);
    }
});

// --- admin pages -----------------------------------------------------------------------------------------

it('lists the pages in order and shows one with its contents', function () {
    seedCms();
    signInAs(SystemRole::SuperAdmin);

    $this->getJson('/api/v1/admin/cms/pages')->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.slug', 'home')
        ->assertJsonPath('data.0.is_locked', true)
        ->assertJsonPath('data.1.contents_count', 4)
        ->assertJsonStructure(['data' => [['slug', 'path', 'title', 'title_bn', 'is_active', 'is_locked', 'contents_count', 'updated_at']]]);

    $this->getJson('/api/v1/admin/cms/pages/about')->assertOk()
        ->assertJsonPath('data.path', '/about')
        ->assertJsonPath('data.default_banner', 'hero-campus')
        ->assertJsonPath('data.banner_url', null)
        ->assertJsonPath('data.contents.0.key', 'intro')
        ->assertJsonPath('data.contents.0.group', 'Introduction')
        ->assertJsonPath('data.contents.3.default_image', 'students-group')
        ->assertJsonStructure(['data' => ['meta_title_bn', 'meta_description_bn', 'contents' => [['key', 'type', 'label', 'value', 'value_bn', 'image_url', 'sort_order']]]]);

    $this->getJson('/api/v1/admin/cms/pages/unknown')->assertNotFound();
});

it('updates page fields, texts, pictures and the banner', function () {
    seedCms();
    signInAs(SystemRole::SuperAdmin);
    $headers = ['Accept' => 'application/json'];

    $response = $this->post('/api/v1/admin/cms/pages/about', [
        'title' => 'About the school', 'title_bn' => 'স্কুল সম্পর্কে', 'meta_title' => 'Meta', 'meta_description_bn' => 'বিবরণ',
        'banner' => UploadedFile::fake()->image('banner.jpg'),
        'contents' => [
            ['key' => 'intro', 'value' => 'New intro', 'value_bn' => 'নতুন'],
            ['key' => 'mission_image', 'image' => UploadedFile::fake()->image('mission.png'), 'value' => 'Students on campus', 'value_bn' => 'ক্যাম্পাসে শিক্ষার্থী'],
        ],
    ], $headers)->assertOk()
        ->assertJsonPath('data.title', 'About the school')
        ->assertJsonPath('data.meta_title', 'Meta')
        ->assertJsonPath('data.contents.0.value', 'New intro')
        ->assertJsonPath('data.contents.3.value', 'Students on campus')
        ->assertJsonPath('data.contents.3.value_bn', 'ক্যাম্পাসে শিক্ষার্থী')
        // Keys that were not sent stay unchanged.
        ->assertJsonPath('data.contents.1.key', 'body');

    expect($response->json('data.banner_url'))->toContain('/storage/media/')
        ->and($response->json('data.contents.3.image_url'))->toContain('/storage/media/')
        ->and(mediaFiles())->toHaveCount(2);

    // Replacing a picture removes the old file.
    $this->post('/api/v1/admin/cms/pages/about', [
        'title' => 'About the school', 'contents' => [['key' => 'mission_image', 'image' => UploadedFile::fake()->image('again.jpg')]],
    ], $headers)->assertOk();
    expect(mediaFiles())->toHaveCount(2);

    // A save that omits `contents` leaves the pictures alone; removing them deletes the files.
    $this->putJson('/api/v1/admin/cms/pages/about', [
        'title' => 'About the school', 'remove_banner' => true,
        'contents' => [['key' => 'mission_image', 'remove_image' => true], ['key' => 'intro', 'value' => null]],
    ])->assertOk()
        ->assertJsonPath('data.banner_url', null)
        ->assertJsonPath('data.contents.3.image_url', null)
        ->assertJsonPath('data.contents.0.value', null)
        ->assertJsonPath('data.contents.0.value_bn', 'নতুন');

    expect(mediaFiles())->toBe([])
        ->and(ActivityLog::query()->where('module', 'cms')->where('action', 'page_updated')->count())->toBe(3);
});

it('rejects unknown keys, pictures on text fields and bad files', function () {
    seedCms();
    signInAs(SystemRole::SuperAdmin);
    $headers = ['Accept' => 'application/json'];

    $this->putJson('/api/v1/admin/cms/pages/about', ['title' => 'About', 'contents' => [['key' => 'nope', 'value' => 'x']]])
        ->assertUnprocessable()->assertJsonValidationErrors('contents.0.key');

    // A key of another page is just as unknown.
    $this->putJson('/api/v1/admin/cms/pages/about', ['title' => 'About', 'contents' => [['key' => 'hero_title', 'value' => 'x']]])
        ->assertUnprocessable()->assertJsonValidationErrors('contents.0.key');

    $this->post('/api/v1/admin/cms/pages/about', [
        'title' => 'About', 'contents' => [['key' => 'intro', 'image' => UploadedFile::fake()->image('a.jpg')]],
    ], $headers)->assertUnprocessable()->assertJsonValidationErrors('contents.0.image');

    $this->post('/api/v1/admin/cms/pages/about', [
        'title' => 'About', 'banner' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
    ], $headers)->assertUnprocessable()->assertJsonValidationErrors('banner');

    $this->putJson('/api/v1/admin/cms/pages/about', ['title' => ''])->assertUnprocessable()->assertJsonValidationErrors('title');
    $this->putJson('/api/v1/admin/cms/pages/missing', ['title' => 'X'])->assertNotFound();
});

it('does not let a locked page be hidden but hides other pages', function () {
    seedCms();
    signInAs(SystemRole::SuperAdmin);

    $this->putJson('/api/v1/admin/cms/pages/home', ['title' => 'Home', 'is_active' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('is_active');
    expect(CmsPage::query()->where('slug', 'home')->value('is_active'))->toBeTrue();

    $this->putJson('/api/v1/admin/cms/pages/home', ['title' => 'Home', 'is_active' => true])->assertOk();

    $this->putJson('/api/v1/admin/cms/pages/contact', ['title' => 'Contact', 'is_active' => false])
        ->assertOk()->assertJsonPath('data.is_active', false);
});

// --- navigation ------------------------------------------------------------------------------------------

it('returns the menu as a tree and saves labels, visibility and order', function () {
    seedCms();
    signInAs(SystemRole::SuperAdmin);

    $tree = $this->getJson('/api/v1/admin/cms/menus/header')->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.1.key', 'header.about')
        ->assertJsonPath('data.1.children.0.key', 'header.about.principal')
        ->assertJsonPath('data.1.children.0.parent_id', menuId('header.about'))
        ->assertJsonStructure(['data' => [['id', 'key', 'parent_id', 'label', 'label_bn', 'path', 'page_slug', 'is_active', 'sort_order', 'children']]]);

    expect($tree->json('data.0.path'))->toBe('');

    $this->getJson('/api/v1/admin/cms/menus/footer')->assertOk()->assertJsonPath('data.0.path', null)->assertJsonCount(2, 'data.0.children');
    $this->getJson('/api/v1/admin/cms/menus/sidebar')->assertNotFound();

    $this->putJson('/api/v1/admin/cms/menus/header', ['items' => [
        ['id' => menuId('header.contact'), 'label' => 'Reach us', 'label_bn' => 'যোগাযোগ করুন', 'is_active' => false, 'sort_order' => 5],
        ['id' => menuId('header.about.principal'), 'label' => 'Head', 'is_active' => true, 'sort_order' => 1],
    ]])->assertOk()
        // Order follows sort_order; the structure and paths never change.
        ->assertJsonPath('data.0.key', 'header.contact')
        ->assertJsonPath('data.0.label', 'Reach us')
        ->assertJsonPath('data.0.is_active', false)
        ->assertJsonPath('data.0.path', '/contact')
        ->assertJsonPath('data.2.children.0.label', 'Head');

    expect(ActivityLog::query()->where('module', 'cms')->where('action', 'menu_updated')->count())->toBe(1);
});

it('rejects menu ids of another location, unknown ids and an empty label', function () {
    seedCms();
    signInAs(SystemRole::SuperAdmin);

    $this->putJson('/api/v1/admin/cms/menus/header', ['items' => [['id' => menuId('footer.links'), 'label' => 'X']]])
        ->assertUnprocessable()->assertJsonValidationErrors('items.0.id');
    $this->putJson('/api/v1/admin/cms/menus/header', ['items' => [['id' => 9999, 'label' => 'X']]])
        ->assertUnprocessable()->assertJsonValidationErrors('items.0.id');
    $this->putJson('/api/v1/admin/cms/menus/header', ['items' => [['id' => menuId('header.home'), 'label' => '']]])
        ->assertUnprocessable()->assertJsonValidationErrors('items.0.label');

    expect(CmsMenuItem::query()->where('key', 'footer.links')->value('label'))->toBe('Quick links');
});

// --- permissions -----------------------------------------------------------------------------------------

it('keeps the CMS away from teachers and gives each permission its own power', function () {
    seedCms();

    signInAs(SystemRole::Teacher);
    $this->getJson('/api/v1/admin/cms/pages')->assertForbidden();
    $this->getJson('/api/v1/admin/cms/menus/header')->assertForbidden();
    $this->postJson('/api/v1/admin/cms/reset', ['confirm' => true])->assertForbidden();

    signInWithPermissions(['cms.pages.read']);
    $this->getJson('/api/v1/admin/cms/pages')->assertOk();
    $this->getJson('/api/v1/admin/cms/pages/about')->assertOk();
    $this->putJson('/api/v1/admin/cms/pages/about', ['title' => 'X'])->assertForbidden();
    $this->getJson('/api/v1/admin/cms/menus/header')->assertForbidden();
    $this->postJson('/api/v1/admin/cms/reset', ['confirm' => true])->assertForbidden();

    signInWithPermissions(['cms.nav.read']);
    $this->getJson('/api/v1/admin/cms/menus/header')->assertOk();
    $this->putJson('/api/v1/admin/cms/menus/header', ['items' => [['id' => menuId('header.home'), 'label' => 'X']]])->assertForbidden();

    signInWithPermissions(['cms.pages.update', 'cms.nav.update']);
    $this->putJson('/api/v1/admin/cms/pages/about', ['title' => 'X'])->assertOk();
    $this->putJson('/api/v1/admin/cms/menus/header', ['items' => [['id' => menuId('header.home'), 'label' => 'X']]])->assertOk();

    signInAs(SystemRole::SuperAdmin);
    $this->getJson('/api/v1/admin/cms/pages')->assertOk();
});

it('does not hand the CMS to any role by default', function () {
    expect(app(PermissionCatalog::class)->names())->toContain('cms.pages.reset', 'cms.nav.update');

    foreach (config('permissions.role_defaults') as $patterns) {
        expect(app(PermissionCatalog::class)->expand($patterns))
            ->not->toContain('cms.pages.read', 'cms.pages.update', 'cms.pages.reset', 'cms.nav.read', 'cms.nav.update');
    }
});

// --- reset -----------------------------------------------------------------------------------------------

it('resets pages, menus and pictures to the defaults after a confirmation', function () {
    seedCms();
    signInAs(SystemRole::SuperAdmin);

    $this->post('/api/v1/admin/cms/pages/about', [
        'title' => 'Edited', 'is_active' => false, 'banner' => UploadedFile::fake()->image('b.jpg'),
        'contents' => [['key' => 'intro', 'value' => 'Edited'], ['key' => 'mission_image', 'image' => UploadedFile::fake()->image('m.jpg')]],
    ], ['Accept' => 'application/json'])->assertOk();
    CmsMenuItem::query()->where('key', 'header.contact')->update(['label' => 'Edited', 'is_active' => false]);
    expect(mediaFiles())->toHaveCount(2);

    $this->postJson('/api/v1/admin/cms/reset')->assertUnprocessable()->assertJsonValidationErrors('confirm');
    $this->postJson('/api/v1/admin/cms/reset', ['confirm' => false])->assertUnprocessable()->assertJsonValidationErrors('confirm');
    expect(CmsPage::query()->where('slug', 'about')->value('title'))->toBe('Edited');

    $this->postJson('/api/v1/admin/cms/reset', ['confirm' => true])->assertOk()->assertJsonStructure(['message']);

    $about = CmsPage::query()->where('slug', 'about')->first();
    expect($about)->title->toBe('About us')->is_active->toBeTrue()
        ->and(cmsContent('about', 'intro')->value)->toBe('A caring school.')
        ->and(cmsContent('about', 'mission_image')->imageUrl())->toBeNull()
        ->and(CmsMenuItem::query()->where('key', 'header.contact')->first())->label->toBe('Contact')->is_active->toBeTrue()
        ->and(CmsPage::query()->count())->toBe(3)
        ->and(CmsPageContent::query()->count())->toBe(8)
        ->and(CmsMenuItem::query()->count())->toBe(9)
        ->and(mediaFiles())->toBe([])
        ->and(ActivityLog::query()->where('module', 'cms')->where('action', 'reset')->count())->toBe(1);
});

it('does not reset the legacy section import and leaves data alone when no defaults exist', function () {
    seedCms();
    WebsiteSection::query()->create(['key' => 'about', 'title' => 'Legacy', 'content' => 'Legacy text', 'sort_order' => 1, 'is_active' => true]);
    signInAs(SystemRole::SuperAdmin);

    $this->postJson('/api/v1/admin/cms/reset', ['confirm' => true])->assertOk();
    expect(CmsPage::query()->where('slug', 'about')->value('title'))->toBe('About us')
        ->and(cmsContent('about', 'body')->value)->toBeNull();

    $empty = sys_get_temp_dir().'/cms-empty-'.uniqid();
    File::ensureDirectoryExists($empty);
    config(['cms.defaults_path' => $empty]);

    try {
        $this->postJson('/api/v1/admin/cms/reset', ['confirm' => true])->assertStatus(500)->assertJsonPath('code', 'cms_defaults_missing');
        expect(CmsPage::query()->count())->toBe(3);
    } finally {
        File::deleteDirectory($empty);
    }
});

// --- public ----------------------------------------------------------------------------------------------

it('serves the public payload without signing in', function () {
    seedCms();
    signInAs(SystemRole::SuperAdmin);
    $this->post('/api/v1/admin/cms/pages/about', [
        'title' => 'About', 'banner' => UploadedFile::fake()->image('b.jpg'),
        'contents' => [['key' => 'intro', 'value' => 'Hello', 'value_bn' => 'নমস্কার'], ['key' => 'mission_image', 'image' => UploadedFile::fake()->image('m.jpg')]],
    ], ['Accept' => 'application/json'])->assertOk();

    $response = $this->getJson('/api/v1/public/cms')->assertOk()
        ->assertJsonPath('data.pages.about.slug', 'about')
        ->assertJsonPath('data.pages.about.path', '/about')
        ->assertJsonPath('data.pages.about.is_active', true)
        ->assertJsonPath('data.pages.about.default_banner', 'hero-campus')
        ->assertJsonPath('data.pages.about.contents.intro.type', 'textarea')
        ->assertJsonPath('data.pages.about.contents.intro.value', 'Hello')
        ->assertJsonPath('data.pages.about.contents.intro.value_bn', 'নমস্কার')
        ->assertJsonPath('data.pages.about.contents.intro.image_url', null)
        ->assertJsonPath('data.pages.about.contents.mission_image.default_image', 'students-group')
        ->assertJsonPath('data.pages.home.path', '')
        ->assertJsonStructure(['data' => ['pages' => ['about' => ['title', 'title_bn', 'meta_title', 'meta_title_bn', 'meta_description', 'meta_description_bn', 'banner_url']], 'menus' => ['header', 'footer']]])
        ->assertJsonPath('data.menus.header.1.key', 'header.about')
        ->assertJsonPath('data.menus.header.1.children.0.path', '/principal-message')
        ->assertJsonPath('data.menus.footer.0.children.1.label', 'Contact');

    expect($response->json('data.pages.about.banner_url'))->toContain('/storage/media/')
        ->and($response->json('data.pages.about.contents.mission_image.image_url'))->toContain('/storage/media/')
        // The public menu carries no internal fields.
        ->and($response->json('data.menus.header.0'))->toHaveKeys(['key', 'label', 'label_bn', 'path', 'children'])
        ->and($response->json('data.menus.header.0'))->not->toHaveKeys(['id', 'is_active', 'page_slug']);
});

it('serializes contents as an object even when it is empty', function () {
    seedCms();

    // `contact` has no contents at all.
    $this->getJson('/api/v1/public/cms')->assertOk()->assertSee('"contents":{}', false);

    CmsPageContent::query()->delete();
    $this->getJson('/api/v1/public/cms')->assertOk()->assertSee('"contents":{}', false)->assertDontSee('"contents":[]', false);

    CmsPage::query()->delete();
    $this->getJson('/api/v1/public/cms')->assertOk()->assertSee('"pages":{}', false);
});

it('exposes a hidden page without content and drops its menu items', function () {
    seedCms();
    signInAs(SystemRole::SuperAdmin);
    $this->putJson('/api/v1/admin/cms/pages/contact', ['title' => 'Contact', 'is_active' => false])->assertOk();

    $response = $this->getJson('/api/v1/public/cms')->assertOk()
        ->assertJsonPath('data.pages.contact.is_active', false)
        ->assertJsonPath('data.pages.about.is_active', true)
        ->assertSee('"contents":{}', false);

    // header: contact gone; footer: the Quick links column keeps About, "Reach us" has nothing left and goes.
    expect(array_column($response->json('data.menus.header'), 'key'))->toBe(['header.home', 'header.about'])
        ->and(array_column($response->json('data.menus.footer'), 'key'))->toBe(['footer.links'])
        ->and(array_column($response->json('data.menus.footer.0.children'), 'key'))->toBe(['footer.links.about']);
});

it('leaves out hidden menu items and the children of a hidden parent', function () {
    seedCms();
    signInAs(SystemRole::SuperAdmin);
    $this->putJson('/api/v1/admin/cms/menus/header', ['items' => [
        ['id' => menuId('header.about'), 'label' => 'About', 'is_active' => false],
        ['id' => menuId('header.home'), 'label' => 'Home', 'is_active' => true],
    ]])->assertOk();
    $this->putJson('/api/v1/admin/cms/menus/footer', ['items' => [['id' => menuId('footer.links.about'), 'label' => 'About', 'is_active' => false]]])->assertOk();

    $response = $this->getJson('/api/v1/public/cms')->assertOk();

    expect(array_column($response->json('data.menus.header'), 'key'))->toBe(['header.home', 'header.contact'])
        ->and(array_column($response->json('data.menus.footer.0.children'), 'key'))->toBe(['footer.links.contact']);
});

// --- real default data -----------------------------------------------------------------------------------

it('real default data files are valid and seed', function () {
    $dir = database_path('seeders/data/cms');

    if (File::glob("$dir/pages/*.json") === []) {
        test()->markTestSkipped('The default CMS data files have not been added yet.');
    }

    config(['cms.defaults_path' => $dir]);
    $slugs = config('cms.pages');

    $defaults = app(CmsDefaultsLoader::class)->load();
    expect(app(CmsSeedService::class)->seed(true))->toBeNull();

    foreach ($defaults['pages'] as $page) {
        expect($slugs)->toHaveKey($page['slug']);
        expect($page['path'])->toBe($slugs[$page['slug']], "path of {$page['slug']}");
    }

    expect(CmsPage::query()->count())->toBe(count($defaults['pages']))
        ->and(CmsPage::query()->where('slug', 'home')->value('is_locked'))->toBeTrue()
        ->and(CmsPageContent::query()->count())->toBe(array_sum(array_map(fn (array $page): int => count($page['contents']), $defaults['pages'])));

    // The six pages that replace the old website sections carry the legacy pair.
    foreach (['home', 'about', 'principal-message', 'academics', 'admission', 'contact'] as $slug) {
        $keys = CmsPage::query()->where('slug', $slug)->firstOrFail()->contents()->pluck('key')->all();
        expect($keys)->toContain('body', 'body_image');
    }

    $walk = function (array $nodes) use (&$walk, $slugs): void {
        foreach ($nodes as $node) {
            expect($node['page_slug'] === null || array_key_exists($node['page_slug'], $slugs))->toBeTrue("menu {$node['key']} page_slug");
            $walk($node['children']);
        }
    };

    foreach ($defaults['menus'] as $nodes) {
        $walk($nodes);
    }

    // Menu paths are relative to the locale: "" (home), "/..." or null (a heading).
    foreach (CmsMenuItem::query()->get() as $item) {
        expect($item->path === null || $item->path === '' || str_starts_with($item->path, '/'))->toBeTrue("menu {$item->key} path");
    }
});
