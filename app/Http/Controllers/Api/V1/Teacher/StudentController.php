<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Resources\Teachers\AssignedStudentResource;
use App\Services\Teachers\AssignedStudentService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * "Assigned students" in the teacher panel.
 */
class StudentController extends TeacherPanelController
{
    public function index(Request $request, AssignedStudentService $students): AnonymousResourceCollection
    {
        $data = $request->validate([
            'section_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return AssignedStudentResource::collection($students->paginate(
            $this->teacher($request),
            isset($data['section_id']) ? (int) $data['section_id'] : null,
            isset($data['search']) ? (string) $data['search'] : null,
            Pagination::perPage($request),
        ));
    }
}
