<?php
declare(strict_types=1);

namespace Mily\OohWidget\Controller\Session;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\Consent;
use Mily\OohWidget\Model\SessionClient;
use Mily\OohWidget\Model\SessionException;

/**
 * POST /mily_ooh/session/create: a widget session for the checkout.
 *
 * Answers { embedUrl }, or 503 { error: "unavailable" }. Never cached: the URL carries the session token.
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
     * @param CheckoutSession $checkoutSession
     */
    public function __construct(
        private readonly JsonFactory $jsonFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly SessionClient $sessionClient,
        private readonly RequestInterface $request,
        private readonly Consent $consent,
        private readonly CheckoutSession $checkoutSession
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

        if (!$this->config->isEnabled($websiteId) || !$this->hasCart()) {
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
     * Whether the shopper has a cart with items.
     *
     * @return bool
     */
    private function hasCart(): bool
    {
        try {
            $quote = $this->checkoutSession->getQuote();
        } catch (LocalizedException $e) {
            return false;
        }

        return $quote->getId() && (int)$quote->getItemsCount() > 0;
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
