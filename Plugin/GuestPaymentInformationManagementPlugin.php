<?php
declare(strict_types=1);

namespace Mily\OohWidget\Plugin;

use Magento\Checkout\Api\GuestPaymentInformationManagementInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Mily\OohWidget\Model\QuotePoint;

/**
 * Takes the pickup point sent with a guest's order, before the order is placed.
 */
class GuestPaymentInformationManagementPlugin
{
    /**
     * @param QuotePoint $quotePoint
     * @param MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId
     */
    public function __construct(
        private readonly QuotePoint $quotePoint,
        private readonly MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId
    ) {
    }

    /**
     * Puts the point on the quote.
     *
     * @param GuestPaymentInformationManagementInterface $subject
     * @param string $cartId the masked quote ID
     * @param string $email
     * @param PaymentInterface $paymentMethod
     * @param AddressInterface|null $billingAddress
     * @return null
     * @throws LocalizedException when the point is malformed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeSavePaymentInformationAndPlaceOrder(
        GuestPaymentInformationManagementInterface $subject,
        $cartId,
        $email,
        PaymentInterface $paymentMethod,
        ?AddressInterface $billingAddress = null
    ) {
        $point = $paymentMethod->getExtensionAttributes()?->getMilyOohPoint();
        if ($point !== null) {
            $this->quotePoint->apply($this->maskedQuoteIdToQuoteId->execute((string)$cartId), $point);
        }

        return null;
    }
}
