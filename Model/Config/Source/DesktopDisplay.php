<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Mily\OohWidget\Model\Config;

/**
 * Where the widget shows on a desktop.
 */
class DesktopDisplay implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::DISPLAY_INLINE, 'label' => __('In the checkout')],
            ['value' => Config::DISPLAY_WINDOW, 'label' => __('In a window')],
        ];
    }
}
