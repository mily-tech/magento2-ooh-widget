<?php
declare(strict_types=1);

namespace Mily\OohWidget\Plugin;

use Magento\Checkout\Api\Data\ShippingInformationInterface;
use Magento\Checkout\Model\ShippingInformationManagement;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Mily\OohWidget\Model\Config;
use Mily\OohWidget\Model\PointValidator;

/**
 * Saves the chosen pickup point on the quote with the shipping information. Covers guest and
 * customer checkouts.
 *
 * A one step checkout saves the shipping information before the shopper picks a point, so a method
 * that shows the widget is saved without one; the order requires it (QuotePoint).
 */
class ShippingInformationManagementPlugin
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
     * Writes the point to the quote before Magento saves it.
     *
     * @param ShippingInformationManagement $subject
     * @param int|string $cartId
     * @param ShippingInformationInterface $addressInformation
     * @return null
     * @throws LocalizedException when the point is malformed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeSaveAddressInformation(
        ShippingInformationManagement $subject,
        $cartId,
        ShippingInformationInterface $addressInformation
    ) {
        // The same instance Magento saves next: the repository keeps the active quote.
        $quote = $this->cartRepository->getActive((int)$cartId);
        $websiteId = (int)$quote->getStore()->getWebsiteId();
        $method = $addressInformation->getShippingCarrierCode() . '_' . $addressInformation->getShippingMethodCode();

        if ($this->config->isEnabled($websiteId)
            && in_array($method, $this->config->getShippingMethods($websiteId), true)
        ) {
            // Without a point the quote keeps the one it has.
            $point = $addressInformation->getExtensionAttributes()?->getMilyOohPoint();
            if ($point !== null) {
                $quote->addData($this->pointValidator->toColumns($point));
            }
        } else {
            $quote->addData($this->pointValidator->emptyColumns());
        }

        return null;
    }
}
