<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Api\Data\StoreInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\PointValidator;
use Mily\OohWidget\Observer\CopyPointToOrder;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CopyPointToOrderTest extends TestCase
{
    /**
     * The order's data after the observer, on website 2 with `pickup_pickup` showing the widget.
     *
     * @param array<string, mixed> $quoteData
     * @param string $shippingMethod
     * @return array<string, mixed>
     */
    private function orderData(array $quoteData, string $shippingMethod = 'pickup_pickup'): array
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(2);
        $address = $this->createStub(Address::class);
        $address->method('getShippingMethod')->willReturn($shippingMethod);
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStore', 'getShippingAddress'])
            ->getMock();
        $quote->method('getStore')->willReturn($store);
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->addData($quoteData);

        $config = $this->createMock(Config::class);
        $config->method('getShippingMethods')->with(2)->willReturn(['pickup_pickup']);
        $order = new DataObject();

        (new CopyPointToOrder(new PointValidator(), $config))->execute(
            new Observer(['quote' => $quote, 'order' => $order])
        );

        return $order->getData();
    }

    public function testCopiesThePointFromTheQuoteToTheOrder(): void
    {
        $order = $this->orderData(['mily_point_id' => 'BG-1', 'mily_point_carrier' => 'dexpress', 'other' => 'x']);

        $this->assertSame('BG-1', $order['mily_point_id']);
        $this->assertSame('dexpress', $order['mily_point_carrier']);
        $this->assertArrayNotHasKey('other', $order);
    }

    public function testCopiesAPointWhoseIdIsZero(): void
    {
        $this->assertSame('0', $this->orderData(['mily_point_id' => '0'])['mily_point_id']);
    }

    public function testLeavesAnOrderWithoutAPointAlone(): void
    {
        $this->assertSame([], $this->orderData([]));
    }

    public function testLeavesOutAPointLeftFromAnotherShippingMethod(): void
    {
        $this->assertSame([], $this->orderData(['mily_point_id' => 'BG-1'], 'flatrate_flatrate'));
    }
}
