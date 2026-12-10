<?php

namespace App\Http\Resources\Results;

use App\Support\SettingsRepository;

/**
 * The institution header printed on marksheets, certificates and ID cards.
 */
class InstitutionBrief
{
    /**
     * @return array{name: string, name_bn: string, address: string, phone: string, email: string}
     */
    public static function make(): array
    {
        $settings = app(SettingsRepository::class);
        $value = fn (string $key): string => (string) $settings->get('institution', $key, '');

        return [
            'name' => $value('name') ?: (string) config('app.name'),
            'name_bn' => $value('name_bn'),
            'address' => $value('address'),
            'phone' => $value('phone'),
            'email' => $value('email'),
        ];
    }
}
