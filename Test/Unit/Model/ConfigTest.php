<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\LocaleMapper;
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

        return new Config($scopeConfig, new LocaleMapper());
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

    public function testSplitsShippingMethods(): void
    {
        $config = $this->config([Config::XML_SHIPPING_METHODS => 'flatrate_flatrate, tablerate_bestway,']);

        $this->assertSame(['flatrate_flatrate', 'tablerate_bestway'], $config->getShippingMethods());
        $this->assertSame([], $this->config([])->getShippingMethods());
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
