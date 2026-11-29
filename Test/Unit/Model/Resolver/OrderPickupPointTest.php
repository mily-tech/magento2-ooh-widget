<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model\Resolver;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Sales\Model\Order;
use Mily\OohWidget\Model\OrderPoint;
use Mily\OohWidget\Model\Point;
use Mily\OohWidget\Model\Resolver\OrderPickupPoint;
use PHPUnit\Framework\TestCase;

class OrderPickupPointTest extends TestCase
{
    private function resolve(?Point $point, array $value): ?array
    {
        $orderPoint = $this->createStub(OrderPoint::class);
        $orderPoint->method('get')->willReturn($point);

        return (new OrderPickupPoint($orderPoint))->resolve(
            $this->createStub(Field::class),
            null,
            $this->createStub(ResolveInfo::class),
            $value
        );
    }

    public function testReturnsThePointOfTheOrderModel(): void
    {
        $order = $this->createStub(Order::class);
        $point = new Point([
            'id' => 'BG-1',
            'carrier' => 'dexpress',
            'name' => 'Paketomat',
            'address' => 'Bulevar 73',
            'town' => 'Beograd',
            'town_id' => null,
            'kind' => 'parcel_locker',
            'pay_by_cash' => false,
            'pay_by_card' => true,
        ]);

        $this->assertSame(
            [
                'id' => 'BG-1',
                'carrier' => 'dexpress',
                'name' => 'Paketomat',
                'address' => 'Bulevar 73',
                'town' => 'Beograd',
                'town_id' => null,
                'kind' => 'parcel_locker',
                'pay_by_cash' => false,
                'pay_by_card' => true,
            ],
            $this->resolve($point, ['model' => $order])
        );
    }

    public function testReturnsNullWithoutAPointOrModel(): void
    {
        $this->assertNull($this->resolve(null, ['model' => $this->createStub(Order::class)]));
        $this->assertNull($this->resolve(new Point(['id' => 'BG-1']), []));
    }
}
