<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Adds `window.checkoutConfig.milyOoh` for the checkout's pickup point component.
 */
class CheckoutConfigProvider implements ConfigProviderInterface
{
    /**
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param UrlInterface $url
     */
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getConfig(): array
    {
        $websiteId = (int)$this->storeManager->getStore()->getWebsiteId();
        if (!$this->config->isEnabled($websiteId)) {
            return ['milyOoh' => ['enabled' => false]];
        }

        return [
            'milyOoh' => [
                'enabled' => true,
                'shippingMethods' => $this->config->getShippingMethods($websiteId),
                'display' => $this->config->getDesktopDisplay($websiteId),
                'heightDesktop' => $this->config->getHeightDesktop($websiteId),
                'heightMobile' => $this->config->getHeightMobile($websiteId),
                'sessionUrl' => $this->url->getUrl('mily_ooh/session/create'),
                'pointUrl' => $this->url->getUrl('mily_ooh/point/save'),
                'hidesCashOnDelivery' => $this->config->getCashPaymentMethods($websiteId) !== [],
            ],
        ];
    }
}
