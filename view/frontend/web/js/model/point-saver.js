/**
 * Keeps the point saved on the quote the one the shopper picked last.
 *
 * The point travels with the shipping information, and a checkout that saves that before the
 * shopper picks or changes the point (one step checkouts) does not send it again. So a point the
 * server does not have is posted on its own: one request at a time, last selection wins, one retry.
 */
define([
    'jquery',
    'Mily_OohWidget/js/model/pickup-point',
    'Magento_Checkout/js/action/get-payment-information'
], function ($, pickupPoint, getPaymentInformation) {
    'use strict';

    var config = (window.checkoutConfig || {}).milyOoh || {},
        SAVE_TIMEOUT_MS = 15000,
        // The point the quote has when the page loads.
        savedKey = key(config.point || null),
        failedKey = null,
        saving = false,
        shippingSaves = 0,
        shippingSavedMeanwhile = false,
        waiting = [],
        refreshing = false,
        refreshAgain = false;

    /**
     * @param {Object|null} point
     * @return {String|null}
     */
    function key(point) {
        return point ? point.carrier + '\n' + point.id : null;
    }

    /**
     * The point a shipping information request carried.
     *
     * @param {String} body
     * @return {String|null}
     */
    function sentKey(body) {
        var attributes;

        try {
            attributes = JSON.parse(body).addressInformation['extension_attributes'];
        } catch (e) {
            return null;
        }

        return key(attributes && attributes['mily_ooh_point']);
    }

    /**
     * @param {Object} settings
     * @return {Boolean}
     */
    function savesShipping(settings) {
        return settings.url.indexOf('/shipping-information') !== -1;
    }

    function recheckWaiting() {
        waiting.splice(0).forEach(function (check) {
            check();
        });
    }

    /**
     * Reloads the payment methods and totals, which depend on the point: one request at a time, so
     * an older answer never lands last, and without a checkout error when it fails.
     */
    function refreshPayment() {
        if (refreshing) {
            refreshAgain = true;

            return;
        }
        refreshing = true;

        getPaymentInformation(null, {addErrorMessage: $.noop}).always(function () {
            refreshing = false;

            if (refreshAgain) {
                refreshAgain = false;
                refreshPayment();
            }
        });
    }

    function save() {
        var point = pickupPoint.point(),
            pointKey = key(point),
            retry = false;

        if (saving || !point || pointKey === savedKey) {
            return;
        }
        saving = true;
        shippingSavedMeanwhile = false;

        $.ajax({
            url: config.pointUrl,
            type: 'POST',
            dataType: 'json',
            timeout: SAVE_TIMEOUT_MS,
            contentType: 'application/json',
            data: JSON.stringify({point: pickupPoint.toRequest(point)})
        }).done(function (data) {
            failedKey = null;

            if (data && data.saved === true) {
                savedKey = pointKey;

                if (config.hidesCashOnDelivery) {
                    refreshPayment();
                }
            }
        }).fail(function () {
            // The server may have applied it all the same.
            savedKey = null;
            retry = failedKey !== pointKey;
            failedKey = pointKey;
        }).always(function () {
            saving = false;

            // Which of the two the server applied last is unknown: send the point again.
            if (shippingSavedMeanwhile) {
                savedKey = null;
            }

            if (shippingSavedMeanwhile || retry || key(pickupPoint.point()) !== pointKey) {
                save();
            }
            recheckWaiting();
        });
    }

    /**
     * Resolves once nothing is in flight and the quote has the point the shopper sees, or there is
     * none to save; tries once more if it is unsaved, and rejects when it still is.
     *
     * @return {jQuery.Promise}
     */
    function whenSaved() {
        var result = $.Deferred(),
            tried = false;

        (function check() {
            var point = pickupPoint.point();

            if (saving || shippingSaves > 0) {
                waiting.push(check);
            } else if (!point || key(point) === savedKey) {
                result.resolve();
            } else if (!tried) {
                tried = true;
                waiting.push(check);
                save();
            } else {
                result.reject();
            }
        })();

        return result.promise();
    }

    /**
     * Clears the point on the quote: the widget found it gone. One try; a point left there is
     * found gone again on the next load.
     */
    function forget() {
        savedKey = null;
        $.ajax({
            url: config.pointUrl,
            type: 'POST',
            dataType: 'json',
            timeout: SAVE_TIMEOUT_MS,
            contentType: 'application/json',
            data: JSON.stringify({clear: true})
        });
    }

    pickupPoint.point.subscribe(save);

    $(document).on('ajaxSend', function (event, xhr, settings) {
        if (savesShipping(settings)) {
            shippingSaves += 1;
        }
    }).on('ajaxComplete', function (event, xhr, settings) {
        if (!savesShipping(settings)) {
            return;
        }
        // A request stopped before it was sent completes without an ajaxSend.
        shippingSaves = Math.max(0, shippingSaves - 1);

        if (xhr.status === 200) {
            shippingSavedMeanwhile = saving;
            savedKey = sentKey(settings.data);
            save();
        }
        recheckWaiting();
    });

    return {
        whenSaved: whenSaved,
        forget: forget
    };
});
