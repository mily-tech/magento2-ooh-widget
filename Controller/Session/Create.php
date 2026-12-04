<?php
declare(strict_types=1);

namespace Mily\OohWidget\Controller\Session;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Session\SessionManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\Consent;
use Mily\OohWidget\Model\OrderPoint;
use Mily\OohWidget\Model\SessionClient;
use Mily\OohWidget\Model\SessionException;
use Mily\OohWidget\Model\ShopperCart;

/**
 * POST /mily_ooh/session/create: a widget session for the checkout.
 *
 * Answers { embedUrl }, with pointRefused: true when Mily refused the saved point, or
 * 503 { error: "unavailable" }. Never cached: the URL carries the session token.
 * Magento accepts a frontend POST only as an XMLHttpRequest, which another site cannot send, or
 * with the form key. Only a shopper with items in the cart gets a session, so the endpoint cannot
 * be used to spend the shop's request limit at Mily.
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
     * @param ShopperCart $shopperCart
     * @param SessionManagerInterface $session
     * @param OrderPoint $savedPoint
     */
    public function __construct(
        private readonly JsonFactory $jsonFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly SessionClient $sessionClient,
        private readonly RequestInterface $request,
        private readonly Consent $consent,
        private readonly ShopperCart $shopperCart,
        private readonly SessionManagerInterface $session,
        private readonly OrderPoint $savedPoint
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

        $quote = $this->config->isEnabled($websiteId) ? $this->shopperCart->get() : null;
        if ($quote === null) {
            return $this->unavailable($result);
        }
        $savedPoint = $this->savedPoint->get($quote);

        // Up to SessionClient's timeout at Mily: a locking session handler would hold the
        // shopper's other checkout requests meanwhile. Nothing below writes to the session.
        $this->session->writeClose();

        try {
            $widgetSession = $this->sessionClient->create(
                $this->config->getWidgetLocale((int)$store->getId()),
                $websiteId,
                $this->consent->normalize($this->request->getParam('milyAnalytics')),
                $savedPoint
            );
        } catch (SessionException $e) {
            return $this->unavailable($result);
        }

        $data = ['embedUrl' => $widgetSession->getEmbedUrl()];
        if ($widgetSession->isPointRefused()) {
            $data['pointRefused'] = true;
        }
        $result->setData($data);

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
