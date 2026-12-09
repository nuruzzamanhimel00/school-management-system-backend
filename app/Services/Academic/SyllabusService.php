<?php

namespace App\Services\Academic;

use App\Models\Syllabus;
use App\Services\Documents\DocumentService;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class SyllabusService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['title', 'nctb_reference'];

    /** @var list<string> */
    protected array $sortable = ['id', 'title', 'created_at'];

    protected string $defaultSort = 'title';

    /** @var array<string, string> */
    protected array $filterable = [
        'academic_session_id' => 'academic_session_id',
        'school_class_id' => 'school_class_id',
        'subject_id' => 'subject_id',
    ];

    /** @var list<string> */
    protected array $with = ['session', 'schoolClass', 'subject', 'documents'];

    public function __construct(ActivityLogger $logger, private readonly DocumentService $documents)
    {
        parent::__construct($logger);
    }

    protected function model(): string
    {
        return Syllabus::class;
    }

    protected function noun(): string
    {
        return 'syllabus';
    }

    protected function createDefaults(): array
    {
        return ['created_by' => Auth::id()];
    }

    /**
     * Deleting a syllabus also removes its attached files.
     */
    public function delete(Model $model): void
    {
        assert($model instanceof Syllabus);

        foreach ($model->documents as $document) {
            $this->documents->delete($document);
        }

        parent::delete($model);
    }
}
