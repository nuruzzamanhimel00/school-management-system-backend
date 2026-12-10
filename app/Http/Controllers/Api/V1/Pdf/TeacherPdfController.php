<?php

namespace App\Http\Controllers\Api\V1\Pdf;

use App\Http\Controllers\Api\V1\Teacher\TeacherPanelController;
use App\Services\Certificates\IdCardService;
use App\Services\Pdf\DocumentPdfs;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TeacherPdfController extends TeacherPanelController
{
    public function idCard(Request $request, DocumentPdfs $documents, IdCardService $idCards): Response
    {
        return $documents->idCards([$idCards->teacher($this->teacher($request))], 'teacher', 'id-card');
    }
}
