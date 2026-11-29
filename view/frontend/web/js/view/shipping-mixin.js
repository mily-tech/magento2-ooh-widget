/**
 * Keeps the shopper on the shipping step until they pick a point for a method that shows the widget.
 */
define([
    'Mily_OohWidget/js/model/pickup-point',
    'mage/translate'
], function (pickupPoint, $t) {
    'use strict';

    return function (Shipping) {
        return Shipping.extend({
            /** @inheritdoc */
            validateShippingInformation: function () {
                if (pickupPoint.required() && !pickupPoint.point()) {
                    this.errorValidationMessage($t('Please choose a pickup point.'));

                    return false;
                }

                return this._super();
            }
        });
    };
});
