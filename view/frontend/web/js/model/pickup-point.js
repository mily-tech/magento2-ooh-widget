/**
 * The checkout's pickup point state, shared by the widget view, the shipping step check and the
 * payload that saves the shipping information.
 */
define(['ko'], function (ko) {
    'use strict';

    return {
        /** True while a shipping method that shows the widget is selected. */
        required: ko.observable(false),

        /** The point from the last mily:point-selected, or null. */
        point: ko.observable(null)
    };
});
