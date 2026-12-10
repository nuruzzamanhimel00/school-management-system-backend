<?php

use App\Models\Document;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Document files move into Media Library. The old files are copied, not moved: once the result is checked,
 * storage/app/private/documents can be removed by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Document::query()->with('media')->chunkById(100, function (Collection $documents): void {
            foreach ($documents as $document) {
                // Already moved by an earlier run that failed part way.
                if ($document->getFirstMedia(Document::FILE) !== null) {
                    continue;
                }

                $disk = (string) $document->getRawOriginal('disk');
                $path = (string) $document->getRawOriginal('path');

                if ($path === '' || ! Storage::disk($disk)->exists($path)) {
                    Log::warning('Document file is missing; nothing was moved.', ['document_id' => $document->id, 'path' => $path]);

                    continue;
                }

                $document->addMediaFromDisk($path, $disk)
                    ->preservingOriginal()
                    ->usingName(mb_substr(pathinfo($document->original_name, PATHINFO_FILENAME), 0, 255))
                    ->usingFileName(basename($path))
                    ->toMediaCollection(Document::FILE, Document::DISK);
            }
        });

        Schema::table('documents', function (Blueprint $table): void {
            $table->dropColumn(['disk', 'path']);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->string('disk', 20)->default(Document::DISK);
            $table->string('path')->default('');
        });

        Document::query()->with('media')->chunkById(100, function (Collection $documents): void {
            foreach ($documents as $document) {
                $file = $document->storedFile();

                if ($file !== null) {
                    DB::table('documents')->where('id', $document->id)->update(['disk' => $file[0], 'path' => $file[1]]);
                }
            }
        });
    }
};
