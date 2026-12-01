<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model;

use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Model\CheckoutConfigProvider;
use Mily\OohWidget\Model\Config;
use PHPUnit\Framework\TestCase;

class CheckoutConfigProviderTest extends TestCase
{
    private function provider(bool $enabled): CheckoutConfigProvider
    {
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

        return new CheckoutConfigProvider($config, $storeManager, $url);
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
                ],
            ],
            $this->provider(true)->getConfig()
        );
    }

    public function testGivesOnlyTheSwitchWhenDisabled(): void
    {
        $this->assertSame(['milyOoh' => ['enabled' => false]], $this->provider(false)->getConfig());
    }
}
