<?php

use App\Enums\AdmissionSource;
use App\Models\AdmissionApplication;
use App\Models\AdmissionCircular;
use App\Models\ContactMessage;
use App\Models\Document;
use App\Models\EmailLog;
use App\Models\GalleryAlbum;
use App\Models\NewsPost;
use App\Models\Notice;
use App\Models\SchoolClass;
use App\Models\WebsiteSection;
use App\Services\Mail\MailFactory;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    Storage::fake('public');
    Storage::fake('local');
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array{0: array<string, mixed>, 1: AdmissionCircular}
 */
function circularFixture(array $overrides = []): array
{
    $fx = routineFixture();
    $circular = AdmissionCircular::query()->create(array_merge([
        'academic_session_id' => $fx['session']->id, 'title' => 'Admission', 'description' => 'Open',
        'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addMonth()->toDateString(), 'is_active' => true,
    ], $overrides));
    $circular->classes()->sync([$fx['class']->id => ['seats' => 20]]);

    return [$fx, $circular];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function onlinePayload(array $fx, AdmissionCircular $circular, array $overrides = []): array
{
    $payload = admissionPayload($fx, ['circular_id' => $circular->id, 'applicant_email' => 'applicant@example.com', 'website' => '']);
    unset($payload['academic_session_id']);

    return array_merge($payload, $overrides);
}

it('shows only published content without signing in', function () {
    WebsiteSection::query()->create(['key' => 'about', 'title' => 'About', 'content' => 'x', 'is_active' => true]);
    WebsiteSection::query()->create(['key' => 'contact', 'title' => 'Hidden', 'content' => 'x', 'is_active' => false]);
    NewsPost::query()->create(['title' => 'Live', 'slug' => 'live', 'body' => 'x', 'is_published' => true, 'published_at' => now()]);
    NewsPost::query()->create(['title' => 'Draft', 'slug' => 'draft', 'body' => 'x']);
    $album = GalleryAlbum::query()->create(['title' => 'Hidden album']);

    $this->getJson('/api/v1/public/site')->assertOk()->assertJsonPath('data.sections.about.title', 'About')
        ->assertJsonMissingPath('data.sections.contact');

    $this->getJson('/api/v1/public/news')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/public/news/live')->assertOk();
    $this->getJson('/api/v1/public/news/draft')->assertNotFound();
    $this->getJson('/api/v1/public/gallery')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/public/gallery/{$album->id}")->assertNotFound();
    $this->getJson('/api/v1/public/events?when=past')->assertOk();
});

it('lists staff and classes without private fields', function () {
    routineFixture();

    $teacher = $this->getJson('/api/v1/public/teachers')->assertOk()->json('data.0');
    expect(array_keys($teacher))->toBe(['name', 'name_bn', 'designation', 'department', 'photo_url']);

    $this->getJson('/api/v1/public/classes')->assertOk()->assertJsonCount(1, 'data.0.subjects');
});

it('serves only public notices and their attachments', function () {
    $base = ['body' => 'x', 'type' => 'general', 'audience' => 'all', 'is_published' => true, 'published_at' => now()];
    $public = Notice::query()->forceCreate($base + ['title' => 'Public', 'is_public' => true]);
    $private = Notice::query()->forceCreate($base + ['title' => 'Private', 'is_public' => false]);

    Storage::disk('local')->put('documents/Notice/a.pdf', 'pdf');
    $attach = fn (Notice $notice) => $notice->documents()->create([
        'type' => 'notice', 'title' => 'File', 'disk' => 'local', 'path' => 'documents/Notice/a.pdf',
        'original_name' => 'a.pdf', 'mime' => 'application/pdf', 'size' => 3,
    ]);
    $open = $attach($public);
    $closed = $attach($private);

    $this->getJson('/api/v1/public/notices')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/public/notices/{$public->id}")->assertOk()->assertJsonPath('data.documents.0.original_name', 'a.pdf');
    $this->getJson("/api/v1/public/notices/{$private->id}")->assertNotFound();
    $this->get("/api/v1/public/notices/{$public->id}/documents/{$open->id}/download")->assertOk();
    $this->get("/api/v1/public/notices/{$public->id}/documents/{$closed->id}/download")->assertNotFound();
});

it('accepts an online application, e-mails a receipt and tracks it by code only', function () {
    Mail::fake();
    [$fx, $circular] = circularFixture();

    $this->getJson('/api/v1/public/admission/circulars')->assertOk()->assertJsonPath('data.0.is_open', true)
        ->assertJsonPath('data.0.classes.0.seats', 20);
    $this->getJson("/api/v1/public/admission/options?circular_id={$circular->id}")->assertOk()
        ->assertJsonCount(1, 'data.classes')->assertJsonCount(1, 'data.shifts');

    $response = $this->post('/api/v1/public/admission/applications', onlinePayload($fx, $circular, [
        'photo' => UploadedFile::fake()->image('me.jpg'),
        'documents' => [UploadedFile::fake()->create('birth.pdf', 100, 'application/pdf')],
    ]), ['Accept' => 'application/json'])->assertCreated();

    $number = $response->json('data.application_no');
    $token = $response->json('data.token');
    $application = AdmissionApplication::query()->where('application_no', $number)->firstOrFail();

    expect($application->source)->toBe(AdmissionSource::Online)
        ->and($application->academic_session_id)->toBe($circular->academic_session_id)
        ->and($application->getAttribute('tracking_token'))->toBe(hash('sha256', $token))
        ->and($application->photo_path)->not->toBeNull()
        ->and(Document::query()->count())->toBe(1);

    $log = EmailLog::query()->where('type', 'application_received')->firstOrFail();
    expect($log->recipient_email)->toBe('applicant@example.com')->and(json_encode($log->getAttributes()))->not->toContain($token);
    // The receipt renders with the code and number, and with nothing the applicant typed.
    $html = app(MailFactory::class)->build($log)->render();
    expect($html)->toContain($token)->toContain($number)->not->toContain('Rahim Uddin');

    $this->getJson("/api/v1/public/admission/applications/$number?token=$token")->assertOk()
        ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.review_note', null);
    $this->getJson("/api/v1/public/admission/applications/$number?token=wrong")->assertNotFound();

    // The header keeps the code out of access logs and wins over the query string.
    $url = "/api/v1/public/admission/applications/$number";
    $this->getJson($url, ['X-Tracking-Token' => $token])->assertOk()->assertJsonPath('data.application_no', $number);
    $this->getJson("$url?token=$token", ['X-Tracking-Token' => 'wrong'])->assertNotFound();
    $this->flushHeaders();
    $this->getJson($url)->assertNotFound();
    $this->getJson("/api/v1/public/admission/applications/$number")->assertNotFound();

    $application->forceFill(['status' => 'rejected', 'review_note' => 'No seat'])->save();
    $this->getJson("/api/v1/public/admission/applications/$number?token=$token")->assertOk()->assertJsonPath('data.review_note', 'No seat');
});

it('refuses closed circulars, other classes and bots', function () {
    Mail::fake();
    [$fx, $circular] = circularFixture();
    RateLimiter::for('public-write', fn () => Limit::none());

    $this->postJson('/api/v1/public/admission/applications', onlinePayload($fx, $circular, ['website' => 'http://spam.test']))
        ->assertUnprocessable()->assertJsonValidationErrors('website');

    $other = SchoolClass::factory()->create();
    $this->postJson('/api/v1/public/admission/applications', onlinePayload($fx, $circular, ['school_class_id' => $other->id]))
        ->assertUnprocessable()->assertJsonPath('code', 'class_not_in_circular');

    $this->post('/api/v1/public/admission/applications', onlinePayload($fx, $circular, [
        'documents' => [UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload')],
    ]), ['Accept' => 'application/json'])->assertUnprocessable();

    $circular->forceFill(['end_date' => now()->subDay()->toDateString()])->save();
    $this->postJson('/api/v1/public/admission/applications', onlinePayload($fx, $circular))
        ->assertConflict()->assertJsonPath('code', 'circular_closed');

    expect(AdmissionApplication::query()->count())->toBe(0);
});

it('receives contact messages and limits how often', function () {
    $payload = ['name' => 'A', 'email' => 'a@example.com', 'subject' => 'Hi', 'message' => 'Hello'];

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/public/contact', $payload)->assertCreated()->assertJsonPath('data.received', true);
    }

    $this->postJson('/api/v1/public/contact', $payload)->assertTooManyRequests();
    expect(ContactMessage::query()->count())->toBe(5);
});
