<?php

use App\Models\Document;
use App\Models\Notice;
use App\Services\Documents\DocumentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

function storeNoticeFile(Notice $notice): Document
{
    return app(DocumentService::class)->store($notice, UploadedFile::fake()->createWithContent('Annual plan.pdf', 'pdf-bytes'), 'other', null, null);
}

it('keeps the file on the private disk under a random name', function () {
    $document = storeNoticeFile(Notice::factory()->create());
    [$disk, $path] = $document->storedFile();

    expect($disk)->toBe('local')
        ->and($path)->toStartWith('media/')->toEndWith('.pdf')->not->toContain('Annual')
        ->and($document->original_name)->toBe('Annual plan.pdf')
        ->and($document->title)->toBe('Annual plan.pdf')
        ->and($document->size)->toBe(9)
        ->and(config('filesystems.disks.local.serve'))->toBeFalse();
    Storage::disk('local')->assertExists($path);
});

it('removes the file with the record and keeps it while the owner is only soft deleted', function () {
    $notice = Notice::factory()->create();
    $document = storeNoticeFile($notice);
    [, $path] = $document->storedFile();

    $notice->delete();
    Storage::disk('local')->assertExists($path);

    app(DocumentService::class)->delete($document);
    Storage::disk('local')->assertMissing($path);
    expect(DB::table('media')->count())->toBe(0);
});

it('moves existing document files into the media library', function () {
    $migration = require database_path('migrations/2026_12_15_100100_move_documents_to_media_library.php');
    $migration->down();

    $notice = Notice::factory()->create();
    Storage::disk('local')->put('documents/notice/1/old.pdf', 'old-bytes');
    $row = ['documentable_type' => Notice::class, 'documentable_id' => $notice->id, 'type' => 'other', 'title' => 'Old', 'disk' => 'local', 'original_name' => 'Old file.pdf', 'mime' => 'application/pdf', 'size' => 9];
    $moved = DB::table('documents')->insertGetId($row + ['path' => 'documents/notice/1/old.pdf']);
    $lost = DB::table('documents')->insertGetId($row + ['path' => 'documents/notice/1/gone.pdf']);

    $migration->up();

    [$disk, $path] = Document::query()->findOrFail($moved)->storedFile();
    expect($disk)->toBe('local')
        ->and(Storage::disk('local')->get($path))->toBe('old-bytes')
        ->and(Document::query()->findOrFail($lost)->storedFile())->toBeNull()
        ->and(Schema::hasColumn('documents', 'path'))->toBeFalse();
    Storage::disk('local')->assertExists('documents/notice/1/old.pdf');
});
