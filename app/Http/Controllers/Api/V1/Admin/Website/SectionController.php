<?php

namespace App\Http\Controllers\Api\V1\Admin\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\SectionRequest;
use App\Http\Resources\Website\SectionResource;
use App\Services\Website\SectionService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SectionController extends Controller
{
    public function __construct(private readonly SectionService $sections) {}

    public function index(): AnonymousResourceCollection
    {
        return SectionResource::collection($this->sections->all());
    }

    public function show(string $key): SectionResource
    {
        return new SectionResource($this->sections->find($key));
    }

    public function update(SectionRequest $request, string $key): SectionResource
    {
        $section = $this->sections->save($key, $request->validated(), $request->file('image'));
        // The first save creates the row, but to the caller it is still an update of a fixed block.
        $section->wasRecentlyCreated = false;

        return new SectionResource($section);
    }
}
