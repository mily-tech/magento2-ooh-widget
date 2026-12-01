/**
 * For a method that shows the widget, sends the picked point with the order; QuotePoint on the
 * server says why. Waits for the saves in flight first, so the payment methods the server checks
 * the order against are the ones for that point.
 */
define([
    'jquery',
    'mage/utils/wrapper',
    'Magento_Checkout/js/model/full-screen-loader',
    'Mily_OohWidget/js/model/pickup-point',
    'Mily_OohWidget/js/model/point-saver'
], function ($, wrapper, fullScreenLoader, pickupPoint, pointSaver) {
    'use strict';

    /**
     * The order's payload with the picked point among the payment's extension attributes.
     *
     * @param {Object} payload
     * @return {Object}
     */
    function withPoint(payload) {
        var point = pickupPoint.point(),
            payment;

        if (!point || !payload || !payload.paymentMethod) {
            return payload;
        }
        payment = $.extend({}, payload.paymentMethod);
        payment['extension_attributes'] = $.extend({}, payment['extension_attributes'], {
            'mily_ooh_point': pickupPoint.toRequest(point)
        });

        return $.extend({}, payload, {paymentMethod: payment});
    }

    return function (placeOrder) {
        return wrapper.wrap(placeOrder, function (originalPlaceOrder, serviceUrl, payload, messageContainer) {
            var placed = $.Deferred();

            if (!pickupPoint.required()) {
                return originalPlaceOrder(serviceUrl, payload, messageContainer);
            }
            fullScreenLoader.startLoader();

            // A point that could not be saved on its own still goes with the order.
            pointSaver.whenSaved().always(function () {
                // The loader counts its starts, and placing the order starts and stops its own.
                fullScreenLoader.stopLoader();
                originalPlaceOrder(serviceUrl, withPoint(payload), messageContainer)
                    .done(placed.resolve)
                    .fail(placed.reject);
            });

            return placed.promise();
        });
    };
});
