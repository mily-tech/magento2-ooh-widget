/**
 * Keeps the shopper on the shipping step until they pick a point for a method that shows the widget.
 */
define([
    'Magento_Checkout/js/model/quote',
    'Mily_OohWidget/js/model/pickup-point',
    'mage/translate'
], function (quote, pickupPoint, $t) {
    'use strict';

    return function (Shipping) {
        // Not on the view: the checkout calls selectShippingMethod with the rate as this.
        var pickingMethod = false,
            showsPointError = false;

        /** @return {Boolean} */
        function needsPoint() {
            return pickupPoint.required() && !pickupPoint.point();
        }

        return Shipping.extend({
            /** @inheritdoc */
            initialize: function () {
                this._super();

                // The message goes once a point is picked or the method no longer needs one.
                pickupPoint.point.subscribe(this.clearPointError, this);
                pickupPoint.required.subscribe(this.clearPointError, this);
                // After the checkout's own subscription, which drops any message when the method is
                // set: saving a new address on "Next" sets it again.
                quote.shippingMethod.subscribe(this.restorePointError, this);

                return this;
            },

            clearPointError: function () {
                if (!needsPoint() && this.errorValidationMessage() === $t('Select pickup point')) {
                    this.errorValidationMessage(false);
                    showsPointError = false;
                }
            },

            restorePointError: function () {
                if (showsPointError && needsPoint() && !this.errorValidationMessage()) {
                    this.errorValidationMessage($t('Select pickup point'));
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

                if (needsPoint()) {
                    if (!hideError && !pickingMethod) {
                        this.errorValidationMessage($t('Select pickup point'));
                        showsPointError = true;
                    }

                    return false;
                }

                return valid;
            }
        });
    };
});
