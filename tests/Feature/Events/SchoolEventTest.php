<?php

use App\Enums\SystemRole;
use App\Models\Notice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** @return array<string, mixed> */
function eventPayload(array $overrides = []): array
{
    return $overrides + [
        'title' => 'Sports Day', 'title_bn' => 'ক্রীড়া দিবস', 'description' => 'Races for everyone.', 'category' => 'sports',
        'start_at' => now()->addWeek()->format('Y-m-d\TH:i'), 'location' => 'Playground', 'is_public' => '1',
    ];
}

it('creates, publishes and shows events to the panels', function () {
    Storage::fake('public');
    $fx = routineFixture();
    signInAs(SystemRole::Admin);

    $id = $this->post('/api/v1/admin/events', eventPayload(['image' => UploadedFile::fake()->image('a.jpg')]), ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.is_published', false)->assertJsonPath('data.location', 'Playground')
        ->assertJsonPath('data.image_url', fn (string $url) => str_contains($url, '/storage/media/'))->json('data.id');
    $past = $this->postJson('/api/v1/admin/events', eventPayload(['title' => 'Old', 'start_at' => now()->subWeek()->format('Y-m-d H:i')]))->assertCreated()->json('data.id');

    $this->postJson("/api/v1/admin/events/$id/announce", ['audience' => 'all'])->assertStatus(409)->assertJsonPath('code', 'event_not_published');
    $this->postJson("/api/v1/admin/events/$id/publish")->assertOk()->assertJsonPath('data.is_published', true);
    $this->postJson("/api/v1/admin/events/$past/publish")->assertOk();
    $this->getJson('/api/v1/admin/events?filter[when]=past')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $past);
    $this->getJson('/api/v1/admin/events?filter[is_published]=true&search=Sports')->assertJsonPath('meta.total', 1);

    $this->post("/api/v1/admin/events/$id", eventPayload(['title' => 'Sports Week', 'remove_image' => '1']), ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.title', 'Sports Week')->assertJsonPath('data.image_url', null);

    $this->postJson("/api/v1/admin/events/$id/announce", ['audience' => 'guardians', 'send_email' => false])->assertCreated();
    $notice = Notice::query()->firstOrFail();
    expect($notice->is_published)->toBeTrue()->and($notice->body)->toContain('Playground')->and($notice->body_bn)->toContain('স্থান');

    ['user' => $user] = guardianWithChild($fx);
    $this->actingAs($user, 'sanctum');
    $this->getJson('/api/v1/parent/school-events')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
    $this->getJson('/api/v1/parent/school-events?when=past')->assertJsonPath('data.0.id', $past);

    actingAsTeacher();
    $this->getJson("/api/v1/teacher/school-events/$id")->assertOk()->assertJsonPath('data.title', 'Sports Week');

    signInAs(SystemRole::Admin);
    $this->postJson("/api/v1/admin/events/$id/unpublish")->assertOk();
    $this->deleteJson("/api/v1/admin/events/$past")->assertNoContent();

    actingAsTeacher();
    $this->getJson("/api/v1/teacher/school-events/$id")->assertNotFound();
    $this->getJson('/api/v1/teacher/school-events?when=past')->assertJsonPath('meta.total', 0);
});

it('validates and protects events', function () {
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/events', eventPayload(['category' => 'party', 'end_at' => '2000-01-01 10:00']))
        ->assertStatus(422)->assertJsonValidationErrors(['category', 'end_at']);

    $id = $this->postJson('/api/v1/admin/events', eventPayload())->assertCreated()->json('data.id');

    // Announcing also needs the notice permission.
    signInAs(SystemRole::VicePrincipal);
    $this->postJson("/api/v1/admin/events/$id/publish")->assertOk();
    $this->postJson("/api/v1/admin/events/$id/announce", ['audience' => 'all'])->assertForbidden();
    $this->deleteJson("/api/v1/admin/events/$id")->assertForbidden();

    signInAs(SystemRole::Accountant);
    $this->getJson('/api/v1/admin/events')->assertOk();
    $this->postJson('/api/v1/admin/events', eventPayload())->assertForbidden();
});
