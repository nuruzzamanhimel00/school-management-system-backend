<?php

namespace App\Http\Controllers\Api\V1\Admin\Students;

use App\Http\Controllers\Api\V1\Admin\Academic\OwnedDocumentController;
use App\Models\AdmissionApplication;
use Illuminate\Database\Eloquent\Model;

class AdmissionDocumentController extends OwnedDocumentController
{
    protected function owner(int $id): Model
    {
        return AdmissionApplication::query()->findOrFail($id);
    }
}
