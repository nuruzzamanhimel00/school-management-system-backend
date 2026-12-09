<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Requests\Teachers\UpdateOwnTeacherProfileRequest;
use App\Http\Resources\Teachers\TeacherResource;
use App\Services\Teachers\TeacherService;
use Illuminate\Http\Request;

class ProfileController extends TeacherPanelController
{
    public function __construct(private readonly TeacherService $teachers) {}

    public function show(Request $request): TeacherResource
    {
        return new TeacherResource($this->teachers->find($this->teacher($request)->id));
    }

    public function update(UpdateOwnTeacherProfileRequest $request): TeacherResource
    {
        $data = $request->safe()->except('photo');

        return new TeacherResource($this->teachers->updateOwnProfile($this->teacher($request), $data, $request->file('photo')));
    }
}
