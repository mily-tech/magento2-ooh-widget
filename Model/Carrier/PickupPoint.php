<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model\Carrier;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Shipping\Model\Carrier\AbstractCarrier;
use Magento\Shipping\Model\Carrier\CarrierInterface;
use Magento\Shipping\Model\Rate\ResultFactory;
use Mily\OohWidget\Model\Config;
use Psr\Log\LoggerInterface;

/**
 * The module's optional shipping method, "pickup at a pickup point", for a shop that has none of its
 * own: a fixed price, free from an order amount. The widget always shows for it.
 */
class PickupPoint extends AbstractCarrier implements CarrierInterface
{
    public const METHOD_CODE = 'pickup';

    /**
     * @var string
     */
    protected $_code = 'milyooh';

    /**
     * @var bool
     */
    protected $_isFixed = true;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param ErrorFactory $rateErrorFactory
     * @param LoggerInterface $logger
     * @param ResultFactory $rateResultFactory
     * @param MethodFactory $rateMethodFactory
     * @param Config $config
     * @param State $appState
     * @param array $data
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ErrorFactory $rateErrorFactory,
        LoggerInterface $logger,
        private readonly ResultFactory $rateResultFactory,
        private readonly MethodFactory $rateMethodFactory,
        private readonly Config $config,
        private readonly State $appState,
        array $data = []
    ) {
        parent::__construct($scopeConfig, $rateErrorFactory, $logger, $data);
    }

    /**
     * @inheritdoc
     */
    public function collectRates(RateRequest $request)
    {
        if (!$this->getConfigFlag('active') || !$this->hasWidget($request)) {
            return false;
        }

        $price = $this->isFree($request) ? 0.0 : (float)$this->getConfigData('price');

        $method = $this->rateMethodFactory->create();
        $method->setCarrier($this->_code);
        $method->setCarrierTitle($this->getConfigData('title'));
        $method->setMethod(self::METHOD_CODE);
        $method->setMethodTitle($this->getConfigData('name'));
        $method->setPrice($price);
        $method->setCost($price);

        return $this->rateResultFactory->create()->append($method);
    }

    /**
     * @inheritdoc
     */
    public function getAllowedMethods()
    {
        return [self::METHOD_CODE => $this->getConfigData('name')];
    }

    /**
     * Whether the shopper can pick a point.
     *
     * The widget is on, and this is the storefront's single-address checkout, not an admin order
     * or a multi-address checkout.
     *
     * @param RateRequest $request
     * @return bool
     */
    private function hasWidget(RateRequest $request): bool
    {
        if (!$this->config->isEnabled((int)$request->getWebsiteId())) {
            return false;
        }

        try {
            if ($this->appState->getAreaCode() === Area::AREA_ADMINHTML) {
                return false;
            }
        } catch (LocalizedException $e) {
            return false;
        }
        $item = current((array)$request->getAllItems());

        return !($item && $item->getQuote() && $item->getQuote()->getIsMultiShipping());
    }

    /**
     * Whether a cart rule or the "free from" amount makes the method free.
     *
     * The amount is compared with the subtotal after discounts, with tax when Magento has it.
     *
     * @param RateRequest $request
     * @return bool
     */
    private function isFree(RateRequest $request): bool
    {
        if ($request->getFreeShipping()) {
            return true;
        }

        $freeFrom = trim((string)$this->getConfigData('free_shipping_subtotal'));
        if (!is_numeric($freeFrom)) {
            return false;
        }
        $subtotal = $request->getBaseSubtotalWithDiscountInclTax() ?: $request->getPackageValueWithDiscount();

        return (float)$subtotal >= (float)$freeFrom;
    }
}
