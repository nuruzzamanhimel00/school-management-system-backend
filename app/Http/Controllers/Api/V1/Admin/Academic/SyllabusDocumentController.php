<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Models\Syllabus;
use Illuminate\Database\Eloquent\Model;

class SyllabusDocumentController extends OwnedDocumentController
{
    protected function owner(int $id): Model
    {
        return Syllabus::query()->findOrFail($id);
    }
}
