/**
 * The shopper's consent for Mily's analytics, sent with every widget session as milyAnalytics.
 *
 * Returns undefined, so nothing is sent. A shop with a cookie banner overrides it with a RequireJS
 * mixin that returns 'basic', 'basic,location' or 'denied', and dispatches
 * `mily-ooh:consent-changed` on window when the shopper changes their choice.
 */
define([], function () {
    'use strict';

    return function () {
        return undefined;
    };
});
