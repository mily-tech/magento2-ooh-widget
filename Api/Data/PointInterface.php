<?php
declare(strict_types=1);

namespace Mily\OohWidget\Api\Data;

/**
 * The pickup point the shopper chose in the widget, as the widget's mily:point-selected sends it.
 *
 * A point is identified by its carrier and id together.
 *
 * @api
 */
interface PointInterface
{
    /**
     * The carrier's own point ID.
     *
     * @return string|null
     */
    public function getId();

    /**
     * Set the carrier's own point ID.
     *
     * @param string|null $id
     * @return $this
     */
    public function setId($id);

    /**
     * The point's carrier, e.g. `dexpress`.
     *
     * @return string|null
     */
    public function getCarrier();

    /**
     * Set the point's carrier.
     *
     * @param string|null $carrier
     * @return $this
     */
    public function setCarrier($carrier);

    /**
     * The point's name.
     *
     * @return string|null
     */
    public function getName();

    /**
     * Set the point's name.
     *
     * @param string|null $name
     * @return $this
     */
    public function setName($name);

    /**
     * Street address.
     *
     * @return string|null
     */
    public function getAddress();

    /**
     * Set the street address.
     *
     * @param string|null $address
     * @return $this
     */
    public function setAddress($address);

    /**
     * Town.
     *
     * @return string|null
     */
    public function getTown();

    /**
     * Set the town.
     *
     * @param string|null $town
     * @return $this
     */
    public function setTown($town);

    /**
     * The carrier's town ID; can be missing.
     *
     * @return string|null
     */
    public function getTownId();

    /**
     * Set the carrier's town ID.
     *
     * @param string|null $townId
     * @return $this
     */
    public function setTownId($townId);

    /**
     * `parcel_locker` or `parcel_shop`.
     *
     * @return string|null
     */
    public function getKind();

    /**
     * Set the point type.
     *
     * @param string|null $kind
     * @return $this
     */
    public function setKind($kind);

    /**
     * Whether the shopper can pay cash at the point.
     *
     * @return bool|null
     */
    public function getPayByCash();

    /**
     * Set whether the shopper can pay cash at the point.
     *
     * @param bool|null $payByCash
     * @return $this
     */
    public function setPayByCash($payByCash);

    /**
     * Whether the shopper can pay by card at the point.
     *
     * @return bool|null
     */
    public function getPayByCard();

    /**
     * Set whether the shopper can pay by card at the point.
     *
     * @param bool|null $payByCard
     * @return $this
     */
    public function setPayByCard($payByCard);
}
