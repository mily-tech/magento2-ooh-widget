/**
 * For a method that shows the widget, places the order only once the quote has the point the
 * shopper picked: the order takes the point from the quote.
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

    return function (placeOrder) {
        return wrapper.wrap(placeOrder, function (originalPlaceOrder, serviceUrl, payload, messageContainer) {
            if (!pickupPoint.required()) {
                return originalPlaceOrder(serviceUrl, payload, messageContainer);
            }
            fullScreenLoader.startLoader();

            return pointSaver.whenSaved().then(function () {
                return originalPlaceOrder(serviceUrl, payload, messageContainer);
            }, function () {
                fullScreenLoader.stopLoader();
                (messageContainer || globalMessageList).addErrorMessage({
                    message: $t('The pickup point could not be saved. Select it again.')
                });

                return $.Deferred().reject();
            });
        });
    };
});
