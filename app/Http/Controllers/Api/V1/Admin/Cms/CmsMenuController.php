<?php

namespace App\Http\Controllers\Api\V1\Admin\Cms;

use App\Enums\CmsMenuLocation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\CmsMenuRequest;
use App\Services\Cms\CmsMenuService;
use Illuminate\Http\JsonResponse;

class CmsMenuController extends Controller
{
    public function __construct(private readonly CmsMenuService $menus) {}

    public function show(string $location): JsonResponse
    {
        return response()->json(['data' => $this->menus->tree(CmsMenuLocation::from($location))]);
    }

    public function update(CmsMenuRequest $request, string $location): JsonResponse
    {
        return response()->json(['data' => $this->menus->update(CmsMenuLocation::from($location), $request->validated('items'))]);
    }
}
