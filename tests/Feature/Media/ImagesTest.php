<?php

use App\Enums\SystemRole;
use App\Models\AdmissionApplication;
use App\Models\GalleryAlbum;
use App\Models\NewsPost;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\Students\StudentAdmissionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(fn () => Storage::fake('public'));

it('keeps one picture per record under a random name', function () {
    $student = Student::factory()->create();

    $first = $student->attachImage(UploadedFile::fake()->image('rahim-uddin.jpg'))->getPathRelativeToRoot();
    $second = $student->attachImage(UploadedFile::fake()->image('rahim-uddin.png'))->getPathRelativeToRoot();

    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);
    expect(Media::query()->count())->toBe(1)
        ->and($student->imageUrl())->toContain('/storage/media/')->not->toContain('rahim');

    $student->removeImage();

    Storage::disk('public')->assertMissing($second);
    expect($student->imageUrl())->toBeNull();
});

it('keeps the picture of a soft-deleted record and removes it with the record', function () {
    $post = NewsPost::query()->create(['title' => 'A', 'slug' => 'a', 'body' => 'B']);
    $path = $post->attachImage(UploadedFile::fake()->image('n.jpg'))->getPathRelativeToRoot();

    $post->delete();
    Storage::disk('public')->assertExists($path);

    $post->forceDelete();
    Storage::disk('public')->assertMissing($path);
});

it('removes the files of the photos deleted with an album', function () {
    signInAs(SystemRole::Admin);
    $album = GalleryAlbum::query()->create(['title' => 'Campus']);

    $this->post("/api/v1/admin/gallery/albums/{$album->id}/photos", ['images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]], ['Accept' => 'application/json'])
        ->assertCreated();
    $paths = Media::query()->get()->map->getPathRelativeToRoot();

    $this->deleteJson("/api/v1/admin/gallery/albums/{$album->id}")->assertSuccessful();

    expect(Media::query()->count())->toBe(0)->and($paths)->toHaveCount(2);
    $paths->each(fn (string $path) => Storage::disk('public')->assertMissing($path));
});

it('gives the student their own copy of the applicant photo', function () {
    $fx = routineFixture();
    $admin = signInAs(SystemRole::Admin);
    $service = app(StudentAdmissionService::class);
    $application = $service->create(admissionPayload($fx), null);
    $source = $application->attachImage(UploadedFile::fake()->image('me.jpg'))->getPathRelativeToRoot();

    $student = $service->approve($application, ['section_id' => $fx['section']->id], $admin);

    $copy = $student->fresh()->image()?->getPathRelativeToRoot();
    expect($copy)->not->toBeNull()->not->toBe($source);
    Storage::disk('public')->assertExists($copy);
    Storage::disk('public')->assertExists($source);
    expect(AdmissionApplication::query()->find($application->id)->imageUrl())->not->toBeNull();
});

it('loads the photos of the student list with one query', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    $add = function () use ($fx): void {
        enrollStudent($fx)->student->attachImage(UploadedFile::fake()->image('p.jpg'));
    };
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->getJson('/api/v1/admin/students?per_page=50')->assertOk();
        DB::disableQueryLog();
        expect(collect($response->json('data'))->pluck('photo_url')->filter())->not->toBeEmpty();

        // The pictures of the whole page come from one query, however many students it has.
        return count(array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'from "media"')));
    };

    $add();
    expect($count())->toBe(1);

    $add();
    $add();
    expect($count())->toBe(1);
});

it('moves stored picture paths into the media library', function () {
    $migration = require database_path('migrations/2026_12_15_100000_move_images_to_media_library.php');
    $migration->down();

    $teacher = makeTeacher();
    $student = Student::factory()->create();
    $deleted = Student::factory()->create();
    $deleted->delete();
    Storage::disk('public')->put('teachers/old.jpg', 'teacher');
    Storage::disk('public')->put('students/gone.jpg', 'deleted student');
    DB::table('teachers')->where('id', $teacher->id)->update(['photo_path' => 'teachers/old.jpg']);
    DB::table('students')->where('id', $student->id)->update(['photo_path' => 'students/missing.jpg']);
    DB::table('students')->where('id', $deleted->id)->update(['photo_path' => 'students/gone.jpg']);

    $migration->up();

    expect(Schema::hasColumn('students', 'photo_path'))->toBeFalse()
        ->and(Schema::hasColumn('users', 'avatar_path'))->toBeFalse()
        ->and(Schema::hasColumn('gallery_photos', 'path'))->toBeFalse()
        ->and(Student::query()->find($student->id)->imageUrl())->toBeNull();

    $media = Teacher::query()->find($teacher->id)->image();
    expect(Storage::disk('public')->get($media->getPathRelativeToRoot()))->toBe('teacher')
        ->and($media->collection_name)->toBe('photo')
        ->and(Student::query()->withTrashed()->find($deleted->id)->image())->not->toBeNull();
    // The originals stay.
    Storage::disk('public')->assertExists('teachers/old.jpg');
});
