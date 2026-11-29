<?php
declare(strict_types=1);

namespace Mily\OohWidget\Plugin;

use Magento\Framework\DataObject;
use Magento\Sales\Api\Data\OrderExtensionFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Mily\OohWidget\Model\OrderPoint;

/**
 * Adds the pickup point to orders read through the repository, so REST (`GET /V1/orders/:id`,
 * `GET /V1/orders`) and anything else using it get `extension_attributes.mily_ooh_point`.
 */
class OrderRepositoryPlugin
{
    /**
     * @param OrderPoint $orderPoint
     * @param OrderExtensionFactory $extensionFactory
     */
    public function __construct(
        private readonly OrderPoint $orderPoint,
        private readonly OrderExtensionFactory $extensionFactory
    ) {
    }

    /**
     * Adds the point to one order.
     *
     * @param OrderRepositoryInterface $subject
     * @param OrderInterface $order
     * @return OrderInterface
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGet(OrderRepositoryInterface $subject, OrderInterface $order): OrderInterface
    {
        $this->addPoint($order);

        return $order;
    }

    /**
     * Adds the point to every order in a list.
     *
     * @param OrderRepositoryInterface $subject
     * @param OrderSearchResultInterface $result
     * @return OrderSearchResultInterface
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetList(
        OrderRepositoryInterface $subject,
        OrderSearchResultInterface $result
    ): OrderSearchResultInterface {
        foreach ($result->getItems() as $order) {
            $this->addPoint($order);
        }

        return $result;
    }

    /**
     * Sets the extension attribute when the order has a point.
     *
     * @param OrderInterface $order
     * @return void
     */
    private function addPoint(OrderInterface $order): void
    {
        if (!$order instanceof DataObject) {
            return;
        }
        $point = $this->orderPoint->get($order);
        if ($point === null) {
            return;
        }

        $extension = $order->getExtensionAttributes();
        if ($extension === null) {
            $extension = $this->extensionFactory->create();
            $order->setExtensionAttributes($extension);
        }
        $extension->setMilyOohPoint($point);
    }
}
