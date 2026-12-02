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
            initialize: function () {
                this._super();

                // The message goes once a point is picked or the method no longer needs one.
                pickupPoint.point.subscribe(this.clearPointError, this);
                pickupPoint.required.subscribe(this.clearPointError, this);

                return this;
            },

            clearPointError: function () {
                var needsPoint = pickupPoint.required() && !pickupPoint.point();

                if (!needsPoint && this.errorValidationMessage() === $t('Select pickup point')) {
                    this.errorValidationMessage(false);
                }
            },

            /**
             * @param {Boolean} [hideError] a checkout that validates in the background passes true
             * @return {Boolean}
             */
            validateShippingInformation: function (hideError) {
                if (pickupPoint.required() && !pickupPoint.point()) {
                    if (!hideError) {
                        this.errorValidationMessage($t('Select pickup point'));
                    }

                    return false;
                }

                return this._super(hideError);
            }
        });
    };
});
