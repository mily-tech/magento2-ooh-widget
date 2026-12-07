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
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\Point;
use Mily\OohWidget\Model\PointValidator;
use Mily\OohWidget\Model\ShopperCart;

/**
 * POST /mily_ooh/point/save: the point the shopper picked.
 *
 * Saved whatever shipping method the quote has, so a reload before the checkout saves the method
 * still shows the point. Saving another method clears it, and an order for another method does not
 * carry it. Answers { saved }: false without a cart or when the module is off. A malformed point
 * answers 400 and the saved one stays. `{ clear: true }` clears the saved point: the widget
 * found it gone.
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

        $websiteId = (int)$this->storeManager->getStore()->getWebsiteId();
        $quote = $this->config->isEnabled($websiteId) ? $this->shopperCart->get() : null;
        $body = $this->body();
        $clears = ($body['clear'] ?? null) === true;
        try {
            $columns = match (true) {
                $quote === null => null,
                $clears => $this->pointValidator->emptyColumns(),
                default => $this->pointValidator->toColumns($this->point($body)),
            };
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
        $result->setData(['saved' => $columns !== null && !$clears]);

        return $result;
    }

    /**
     * The JSON body, `{ point: { … } }` or `{ clear: true }`; anything else is an empty array.
     *
     * @return array<mixed>
     */
    private function body(): array
    {
        try {
            $body = $this->json->unserialize((string)$this->request->getContent());
        } catch (InvalidArgumentException $e) {
            return [];
        }

        return is_array($body) ? $body : [];
    }

    /**
     * The point in the body, or null when it is not one.
     *
     * @param array<mixed> $body
     * @return Point|null
     */
    private function point(array $body): ?Point
    {
        $data = $body['point'] ?? null;

        return is_array($data) ? new Point($data) : null;
    }
}
