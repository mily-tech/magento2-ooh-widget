<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Api\Data\StoreInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Observer\HideCashOnDelivery;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class HideCashOnDeliveryTest extends TestCase
{
    /**
     * @param array<string, mixed> $point the quote's point columns
     * @param string $method
     * @param bool $available what an earlier observer left
     * @param string[] $cashMethods
     * @return bool
     */
    private function isAvailable(
        array $point,
        string $method = 'cashondelivery',
        bool $available = true,
        array $cashMethods = ['cashondelivery']
    ): bool {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(2);
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStore'])
            ->getMock();
        $quote->method('getStore')->willReturn($store);
        $quote->addData($point);

        $methodInstance = $this->createStub(MethodInterface::class);
        $methodInstance->method('getCode')->willReturn($method);
        $config = $this->createStub(Config::class);
        $config->method('getCashPaymentMethods')->willReturn($cashMethods);
        $result = new DataObject(['is_available' => $available]);

        (new HideCashOnDelivery($config))->execute(
            new Observer(['result' => $result, 'method_instance' => $methodInstance, 'quote' => $quote])
        );

        return $result->getData('is_available');
    }

    public function testHidesACashMethodForAPointThatTakesNoCash(): void
    {
        $this->assertFalse($this->isAvailable(['mily_point_id' => 'BG-1', 'mily_point_pay_by_cash' => '0']));
    }

    /**
     * @param array<string, mixed> $point
     * @param string $method
     * @param string[] $cashMethods
     */
    #[DataProvider('keptProvider')]
    public function testKeepsTheMethod(array $point, string $method, array $cashMethods): void
    {
        $this->assertTrue($this->isAvailable($point, $method, true, $cashMethods));
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string[]}>
     */
    public static function keptProvider(): array
    {
        $noCash = ['mily_point_id' => 'BG-1', 'mily_point_pay_by_cash' => 0];

        return [
            'the point takes cash' => [
                ['mily_point_id' => 'BG-1', 'mily_point_pay_by_cash' => 1],
                'cashondelivery',
                ['cashondelivery'],
            ],
            'no point on the quote' => [[], 'cashondelivery', ['cashondelivery']],
            'another payment method' => [$noCash, 'checkmo', ['cashondelivery']],
            'the option is off' => [$noCash, 'cashondelivery', []],
        ];
    }

    public function testLeavesAMethodAnotherObserverHid(): void
    {
        $this->assertFalse(
            $this->isAvailable(['mily_point_id' => 'BG-1', 'mily_point_pay_by_cash' => 1], 'cashondelivery', false)
        );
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
