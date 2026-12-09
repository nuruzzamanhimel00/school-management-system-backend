<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Support\ActivityLogger;
use App\Support\SettingsRepository;
use Illuminate\Http\JsonResponse;

class SettingController extends Controller
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ActivityLogger $logger,
    ) {}

    public function show(string $group): JsonResponse
    {
        abort_unless($this->settings->hasGroup($group), 404);

        return response()->json(['data' => $this->settings->group($group)]);
    }

    public function update(UpdateSettingsRequest $request, string $group): JsonResponse
    {
        $written = $this->settings->setMany($group, $request->validated());

        // Only key names are logged, never values (the mail group holds a secret).
        $this->logger->log('settings', 'updated', null, "Settings group {$group} updated", ['group' => $group, 'keys' => $written]);

        return response()->json(['data' => $this->settings->group($group)]);
    }
}
