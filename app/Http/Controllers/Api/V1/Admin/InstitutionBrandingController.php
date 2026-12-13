<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\InstitutionBrandingRequest;
use App\Support\ActivityLogger;
use App\Support\InstitutionBranding;
use Illuminate\Http\JsonResponse;

/**
 * Upload or remove the institution logo and favicon ({asset} = logo | favicon). Removing one brings back
 * the built-in default.
 */
class InstitutionBrandingController extends Controller
{
    public function __construct(private readonly InstitutionBranding $branding, private readonly ActivityLogger $logger) {}

    public function update(InstitutionBrandingRequest $request, string $asset): JsonResponse
    {
        $this->branding->replace($asset, $request->file('file'));
        $this->logger->log('settings', "{$asset}_updated", null, "Institution {$asset} uploaded");

        return response()->json(['data' => $this->branding->urls()]);
    }

    public function destroy(string $asset): JsonResponse
    {
        $this->branding->remove($asset);
        $this->logger->log('settings', "{$asset}_removed", null, "Institution {$asset} removed");

        return response()->json(['data' => $this->branding->urls()]);
    }
}
