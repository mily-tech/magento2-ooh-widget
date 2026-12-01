<?php
declare(strict_types=1);

namespace Mily\OohWidget\Controller\Point;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\Point;
use Mily\OohWidget\Model\PointValidator;

/**
 * POST /mily_ooh/point/save: the point the shopper picked, for a quote whose shipping information
 * is already saved.
 *
 * A checkout that saves the shipping information before the shopper picks or changes the point
 * (one step checkouts) never sends it again, so the point is saved here. Answers { saved }: false
 * when the quote's saved shipping method does not show the widget, and the point then arrives with
 * the shipping information. A malformed point answers 400 and the saved one stays.
 */
class Save implements HttpPostActionInterface
{
    /**
     * @param JsonFactory $jsonFactory
     * @param StoreManagerInterface $storeManager
     * @param Config $config
     * @param RequestInterface $request
     * @param CheckoutSession $checkoutSession
     * @param CartRepositoryInterface $cartRepository
     * @param PointValidator $pointValidator
     */
    public function __construct(
        private readonly JsonFactory $jsonFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly RequestInterface $request,
        private readonly CheckoutSession $checkoutSession,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly PointValidator $pointValidator
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(): Json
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
            $quote->addData($columns);
            $this->cartRepository->save($quote);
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
        $quote = $this->config->isEnabled($websiteId) ? $this->cart() : null;
        if ($quote === null) {
            return null;
        }
        $method = $quote->getShippingAddress()->getShippingMethod();

        return in_array($method, $this->config->getShippingMethods($websiteId), true) ? $quote : null;
    }

    /**
     * The shopper's cart, when it has items.
     *
     * @return Quote|null
     */
    private function cart(): ?Quote
    {
        try {
            $quote = $this->checkoutSession->getQuote();
        } catch (LocalizedException $e) {
            return null;
        }

        return $quote->getId() && (int)$quote->getItemsCount() > 0 ? $quote : null;
    }

    /**
     * The point as posted: form fields are strings, so an empty one is no value and '1' is true.
     *
     * @return Point|null
     */
    private function point(): ?Point
    {
        $data = $this->request->getParam('point');
        if (!is_array($data)) {
            return null;
        }

        $data = array_map(static fn ($value) => $value === '' ? null : $value, $data);
        foreach (['pay_by_cash', 'pay_by_card'] as $flag) {
            $data[$flag] = ($data[$flag] ?? null) === '1';
        }

        return new Point($data);
    }
}
