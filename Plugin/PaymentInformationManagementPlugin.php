<?php
declare(strict_types=1);

namespace Mily\OohWidget\Plugin;

use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Mily\OohWidget\Model\QuotePoint;

/**
 * Takes the pickup point sent with a customer's order, before the order is placed.
 */
class PaymentInformationManagementPlugin
{
    /**
     * @param QuotePoint $quotePoint
     */
    public function __construct(private readonly QuotePoint $quotePoint)
    {
    }

    /**
     * Puts the point on the quote.
     *
     * @param PaymentInformationManagementInterface $subject
     * @param int|string $cartId
     * @param PaymentInterface $paymentMethod
     * @param AddressInterface|null $billingAddress
     * @return null
     * @throws LocalizedException when the point is malformed or missing
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeSavePaymentInformationAndPlaceOrder(
        PaymentInformationManagementInterface $subject,
        $cartId,
        PaymentInterface $paymentMethod,
        ?AddressInterface $billingAddress = null
    ) {
        $this->quotePoint->apply((int)$cartId, $paymentMethod->getExtensionAttributes()?->getMilyOohPoint());

        return null;
    }
}
