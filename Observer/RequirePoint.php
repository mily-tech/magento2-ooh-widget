<?php
declare(strict_types=1);

namespace Mily\OohWidget\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Mily\OohWidget\Model\Config;

/**
 * Refuses an order without a pickup point when its shipping method shows the widget.
 *
 * Runs just before any order is placed from the storefront or the API, whatever placed it: the
 * checkout, a payment that redirects, an express button. Not for admin orders, where no point can
 * be picked (registered per area).
 */
class RequirePoint implements ObserverInterface
{
    /**
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @inheritdoc
     * @throws LocalizedException when the quote has no point
     */
    public function execute(Observer $observer): void
    {
        $quote = $observer->getData('quote');
        if (!$quote) {
            return;
        }

        $websiteId = (int)$quote->getStore()->getWebsiteId();
        $shippingMethod = $quote->getShippingAddress()->getShippingMethod();
        if (!$this->config->isEnabled($websiteId)
            || !in_array($shippingMethod, $this->config->getShippingMethods($websiteId), true)
        ) {
            return;
        }

        if ((string)$quote->getData('mily_point_id') === '') {
            throw new LocalizedException(__('Select pickup point'));
        }
    }
}
