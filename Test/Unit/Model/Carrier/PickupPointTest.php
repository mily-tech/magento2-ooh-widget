<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model\Carrier;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\DataObject;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Quote\Model\Quote\Address\RateResult\Method;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Shipping\Model\Rate\Result;
use Magento\Shipping\Model\Rate\ResultFactory;
use Mily\OohWidget\Model\Carrier\PickupPoint;
use Mily\OohWidget\Model\Config;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class PickupPointTest extends TestCase
{
    private const SETTINGS = [
        'active' => '1',
        'title' => 'Pickup point',
        'name' => 'Parcel locker',
        'price' => '250',
    ];

    /** @var Method|null the rate the carrier offered */
    private ?Method $rate = null;

    /**
     * @param array<string, string|null> $settings `carriers/milyooh/*`
     * @param bool $widgetEnabled
     */
    private function carrier(
        array $settings = self::SETTINGS,
        bool $widgetEnabled = true,
        string $area = 'frontend'
    ): PickupPoint {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => $settings[str_replace('carriers/milyooh/', '', $path)] ?? null
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => (bool)($settings[str_replace('carriers/milyooh/', '', $path)] ?? false)
        );

        $priceCurrency = $this->createStub(PriceCurrencyInterface::class);
        $priceCurrency->method('round')->willReturnArgument(0);
        $methodFactory = $this->createStub(MethodFactory::class);
        $methodFactory->method('create')->willReturn(new Method($priceCurrency));

        $result = $this->createStub(Result::class);
        $result->method('append')->willReturnCallback(function (Method $rate) use ($result) {
            $this->rate = $rate;
            return $result;
        });
        $resultFactory = $this->createStub(ResultFactory::class);
        $resultFactory->method('create')->willReturn($result);

        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->with(2)->willReturn($widgetEnabled);
        $appState = $this->createStub(State::class);
        $appState->method('getAreaCode')->willReturn($area);

        return new PickupPoint(
            $scopeConfig,
            $this->createStub(ErrorFactory::class),
            $this->createStub(LoggerInterface::class),
            $resultFactory,
            $methodFactory,
            $config,
            $appState
        );
    }

    /**
     * A rate request from website 2.
     *
     * @param array<string, mixed> $data
     * @return RateRequest
     */
    private function request(array $data = []): RateRequest
    {
        return new RateRequest($data + ['website_id' => 2]);
    }

    public function testOffersTheMethodAtItsPrice(): void
    {
        $this->assertInstanceOf(Result::class, $this->carrier()->collectRates($this->request()));

        $this->assertSame('milyooh', $this->rate->getData('carrier'));
        $this->assertSame('Pickup point', $this->rate->getData('carrier_title'));
        $this->assertSame('pickup', $this->rate->getData('method'));
        $this->assertSame('Parcel locker', $this->rate->getData('method_title'));
        $this->assertSame(250.0, $this->rate->getData('price'));
    }

    public function testOffersNothingWhenItIsOff(): void
    {
        $this->assertFalse($this->carrier(['active' => '0'] + self::SETTINGS)->collectRates($this->request()));
    }

    public function testOffersNothingWhenTheWidgetIsOff(): void
    {
        $this->assertFalse($this->carrier(self::SETTINGS, false)->collectRates($this->request()));
    }

    public function testOffersNothingForAnAdminOrder(): void
    {
        $this->assertFalse($this->carrier(self::SETTINGS, true, 'adminhtml')->collectRates($this->request()));
    }

    public function testOffersNothingOnAMultiAddressCheckout(): void
    {
        $item = new DataObject(['quote' => new DataObject(['is_multi_shipping' => 1])]);

        $this->assertFalse($this->carrier()->collectRates($this->request(['all_items' => [$item]])));
    }

    public function testOffersTheMethodForACartOnTheSingleAddressCheckout(): void
    {
        $item = new DataObject(['quote' => new DataObject(['is_multi_shipping' => 0])]);

        $this->assertInstanceOf(
            Result::class,
            $this->carrier()->collectRates($this->request(['all_items' => [$item]]))
        );
    }

    /**
     * @param string|null $freeFrom
     * @param array<string, mixed> $request
     * @param float $price
     */
    #[DataProvider('priceProvider')]
    public function testIsFreeFromTheOrderAmountOrByACartRule(?string $freeFrom, array $request, float $price): void
    {
        $this->carrier(['free_shipping_subtotal' => $freeFrom] + self::SETTINGS)
            ->collectRates($this->request($request));

        $this->assertSame($price, $this->rate->getData('price'));
    }

    /**
     * @return array<string, array{string|null, array<string, mixed>, float}>
     */
    public static function priceProvider(): array
    {
        return [
            'at the amount' => ['3000', ['base_subtotal_with_discount_incl_tax' => 3000], 0.0],
            'below the amount' => ['3000', ['base_subtotal_with_discount_incl_tax' => 2999.99], 250.0],
            'no amount set' => [null, ['base_subtotal_with_discount_incl_tax' => 99999], 250.0],
            'empty amount' => [' ', ['base_subtotal_with_discount_incl_tax' => 99999], 250.0],
            'without the tax subtotal' => ['3000', ['package_value_with_discount' => 3500], 0.0],
            'a cart rule' => [null, ['free_shipping' => true], 0.0],
        ];
    }

    public function testNamesItsMethod(): void
    {
        $this->assertSame(['pickup' => 'Parcel locker'], $this->carrier()->getAllowedMethods());
    }
}
