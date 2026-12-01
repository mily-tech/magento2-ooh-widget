<?php
declare(strict_types=1);

namespace Mily\OohWidget\Controller\Point;

use InvalidArgumentException;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json as JsonResult;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\Point;
use Mily\OohWidget\Model\PointValidator;
use Mily\OohWidget\Model\ShopperCart;

/**
 * POST /mily_ooh/point/save: the point the shopper picked.
 *
 * Answers { saved }: false when the quote's saved shipping method does not show the widget, and
 * the point then arrives with the shipping information. A malformed point answers 400 and the
 * saved one stays.
 */
class Save implements HttpPostActionInterface
{
    /**
     * @param JsonFactory $jsonFactory
     * @param StoreManagerInterface $storeManager
     * @param Config $config
     * @param HttpRequest $request
     * @param Json $json
     * @param ShopperCart $shopperCart
     * @param QuoteResource $quoteResource
     * @param PointValidator $pointValidator
     */
    public function __construct(
        private readonly JsonFactory $jsonFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly HttpRequest $request,
        private readonly Json $json,
        private readonly ShopperCart $shopperCart,
        private readonly QuoteResource $quoteResource,
        private readonly PointValidator $pointValidator
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(): JsonResult
    {
        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store', true);

        $quote = $this->quoteShowingTheWidget();
        try {
            $columns = $quote ? $this->pointValidator->toColumns($this->point()) : null;
        } catch (LocalizedException $e) {
            $result->setHttpResponseCode(400);
            $columns = null;
        }

        if ($columns !== null) {
            // Only the point's columns: a full quote save would write this request's copy of the
            // quote over a shipping information save or an order placed in the meantime.
            $this->quoteResource->getConnection()->update(
                $this->quoteResource->getMainTable(),
                $columns,
                ['entity_id = ?' => (int)$quote->getId(), 'is_active = ?' => 1]
            );
        }
        $result->setData(['saved' => $columns !== null]);

        return $result;
    }

    /**
     * The shopper's quote, when its saved shipping method shows the widget.
     *
     * @return Quote|null
     */
    private function quoteShowingTheWidget(): ?Quote
    {
        $websiteId = (int)$this->storeManager->getStore()->getWebsiteId();
        $quote = $this->config->isEnabled($websiteId) ? $this->shopperCart->get() : null;
        if ($quote === null) {
            return null;
        }
        $method = $quote->getShippingAddress()->getShippingMethod();

        return in_array($method, $this->config->getShippingMethods($websiteId), true) ? $quote : null;
    }

    /**
     * The point from the JSON body, `{ point: { … } }`.
     *
     * @return Point|null
     */
    private function point(): ?Point
    {
        try {
            $body = $this->json->unserialize((string)$this->request->getContent());
        } catch (InvalidArgumentException $e) {
            return null;
        }
        $data = is_array($body) ? ($body['point'] ?? null) : null;

        return is_array($data) ? new Point($data) : null;
    }
}
