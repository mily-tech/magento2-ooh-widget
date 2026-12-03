<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Api\Data\StoreInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Observer\RequirePoint;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class RequirePointTest extends TestCase
{
    /**
     * Submits a quote on website 2, where `pickup_pickup` shows the widget.
     *
     * @param array<string, mixed> $quoteData
     * @param string|null $shippingMethod
     * @param bool $enabled
     */
    private function submit(array $quoteData, ?string $shippingMethod = 'pickup_pickup', bool $enabled = true): void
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
        $config->method('isEnabled')->with(2)->willReturn($enabled);
        $config->method('getShippingMethods')->with(2)->willReturn(['pickup_pickup']);

        (new RequirePoint($config))->execute(new Observer(['quote' => $quote]));
    }

    public function testRefusesAnOrderWithoutAPointForAMethodThatShowsTheWidget(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Select pickup point');
        $this->submit([]);
    }

    public function testPlacesAnOrderWithAPoint(): void
    {
        $this->submit(['mily_point_id' => 'BG-1']);
        $this->addToAssertionCount(1);
    }

    public function testPlacesAnOrderWhosePointIdIsZero(): void
    {
        $this->submit(['mily_point_id' => '0']);
        $this->addToAssertionCount(1);
    }

    public function testRequiresNoPointForAnotherShippingMethod(): void
    {
        $this->submit([], 'flatrate_flatrate');
        $this->addToAssertionCount(1);
    }

    public function testRequiresNoPointForAQuoteWithoutShipping(): void
    {
        $this->submit([], null);
        $this->addToAssertionCount(1);
    }

    public function testRequiresNoPointWhenTheWidgetIsOff(): void
    {
        $this->submit([], 'pickup_pickup', false);
        $this->addToAssertionCount(1);
    }
}
