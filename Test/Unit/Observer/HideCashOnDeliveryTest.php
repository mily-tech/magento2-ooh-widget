<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Api\Data\StoreInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Observer\HideCashOnDelivery;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class HideCashOnDeliveryTest extends TestCase
{
    private const NO_PAYMENT = [
        'mily_point_id' => 'BG-1',
        'mily_point_pay_by_cash' => '0',
        'mily_point_pay_by_card' => '0',
    ];

    /**
     * Whether the method is available after the observer, on website 2 with `pickup_pickup` showing
     * the widget.
     *
     * @param array<string, mixed> $quoteData the quote's point columns and flags
     * @param string $method
     * @param string[] $cashMethods
     * @param string $shippingMethod
     * @param bool $available what an earlier observer left
     * @return bool
     */
    private function isAvailable(
        array $quoteData,
        string $method = 'cashondelivery',
        array $cashMethods = ['cashondelivery'],
        string $shippingMethod = 'pickup_pickup',
        bool $available = true
    ): bool {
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

        $methodInstance = $this->createStub(MethodInterface::class);
        $methodInstance->method('getCode')->willReturn($method);
        $config = $this->createMock(Config::class);
        $config->method('getCashPaymentMethods')->with(2)->willReturn($cashMethods);
        $config->method('getShippingMethods')->with(2)->willReturn(['pickup_pickup']);
        $result = new DataObject(['is_available' => $available]);

        (new HideCashOnDelivery($config))->execute(
            new Observer(['result' => $result, 'method_instance' => $methodInstance, 'quote' => $quote])
        );

        return $result->getData('is_available');
    }

    public function testHidesTheMethodForAPointThatTakesNeitherCashNorCard(): void
    {
        $this->assertFalse($this->isAvailable(self::NO_PAYMENT));
    }

    /**
     * @param array<string, mixed> $quoteData
     * @param string $method
     * @param string[] $cashMethods
     * @param string $shippingMethod
     */
    #[DataProvider('keptProvider')]
    public function testKeepsTheMethod(
        array $quoteData,
        string $method = 'cashondelivery',
        array $cashMethods = ['cashondelivery'],
        string $shippingMethod = 'pickup_pickup'
    ): void {
        $this->assertTrue($this->isAvailable($quoteData, $method, $cashMethods, $shippingMethod));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function keptProvider(): array
    {
        return [
            'the point takes cash' => [['mily_point_pay_by_cash' => 1] + self::NO_PAYMENT],
            'the point takes card only' => [['mily_point_pay_by_card' => '1'] + self::NO_PAYMENT],
            'no point on the quote' => [[]],
            'another payment method' => [self::NO_PAYMENT, 'checkmo'],
            'the option is off' => [self::NO_PAYMENT, 'cashondelivery', []],
            'a point left from another shipping method' => [
                self::NO_PAYMENT,
                'cashondelivery',
                ['cashondelivery'],
                'flatrate_flatrate',
            ],
            'a multi-address checkout' => [self::NO_PAYMENT + ['is_multi_shipping' => 1]],
        ];
    }

    public function testLeavesAMethodAnotherObserverHid(): void
    {
        $this->assertFalse($this->isAvailable(
            ['mily_point_id' => 'BG-1', 'mily_point_pay_by_cash' => 1],
            'cashondelivery',
            ['cashondelivery'],
            'pickup_pickup',
            false
        ));
    }

    public function testIgnoresACheckWithoutAQuote(): void
    {
        $result = new DataObject(['is_available' => true]);

        (new HideCashOnDelivery($this->createStub(Config::class)))->execute(
            new Observer(['result' => $result, 'method_instance' => null, 'quote' => null])
        );

        $this->assertTrue($result->getData('is_available'));
    }
}
