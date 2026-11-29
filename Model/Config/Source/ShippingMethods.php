<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Shipping\Model\Config as ShippingConfig;

/**
 * The store's active shipping methods, as `carrier_method` codes.
 */
class ShippingMethods implements OptionSourceInterface
{
    /**
     * @param ShippingConfig $shippingConfig
     */
    public function __construct(private readonly ShippingConfig $shippingConfig)
    {
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->shippingConfig->getActiveCarriers() as $carrierCode => $carrier) {
            $carrierTitle = (string)($carrier->getConfigData('title') ?: $carrierCode);
            foreach ((array)$carrier->getAllowedMethods() as $methodCode => $methodTitle) {
                $options[] = [
                    'value' => $carrierCode . '_' . $methodCode,
                    'label' => sprintf('%s: %s (%s_%s)', $carrierTitle, $methodTitle, $carrierCode, $methodCode),
                ];
            }
        }

        return $options;
    }
}
