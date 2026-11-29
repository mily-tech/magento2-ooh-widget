<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Block;

use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mily\OohWidget\Api\Data\PointInterfaceFactory;
use Mily\OohWidget\Block\PickupPoint;
use Mily\OohWidget\Model\OrderPoint;
use Mily\OohWidget\Model\Point;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class PickupPointTest extends TestCase
{
    private function order(array $data): Order
    {
        $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $order->setData($data);

        return $order;
    }

    /**
     * @param array<string, mixed> $blockData
     */
    private function block(array $blockData, ?Order $registered = null, ?Order $loaded = null): PickupPoint
    {
        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturn($registered);
        $repository = $this->createStub(OrderRepositoryInterface::class);
        $repository->method('get')->willReturn($loaded);

        $pointFactory = $this->createStub(PointInterfaceFactory::class);
        $pointFactory->method('create')->willReturnCallback(
            static fn (array $arguments): Point => new Point($arguments['data'])
        );

        return new PickupPoint(
            $this->createStub(Context::class),
            $repository,
            $registry,
            new OrderPoint($pointFactory),
            $blockData
        );
    }

    public function testReadsThePointFromTheOrder(): void
    {
        $order = $this->order([
            'mily_point_id' => 'BG-1',
            'mily_point_carrier' => 'dexpress',
            'mily_point_name' => 'Paketomat Bulevar',
            'mily_point_address' => 'Bulevar 73',
            'mily_point_town' => 'Beograd',
        ]);

        $this->assertSame(
            [
                'id' => 'BG-1',
                'carrier' => 'dexpress',
                'name' => 'Paketomat Bulevar',
                'address' => 'Bulevar 73, Beograd',
            ],
            $this->block(['order' => $order])->getPoint()
        );
    }

    public function testLoadsTheOrderByIdForEmails(): void
    {
        $order = $this->order(['mily_point_id' => 'BG-1', 'mily_point_carrier' => 'dexpress']);

        $this->assertSame('BG-1', $this->block(['order_id' => 5], null, $order)->getPoint()['id']);
    }

    public function testFallsBackToTheCurrentOrder(): void
    {
        $order = $this->order(['mily_point_id' => 'BG-1', 'mily_point_carrier' => 'dexpress']);

        $this->assertSame('BG-1', $this->block([], $order)->getPoint()['id']);
    }

    public function testShowsNothingWithoutAPoint(): void
    {
        $this->assertNull($this->block(['order' => $this->order([])])->getPoint());
        $this->assertNull($this->block([])->getPoint());
    }
}
