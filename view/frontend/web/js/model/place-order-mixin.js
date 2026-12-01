/**
 * Places the order only once the quote has the point the shopper sees, for a method that shows the
 * widget: the order takes the point from the quote.
 */
define([
    'jquery',
    'mage/utils/wrapper',
    'Mily_OohWidget/js/model/pickup-point',
    'Mily_OohWidget/js/model/point-saver',
    'mage/translate'
], function ($, wrapper, pickupPoint, pointSaver, $t) {
    'use strict';

    return function (placeOrder) {
        return wrapper.wrap(placeOrder, function (originalPlaceOrder, serviceUrl, payload, messageContainer) {
            if (!pickupPoint.required()) {
                return originalPlaceOrder(serviceUrl, payload, messageContainer);
            }

            return pointSaver.whenSaved().then(function () {
                return originalPlaceOrder(serviceUrl, payload, messageContainer);
            }, function () {
                messageContainer.addErrorMessage({
                    message: pickupPoint.point() ?
                        $t('The pickup point could not be saved. Select it again.') :
                        $t('Select pickup point')
                });

                return $.Deferred().reject();
            });
        });
    };
});
