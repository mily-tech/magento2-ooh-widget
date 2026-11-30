<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Lets the checkout load the widget's iframe, also with CSP in restrict mode: adds the website's
 * widget origin (Advanced → Widget URL) to `frame-src`.
 */
class WidgetCspCollector implements PolicyCollectorInterface
{
    /**
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @inheritdoc
     */
    public function collect(array $defaultPolicies = []): array
    {
        $websiteId = (int)$this->storeManager->getStore()->getWebsiteId();
        $defaultPolicies[] = new FetchPolicy('frame-src', false, [$this->config->getWidgetOrigin($websiteId)]);

        return $defaultPolicies;
    }
}
