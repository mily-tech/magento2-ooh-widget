<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;
use Mily\OohWidget\Api\Data\PointInterface;
use Psr\Log\LoggerInterface;

/**
 * Opens a widget session with the shop's API key: POST /ooh-widget/v1/sessions.
 *
 * The key and the embed URL (it carries the session token) are never logged.
 */
class SessionClient
{
    private const PATH = '/ooh-widget/v1/sessions';
    private const TIMEOUT_SECONDS = 10;

    /**
     * @param CurlFactory $curlFactory
     * @param Config $config
     * @param Json $json
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CurlFactory $curlFactory,
        private readonly Config $config,
        private readonly Json $json,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Opens a session for the iframe.
     *
     * @param string $locale Widget language, e.g. `sr`
     * @param int|null $websiteId Website whose key to use; the current one when null
     * @param string|null $milyAnalytics The shopper's consent, normalized by Consent; not sent when null
     * @param PointInterface|null $savedPoint The point the shopper picked before; on a 400 the
     *                                        request is sent again without it
     * @return WidgetSession
     * @throws SessionException
     */
    public function create(
        string $locale,
        ?int $websiteId = null,
        ?string $milyAnalytics = null,
        ?PointInterface $savedPoint = null
    ): WidgetSession {
        $apiKey = $this->config->getApiKey($websiteId);
        if ($apiKey === '') {
            throw $this->fail('missing_api_key', null);
        }

        $body = ['locale' => $locale];
        if ($milyAnalytics !== null) {
            $body['milyAnalytics'] = $milyAnalytics;
        }
        $timeout = self::TIMEOUT_SECONDS;
        $pointRefused = false;

        if ($savedPoint !== null) {
            $started = microtime(true);
            [$status, $answer] = $this->post($websiteId, $apiKey, $timeout, $body + [
                'selectedPointId' => $savedPoint->getId(),
                'selectedCarrier' => $savedPoint->getCarrier(),
            ]);
            if ($status !== 400) {
                return new WidgetSession($this->embedUrl($status, $answer));
            }
            // The saved point must never cost the shopper the widget: ask again without it,
            // within the same timeout.
            $this->logger->warning(
                'Mily widget session refused the saved point: ' . $this->errorCode($answer),
                ['error' => $this->errorCode($answer), 'status' => $status]
            );
            $timeout = max(1, (int)floor(self::TIMEOUT_SECONDS - (microtime(true) - $started)));
            $pointRefused = true;
        }

        [$status, $answer] = $this->post($websiteId, $apiKey, $timeout, $body);

        return new WidgetSession($this->embedUrl($status, $answer), $pointRefused);
    }

    /**
     * Sends a session request.
     *
     * @param int|null $websiteId
     * @param string $apiKey
     * @param int $timeout seconds
     * @param array<string, mixed> $body
     * @return array{int, array<mixed>} the status and the decoded answer
     * @throws SessionException
     */
    private function post(?int $websiteId, string $apiKey, int $timeout, array $body): array
    {
        $curl = $this->curlFactory->create();
        $curl->setTimeout($timeout);
        $curl->addHeader('Authorization', 'Bearer ' . $apiKey);
        $curl->addHeader('Content-Type', 'application/json');

        try {
            $curl->post($this->config->getApiUrl($websiteId) . self::PATH, $this->json->serialize($body));
        } catch (\Exception $e) {
            throw $this->fail('network_error', null);
        }

        return [(int)$curl->getStatus(), $this->decode((string)$curl->getBody())];
    }

    /**
     * The embed URL from a successful answer.
     *
     * @param int $status
     * @param array<mixed> $answer
     * @return string
     * @throws SessionException
     */
    private function embedUrl(int $status, array $answer): string
    {
        if ($status !== 200) {
            throw $this->fail($this->errorCode($answer), $status);
        }

        $embedUrl = $answer['embedUrl'] ?? null;
        if (!is_string($embedUrl) || !str_starts_with($embedUrl, 'https://')) {
            throw $this->fail('invalid_response', $status);
        }

        return $embedUrl;
    }

    /**
     * Decodes a JSON object body; anything else becomes an empty array.
     *
     * @param string $body
     * @return array<mixed>
     */
    private function decode(string $body): array
    {
        try {
            $decoded = $this->json->unserialize($body);
        } catch (\InvalidArgumentException $e) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Mily's error code when it looks like one, else `http_error`.
     *
     * @param array<mixed> $body
     * @return string
     */
    private function errorCode(array $body): string
    {
        $code = $body['error'] ?? null;

        return is_string($code) && preg_match('/^[a-z_]{1,64}$/', $code) ? $code : 'http_error';
    }

    /**
     * Logs the failure and returns the exception to throw.
     *
     * @param string $errorCode
     * @param int|null $status
     * @return SessionException
     */
    private function fail(string $errorCode, ?int $status): SessionException
    {
        $this->logger->warning(
            'Mily widget session failed: ' . $errorCode,
            ['error' => $errorCode, 'status' => $status]
        );

        return new SessionException($errorCode);
    }
}
