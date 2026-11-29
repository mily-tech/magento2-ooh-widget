<?php
declare(strict_types=1);

namespace Mily\OohWidget\Plugin;

use Magento\Framework\View\Element\AbstractBlock;

/**
 * Appends the pickup point to the items of the order and shipment emails.
 *
 * The email layout directive outputs only the items block, and its template renders no extra
 * children, so the point block (a child named `mily_ooh_pickup_point`) is added here. Default
 * and custom email templates need no change.
 */
class EmailItemsPlugin
{
    /**
     * Adds the point block's HTML after the items.
     *
     * @param AbstractBlock $subject
     * @param string $html
     * @return string
     */
    public function afterToHtml(AbstractBlock $subject, $html)
    {
        return $html . $subject->getChildHtml('mily_ooh_pickup_point');
    }
}
