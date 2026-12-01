/**
 * For a method that shows the widget, places the order only once the quote has the point the
 * shopper picked, and sends that point with the order: the server puts it on the quote the order
 * is built from, whatever another request saved there meanwhile.
 */
define([
    'jquery',
    'mage/utils/wrapper',
    'Magento_Checkout/js/model/full-screen-loader',
    'Magento_Ui/js/model/messageList',
    'Mily_OohWidget/js/model/pickup-point',
    'Mily_OohWidget/js/model/point-saver',
    'mage/translate'
], function ($, wrapper, fullScreenLoader, globalMessageList, pickupPoint, pointSaver, $t) {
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
            if (!pickupPoint.required()) {
                return originalPlaceOrder(serviceUrl, payload, messageContainer);
            }
            fullScreenLoader.startLoader();

            return pointSaver.whenSaved().always(function () {
                // The loader counts its starts, and placing the order starts and stops its own.
                fullScreenLoader.stopLoader();
            }).then(function () {
                return originalPlaceOrder(serviceUrl, withPoint(payload), messageContainer);
            }, function () {
                (messageContainer || globalMessageList).addErrorMessage({
                    message: $t('The pickup point could not be saved. Select it again.')
                });

                return $.Deferred().reject();
            });
        });
    };
});
