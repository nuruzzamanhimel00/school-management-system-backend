<?php

namespace App\Http\Controllers\Api\V1\Admin\Cms;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\CmsResetRequest;
use App\Services\Cms\CmsResetService;
use Illuminate\Http\JsonResponse;

class CmsResetController extends Controller
{
    public function __invoke(CmsResetRequest $request, CmsResetService $reset): JsonResponse
    {
        $reset->reset();

        return response()->json(['message' => __('cms.reset_done')]);
    }
}
