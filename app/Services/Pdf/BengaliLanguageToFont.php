<?php

namespace App\Services\Pdf;

use Mpdf\Language\LanguageToFont;

/**
 * mPDF picks a font per script. Bengali goes to Hind Siliguri (its own FreeSerif has no bold Bengali, and mPDF
 * cannot parse Noto Sans Bengali); every other script keeps mPDF's defaults.
 */
class BengaliLanguageToFont extends LanguageToFont
{
    /**
     * @param  string  $llcc
     * @param  bool  $adobeCJK
     * @return array{0: bool, 1: string}
     */
    public function getLanguageOptions($llcc, $adobeCJK)
    {
        $language = strtolower(explode('-', (string) $llcc)[0]);

        if (in_array($language, ['bn', 'ben', 'beng', 'und'], true) && (str_contains(strtolower((string) $llcc), 'beng') || $language !== 'und')) {
            return [false, 'hindsiliguri'];
        }

        return parent::getLanguageOptions($llcc, $adobeCJK);
    }
}
