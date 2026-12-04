<?php
declare(strict_types=1);

namespace Mily\OohWidget\Test\Unit\Model;

use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\Point;
use Mily\OohWidget\Model\SessionClient;
use Mily\OohWidget\Model\SessionException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class SessionClientTest extends TestCase
{
    private const API_KEY = 'sk_test_secret';
    private const EMBED_URL = 'https://ooh-widget.milytech.com/?client=shop&locale=sr#s=token';

    /** @var Curl&MockObject */
    private Curl $curl;

    /** @var Config&MockObject */
    private Config $config;

    /** @var LoggerInterface&MockObject */
    private LoggerInterface $logger;

    /** @var SessionClient */
    private SessionClient $client;

    protected function setUp(): void
    {
        $this->curl = $this->createMock(Curl::class);
        $curlFactory = $this->createMock(CurlFactory::class);
        $curlFactory->method('create')->willReturn($this->curl);

        $this->config = $this->createMock(Config::class);
        $this->config->method('getApiKey')->willReturn(self::API_KEY);
        $this->config->method('getApiUrl')->willReturn('https://api.app.milytech.com');

        $this->logger = $this->createMock(LoggerInterface::class);

        $this->client = new SessionClient($curlFactory, $this->config, new Json(), $this->logger);
    }

    public function testReturnsTheEmbedUrl(): void
    {
        $this->curl->expects($this->once())->method('setTimeout')->with(10);
        $headers = [];
        $this->curl->method('addHeader')->willReturnCallback(
            function (string $name, string $value) use (&$headers): void {
                $headers[$name] = $value;
            }
        );
        $this->curl->expects($this->once())->method('post')->with(
            'https://api.app.milytech.com/ooh-widget/v1/sessions',
            '{"locale":"sr"}'
        );
        $this->respond(200, ['embedUrl' => self::EMBED_URL, 'expiresAt' => '2026-11-19T14:00:00Z']);

        $session = $this->client->create('sr');
        $this->assertSame(self::EMBED_URL, $session->getEmbedUrl());
        $this->assertFalse($session->isPointRefused());
        $this->assertSame('Bearer ' . self::API_KEY, $headers['Authorization']);
        $this->assertSame('application/json', $headers['Content-Type']);
    }

    /**
     * @return array<string, array{int, array<string, string>|string, string}>
     */
    public static function failures(): array
    {
        return [
            'invalid request' => [400, ['error' => 'invalid_request', 'message' => 'x'], 'invalid_request'],
            'invalid key' => [401, ['error' => 'invalid_api_key', 'message' => 'x'], 'invalid_api_key'],
            'client disabled' => [403, ['error' => 'client_disabled', 'message' => 'x'], 'client_disabled'],
            'rate limited' => [429, ['message' => 'Too Many Requests'], 'http_error'],
            'server error' => [500, ['error' => 'internal_error', 'message' => 'x'], 'internal_error'],
            'not json' => [502, '<html>Bad gateway</html>', 'http_error'],
            'odd error code' => [400, ['error' => 'Bearer sk_live_leak'], 'http_error'],
            'no embed url' => [200, ['expiresAt' => '2026-11-19T14:00:00Z'], 'invalid_response'],
            'not https' => [200, ['embedUrl' => 'http://example.com/'], 'invalid_response'],
        ];
    }

    /**
     * @param array<string, string>|string $body
     */
    #[DataProvider('failures')]
    public function testFailsWithTheErrorCode(int $status, array|string $body, string $code): void
    {
        $this->respond($status, $body);
        $this->expectLogWithout($code);

        try {
            $this->client->create('sr');
            $this->fail('Expected a SessionException');
        } catch (SessionException $e) {
            $this->assertSame($code, $e->getErrorCode());
        }
    }

    public function testSendsTheShoppersConsent(): void
    {
        $this->curl->expects($this->once())->method('post')->with(
            $this->anything(),
            '{"locale":"sr","milyAnalytics":"basic,location"}'
        );
        $this->respond(200, ['embedUrl' => self::EMBED_URL]);

        $this->client->create('sr', null, 'basic,location');
    }

    public function testSendsThePointTheShopperPickedBefore(): void
    {
        $this->curl->expects($this->once())->method('post')->with(
            $this->anything(),
            '{"locale":"sr","selectedPointId":"Euro5  14","selectedCarrier":"cityexpress"}'
        );
        $this->respond(200, ['embedUrl' => self::EMBED_URL]);

        $this->client->create('sr', null, null, $this->point());
    }

    public function testAsksAgainWithoutThePointWhenMilyRefusesTheRequest(): void
    {
        $sent = [];
        $this->curl->method('post')->willReturnCallback(function (string $url, string $body) use (&$sent): void {
            $sent[] = $body;
        });
        $timeouts = [];
        $this->curl->method('setTimeout')->willReturnCallback(function (int $seconds) use (&$timeouts): void {
            $timeouts[] = $seconds;
        });
        $this->curl->method('getStatus')->willReturnOnConsecutiveCalls(400, 200);
        $this->curl->method('getBody')->willReturnOnConsecutiveCalls(
            json_encode(['error' => 'invalid_request']),
            json_encode(['embedUrl' => self::EMBED_URL])
        );
        $this->expectLogWithout('invalid_request');

        $session = $this->client->create('sr', null, 'basic', $this->point());

        $this->assertSame(self::EMBED_URL, $session->getEmbedUrl());
        $this->assertTrue($session->isPointRefused());
        $this->assertSame(
            [
                '{"locale":"sr","milyAnalytics":"basic","selectedPointId":"Euro5  14","selectedCarrier":"cityexpress"}',
                '{"locale":"sr","milyAnalytics":"basic"}',
            ],
            $sent
        );
        // Both requests share one timeout.
        $this->assertSame(10, $timeouts[0]);
        $this->assertLessThan(10, $timeouts[1]);
        $this->assertGreaterThanOrEqual(1, $timeouts[1]);
    }

    public function testFailsOnceWhenTheRequestWithoutThePointIsRefusedToo(): void
    {
        $this->curl->expects($this->exactly(2))->method('post');
        $this->respond(400, ['error' => 'invalid_request']);

        try {
            $this->client->create('sr', null, null, $this->point());
            $this->fail('Expected a SessionException');
        } catch (SessionException $e) {
            $this->assertSame('invalid_request', $e->getErrorCode());
        }
    }

    public function testAsksOnlyOnceWhenARequestWithoutAPointIsRefused(): void
    {
        $this->curl->expects($this->once())->method('post');
        $this->respond(400, ['error' => 'invalid_request']);

        $this->expectException(SessionException::class);
        $this->client->create('sr');
    }

    private function point(): Point
    {
        return new Point(['id' => 'Euro5  14', 'carrier' => 'cityexpress']);
    }

    public function testFailsOnNetworkErrorOrTimeout(): void
    {
        $this->curl->method('post')->willThrowException(new \Exception('Operation timed out after 10000 ms'));
        $this->expectLogWithout('network_error');

        $this->expectException(SessionException::class);
        $this->client->create('sr');
    }

    public function testFailsWithoutAnApiKeyAndSendsNothing(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getApiKey')->willReturn('');
        $curlFactory = $this->createMock(CurlFactory::class);
        $curlFactory->expects($this->never())->method('create');
        $client = new SessionClient($curlFactory, $config, new Json(), $this->logger);

        try {
            $client->create('sr');
            $this->fail('Expected a SessionException');
        } catch (SessionException $e) {
            $this->assertSame('missing_api_key', $e->getErrorCode());
        }
    }

    /**
     * @param array<string, string>|string $body
     */
    private function respond(int $status, array|string $body): void
    {
        $this->curl->method('getStatus')->willReturn($status);
        $this->curl->method('getBody')->willReturn(is_array($body) ? json_encode($body) : $body);
    }

    /**
     * The failure is logged with its code, never with the key or the embed URL.
     */
    private function expectLogWithout(string $code): void
    {
        $this->logger->expects($this->once())->method('warning')->willReturnCallback(
            function (string $message, array $context) use ($code): void {
                $logged = $message . json_encode($context);
                $this->assertStringContainsString($code, $logged);
                $this->assertStringNotContainsString(self::API_KEY, $logged);
                $this->assertStringNotContainsString('sk_live', $logged);
                $this->assertStringNotContainsString('#s=', $logged);
            }
        );
    }
}
