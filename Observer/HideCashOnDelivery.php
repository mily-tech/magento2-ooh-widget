<?php
declare(strict_types=1);

namespace Mily\OohWidget\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Mily\OohWidget\Model\Config;

/**
 * Makes the configured cash on delivery methods unavailable while the shopper cannot pay at the
 * quote's pickup point, by the shop's rule. On `payment_method_is_active`, so it holds for the list
 * of methods and for placing the order.
 */
class HideCashOnDelivery implements ObserverInterface
{
    /**
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $result = $observer->getData('result');
        $method = $observer->getData('method_instance');
        $quote = $observer->getData('quote');
        if (!$result || !$method || !$quote || !$result->getData('is_available')) {
            return;
        }

        // A quote without a point has null here, not 0.
        $payByCash = $quote->getData('mily_point_pay_by_cash');
        if ($payByCash === null || $quote->getIsMultiShipping()) {
            return;
        }

        $websiteId = (int)$quote->getStore()->getWebsiteId();
        $payByCard = (int)$quote->getData('mily_point_pay_by_card') !== 0;
        if (!$this->config->hidesCashOnDeliveryFor((int)$payByCash !== 0, $payByCard, $websiteId)
            || !in_array($method->getCode(), $this->config->getCashPaymentMethods($websiteId), true)
        ) {
            return;
        }

        // The point may be left from a shipping method the shopper has moved away from.
        $shippingMethod = $quote->getShippingAddress()->getShippingMethod();
        if (in_array($shippingMethod, $this->config->getShippingMethods($websiteId), true)) {
            $result->setData('is_available', false);
        }
    }
}
