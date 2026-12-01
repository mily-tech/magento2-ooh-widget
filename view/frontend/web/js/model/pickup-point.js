/**
 * The checkout's pickup point state, shared by the module's checkout scripts.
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
