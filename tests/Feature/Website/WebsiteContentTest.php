<?php

use App\Enums\SystemRole;
use App\Models\ContactMessage;
use App\Models\GalleryPhoto;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WebsiteDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    Storage::fake('public');
});

it('lists every section and saves one with an image', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->getJson('/api/v1/admin/website/sections')->assertOk()
        ->assertJsonCount(6, 'data')->assertJsonPath('data.1.key', 'about')->assertJsonPath('data.1.is_active', false);

    $this->post('/api/v1/admin/website/sections/about', [
        'title' => 'About', 'content' => 'Text', 'image' => UploadedFile::fake()->image('a.jpg'),
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.is_active', true)->assertJsonPath('data.title', 'About');

    expect(Storage::disk('public')->allFiles('website'))->toHaveCount(1);

    $this->putJson('/api/v1/admin/website/sections/about', ['title' => 'About', 'content' => 'Text', 'remove_image' => true])
        ->assertOk()->assertJsonPath('data.image_url', null);

    expect(Storage::disk('public')->allFiles('website'))->toBe([]);

    $this->getJson('/api/v1/admin/website/sections/unknown')->assertNotFound();
});

it('creates, publishes and deletes news with unique slugs', function () {
    signInAs(SystemRole::SuperAdmin);
    $payload = ['title' => 'Sports Day', 'body' => 'Body'];

    $first = $this->postJson('/api/v1/admin/news', $payload)->assertCreated()->assertJsonPath('data.slug', 'sports-day')
        ->assertJsonPath('data.is_published', false);
    $this->postJson('/api/v1/admin/news', $payload)->assertCreated()->assertJsonPath('data.slug', 'sports-day-2');
    $this->postJson('/api/v1/admin/news', $payload + ['slug' => 'sports-day'])->assertUnprocessable()->assertJsonValidationErrors('slug');

    $bangla = $this->postJson('/api/v1/admin/news', ['title' => 'ক্রীড়া দিবস', 'body' => 'বিবরণ'])->assertCreated();
    expect($bangla->json('data.slug'))->not->toBe('');

    $id = $first->json('data.id');
    $this->postJson("/api/v1/admin/news/$id/publish")->assertOk()->assertJsonPath('data.is_published', true);
    $this->putJson("/api/v1/admin/news/$id", ['title' => 'Sports Day 2', 'body' => 'Body'])->assertOk()->assertJsonPath('data.slug', 'sports-day');
    $this->postJson("/api/v1/admin/news/$id/unpublish")->assertOk()->assertJsonPath('data.published_at', null);
    $this->deleteJson("/api/v1/admin/news/$id")->assertNoContent();
    $this->getJson("/api/v1/admin/news/$id")->assertNotFound();
});

it('manages albums and their photos', function () {
    signInAs(SystemRole::SuperAdmin);

    $id = $this->postJson('/api/v1/admin/gallery/albums', ['title' => 'Campus'])->assertCreated()
        ->assertJsonPath('data.photos_count', 0)->assertJsonPath('data.cover_url', null)->json('data.id');

    $response = $this->post("/api/v1/admin/gallery/albums/$id/photos", [
        'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')],
        'caption' => 'Front',
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.photos_count', 2);

    $photo = $response->json('data.photos.0.id');
    expect($response->json('data.cover_url'))->toBe($response->json('data.photos.0.url'));

    $this->post("/api/v1/admin/gallery/albums/$id/photos", ['images' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]], ['Accept' => 'application/json'])
        ->assertUnprocessable();

    $this->deleteJson("/api/v1/admin/gallery/albums/$id/photos/$photo")->assertNoContent();
    expect(GalleryPhoto::query()->count())->toBe(1);

    $this->deleteJson("/api/v1/admin/gallery/albums/$id")->assertNoContent();
    expect(Storage::disk('public')->allFiles("gallery/$id"))->toBe([]);
});

it('works through contact messages', function () {
    signInAs(SystemRole::SuperAdmin);
    $message = ContactMessage::query()->create(['name' => 'A', 'email' => 'a@example.com', 'subject' => 'Hi', 'message' => 'Hello']);

    $this->getJson('/api/v1/admin/contact-messages?filter[status]=new')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/admin/contact-messages/{$message->id}")->assertOk()->assertJsonPath('data.status', 'read');
    $this->putJson("/api/v1/admin/contact-messages/{$message->id}/status", ['status' => 'replied'])->assertOk()->assertJsonPath('data.status', 'replied');
    $this->deleteJson("/api/v1/admin/contact-messages/{$message->id}")->assertNoContent();
});

it('stores circulars and protects their session and classes from deletion', function () {
    signInAs(SystemRole::SuperAdmin);
    $fx = routineFixture();

    $payload = [
        'academic_session_id' => $fx['session']->id, 'title' => 'Admission', 'description' => 'Open',
        'start_date' => '2030-01-01', 'end_date' => '2030-02-01', 'classes' => [['school_class_id' => $fx['class']->id, 'seats' => 30]],
    ];

    $id = $this->postJson('/api/v1/admin/admission-circulars', $payload)->assertCreated()
        ->assertJsonPath('data.classes.0.seats', 30)->assertJsonPath('data.is_active', true)->json('data.id');

    $this->postJson('/api/v1/admin/admission-circulars', ['end_date' => '2029-01-01'] + $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('end_date');

    $this->deleteJson("/api/v1/admin/academic-sessions/{$fx['session']->id}")->assertConflict();
    $this->deleteJson("/api/v1/admin/classes/{$fx['class']->id}")->assertConflict();

    $this->deleteJson("/api/v1/admin/admission-circulars/$id")->assertNoContent();
});

it('keeps website management behind its permissions', function () {
    signInAs(SystemRole::Teacher);
    $this->getJson('/api/v1/admin/news')->assertForbidden();

    signInWithPermissions(['website.news.read']);
    $this->getJson('/api/v1/admin/news')->assertOk();
    $this->postJson('/api/v1/admin/news', ['title' => 'x', 'body' => 'y'])->assertForbidden();
});

it('seeds demo website content twice without duplicates', function () {
    routineFixture();

    $this->seed(WebsiteDemoSeeder::class);
    $this->seed(WebsiteDemoSeeder::class);

    $this->assertDatabaseCount('website_sections', 6);
    $this->assertDatabaseCount('news_posts', 2);
    $this->assertDatabaseCount('admission_circulars', 1);
});
