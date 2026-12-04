<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model;

use Magento\Checkout\Model\Session;
use Magento\Framework\DataObject;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Api\Data\PointInterfaceFactory;
use Mily\OohWidget\Model\CheckoutConfigProvider;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\OrderPoint;
use Mily\OohWidget\Model\Point;
use PHPUnit\Framework\TestCase;

class CheckoutConfigProviderTest extends TestCase
{
    /**
     * @param bool $enabled
     * @param array<string, mixed> $quoteData the quote's columns
     * @param Session|null $checkoutSession
     */
    private function provider(
        bool $enabled,
        array $quoteData = [],
        ?Session $checkoutSession = null
    ): CheckoutConfigProvider {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(2);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $config->method('getShippingMethods')->willReturn(['flatrate_flatrate']);
        $config->method('getDesktopDisplay')->willReturn('window');
        $config->method('getHeightDesktop')->willReturn('600px');
        $config->method('getHeightMobile')->willReturn('85vh');
        $config->method('getCashPaymentMethods')->willReturn(['cashondelivery']);

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route): string => 'https://shop.example/' . $route . '/'
        );

        if ($checkoutSession === null) {
            $checkoutSession = $this->createStub(Session::class);
            $checkoutSession->method('getQuote')->willReturn(new DataObject($quoteData));
        }

        $pointFactory = $this->createStub(PointInterfaceFactory::class);
        $pointFactory->method('create')->willReturnCallback(
            static fn (array $arguments): Point => new Point($arguments['data'])
        );

        return new CheckoutConfigProvider(
            $config,
            $storeManager,
            $url,
            $checkoutSession,
            new OrderPoint($pointFactory)
        );
    }

    public function testGivesTheCheckoutWhatTheWidgetNeeds(): void
    {
        $this->assertSame(
            [
                'milyOoh' => [
                    'enabled' => true,
                    'shippingMethods' => ['flatrate_flatrate'],
                    'display' => 'window',
                    'heightDesktop' => '600px',
                    'heightMobile' => '85vh',
                    'sessionUrl' => 'https://shop.example/mily_ooh/session/create/',
                    'pointUrl' => 'https://shop.example/mily_ooh/point/save/',
                    'hidesCashOnDelivery' => true,
                    'point' => null,
                ],
            ],
            $this->provider(true)->getConfig()
        );
    }

    public function testGivesThePointSavedOnTheQuote(): void
    {
        $config = $this->provider(true, [
            'mily_point_id' => 'Prodavnica NALETOVE BOJE',
            'mily_point_carrier' => 'cityexpress',
            'mily_point_name' => 'NALETOVE BOJE Prodavnica',
            'mily_point_address' => 'Ulica 7. JULA bb',
            'mily_point_town' => 'ALEKSINAC',
            'mily_point_town_id' => null,
            'mily_point_kind' => 'parcel_shop',
            'mily_point_pay_by_cash' => '1',
            'mily_point_pay_by_card' => '0',
        ])->getConfig();

        $this->assertSame(
            [
                'id' => 'Prodavnica NALETOVE BOJE',
                'carrier' => 'cityexpress',
                'name' => 'NALETOVE BOJE Prodavnica',
                'address' => 'Ulica 7. JULA bb',
                'town' => 'ALEKSINAC',
                'townId' => null,
                'kind' => 'parcel_shop',
                'payByCash' => true,
                'payByCard' => false,
            ],
            $config['milyOoh']['point']
        );
    }

    public function testGivesOnlyTheSwitchWhenDisabledAndLoadsNoQuote(): void
    {
        $checkoutSession = $this->createMock(Session::class);
        $checkoutSession->expects($this->never())->method('getQuote');

        $this->assertSame(
            ['milyOoh' => ['enabled' => false]],
            $this->provider(false, [], $checkoutSession)->getConfig()
        );
    }
}
