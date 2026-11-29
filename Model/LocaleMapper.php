<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

/**
 * Maps a Magento locale code to a widget language.
 */
class LocaleMapper
{
    /**
     * Serbian store locales get `sr`, every other locale `en`.
     *
     * @param string $storeLocale e.g. `sr_Latn_RS`
     * @return string
     */
    public function toWidgetLocale(string $storeLocale): string
    {
        return str_starts_with($storeLocale, 'sr') ? 'sr' : 'en';
    }
}
