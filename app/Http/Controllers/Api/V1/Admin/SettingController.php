<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Support\ActivityLogger;
use App\Support\InstitutionBranding;
use App\Support\SettingsRepository;
use Illuminate\Http\JsonResponse;

class SettingController extends Controller
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ActivityLogger $logger,
        private readonly InstitutionBranding $branding,
    ) {}

    public function show(string $group): JsonResponse
    {
        abort_unless($this->settings->hasGroup($group), 404);

        return response()->json(['data' => $this->values($group)]);
    }

    public function update(UpdateSettingsRequest $request, string $group): JsonResponse
    {
        $written = $this->settings->setMany($group, $request->validated());

        // Only key names are logged, never values (the mail group holds a secret).
        $this->logger->log('settings', 'updated', null, "Settings group {$group} updated", ['group' => $group, 'keys' => $written]);

        return response()->json(['data' => $this->values($group)]);
    }

    /**
     * The group's values; the institution group also carries the logo and favicon addresses ("" while the default is used).
     *
     * @return array<string, mixed>
     */
    private function values(string $group): array
    {
        $values = $this->settings->group($group);

        if ($group === 'institution') {
            $values['logo_url'] = $this->branding->url('logo') ?? '';
            $values['favicon_url'] = $this->branding->url('favicon') ?? '';
        }

        return $values;
    }
}
