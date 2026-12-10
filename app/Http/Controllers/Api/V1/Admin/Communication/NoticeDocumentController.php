<?php

namespace App\Http\Controllers\Api\V1\Admin\Communication;

use App\Http\Controllers\Api\V1\Admin\Academic\OwnedDocumentController;
use App\Models\Notice;
use Illuminate\Database\Eloquent\Model;

class NoticeDocumentController extends OwnedDocumentController
{
    protected function owner(int $id): Model
    {
        return Notice::query()->findOrFail($id);
    }
}
