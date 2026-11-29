<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model;

use Mily\OohWidget\Model\Consent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConsentTest extends TestCase
{
    /**
     * @return array<string, array{mixed, string|null}>
     */
    public static function values(): array
    {
        return [
            'basic' => ['basic', 'basic'],
            'basic and location' => ['basic,location', 'basic,location'],
            'other order, spaces, case' => [' Location , BASIC ', 'basic,location'],
            'denied' => ['denied', 'denied'],
            'location alone' => ['location', null],
            'denied next to a grant' => ['basic,denied', null],
            'unknown' => ['marketing', null],
            'empty' => ['', null],
            'missing' => [null, null],
            'array' => [['basic'], null],
        ];
    }

    #[DataProvider('values')]
    public function testPassesOnlyValuesTheWidgetAccepts(mixed $value, ?string $expected): void
    {
        $this->assertSame($expected, (new Consent())->normalize($value));
    }
}
