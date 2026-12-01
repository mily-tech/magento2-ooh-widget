<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;

/**
 * The shopper's cart, for the frontend endpoints that serve only a shopper who has one.
 */
class ShopperCart
{
    /**
     * @param CheckoutSession $checkoutSession
     */
    public function __construct(private readonly CheckoutSession $checkoutSession)
    {
    }

    /**
     * The session's quote when it has items.
     *
     * @return Quote|null
     */
    public function get(): ?Quote
    {
        try {
            $quote = $this->checkoutSession->getQuote();
        } catch (LocalizedException $e) {
            return null;
        }

        return $quote->getId() && (int)$quote->getItemsCount() > 0 ? $quote : null;
    }
}
