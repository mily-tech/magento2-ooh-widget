<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Plugin;

use Magento\Sales\Api\Data\OrderExtensionFactory;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mily\OohWidget\Model\OrderPoint;
use Mily\OohWidget\Model\Point;
use Mily\OohWidget\Plugin\OrderRepositoryPlugin;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderRepositoryPluginTest extends TestCase
{
    /**
     * An order whose extension attributes record the point set on them. The unit test framework
     * generates extension classes without this module's attributes.
     */
    private function order(object $extension): Order
    {
        $order = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getExtensionAttributes'])
            ->getMock();
        $order->method('getExtensionAttributes')->willReturn($extension);

        return $order;
    }

    private function extension(): object
    {
        return new class {
            /** @var Point|null */
            public ?Point $point = null;

            public function setMilyOohPoint(?Point $point): void
            {
                $this->point = $point;
            }
        };
    }

    private function plugin(?Point $point): OrderRepositoryPlugin
    {
        $orderPoint = $this->createStub(OrderPoint::class);
        $orderPoint->method('get')->willReturn($point);

        return new OrderRepositoryPlugin($orderPoint, $this->createStub(OrderExtensionFactory::class));
    }

    public function testAddsThePointToALoadedOrder(): void
    {
        $point = new Point(['id' => 'BG-1']);
        $extension = $this->extension();
        $order = $this->order($extension);

        $result = $this->plugin($point)->afterGet($this->createStub(OrderRepositoryInterface::class), $order);

        $this->assertSame($order, $result);
        $this->assertSame($point, $extension->point);
    }

    public function testAddsThePointToEveryOrderInAList(): void
    {
        $point = new Point(['id' => 'BG-1']);
        $first = $this->extension();
        $second = $this->extension();
        $list = $this->createStub(OrderSearchResultInterface::class);
        $list->method('getItems')->willReturn([$this->order($first), $this->order($second)]);

        $this->plugin($point)->afterGetList($this->createStub(OrderRepositoryInterface::class), $list);

        $this->assertSame($point, $first->point);
        $this->assertSame($point, $second->point);
    }

    public function testLeavesAnOrderWithoutAPointAlone(): void
    {
        $extension = $this->extension();

        $this->plugin(null)->afterGet($this->createStub(OrderRepositoryInterface::class), $this->order($extension));

        $this->assertNull($extension->point);
    }
}
