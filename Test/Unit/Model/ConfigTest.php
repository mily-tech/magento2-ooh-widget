<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\LocaleMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    /**
     * @param array<string, string|null> $values
     */
    private function config(array $values): Config
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => $values[$path] ?? null
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => (bool)($values[$path] ?? false)
        );

        return new Config($scopeConfig, new LocaleMapper());
    }

    public function testCashPaymentMethodsNeedTheWidgetAndTheOptionOn(): void
    {
        $on = [
            Config::XML_ENABLED => '1',
            Config::XML_HIDE_CASH_ON_DELIVERY => '1',
            Config::XML_CASH_PAYMENT_METHODS => 'cashondelivery, custom_cod',
        ];

        $this->assertSame(['cashondelivery', 'custom_cod'], $this->config($on)->getCashPaymentMethods());
        $this->assertSame([], $this->config([Config::XML_ENABLED => '0'] + $on)->getCashPaymentMethods());
        $this->assertSame(
            [],
            $this->config([Config::XML_HIDE_CASH_ON_DELIVERY => '0'] + $on)->getCashPaymentMethods()
        );
    }

    public function testTheWidgetShowsInTheCheckoutUnlessTheShopPicksAWindow(): void
    {
        $this->assertSame('window', $this->config([Config::XML_DESKTOP_DISPLAY => 'window'])->getDesktopDisplay());
        $this->assertSame('inline', $this->config([Config::XML_DESKTOP_DISPLAY => 'inline'])->getDesktopDisplay());
        $this->assertSame('inline', $this->config([Config::XML_DESKTOP_DISPLAY => 'popup'])->getDesktopDisplay());
        $this->assertSame('inline', $this->config([])->getDesktopDisplay());
    }

    public function testReturnsTheKeyMagentoAlreadyDecrypted(): void
    {
        $this->assertSame('sk_test_abc', $this->config([Config::XML_API_KEY => ' sk_test_abc '])->getApiKey());
        $this->assertSame('', $this->config([])->getApiKey());
    }

    public function testApiUrlDropsTheTrailingSlashAndFallsBackToProduction(): void
    {
        $this->assertSame(
            'https://api.example.com',
            $this->config([Config::XML_API_URL => 'https://api.example.com/'])->getApiUrl()
        );
        $this->assertSame('https://api.app.milytech.com', $this->config([])->getApiUrl());
    }

    /**
     * @param string|null $value
     * @param string $origin
     */
    #[DataProvider('widgetOriginProvider')]
    public function testWidgetOriginIsAnHttpsOriginOrProduction(?string $value, string $origin): void
    {
        $this->assertSame($origin, $this->config([Config::XML_WIDGET_URL => $value])->getWidgetOrigin());
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    public static function widgetOriginProvider(): array
    {
        return [
            'unset' => [null, 'https://ooh-widget.milytech.com'],
            'host' => ['https://widget.example.com', 'https://widget.example.com'],
            'path and slash dropped' => [' https://widget.example.com/x/ ', 'https://widget.example.com'],
            'port kept' => ['https://widget.example.com:8443', 'https://widget.example.com:8443'],
            'http' => ['http://widget.example.com', 'https://ooh-widget.milytech.com'],
            'wildcard' => ['https://*.example.com', 'https://ooh-widget.milytech.com'],
            'not a URL' => ['widget.example.com', 'https://ooh-widget.milytech.com'],
            'source list' => ['https://a.example.com https://b.example.com', 'https://ooh-widget.milytech.com'],
        ];
    }

    public function testSplitsShippingMethods(): void
    {
        $config = $this->config([Config::XML_SHIPPING_METHODS => 'flatrate_flatrate, tablerate_bestway,']);

        $this->assertSame(['flatrate_flatrate', 'tablerate_bestway'], $config->getShippingMethods());
        $this->assertSame([], $this->config([])->getShippingMethods());
    }

    public function testTheModulesOwnShippingMethodShowsTheWidgetWhenItIsOn(): void
    {
        $this->assertSame(
            ['flatrate_flatrate', 'milyooh_pickup'],
            $this->config([
                Config::XML_SHIPPING_METHODS => 'flatrate_flatrate,milyooh_pickup',
                Config::XML_OWN_METHOD_ACTIVE => '1',
            ])->getShippingMethods()
        );
        $this->assertSame(
            ['milyooh_pickup'],
            $this->config([Config::XML_OWN_METHOD_ACTIVE => '1'])->getShippingMethods()
        );
    }

    public function testWidgetLocaleIsFixedOrFromTheStoreLocale(): void
    {
        $this->assertSame('en', $this->config([
            Config::XML_LANGUAGE => 'en',
            'general/locale/code' => 'sr_Latn_RS',
        ])->getWidgetLocale());
        $this->assertSame('sr', $this->config([
            Config::XML_LANGUAGE => 'store',
            'general/locale/code' => 'sr_Latn_RS',
        ])->getWidgetLocale());
    }

    public function testHeightsAcceptOnlyPlainLengths(): void
    {
        $this->assertSame('700px', $this->config([Config::XML_HEIGHT_DESKTOP => '700px'])->getHeightDesktop());
        $this->assertSame(
            '600px',
            $this->config([Config::XML_HEIGHT_DESKTOP => '1px; color: red'])->getHeightDesktop()
        );
        $this->assertSame('90%', $this->config([Config::XML_HEIGHT_MOBILE => '90%'])->getHeightMobile());
        $this->assertSame('85vh', $this->config([])->getHeightMobile());
    }
}
