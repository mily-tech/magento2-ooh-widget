<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Controller\Point;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Serialize\Serializer\Json as SerializerJson;
use Mily\OohWidget\Model\ShopperCart;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Controller\Point\Save;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\PointValidator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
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
        'town_id' => null,
        'kind' => 'parcel_locker',
        'pay_by_cash' => false,
        'pay_by_card' => true,
    ];

    /** @var Json&MockObject */
    private Json $result;

    /** @var Config&MockObject */
    private Config $config;

    /** @var HttpRequest&MockObject */
    private HttpRequest $request;

    /** @var Quote&MockObject */
    private Quote $quote;

    /** @var CheckoutSession&MockObject */
    private CheckoutSession $checkoutSession;

    /** @var AdapterInterface&MockObject */
    private AdapterInterface $connection;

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
        $this->request = $this->createMock(HttpRequest::class);
        $this->quote = $this->createMock(Quote::class);
        $this->checkoutSession = $this->createMock(CheckoutSession::class);
        $this->checkoutSession->method('getQuote')->willReturn($this->quote);
        $this->connection = $this->createMock(AdapterInterface::class);
    }

    private function controller(): Save
    {
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($this->result);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(2);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $quoteResource = $this->createMock(QuoteResource::class);
        $quoteResource->method('getConnection')->willReturn($this->connection);
        $quoteResource->method('getMainTable')->willReturn('quote');

        return new Save(
            $jsonFactory,
            $storeManager,
            $this->config,
            $this->request,
            new SerializerJson(),
            new ShopperCart($this->checkoutSession),
            $quoteResource,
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
        $this->request->method('getContent')->willReturn(
            is_string($point) && str_starts_with($point, 'raw:') ? substr($point, 4) : json_encode(['point' => $point])
        );
    }

    public function testIsPostOnly(): void
    {
        $this->assertInstanceOf(HttpPostActionInterface::class, $this->controller());
    }

    public function testSavesOnlyThePointOnTheActiveQuote(): void
    {
        $this->givenACheckout();
        $this->connection->expects($this->once())->method('update')->with(
            'quote',
            [
                'mily_point_id' => 'BG-2',
                'mily_point_carrier' => 'dexpress',
                'mily_point_name' => 'Locker 2',
                'mily_point_address' => null,
                'mily_point_town' => 'Beograd',
                'mily_point_town_id' => null,
                'mily_point_kind' => 'parcel_locker',
                'mily_point_pay_by_cash' => 0,
                'mily_point_pay_by_card' => 1,
            ],
            ['entity_id = ?' => 7, 'is_active = ?' => 1]
        );
        $this->quote->expects($this->never())->method('save');
        $this->result->expects($this->once())->method('setData')->with(['saved' => true]);
        $this->result->expects($this->never())->method('setHttpResponseCode');

        $this->assertSame($this->result, $this->controller()->execute());
        $this->assertSame('no-store', $this->headers['Cache-Control']);
    }

    /**
     * The two-step checkout saves the method on "Next": a reload before that still has the point.
     */
    #[DataProvider('unsavedMethodProvider')]
    public function testSavesThePointBeforeTheCheckoutSavesTheMethod(string $shippingMethod): void
    {
        $this->givenACheckout($shippingMethod);
        $this->connection->expects($this->once())->method('update');
        $this->result->expects($this->once())->method('setData')->with(['saved' => true]);

        $this->controller()->execute();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsavedMethodProvider(): array
    {
        return [
            'no method yet' => [''],
            'another method' => ['freeshipping_freeshipping'],
        ];
    }

    public function testClearsTheSavedPointTheWidgetFoundGone(): void
    {
        $this->givenACheckout('flatrate_flatrate', 'raw:{"clear":true}');
        $this->connection->expects($this->once())->method('update')->with(
            'quote',
            (new PointValidator())->emptyColumns(),
            ['entity_id = ?' => 7, 'is_active = ?' => 1]
        );
        $this->result->expects($this->once())->method('setData')->with(['saved' => false]);
        $this->result->expects($this->never())->method('setHttpResponseCode');

        $this->controller()->execute();
    }

    #[DataProvider('noCartProvider')]
    public function testClearsNothingWithoutACart(bool $enabled, int $itemsCount): void
    {
        $this->quote->method('getId')->willReturn(7);
        $this->quote->method('getItemsCount')->willReturn($itemsCount);
        $this->config->method('isEnabled')->willReturn($enabled);
        $this->request->method('getContent')->willReturn('{"clear":true}');
        $this->expectNotSaved();

        $this->controller()->execute();
    }

    /**
     * @return array<string, array{bool, int}>
     */
    public static function noCartProvider(): array
    {
        return [
            'module off' => [false, 1],
            'empty cart' => [true, 0],
        ];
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

    /**
     * @param mixed $point
     */
    #[DataProvider('malformedPointProvider')]
    public function testAnswers400ForAMalformedPointAndKeepsTheSavedOne($point): void
    {
        $this->givenACheckout('flatrate_flatrate', $point);
        $this->connection->expects($this->never())->method('update');
        $this->result->expects($this->once())->method('setHttpResponseCode')->with(400);
        $this->result->expects($this->once())->method('setData')->with(['saved' => false]);

        $this->controller()->execute();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function malformedPointProvider(): array
    {
        return [
            'no point' => [null],
            'not fields' => ['BG-2'],
            'no carrier' => [['id' => 'BG-2']],
            'a field that is not text' => [['id' => ['BG-2'], 'carrier' => 'dexpress']],
            'a body that is not JSON' => ['raw:point[id]=BG-2'],
            'an empty body' => ['raw:'],
            'a clear that is not true' => ['raw:{"clear":"true"}'],
        ];
    }

    private function expectNotSaved(): void
    {
        $this->connection->expects($this->never())->method('update');
        $this->result->expects($this->never())->method('setHttpResponseCode');
        $this->result->expects($this->once())->method('setData')->with(['saved' => false]);
    }
}
