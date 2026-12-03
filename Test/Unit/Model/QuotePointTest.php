<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Api\Data\StoreInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\Point;
use Mily\OohWidget\Model\PointValidator;
use Mily\OohWidget\Model\QuotePoint;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class QuotePointTest extends TestCase
{
    /** @var Quote the active quote 7, on website 2, with BG-1 saved */
    private Quote $quote;

    /**
     * @param string $shippingMethod the quote's method; `pickup_pickup` shows the widget
     * @param bool $enabled
     */
    private function quotePoint(string $shippingMethod = 'pickup_pickup', bool $enabled = true): QuotePoint
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(2);
        $address = $this->createStub(Address::class);
        $address->method('getShippingMethod')->willReturn($shippingMethod);
        $this->quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStore', 'getShippingAddress'])
            ->getMock();
        $this->quote->method('getStore')->willReturn($store);
        $this->quote->method('getShippingAddress')->willReturn($address);
        $this->quote->setData('mily_point_id', 'BG-1');

        $repository = $this->createMock(CartRepositoryInterface::class);
        $repository->method('getActive')->with(7)->willReturn($this->quote);
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->with(2)->willReturn($enabled);
        $config->method('getShippingMethods')->with(2)->willReturn(['pickup_pickup']);

        return new QuotePoint($repository, $config, new PointValidator());
    }

    public function testPutsThePointSentWithTheOrderOnTheQuote(): void
    {
        $this->quotePoint()->apply(7, new Point(['id' => 'BG-2', 'carrier' => 'dexpress', 'pay_by_card' => true]));

        $this->assertSame('BG-2', $this->quote->getData('mily_point_id'));
        $this->assertSame('dexpress', $this->quote->getData('mily_point_carrier'));
        $this->assertSame(1, $this->quote->getData('mily_point_pay_by_card'));
    }

    public function testKeepsTheQuotesPointWhenNoneIsSent(): void
    {
        $this->quotePoint()->apply(7, null);

        $this->assertSame('BG-1', $this->quote->getData('mily_point_id'));
    }

    public function testRequiresAPointForAMethodThatShowsTheWidget(): void
    {
        $quotePoint = $this->quotePoint();
        $this->quote->setData('mily_point_id', null);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Select pickup point');
        $quotePoint->apply(7, null);
    }

    public function testRequiresNoPointForAnotherShippingMethod(): void
    {
        $quotePoint = $this->quotePoint('flatrate_flatrate');
        $this->quote->setData('mily_point_id', null);

        $quotePoint->apply(7, null);

        $this->assertNull($this->quote->getData('mily_point_id'));
    }

    public function testRequiresNoPointWhenTheWidgetIsOff(): void
    {
        $quotePoint = $this->quotePoint('pickup_pickup', false);
        $this->quote->setData('mily_point_id', null);

        $quotePoint->apply(7, null);

        $this->assertNull($this->quote->getData('mily_point_id'));
    }

    public function testLeavesAQuoteWithAnotherShippingMethodAlone(): void
    {
        $this->quotePoint('flatrate_flatrate')->apply(7, new Point(['id' => 'BG-2', 'carrier' => 'dexpress']));

        $this->assertSame('BG-1', $this->quote->getData('mily_point_id'));
    }

    public function testLeavesTheQuoteAloneWhenTheWidgetIsOff(): void
    {
        $this->quotePoint('pickup_pickup', false)->apply(7, new Point(['id' => 'BG-2', 'carrier' => 'dexpress']));

        $this->assertSame('BG-1', $this->quote->getData('mily_point_id'));
    }

    public function testRefusesAMalformedPoint(): void
    {
        $quotePoint = $this->quotePoint();

        $this->expectException(LocalizedException::class);
        $quotePoint->apply(7, new Point(['id' => 'BG-2']));
    }
}
