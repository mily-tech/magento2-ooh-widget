<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use Mily\OohWidget\Model\Point;
use Mily\OohWidget\Model\PointValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PointValidatorTest extends TestCase
{
    /**
     * @param array<string, mixed> $data
     */
    private function point(array $data): Point
    {
        return new Point($data + [
            'id' => 'BG-1042',
            'carrier' => 'dexpress',
            'name' => 'Paketomat Bulevar',
            'address' => 'Bulevar kralja Aleksandra 73',
            'town' => 'Beograd',
            'town_id' => '11000',
            'kind' => 'parcel_locker',
            'pay_by_cash' => false,
            'pay_by_card' => true,
        ]);
    }

    public function testReturnsTheColumnsForAValidPoint(): void
    {
        $this->assertSame(
            [
                'mily_point_id' => 'BG-1042',
                'mily_point_carrier' => 'dexpress',
                'mily_point_name' => 'Paketomat Bulevar',
                'mily_point_address' => 'Bulevar kralja Aleksandra 73',
                'mily_point_town' => 'Beograd',
                'mily_point_town_id' => '11000',
                'mily_point_kind' => 'parcel_locker',
                'mily_point_pay_by_cash' => 0,
                'mily_point_pay_by_card' => 1,
            ],
            (new PointValidator())->toColumns($this->point([]))
        );
    }

    public function testTownIdMayBeMissing(): void
    {
        $columns = (new PointValidator())->toColumns($this->point(['town_id' => null]));

        $this->assertNull($columns['mily_point_town_id']);
    }

    /**
     * @param mixed $kind
     */
    #[DataProvider('unknownKinds')]
    public function testLeavesOutAKindItDoesNotKnow($kind): void
    {
        $columns = (new PointValidator())->toColumns($this->point(['kind' => $kind]));

        $this->assertNull($columns['mily_point_kind']);
        $this->assertSame('BG-1042', $columns['mily_point_id']);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function unknownKinds(): array
    {
        return [
            'a kind added later' => ['drone'],
            'empty' => [''],
            'missing' => [null],
            'not text' => [['parcel_locker']],
        ];
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidPoints(): array
    {
        return [
            'no id' => [['id' => null]],
            'empty id' => [['id' => '']],
            'number id' => [['id' => 42]],
            'no carrier' => [['carrier' => null]],
            'id too long' => [['id' => str_repeat('a', 65)]],
            'name too long' => [['name' => str_repeat('a', 256)]],
            'array address' => [['address' => ['x']]],
            'name that is not UTF-8' => [['name' => "Paketomat \xC3\x28"]],
            'address with a line break' => [['address' => "Bulevar 73\nBeograd"]],
            'id with a null byte' => [['id' => "BG\x001042"]],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidPoints')]
    public function testRejectsAnInvalidPoint(array $data): void
    {
        $this->expectException(LocalizedException::class);
        (new PointValidator())->toColumns($this->point($data));
    }

    public function testRejectsAMissingPoint(): void
    {
        $this->expectException(LocalizedException::class);
        (new PointValidator())->toColumns(null);
    }
}
