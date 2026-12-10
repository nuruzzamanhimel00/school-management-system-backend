<?php

use App\Models\AdmissionApplication;
use App\Models\GalleryPhoto;
use App\Models\Guardian;
use App\Models\NewsPost;
use App\Models\SchoolEvent;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Models\WebsiteSection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;

return new class extends Migration
{
    /** table → [column, model, collection] */
    private const IMAGES = [
        'users' => ['avatar_path', User::class, 'avatar'],
        'students' => ['photo_path', Student::class, 'photo'],
        'teachers' => ['photo_path', Teacher::class, 'photo'],
        'guardians' => ['photo_path', Guardian::class, 'photo'],
        'admission_applications' => ['photo_path', AdmissionApplication::class, 'photo'],
        'events' => ['image_path', SchoolEvent::class, 'image'],
        'news_posts' => ['image_path', NewsPost::class, 'image'],
        'website_sections' => ['image_path', WebsiteSection::class, 'image'],
        'gallery_photos' => ['path', GalleryPhoto::class, 'image'],
    ];

    /**
     * Copies every stored picture into Media Library (soft-deleted records included), then drops the path
     * columns. The old files stay where they are; a path whose file is gone is skipped.
     */
    public function up(): void
    {
        foreach (self::IMAGES as $table => [$column, $model, $collection]) {
            DB::table($table)->whereNotNull($column)->select(['id', $column])->chunkById(200, function ($rows) use ($column, $model, $collection): void {
                foreach ($rows as $row) {
                    $this->copy($model, (int) $row->id, (string) $row->{$column}, $collection);
                }
            });

            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($column));
        }
    }

    /**
     * Restores the columns only; the pictures stay in Media Library.
     */
    public function down(): void
    {
        foreach (self::IMAGES as $table => [$column]) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string($column)->nullable());
        }
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function copy(string $model, int $id, string $path, string $collection): void
    {
        $disk = Storage::disk('public');

        if ($path === '' || ! $disk->exists($path)) {
            return;
        }

        /** @var (Model&HasMedia)|null $owner */
        $owner = $model::query()->withoutGlobalScopes()->find($id);

        if ($owner === null || $owner->getFirstMedia($collection) !== null) {
            return;
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);

        $owner->addMediaFromDisk($path, 'public')
            ->preservingOriginal()
            ->usingFileName(Str::random(40).($extension !== '' ? '.'.$extension : ''))
            ->toMediaCollection($collection, 'public');
    }
};
