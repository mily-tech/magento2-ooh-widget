<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Controller\Point;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Controller\Point\Save;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\PointValidator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class SaveTest extends TestCase
{
    private const POINT = [
        'id' => 'BG-2',
        'carrier' => 'dexpress',
        'name' => 'Locker 2',
        'address' => '',
        'town' => 'Beograd',
        'town_id' => '',
        'kind' => 'parcel_locker',
        'pay_by_cash' => '0',
        'pay_by_card' => '1',
    ];

    /** @var Json&MockObject */
    private Json $result;

    /** @var Config&MockObject */
    private Config $config;

    /** @var RequestInterface&MockObject */
    private RequestInterface $request;

    /** @var Quote&MockObject */
    private Quote $quote;

    /** @var CheckoutSession&MockObject */
    private CheckoutSession $checkoutSession;

    /** @var CartRepositoryInterface&MockObject */
    private CartRepositoryInterface $cartRepository;

    /** @var array<string, string> */
    private array $headers = [];

    protected function setUp(): void
    {
        $this->result = $this->createMock(Json::class);
        $this->result->method('setHeader')->willReturnCallback(function (string $name, string $value) {
            $this->headers[$name] = $value;
            return $this->result;
        });

        $this->config = $this->createMock(Config::class);
        $this->config->method('getShippingMethods')->with(2)->willReturn(['flatrate_flatrate']);
        $this->request = $this->createMock(RequestInterface::class);
        $this->quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getItemsCount', 'getShippingAddress'])
            ->getMock();
        $this->checkoutSession = $this->createMock(CheckoutSession::class);
        $this->checkoutSession->method('getQuote')->willReturn($this->quote);
        $this->cartRepository = $this->createMock(CartRepositoryInterface::class);
    }

    private function controller(): Save
    {
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($this->result);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(2);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new Save(
            $jsonFactory,
            $storeManager,
            $this->config,
            $this->request,
            $this->checkoutSession,
            $this->cartRepository,
            new PointValidator()
        );
    }

    /**
     * @param string $shippingMethod the method saved on the quote
     * @param mixed $point
     */
    private function givenACheckout(string $shippingMethod = 'flatrate_flatrate', $point = self::POINT): void
    {
        $address = $this->createMock(Address::class);
        $address->method('getShippingMethod')->willReturn($shippingMethod);
        $this->quote->method('getId')->willReturn(7);
        $this->quote->method('getItemsCount')->willReturn(1);
        $this->quote->method('getShippingAddress')->willReturn($address);
        $this->config->method('isEnabled')->with(2)->willReturn(true);
        $this->request->method('getParam')->with('point')->willReturn($point);
    }

    public function testIsPostOnly(): void
    {
        $this->assertInstanceOf(HttpPostActionInterface::class, $this->controller());
    }

    public function testSavesThePointOnAQuoteWithAConfiguredMethod(): void
    {
        $this->givenACheckout();
        $this->quote->setData('mily_point_id', 'BG-1');
        $this->cartRepository->expects($this->once())->method('save')->with($this->quote);
        $this->result->expects($this->once())->method('setData')->with(['saved' => true]);
        $this->result->expects($this->never())->method('setHttpResponseCode');

        $this->assertSame($this->result, $this->controller()->execute());
        $this->assertSame('no-store', $this->headers['Cache-Control']);
        $this->assertSame('BG-2', $this->quote->getData('mily_point_id'));
        $this->assertSame('dexpress', $this->quote->getData('mily_point_carrier'));
        $this->assertNull($this->quote->getData('mily_point_address'));
        $this->assertNull($this->quote->getData('mily_point_town_id'));
        $this->assertSame('parcel_locker', $this->quote->getData('mily_point_kind'));
        $this->assertSame(0, $this->quote->getData('mily_point_pay_by_cash'));
        $this->assertSame(1, $this->quote->getData('mily_point_pay_by_card'));
    }

    public function testLeavesAQuoteWithAnotherMethodAlone(): void
    {
        $this->givenACheckout('freeshipping_freeshipping');
        $this->expectNotSaved();

        $this->controller()->execute();
        $this->assertNull($this->quote->getData('mily_point_id'));
    }

    public function testLeavesTheQuoteAloneWhenDisabled(): void
    {
        $this->config->method('isEnabled')->willReturn(false);
        $this->expectNotSaved();

        $this->controller()->execute();
    }

    public function testLeavesAnEmptyCartAlone(): void
    {
        $this->quote->method('getId')->willReturn(7);
        $this->quote->method('getItemsCount')->willReturn(0);
        $this->config->method('isEnabled')->willReturn(true);
        $this->expectNotSaved();

        $this->controller()->execute();
    }

    public function testAnswersNotSavedWhenTheCartCannotBeLoaded(): void
    {
        $this->checkoutSession = $this->createMock(CheckoutSession::class);
        $this->checkoutSession->method('getQuote')->willThrowException(new NoSuchEntityException());
        $this->config->method('isEnabled')->willReturn(true);
        $this->expectNotSaved();

        $this->controller()->execute();
    }

    public function testAnswers400ForAMalformedPointAndKeepsTheSavedOne(): void
    {
        $this->givenACheckout('flatrate_flatrate', ['id' => 'BG-2']);
        $this->quote->setData('mily_point_id', 'BG-1');
        $this->cartRepository->expects($this->never())->method('save');
        $this->result->expects($this->once())->method('setHttpResponseCode')->with(400);
        $this->result->expects($this->once())->method('setData')->with(['saved' => false]);

        $this->controller()->execute();
        $this->assertSame('BG-1', $this->quote->getData('mily_point_id'));
    }

    public function testAnswers400WithoutAPoint(): void
    {
        $this->givenACheckout('flatrate_flatrate', null);
        $this->cartRepository->expects($this->never())->method('save');
        $this->result->expects($this->once())->method('setHttpResponseCode')->with(400);

        $this->controller()->execute();
    }

    private function expectNotSaved(): void
    {
        $this->cartRepository->expects($this->never())->method('save');
        $this->result->expects($this->never())->method('setHttpResponseCode');
        $this->result->expects($this->once())->method('setData')->with(['saved' => false]);
    }
}
