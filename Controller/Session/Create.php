<?php
declare(strict_types=1);

namespace Mily\OohWidget\Controller\Session;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\Consent;
use Mily\OohWidget\Model\SessionClient;
use Mily\OohWidget\Model\SessionException;

/**
 * POST /mily_ooh/session/create: a widget session for the checkout.
 *
 * Answers { embedUrl }, or 503 { error: "unavailable" }. Never cached: the URL carries the session token.
 * Magento checks the form key on every frontend POST.
 */
class Create implements HttpPostActionInterface
{
    /**
     * @param JsonFactory $jsonFactory
     * @param StoreManagerInterface $storeManager
     * @param Config $config
     * @param SessionClient $sessionClient
     * @param RequestInterface $request
     * @param Consent $consent
     */
    public function __construct(
        private readonly JsonFactory $jsonFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly SessionClient $sessionClient,
        private readonly RequestInterface $request,
        private readonly Consent $consent
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store', true);

        $store = $this->storeManager->getStore();
        $websiteId = (int)$store->getWebsiteId();

        if (!$this->config->isEnabled($websiteId)) {
            return $this->unavailable($result);
        }

        try {
            $embedUrl = $this->sessionClient->create(
                $this->config->getWidgetLocale((int)$store->getId()),
                $websiteId,
                $this->consent->normalize($this->request->getParam('milyAnalytics'))
            );
        } catch (SessionException $e) {
            return $this->unavailable($result);
        }

        $result->setData(['embedUrl' => $embedUrl]);

        return $result;
    }

    /**
     * The answer when there is no session; the cause is already logged.
     *
     * @param Json $result
     * @return Json
     */
    private function unavailable(Json $result): Json
    {
        $result->setHttpResponseCode(503);
        $result->setData(['error' => 'unavailable']);

        return $result;
    }
}
