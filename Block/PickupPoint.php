<?php
declare(strict_types=1);

namespace Mily\OohWidget\Block;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Mily\OohWidget\Model\OrderPoint;

/**
 * The order's pickup point, for the admin and customer order views and the order emails.
 *
 * Emails pass `order` or `order_id` to the block; the order views register `current_order`.
 */
class PickupPoint extends Template
{
    /** @var string */
    protected $_template = 'Mily_OohWidget::order/pickup-point.phtml';

    /**
     * @param Context $context
     * @param OrderRepositoryInterface $orderRepository
     * @param Registry $registry
     * @param OrderPoint $orderPoint
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly Registry $registry,
        private readonly OrderPoint $orderPoint,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The point to show, or null when the order has none.
     *
     * @return array{id: string, carrier: string, name: string, address: string}|null
     */
    public function getPoint(): ?array
    {
        $order = $this->resolveOrder();
        $point = $order instanceof DataObject ? $this->orderPoint->get($order) : null;
        if ($point === null) {
            return null;
        }

        return [
            'id' => (string)$point->getId(),
            'carrier' => (string)$point->getCarrier(),
            'name' => (string)$point->getName(),
            'address' => implode(', ', array_filter([$point->getAddress(), $point->getTown()])),
        ];
    }

    /**
     * The order from the block's data, else the current one.
     *
     * @return OrderInterface|null
     */
    private function resolveOrder(): ?OrderInterface
    {
        $order = $this->getData('order');
        if ($order instanceof OrderInterface) {
            return $order;
        }

        $orderId = (int)$this->getData('order_id');
        if ($orderId > 0) {
            try {
                return $this->orderRepository->get($orderId);
            } catch (NoSuchEntityException $e) {
                return null;
            }
        }

        $current = $this->registry->registry('current_order');

        return $current instanceof OrderInterface ? $current : null;
    }
}
