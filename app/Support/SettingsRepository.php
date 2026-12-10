<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Typed access to the `settings` table. Only keys declared in config/settings.php exist.
 */
class SettingsRepository
{
    private const CACHE_KEY = 'settings.all';

    /**
     * @return list<string>
     */
    public function groups(): array
    {
        return array_map('strval', array_keys(config('settings')));
    }

    public function hasGroup(string $group): bool
    {
        return array_key_exists($group, config('settings'));
    }

    public function get(string $group, string $key, mixed $default = null): mixed
    {
        $schema = config("settings.$group.$key");

        if ($schema === null) {
            return $default;
        }

        $stored = $this->stored()[$group][$key] ?? null;

        if ($stored === null) {
            return $default ?? $schema['default'];
        }

        return ($schema['encrypted'] ?? false) ? Crypt::decryptString($stored) : $stored;
    }

    /**
     * All values of a group with defaults applied; encrypted values are replaced by a "<key>_set" flag.
     *
     * @return array<string, mixed>
     */
    public function group(string $group): array
    {
        $values = [];

        foreach (config("settings.$group", []) as $key => $schema) {
            if ($schema['encrypted'] ?? false) {
                $values[$key.'_set'] = ($this->stored()[$group][$key] ?? '') !== '';

                continue;
            }

            $values[$key] = $this->get($group, $key);
        }

        return $values;
    }

    /**
     * Persist the given keys of a group. Unknown keys are ignored. An empty encrypted value keeps the stored secret.
     *
     * @param  array<string, mixed>  $values
     * @return list<string> the keys that were written
     */
    public function setMany(string $group, array $values): array
    {
        $written = [];

        foreach (config("settings.$group", []) as $key => $schema) {
            if (! array_key_exists($key, $values)) {
                continue;
            }

            $value = $values[$key] ?? (($schema['keep_empty'] ?? false) ? '' : null);
            $encrypted = $schema['encrypted'] ?? false;

            if ($encrypted && ($value === null || $value === '')) {
                continue;
            }

            $string = $value === null ? null : (string) $value;

            if ($string !== null && $encrypted) {
                $string = Crypt::encryptString($string);
            }

            Setting::query()->updateOrCreate(['group' => $group, 'key' => $key], ['value' => $string]);

            $written[] = $key;
        }

        Cache::forget(self::CACHE_KEY);

        if ($group === 'general' && in_array('timezone', $written, true)) {
            app(SchoolPreferences::class)->applyTimezone();
        }

        return $written;
    }

    /**
     * @return array<string, array<string, string|null>>
     */
    private function stored(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            $all = [];

            foreach (Setting::query()->get(['group', 'key', 'value']) as $setting) {
                $all[$setting->group][$setting->key] = $setting->value;
            }

            return $all;
        });
    }
}
