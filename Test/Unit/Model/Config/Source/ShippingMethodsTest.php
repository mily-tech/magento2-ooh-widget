<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model\Config\Source;

use Magento\Framework\App\RequestInterface;
use Magento\Shipping\Model\Config as ShippingConfig;
use Magento\Store\Api\Data\GroupInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Model\Carrier\PickupPoint;
use Mily\OohWidget\Model\Config\Source\ShippingMethods;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ShippingMethodsTest extends TestCase
{
    /**
     * The options on a settings page opened with these request parameters.
     *
     * Website 2's default store is 5; the locker carrier is active only there.
     *
     * @param array<string, string> $params
     * @return array<int, array{value: string, label: string}>
     */
    private function options(array $params): array
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(static fn (string $name) => $params[$name] ?? null);

        $website = $this->createStub(WebsiteInterface::class);
        $website->method('getDefaultGroupId')->willReturn(4);
        $group = $this->createStub(GroupInterface::class);
        $group->method('getDefaultStoreId')->willReturn(5);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getWebsite')->with(2)->willReturn($website);
        $storeManager->method('getGroup')->with(4)->willReturn($group);

        $flatRate = $this->carrier('Flat Rate', ['flatrate' => 'Fixed']);
        $locker = $this->carrier('', ['locker' => 'Parcel locker']);
        $shippingConfig = $this->createStub(ShippingConfig::class);
        $shippingConfig->method('getActiveCarriers')->willReturnCallback(
            static fn ($store = null): array => $store === 5
                ? ['flatrate' => $flatRate, 'express' => $locker]
                : ['flatrate' => $flatRate]
        );

        return (new ShippingMethods($shippingConfig, $request, $storeManager))->toOptionArray();
    }

    /**
     * @param string $title
     * @param array<string, string> $methods
     */
    private function carrier(string $title, array $methods): PickupPoint
    {
        // Any carrier class: a stub cannot combine Magento's two carrier interfaces.
        $carrier = $this->createStub(PickupPoint::class);
        $carrier->method('getConfigData')->willReturn($title);
        $carrier->method('getAllowedMethods')->willReturn($methods);

        return $carrier;
    }

    public function testListsTheDefaultScopesActiveMethods(): void
    {
        $this->assertSame(
            [['value' => 'flatrate_flatrate', 'label' => 'Flat Rate: Fixed (flatrate_flatrate)']],
            $this->options([])
        );
    }

    public function testListsAMethodActiveOnlyOnTheWebsiteBeingEdited(): void
    {
        $this->assertSame(
            ['flatrate_flatrate', 'express_locker'],
            array_column($this->options(['website' => '2']), 'value')
        );
    }

    public function testListsTheMethodsOfTheStoreViewBeingEdited(): void
    {
        $this->assertSame(
            ['flatrate_flatrate', 'express_locker'],
            array_column($this->options(['store' => '5']), 'value')
        );
    }

    public function testNamesACarrierWithoutATitleByItsCode(): void
    {
        $this->assertSame(
            'express: Parcel locker (express_locker)',
            $this->options(['website' => '2'])[1]['label']
        );
    }
}
