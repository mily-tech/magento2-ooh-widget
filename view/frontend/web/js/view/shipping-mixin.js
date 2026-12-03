/**
 * Keeps the shopper on the shipping step until they pick a point for a method that shows the widget.
 */
define([
    'Mily_OohWidget/js/model/pickup-point',
    'mage/translate'
], function (pickupPoint, $t) {
    'use strict';

    return function (Shipping) {
        // Not on the view: the checkout calls selectShippingMethod with the rate as this.
        var pickingMethod = false;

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
             * Amasty One Step Checkout validates without hideError when a method is picked,
             * before the shopper goes on, so no message while a method is picked.
             */
            selectShippingMethod: function (method) {
                pickingMethod = true;

                try {
                    return this._super(method);
                } finally {
                    pickingMethod = false;
                }
            },

            /**
             * @param {Boolean} [hideError] a checkout that validates in the background passes true
             * @return {Boolean}
             */
            validateShippingInformation: function (hideError) {
                // Runs first: it copies the address form to the quote, which a one step checkout
                // saves right after, also when this validation fails.
                var valid = this._super(hideError);

                if (pickupPoint.required() && !pickupPoint.point()) {
                    if (!hideError && !pickingMethod) {
                        this.errorValidationMessage($t('Select pickup point'));
                    }

                    return false;
                }

                return valid;
            }
        });
    };
});
