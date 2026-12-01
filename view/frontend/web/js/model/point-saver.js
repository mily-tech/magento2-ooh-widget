/**
 * Keeps the point saved on the quote the one the shopper picked last.
 *
 * The point travels with the shipping information. A checkout that saves that before the shopper
 * picks or changes the point (one step checkouts) does not send it again, so every point the
 * server does not have yet is posted on its own: after a selection, and after a shipping
 * information save that carried an older one. One request at a time, the last selection wins.
 */
define([
    'jquery',
    'Mily_OohWidget/js/model/pickup-point',
    'mage/cookies'
], function ($, pickupPoint) {
    'use strict';

    var config = window.checkoutConfig.milyOoh || {},
        savedKey = null,
        saving = false;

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
            pointKey = key(point);

        if (saving || !point || pointKey === savedKey) {
            return;
        }
        saving = true;

        $.ajax({
            url: config.pointUrl,
            type: 'POST',
            dataType: 'json',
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
        }).always(function () {
            saving = false;

            if (key(pickupPoint.point()) !== pointKey) {
                save();
            }
        });
    }

    pickupPoint.point.subscribe(save);

    $(document).on('ajaxComplete', function (event, xhr, settings) {
        if (xhr.status !== 200 || typeof settings.url !== 'string' ||
            settings.url.indexOf('/shipping-information') === -1
        ) {
            return;
        }
        savedKey = sentKey(settings.data);
        save();
    });
});
