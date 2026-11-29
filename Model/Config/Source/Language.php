<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Widget language options.
 */
class Language implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'store', 'label' => __('From store locale (Serbian: sr, else en)')],
            ['value' => 'sr', 'label' => __('Serbian (sr)')],
            ['value' => 'en', 'label' => __('English (en)')],
        ];
    }
}
