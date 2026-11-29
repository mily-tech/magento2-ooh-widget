<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model\Resolver;

use Magento\Framework\DataObject;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Mily\OohWidget\Model\OrderPoint;

/**
 * `CustomerOrder.mily_pickup_point`: the order's pickup point, or null.
 */
class OrderPickupPoint implements ResolverInterface
{
    /**
     * @param OrderPoint $orderPoint
     */
    public function __construct(private readonly OrderPoint $orderPoint)
    {
    }

    /**
     * @inheritdoc
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $order = $value['model'] ?? null;
        if (!$order instanceof DataObject) {
            return null;
        }
        $point = $this->orderPoint->get($order);
        if ($point === null) {
            return null;
        }

        return [
            'id' => $point->getId(),
            'carrier' => $point->getCarrier(),
            'name' => $point->getName(),
            'address' => $point->getAddress(),
            'town' => $point->getTown(),
            'town_id' => $point->getTownId(),
            'kind' => $point->getKind(),
            'pay_by_cash' => $point->getPayByCash(),
            'pay_by_card' => $point->getPayByCard(),
        ];
    }
}
