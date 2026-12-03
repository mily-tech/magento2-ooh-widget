<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Plugin;

use Magento\Checkout\Api\Data\ShippingInformationInterface;
use Magento\Checkout\Model\ShippingInformationManagement;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Api\Data\StoreInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\Point;
use Mily\OohWidget\Model\PointValidator;
use Mily\OohWidget\Plugin\ShippingInformationManagementPlugin;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ShippingInformationManagementPluginTest extends TestCase
{
    /** @var Quote */
    private Quote $quote;

    protected function setUp(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(1);
        $this->quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStore'])
            ->getMock();
        $this->quote->method('getStore')->willReturn($store);
    }

    private function plugin(bool $enabled = true): ShippingInformationManagementPlugin
    {
        $repository = $this->createStub(CartRepositoryInterface::class);
        $repository->method('getActive')->willReturn($this->quote);
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $config->method('getShippingMethods')->willReturn(['flatrate_flatrate']);

        return new ShippingInformationManagementPlugin($repository, $config, new PointValidator());
    }

    private function information(string $carrier, string $method, ?Point $point): ShippingInformationInterface
    {
        // The unit test framework generates extension interfaces without this module's attributes.
        $extension = new class ($point) {
            public function __construct(private readonly ?Point $point)
            {
            }

            public function getMilyOohPoint(): ?Point
            {
                return $this->point;
            }
        };

        $information = $this->createStub(ShippingInformationInterface::class);
        $information->method('getShippingCarrierCode')->willReturn($carrier);
        $information->method('getShippingMethodCode')->willReturn($method);
        $information->method('getExtensionAttributes')->willReturn($extension);

        return $information;
    }

    private function save(ShippingInformationInterface $information, bool $enabled = true): void
    {
        $this->plugin($enabled)->beforeSaveAddressInformation(
            $this->createStub(ShippingInformationManagement::class),
            7,
            $information
        );
    }

    public function testSavesThePointForAConfiguredMethod(): void
    {
        $this->save($this->information('flatrate', 'flatrate', new Point(['id' => 'BG-1', 'carrier' => 'dexpress'])));

        $this->assertSame('BG-1', $this->quote->getData('mily_point_id'));
        $this->assertSame('dexpress', $this->quote->getData('mily_point_carrier'));
    }

    public function testSavesAConfiguredMethodWithoutAPointAndKeepsTheQuotesPoint(): void
    {
        // A one step checkout saves the shipping information before the shopper picks a point; the
        // order requires one (QuotePoint).
        $this->quote->setData('mily_point_id', 'BG-1');
        $this->save($this->information('flatrate', 'flatrate', null));

        $this->assertSame('BG-1', $this->quote->getData('mily_point_id'));
    }

    public function testRefusesAMalformedPoint(): void
    {
        $this->expectException(LocalizedException::class);
        $this->save($this->information('flatrate', 'flatrate', new Point(['id' => 'BG-1'])));
    }

    public function testClearsThePointForAnyOtherMethod(): void
    {
        $this->quote->setData('mily_point_id', 'BG-1');
        $this->save($this->information('freeshipping', 'freeshipping', new Point(['id' => 'BG-2', 'carrier' => 'x'])));

        $this->assertNull($this->quote->getData('mily_point_id'));
    }

    public function testClearsThePointWhenTheWidgetIsOff(): void
    {
        $this->quote->setData('mily_point_id', 'BG-1');
        $this->save($this->information('flatrate', 'flatrate', null), false);

        $this->assertNull($this->quote->getData('mily_point_id'));
    }
}
