/**
 * Sends the chosen point with the shipping information, as the mily_ooh_point extension attribute.
 */
define([
    'mage/utils/wrapper',
    'Mily_OohWidget/js/model/pickup-point'
], function (wrapper, pickupPoint) {
    'use strict';

    return function (payloadExtender) {
        return wrapper.wrap(payloadExtender, function (originalExtender, payload) {
            var point = pickupPoint.point(),
                information;

            payload = originalExtender(payload);

            if (point && payload.addressInformation) {
                information = payload.addressInformation;
                information['extension_attributes'] = information['extension_attributes'] || {};
                information['extension_attributes']['mily_ooh_point'] = {
                    id: point.id,
                    carrier: point.carrier,
                    name: point.name,
                    address: point.address,
                    town: point.town,
                    'town_id': point.townId,
                    kind: point.kind,
                    'pay_by_cash': point.payByCash,
                    'pay_by_card': point.payByCard
                };
            }

            return payload;
        });
    };
});
