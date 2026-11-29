/**
 * Dev example of a shop's consent mixin: reads the consent from localStorage `milyOohDevConsent`
 * instead of a cookie banner. In the browser console:
 *   localStorage.setItem('milyOohDevConsent', 'basic,location');
 *   window.dispatchEvent(new Event('mily-ooh:consent-changed'));
 */
define(['mage/utils/wrapper'], function (wrapper) {
    'use strict';

    return function (consent) {
        return wrapper.wrap(consent, function () {
            return window.localStorage.getItem('milyOohDevConsent') || undefined;
        });
    };
});
