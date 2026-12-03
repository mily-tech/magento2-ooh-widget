<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Mily\OohWidget\Api\Data\PointInterface;

/**
 * Puts the point the checkout sends with the order on the quote the order is built from, and
 * requires one for a shipping method that shows the widget.
 *
 * The point is saved earlier too, but another request that loaded the quote before that and saved
 * it after can put an older point back. The one sent with the order is the one the shopper sees.
 */
class QuotePoint
{
    /**
     * @param CartRepositoryInterface $cartRepository
     * @param Config $config
     * @param PointValidator $pointValidator
     */
    public function __construct(
        private readonly CartRepositoryInterface $cartRepository,
        private readonly Config $config,
        private readonly PointValidator $pointValidator
    ) {
    }

    /**
     * Sets the point on the active quote when its shipping method shows the widget.
     *
     * Without a point the quote keeps the one it has.
     *
     * @param int $quoteId
     * @param PointInterface|null $point
     * @return void
     * @throws LocalizedException when the point is malformed, or neither sent nor on the quote
     * @throws NoSuchEntityException when there is no such active quote
     */
    public function apply(int $quoteId, ?PointInterface $point): void
    {
        // The same instance the order is placed from: the repository keeps the active quote.
        $quote = $this->cartRepository->getActive($quoteId);
        $websiteId = (int)$quote->getStore()->getWebsiteId();
        $method = $quote->getShippingAddress()->getShippingMethod();

        if (!$this->config->isEnabled($websiteId)
            || !in_array($method, $this->config->getShippingMethods($websiteId), true)
        ) {
            return;
        }

        if ($point !== null) {
            $quote->addData($this->pointValidator->toColumns($point));
        }
        if (!$quote->getData('mily_point_id')) {
            throw new LocalizedException(__('Select pickup point'));
        }
    }
}
