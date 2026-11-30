<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model;

use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\WidgetCspCollector;
use PHPUnit\Framework\TestCase;

class WidgetCspCollectorTest extends TestCase
{
    public function testAddsTheWebsitesWidgetOriginToFrameSrc(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(2);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $config = $this->createMock(Config::class);
        $config->expects($this->once())->method('getWidgetOrigin')->with(2)
            ->willReturn('https://widget.example.com');
        $existing = new FetchPolicy('script-src', false, ['https://cdn.example.com']);

        $policies = (new WidgetCspCollector($config, $storeManager))->collect([$existing]);

        $this->assertCount(2, $policies);
        $this->assertSame($existing, $policies[0]);
        $this->assertInstanceOf(FetchPolicy::class, $policies[1]);
        $this->assertSame('frame-src', $policies[1]->getId());
        $this->assertSame(['https://widget.example.com'], $policies[1]->getHostSources());
        $this->assertFalse($policies[1]->isNoneAllowed());
    }
}
