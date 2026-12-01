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
                information['extension_attributes']['mily_ooh_point'] = pickupPoint.toRequest(point);
            }

            return payload;
        });
    };
});
