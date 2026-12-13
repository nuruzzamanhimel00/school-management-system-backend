<?php

/**
 * Every key of the application's own English language files must exist in Bangla (validation.php may
 * omit rarely used rules; Laravel falls back to English for those).
 *
 * @param  array<string, mixed>  $array
 * @return list<string>
 */
function flattenLangKeys(array $array, string $prefix = ''): array
{
    $keys = [];

    foreach ($array as $key => $value) {
        is_array($value)
            ? $keys = array_merge($keys, flattenLangKeys($value, "$prefix$key."))
            : $keys[] = "$prefix$key";
    }

    return $keys;
}

it('has every English key in Bangla', function (string $file) {
    $en = flattenLangKeys(require base_path("lang/en/$file.php"));
    $bn = flattenLangKeys(require base_path("lang/bn/$file.php"));

    expect(array_values(array_diff($en, $bn)))->toBe([]);
})->with(['messages', 'auth', 'passwords', 'pagination', 'mail', 'cms']);

it('has no empty Bangla messages', function (string $file) {
    $bn = require base_path("lang/bn/$file.php");

    array_walk_recursive($bn, fn ($value) => expect(trim((string) $value))->not->toBe(''));
})->with(['messages', 'auth', 'passwords', 'pagination', 'validation', 'mail', 'cms']);

it('keeps the :placeholders of the English text in Bangla', function () {
    $en = require base_path('lang/en/messages.php');
    $bn = require base_path('lang/bn/messages.php');

    foreach (flattenLangKeys($en) as $key) {
        preg_match_all('/:\w+/', (string) data_get($en, $key), $enPlaceholders);
        preg_match_all('/:\w+/', (string) data_get($bn, $key), $bnPlaceholders);

        expect($bnPlaceholders[0])->toEqualCanonicalizing($enPlaceholders[0]);
    }
});
