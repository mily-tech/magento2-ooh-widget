<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Mily\OohWidget\Model\Config;

/**
 * The cash on delivery rules.
 */
class CashOnDeliveryRule implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::RULE_NEITHER, 'label' => __('Neither cash nor card')],
            ['value' => Config::RULE_NO_CASH, 'label' => __('No cash')],
        ];
    }
}
