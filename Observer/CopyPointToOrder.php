<?php
declare(strict_types=1);

namespace Mily\OohWidget\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Mily\OohWidget\Model\PointValidator;

/**
 * Copies the pickup point from the quote to the order before it is saved.
 *
 * On `sales_model_service_quote_submit_before`: Magento builds the order through OrderInterface,
 * which drops columns it does not know, so a fieldset copy does not reach the saved order.
 */
class CopyPointToOrder implements ObserverInterface
{
    /**
     * @param PointValidator $pointValidator
     */
    public function __construct(private readonly PointValidator $pointValidator)
    {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $quote = $observer->getData('quote');
        $order = $observer->getData('order');
        if (!$quote || !$order || !$quote->getData('mily_point_id')) {
            return;
        }

        foreach (array_keys($this->pointValidator->emptyColumns()) as $column) {
            $order->setData($column, $quote->getData($column));
        }
    }
}
