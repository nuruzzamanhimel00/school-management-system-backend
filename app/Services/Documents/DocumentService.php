<?php

namespace App\Services\Documents;

use App\Exceptions\DomainException;
use App\Models\Document;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private file attachments for any model (teacher documents, syllabus files, …). Files are only reachable
 * through authorised download endpoints.
 */
class DocumentService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function store(Model $owner, UploadedFile $file, string $type, ?string $title, ?User $actor): Document
    {
        try {
            // No record without its file.
            $document = DB::transaction(function () use ($owner, $file, $type, $title, $actor): Document {
                $document = $owner->morphMany(Document::class, 'documentable')->create([
                    'type' => $type,
                    'title' => $title !== null && $title !== '' ? $title : $file->getClientOriginalName(),
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime' => $file->getClientMimeType(),
                    'size' => (int) $file->getSize(),
                    'uploaded_by' => $actor?->getKey(),
                ]);

                $document->addMedia($file)
                    ->preservingOriginal()
                    ->usingName(mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 255))
                    ->usingFileName($file->hashName())
                    ->toMediaCollection(Document::FILE, Document::DISK);

                return $document;
            });
        } catch (FileCannotBeAdded $exception) {
            report($exception);

            throw new DomainException(__('messages.upload_failed'), 'upload_failed', 500);
        }

        $this->logger->log('documents', 'uploaded', $owner, "Uploaded {$document->original_name}", ['document_id' => $document->id]);

        return $document;
    }

    public function delete(Document $document): void
    {
        $document->delete();

        $this->logger->log('documents', 'deleted', null, "Deleted {$document->original_name}", ['document_id' => $document->id]);
    }

    public function download(Document $document): StreamedResponse
    {
        $file = $document->storedFile();
        abort_if($file === null, 404);

        [$disk, $path] = $file;
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, $document->original_name);
    }
}
