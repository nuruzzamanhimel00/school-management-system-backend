<?php

namespace App\Http\Controllers\Api\V1\PublicSite;

use App\Http\Controllers\Controller;
use App\Services\Cms\CmsPublicService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Page texts, pictures and menus for the public website. No sign-in.
 */
class CmsController extends Controller
{
    public function show(Request $request, CmsPublicService $cms): JsonResponse
    {
        return response()->json(['data' => $cms->payload($request)]);
    }
}
