<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model;

use Magento\Framework\DataObject;
use Mily\OohWidget\Api\Data\PointInterfaceFactory;
use Mily\OohWidget\Model\OrderPoint;
use Mily\OohWidget\Model\Point;
use PHPUnit\Framework\TestCase;

class OrderPointTest extends TestCase
{
    private function orderPoint(): OrderPoint
    {
        $factory = $this->createStub(PointInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(
            static fn (array $arguments): Point => new Point($arguments['data'])
        );

        return new OrderPoint($factory);
    }

    public function testBuildsThePointFromTheOrderColumns(): void
    {
        $point = $this->orderPoint()->get(new DataObject([
            'mily_point_id' => 'BG-1',
            'mily_point_carrier' => 'dexpress',
            'mily_point_name' => 'Paketomat Bulevar',
            'mily_point_address' => 'Bulevar 73',
            'mily_point_town' => 'Beograd',
            'mily_point_town_id' => '11000',
            'mily_point_kind' => 'parcel_locker',
            'mily_point_pay_by_cash' => '0',
            'mily_point_pay_by_card' => '1',
        ]));

        $this->assertSame('BG-1', $point->getId());
        $this->assertSame('dexpress', $point->getCarrier());
        $this->assertSame('11000', $point->getTownId());
        $this->assertSame('parcel_locker', $point->getKind());
        $this->assertFalse($point->getPayByCash());
        $this->assertTrue($point->getPayByCard());
    }

    public function testNoPointWithoutAnId(): void
    {
        $this->assertNull($this->orderPoint()->get(new DataObject()));
    }
}
