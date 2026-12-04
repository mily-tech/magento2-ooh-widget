<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Controller\Session;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Session\SessionManagerInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Controller\Session\Create;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Api\Data\PointInterfaceFactory;
use Mily\OohWidget\Model\Consent;
use Mily\OohWidget\Model\OrderPoint;
use Mily\OohWidget\Model\Point;
use Mily\OohWidget\Model\SessionClient;
use Mily\OohWidget\Model\SessionException;
use Mily\OohWidget\Model\ShopperCart;
use Mily\OohWidget\Model\WidgetSession;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CreateTest extends TestCase
{
    /** @var Json&MockObject */
    private Json $result;

    /** @var Config&MockObject */
    private Config $config;

    /** @var SessionClient&MockObject */
    private SessionClient $client;

    /** @var RequestInterface&MockObject */
    private RequestInterface $request;

    /** @var Quote&MockObject */
    private Quote $quote;

    /** @var CheckoutSession&MockObject */
    private CheckoutSession $checkoutSession;

    /** @var JsonFactory&MockObject */
    private JsonFactory $jsonFactory;

    /** @var StoreManagerInterface&MockObject */
    private StoreManagerInterface $storeManager;

    /** @var Create */
    private Create $controller;

    /** @var SessionManagerInterface&MockObject */
    private SessionManagerInterface $session;

    /** @var array<string, string> */
    private array $headers = [];

    /** @var string[] the session and Mily calls, in order */
    private array $calls = [];

    protected function setUp(): void
    {
        $this->result = $this->createMock(Json::class);
        $this->result->method('setHeader')->willReturnCallback(function (string $name, string $value) {
            $this->headers[$name] = $value;
            return $this->result;
        });
        $this->jsonFactory = $this->createMock(JsonFactory::class);
        $this->jsonFactory->method('create')->willReturn($this->result);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(3);
        $store->method('getWebsiteId')->willReturn(2);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->storeManager->method('getStore')->willReturn($store);

        $this->config = $this->createMock(Config::class);
        $this->config->method('getWidgetLocale')->with(3)->willReturn('sr');
        $this->client = $this->createMock(SessionClient::class);
        $this->request = $this->createMock(RequestInterface::class);
        $this->quote = $this->createMock(Quote::class);
        $this->checkoutSession = $this->createMock(CheckoutSession::class);
        $this->checkoutSession->method('getQuote')->willReturn($this->quote);
        $this->session = $this->createMock(SessionManagerInterface::class);
        $this->session->method('writeClose')->willReturnCallback(function () {
            $this->calls[] = 'writeClose';
        });

        $this->controller = $this->createController();
    }

    private function createController(): Create
    {
        $pointFactory = $this->createStub(PointInterfaceFactory::class);
        $pointFactory->method('create')->willReturnCallback(
            static fn (array $arguments): Point => new Point($arguments['data'])
        );

        return new Create(
            $this->jsonFactory,
            $this->storeManager,
            $this->config,
            $this->client,
            $this->request,
            new Consent(),
            new ShopperCart($this->checkoutSession),
            $this->session,
            new OrderPoint($pointFactory)
        );
    }

    private function givenACart(): void
    {
        $this->quote->method('getId')->willReturn(7);
        $this->quote->method('getItemsCount')->willReturn(1);
    }

    public function testIsPostOnly(): void
    {
        $this->assertInstanceOf(HttpPostActionInterface::class, $this->controller);
    }

    public function testAnswersTheEmbedUrlUncached(): void
    {
        $this->givenACart();
        $this->config->method('isEnabled')->with(2)->willReturn(true);
        $this->client->expects($this->once())->method('create')->with('sr', 2, null, null)
            ->willReturn(new WidgetSession('https://w.example/#s=t'));
        $this->result->expects($this->once())->method('setData')->with(['embedUrl' => 'https://w.example/#s=t']);
        $this->result->expects($this->never())->method('setHttpResponseCode');

        $this->assertSame($this->result, $this->controller->execute());
        $this->assertSame('no-store', $this->headers['Cache-Control']);
    }

    public function testPassesThePointSavedOnTheCart(): void
    {
        $this->givenACart();
        $this->quote->method('getData')->willReturnMap([
            ['mily_point_id', null, 'Euro5  14'],
            ['mily_point_carrier', null, 'cityexpress'],
        ]);
        $this->config->method('isEnabled')->willReturn(true);
        $this->client->expects($this->once())->method('create')->with(
            'sr',
            2,
            null,
            $this->callback(
                static fn (?Point $point): bool => $point?->getId() === 'Euro5  14'
                    && $point->getCarrier() === 'cityexpress'
            )
        )->willReturn(new WidgetSession('https://w.example/#s=t'));

        $this->controller->execute();
    }

    public function testTellsTheCheckoutWhenMilyRefusesTheSavedPoint(): void
    {
        $this->givenACart();
        $this->config->method('isEnabled')->willReturn(true);
        $this->client->method('create')->willReturn(new WidgetSession('https://w.example/#s=t', true));
        $this->result->expects($this->once())->method('setData')
            ->with(['embedUrl' => 'https://w.example/#s=t', 'pointRefused' => true]);

        $this->controller->execute();
    }

    public function testReleasesTheShoppersSessionBeforeCallingMily(): void
    {
        // A locking session handler would hold the shopper's other checkout requests meanwhile.
        $this->givenACart();
        $this->config->method('isEnabled')->willReturn(true);
        $this->client->method('create')->willReturnCallback(function () {
            $this->calls[] = 'create';
            return new WidgetSession('https://w.example/#s=t');
        });

        $this->controller->execute();

        $this->assertSame(['writeClose', 'create'], $this->calls);
    }

    public function testKeepsTheSessionWhenThereIsNoCart(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->session->expects($this->never())->method('writeClose');

        $this->controller->execute();
    }

    public function testPassesTheNormalizedConsent(): void
    {
        $this->givenACart();
        $this->request->method('getParam')->with('milyAnalytics')->willReturn(' location,basic ');
        $this->config->method('isEnabled')->willReturn(true);
        $this->client->expects($this->once())->method('create')->with('sr', 2, 'basic,location')
            ->willReturn(new WidgetSession('https://w.example/#s=t'));

        $this->controller->execute();
    }

    public function testAnswers503WhenTheSessionFails(): void
    {
        $this->givenACart();
        $this->config->method('isEnabled')->willReturn(true);
        $this->client->method('create')->willThrowException(new SessionException('invalid_api_key'));
        $this->expectUnavailable();

        $this->controller->execute();
        $this->assertSame('no-store', $this->headers['Cache-Control']);
    }

    public function testAnswers503WhenDisabledAndCallsNothing(): void
    {
        $this->config->method('isEnabled')->willReturn(false);
        $this->client->expects($this->never())->method('create');
        $this->expectUnavailable();

        $this->controller->execute();
    }

    /**
     * @param int|null $quoteId
     * @param int $itemsCount
     */
    #[DataProvider('noCartProvider')]
    public function testAnswers503WithoutACartAndCallsNothing(?int $quoteId, int $itemsCount): void
    {
        $this->quote->method('getId')->willReturn($quoteId);
        $this->quote->method('getItemsCount')->willReturn($itemsCount);
        $this->config->method('isEnabled')->willReturn(true);
        $this->client->expects($this->never())->method('create');
        $this->expectUnavailable();

        $this->controller->execute();
    }

    /**
     * @return array<string, array{int|null, int}>
     */
    public static function noCartProvider(): array
    {
        return [
            'no quote' => [null, 0],
            'empty quote' => [7, 0],
        ];
    }

    public function testAnswers503WhenTheCartCannotBeLoaded(): void
    {
        $this->checkoutSession = $this->createMock(CheckoutSession::class);
        $this->checkoutSession->method('getQuote')->willThrowException(new NoSuchEntityException());
        $this->config->method('isEnabled')->willReturn(true);
        $this->client->expects($this->never())->method('create');
        $this->expectUnavailable();

        $this->createController()->execute();
    }

    private function expectUnavailable(): void
    {
        $this->result->expects($this->once())->method('setHttpResponseCode')->with(503);
        $this->result->expects($this->once())->method('setData')->with(['error' => 'unavailable']);
    }
}
