<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

use Magento\Framework\Api\AbstractSimpleObject;
use Mily\OohWidget\Api\Data\PointInterface;

/**
 * Holds the values as sent; PointValidator checks them.
 */
class Point extends AbstractSimpleObject implements PointInterface
{
    /**
     * @inheritdoc
     */
    public function getId()
    {
        return $this->_get('id');
    }

    /**
     * @inheritdoc
     */
    public function setId($id)
    {
        return $this->setData('id', $id);
    }

    /**
     * @inheritdoc
     */
    public function getCarrier()
    {
        return $this->_get('carrier');
    }

    /**
     * @inheritdoc
     */
    public function setCarrier($carrier)
    {
        return $this->setData('carrier', $carrier);
    }

    /**
     * @inheritdoc
     */
    public function getName()
    {
        return $this->_get('name');
    }

    /**
     * @inheritdoc
     */
    public function setName($name)
    {
        return $this->setData('name', $name);
    }

    /**
     * @inheritdoc
     */
    public function getAddress()
    {
        return $this->_get('address');
    }

    /**
     * @inheritdoc
     */
    public function setAddress($address)
    {
        return $this->setData('address', $address);
    }

    /**
     * @inheritdoc
     */
    public function getTown()
    {
        return $this->_get('town');
    }

    /**
     * @inheritdoc
     */
    public function setTown($town)
    {
        return $this->setData('town', $town);
    }

    /**
     * @inheritdoc
     */
    public function getTownId()
    {
        return $this->_get('town_id');
    }

    /**
     * @inheritdoc
     */
    public function setTownId($townId)
    {
        return $this->setData('town_id', $townId);
    }

    /**
     * @inheritdoc
     */
    public function getKind()
    {
        return $this->_get('kind');
    }

    /**
     * @inheritdoc
     */
    public function setKind($kind)
    {
        return $this->setData('kind', $kind);
    }

    /**
     * @inheritdoc
     */
    public function getPayByCash()
    {
        return $this->_get('pay_by_cash');
    }

    /**
     * @inheritdoc
     */
    public function setPayByCash($payByCash)
    {
        return $this->setData('pay_by_cash', $payByCash);
    }

    /**
     * @inheritdoc
     */
    public function getPayByCard()
    {
        return $this->_get('pay_by_card');
    }

    /**
     * @inheritdoc
     */
    public function setPayByCard($payByCard)
    {
        return $this->setData('pay_by_card', $payByCard);
    }
}
