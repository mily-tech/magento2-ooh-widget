<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model;

use Mily\OohWidget\Model\LocaleMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LocaleMapperTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function locales(): array
    {
        return [
            'Serbian Latin' => ['sr_Latn_RS', 'sr'],
            'Serbian Cyrillic' => ['sr_Cyrl_RS', 'sr'],
            'Serbian' => ['sr_RS', 'sr'],
            'English' => ['en_US', 'en'],
            'German' => ['de_DE', 'en'],
            'empty' => ['', 'en'],
        ];
    }

    #[DataProvider('locales')]
    public function testMapsTheStoreLocale(string $storeLocale, string $widgetLocale): void
    {
        $this->assertSame($widgetLocale, (new LocaleMapper())->toWidgetLocale($storeLocale));
    }
}
