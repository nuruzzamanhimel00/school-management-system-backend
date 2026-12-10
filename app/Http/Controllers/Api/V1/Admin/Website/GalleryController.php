<?php

namespace App\Http\Controllers\Api\V1\Admin\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\AlbumPhotosRequest;
use App\Http\Requests\Website\AlbumRequest;
use App\Http\Resources\Website\AlbumResource;
use App\Services\Website\GalleryService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

class GalleryController extends Controller
{
    public function __construct(private readonly GalleryService $gallery) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return AlbumResource::collection($this->gallery->paginate(
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function show(int $id): AlbumResource
    {
        return new AlbumResource($this->gallery->find($id));
    }

    public function store(AlbumRequest $request): JsonResponse
    {
        return (new AlbumResource($this->gallery->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(AlbumRequest $request, int $id): AlbumResource
    {
        $album = $this->gallery->update($this->gallery->find($id), $request->validated());

        return new AlbumResource($album);
    }

    public function destroy(int $id): Response
    {
        $this->gallery->delete($this->gallery->find($id));

        return response()->noContent();
    }

    public function addPhotos(AlbumPhotosRequest $request, int $id): JsonResponse
    {
        /** @var list<UploadedFile> $files */
        $files = array_values((array) $request->file('images'));
        $album = $this->gallery->addPhotos($this->gallery->find($id), $files, $request->validated('caption'));

        return (new AlbumResource($album))->response()->setStatusCode(201);
    }

    public function deletePhoto(int $id, int $photo): Response
    {
        $this->gallery->deletePhoto($this->gallery->find($id), $photo);

        return response()->noContent();
    }
}
