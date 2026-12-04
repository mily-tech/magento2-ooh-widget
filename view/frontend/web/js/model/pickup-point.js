/**
 * The checkout's pickup point state, shared by the module's checkout scripts.
 */
define(['ko'], function (ko) {
    'use strict';

    return {
        /** True while a shipping method that shows the widget is selected. */
        required: ko.observable(false),

        /**
         * The point the order goes to: from the last mily:point-selected or, after a reload, the
         * quote. Null without one and while a method without the widget is selected.
         */
        point: ko.observable(null),

        /**
         * The point as the shop's server takes it.
         *
         * @param {Object} point
         * @return {Object}
         */
        toRequest: function (point) {
            return {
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
    };
});
