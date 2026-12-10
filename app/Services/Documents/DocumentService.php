<?php

namespace App\Services\Documents;

use App\Exceptions\DomainException;
use App\Models\Document;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private file attachments for any model (teacher documents, syllabus files, …). Files live on the
 * non-public `local` disk and are only reachable through authorised download endpoints.
 */
class DocumentService
{
    public const DISK = 'local';

    public function __construct(private readonly ActivityLogger $logger) {}

    public function store(Model $owner, UploadedFile $file, string $type, ?string $title, ?User $actor): Document
    {
        $path = $file->store('documents/'.strtolower(class_basename($owner)).'/'.$owner->getKey(), self::DISK);

        if ($path === false) {
            throw new DomainException(__('messages.upload_failed'), 'upload_failed', 500);
        }

        $document = $owner->morphMany(Document::class, 'documentable')->create([
            'type' => $type,
            'title' => $title !== null && $title !== '' ? $title : $file->getClientOriginalName(),
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime' => $file->getClientMimeType(),
            'size' => (int) $file->getSize(),
            'uploaded_by' => $actor?->getKey(),
        ]);

        $this->logger->log('documents', 'uploaded', $owner, "Uploaded {$document->original_name}", ['document_id' => $document->id]);

        return $document;
    }

    public function delete(Document $document): void
    {
        Storage::disk($document->disk)->delete($document->path);
        $document->delete();

        $this->logger->log('documents', 'deleted', null, "Deleted {$document->original_name}", ['document_id' => $document->id]);
    }

    public function download(Document $document): StreamedResponse
    {
        abort_unless(Storage::disk($document->disk)->exists($document->path), 404);

        return Storage::disk($document->disk)->download($document->path, $document->original_name);
    }
}
