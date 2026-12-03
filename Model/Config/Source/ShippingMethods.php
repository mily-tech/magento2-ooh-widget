<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model\Config\Source;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Shipping\Model\Config as ShippingConfig;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The active shipping methods of the scope whose settings are open, as `carrier_method` codes.
 */
class ShippingMethods implements OptionSourceInterface
{
    /**
     * @param ShippingConfig $shippingConfig
     * @param RequestInterface $request
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly ShippingConfig $shippingConfig,
        private readonly RequestInterface $request,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->shippingConfig->getActiveCarriers($this->storeId()) as $carrierCode => $carrier) {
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

    /**
     * The store view to read carriers for: the one being edited, a website's default one, or
     * null for the default scope. A carrier can be active on one website only.
     *
     * @return int|null
     */
    private function storeId(): ?int
    {
        $storeId = (int)$this->request->getParam('store');
        if ($storeId) {
            return $storeId;
        }

        $websiteId = (int)$this->request->getParam('website');
        if (!$websiteId) {
            return null;
        }
        $groupId = $this->storeManager->getWebsite($websiteId)->getDefaultGroupId();

        return (int)$this->storeManager->getGroup($groupId)->getDefaultStoreId() ?: null;
    }
}
