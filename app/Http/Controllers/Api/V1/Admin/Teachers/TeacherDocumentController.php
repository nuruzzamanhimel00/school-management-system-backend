<?php

namespace App\Http\Controllers\Api\V1\Admin\Teachers;

use App\Http\Controllers\Api\V1\Admin\Academic\OwnedDocumentController;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Model;

class TeacherDocumentController extends OwnedDocumentController
{
    protected function owner(int $id): Model
    {
        return Teacher::query()->findOrFail($id);
    }
}
