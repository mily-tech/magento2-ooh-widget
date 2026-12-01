/**
 * Keeps the point saved on the quote the one the shopper picked last.
 *
 * The point travels with the shipping information. A checkout that saves that before the shopper
 * picks or changes the point (one step checkouts) does not send it again, so every point the
 * server does not have yet is posted on its own: after a selection, and after a shipping
 * information save that carried an older one. One request at a time, the last selection wins, and
 * a failed request is sent once more.
 */
define([
    'jquery',
    'Mily_OohWidget/js/model/pickup-point',
    'mage/cookies'
], function ($, pickupPoint) {
    'use strict';

    var config = (window.checkoutConfig || {}).milyOoh || {},
        SAVE_TIMEOUT_MS = 15000,
        savedKey = null,
        failedKey = null,
        saving = false,
        shippingSavedMeanwhile = false,
        waiting = [];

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
            data: {
                'form_key': $.mage.cookies.get('form_key'),
                point: {
                    id: point.id,
                    carrier: point.carrier,
                    name: point.name,
                    address: point.address,
                    town: point.town,
                    'town_id': point.townId || '',
                    kind: point.kind,
                    'pay_by_cash': point.payByCash ? 1 : 0,
                    'pay_by_card': point.payByCard ? 1 : 0
                }
            }
        }).done(function (data) {
            if (data && data.saved === true) {
                savedKey = pointKey;
            }
        }).fail(function () {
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
            waiting.splice(0).forEach(function (check) {
                check();
            });
        });
    }

    /**
     * Resolves once the quote has the point the shopper sees, after the requests in flight and one
     * more try if they left it unsaved; rejects when it still does not, or when there is no point.
     *
     * @return {jQuery.Promise}
     */
    function whenSaved() {
        var result = $.Deferred(),
            tried = false;

        (function check() {
            var point = pickupPoint.point();

            if (point && key(point) === savedKey) {
                result.resolve();
            } else if (saving) {
                waiting.push(check);
            } else if (point && !tried) {
                tried = true;
                save();
                waiting.push(check);
            } else {
                result.reject();
            }
        })();

        return result.promise();
    }

    pickupPoint.point.subscribe(save);

    $(document).on('ajaxComplete', function (event, xhr, settings) {
        if (xhr.status !== 200 || typeof settings.url !== 'string' ||
            settings.url.indexOf('/shipping-information') === -1
        ) {
            return;
        }
        shippingSavedMeanwhile = saving;
        savedKey = sentKey(settings.data);
        save();
    });

    return {
        whenSaved: whenSaved
    };
});
