<?php

namespace App\Http\Controllers\Api\V1\Admin\Students;

use App\Http\Controllers\Api\V1\Admin\Academic\OwnedDocumentController;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;

class StudentDocumentController extends OwnedDocumentController
{
    protected function owner(int $id): Model
    {
        return Student::query()->findOrFail($id);
    }
}
