<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Controller\Adminhtml\Connection;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Mily\OohWidget\Controller\Adminhtml\Connection\Test;
use Mily\OohWidget\Model\SessionClient;
use Mily\OohWidget\Model\SessionException;
use Mily\OohWidget\Model\WidgetSession;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class TestTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $answer = [];

    private function controller(SessionClient $client, ?string $website): Test
    {
        $result = $this->createMock(Json::class);
        $result->method('setData')->willReturnCallback(function (array $data) use ($result) {
            $this->answer = $data;
            return $result;
        });
        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($result);
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn($website);
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);

        return new Test($context, $jsonFactory, $client);
    }

    public function testIsAnAdminPostActionGuardedByTheConfigAcl(): void
    {
        $this->assertTrue(is_subclass_of(Test::class, HttpPostActionInterface::class));
        $this->assertTrue(is_subclass_of(Test::class, Action::class));
        $this->assertSame('Mily_OohWidget::config', Test::ADMIN_RESOURCE);
    }

    public function testReportsAWorkingKeyForTheWebsite(): void
    {
        $client = $this->createMock(SessionClient::class);
        $client->expects($this->once())->method('create')->with('en', 2)->willReturn(new WidgetSession('https://w.example/#s=t'));

        $this->controller($client, '2')->execute();

        $this->assertTrue($this->answer['success']);
        $this->assertStringNotContainsString('#s=', json_encode($this->answer));
    }

    public function testUsesTheDefaultScopeWithoutAWebsite(): void
    {
        $client = $this->createMock(SessionClient::class);
        $client->expects($this->once())->method('create')->with('en', 0)->willReturn(new WidgetSession('https://w.example/'));

        $this->controller($client, null)->execute();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function failures(): array
    {
        return [
            'no key' => ['missing_api_key', 'No API key is saved'],
            'wrong key' => ['invalid_api_key', 'The API key is wrong or revoked'],
            'disabled' => ['client_disabled', 'switched off at Mily'],
            'network' => ['network_error', 'could not reach Mily'],
            'other' => ['internal_error', 'internal_error'],
        ];
    }

    #[DataProvider('failures')]
    public function testExplainsAFailure(string $code, string $text): void
    {
        $client = $this->createStub(SessionClient::class);
        $client->method('create')->willThrowException(new SessionException($code));

        $this->controller($client, '1')->execute();

        $this->assertFalse($this->answer['success']);
        $this->assertStringContainsString($text, (string)$this->answer['message']);
    }
}
