<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Observer;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\LocaleMapper;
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
     * @param string|null $rule the shop's cash on delivery rule
     * @return bool
     */
    private function isAvailable(
        array $quoteData,
        string $method = 'cashondelivery',
        array $cashMethods = ['cashondelivery'],
        string $shippingMethod = 'pickup_pickup',
        bool $available = true,
        ?string $rule = null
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
        $settings = [
            Config::XML_ENABLED => '1',
            Config::XML_SHIPPING_METHODS => 'pickup_pickup',
            Config::XML_HIDE_CASH_ON_DELIVERY => $cashMethods === [] ? '0' : '1',
            Config::XML_CASH_PAYMENT_METHODS => implode(',', $cashMethods),
            Config::XML_CASH_ON_DELIVERY_RULE => $rule,
        ];
        // The settings exist for website 2 only, so a read at another scope finds nothing.
        $read = static fn (string $path, string $scope, $id): ?string =>
            $scope === ScopeInterface::SCOPE_WEBSITE && $id === 2 ? ($settings[$path] ?? null) : null;
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback($read);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scope, $id): bool => (bool)$read($path, $scope, $id)
        );
        $config = new Config($scopeConfig, new LocaleMapper());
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

    public function testTheNoCashRuleHidesItForAPointThatTakesCardOnly(): void
    {
        $cardOnly = ['mily_point_pay_by_card' => '1'] + self::NO_PAYMENT;
        $cash = ['mily_point_pay_by_cash' => '1'] + self::NO_PAYMENT;
        $both = ['mily_point_pay_by_card' => '1'] + $cash;
        $with = fn (array $point, ?string $rule): bool => $this->isAvailable(
            $point,
            'cashondelivery',
            ['cashondelivery'],
            'pickup_pickup',
            true,
            $rule
        );

        $this->assertFalse($with($cardOnly, 'no_cash'));
        $this->assertFalse($with(self::NO_PAYMENT, 'no_cash'));
        $this->assertTrue($with($cash, 'no_cash'));
        $this->assertTrue($with($both, 'no_cash'));
        $this->assertTrue($with($cardOnly, 'neither'));
        $this->assertTrue($with($cardOnly, 'something else'), 'an unknown rule is the default');
        $this->assertTrue($with($cardOnly, null), 'a shop that never saved the rule keeps the default');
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
