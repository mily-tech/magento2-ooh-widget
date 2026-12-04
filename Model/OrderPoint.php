<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

use Magento\Framework\DataObject;
use Mily\OohWidget\Api\Data\PointInterface;
use Mily\OohWidget\Api\Data\PointInterfaceFactory;

/**
 * Reads the pickup point saved on an order, or on a quote, which has the same columns.
 */
class OrderPoint
{
    /**
     * @param PointInterfaceFactory $pointFactory
     */
    public function __construct(private readonly PointInterfaceFactory $pointFactory)
    {
    }

    /**
     * The order's point, or null when it has none.
     *
     * @param DataObject $order
     * @return PointInterface|null
     */
    public function get(DataObject $order): ?PointInterface
    {
        $id = (string)$order->getData('mily_point_id');
        if ($id === '') {
            return null;
        }

        return $this->pointFactory->create(['data' => [
            'id' => $id,
            'carrier' => $this->text($order, 'mily_point_carrier'),
            'name' => $this->text($order, 'mily_point_name'),
            'address' => $this->text($order, 'mily_point_address'),
            'town' => $this->text($order, 'mily_point_town'),
            'town_id' => $this->text($order, 'mily_point_town_id'),
            'kind' => $this->text($order, 'mily_point_kind'),
            'pay_by_cash' => (bool)$order->getData('mily_point_pay_by_cash'),
            'pay_by_card' => (bool)$order->getData('mily_point_pay_by_card'),
        ]]);
    }

    /**
     * A column as a string, or null when empty.
     *
     * @param DataObject $order
     * @param string $column
     * @return string|null
     */
    private function text(DataObject $order, string $column): ?string
    {
        $value = (string)$order->getData($column);

        return $value === '' ? null : $value;
    }
}
