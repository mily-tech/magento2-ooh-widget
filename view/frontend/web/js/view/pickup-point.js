/**
 * Shows the Mily pickup point widget under the shipping methods when the shopper selects one of
 * the configured methods, and keeps the point they pick.
 *
 * Follows the widget's integration rules: every mount starts with no point, messages are trusted
 * only from the widget's own iframe and origin, token-expired mounts again, unavailable hides it
 * and keeps a point already selected.
 */
define([
    'jquery',
    'ko',
    'uiComponent',
    'Magento_Checkout/js/model/quote',
    'Mily_OohWidget/js/model/pickup-point',
    'Mily_OohWidget/js/consent',
    'mage/translate',
    'mage/cookies',
    'Mily_OohWidget/js/model/point-saver' // starts saving picked points
], function ($, ko, Component, quote, pickupPoint, consent, $t) {
    'use strict';

    var config = window.checkoutConfig.milyOoh || {},
        SESSION_TIMEOUT_MS = 15000,
        PHONE_QUERY = '(max-width: 767px)';

    /**
     * @param {Object|null} method
     * @return {String|null}
     */
    function methodCode(method) {
        return method ? method.carrier_code + '_' + method.method_code : null;
    }

    /**
     * The fields the shop keeps, picked by hand from the message.
     *
     * @param {Object} message
     * @return {Object}
     */
    function pickPoint(message) {
        return {
            id: message.id,
            carrier: message.carrier,
            name: String(message.name || ''),
            address: String(message.address || ''),
            town: String(message.town || ''),
            townId: typeof message.townId === 'string' ? message.townId : null,
            kind: String(message.kind || ''),
            payByCash: message.payByCash === true,
            payByCard: message.payByCard === true
        };
    }

    return Component.extend({
        defaults: {
            template: 'Mily_OohWidget/pickup-point'
        },

        /** @inheritdoc */
        initialize: function () {
            var phone = window.matchMedia(PHONE_QUERY);

            this._super();

            this.visible = pickupPoint.required;
            this.status = ko.observable('idle'); // idle, loading, ready, unavailable, point-kept
            this.iframeSrc = ko.observable('');
            this.point = pickupPoint.point;
            this.height = ko.observable(phone.matches ? config.heightMobile : config.heightDesktop);
            this.pointLabel = ko.pureComputed(function () {
                var point = this.point();

                return point ? [point.name, point.address, point.town].filter(Boolean).join(', ') : '';
            }, this);

            this.iframe = null;
            this.widgetOrigin = null;
            this.mountSequence = 0;
            this.currentMethod = null;

            phone.addEventListener('change', function (event) {
                this.height(event.matches ? config.heightMobile : config.heightDesktop);
            }.bind(this));
            window.addEventListener('message', this.onMessage.bind(this));
            window.addEventListener('mily-ooh:consent-changed', function () {
                if (this.visible()) {
                    this.mount();
                }
            }.bind(this));
            quote.shippingMethod.subscribe(this.onMethodChange, this);
            this.onMethodChange(quote.shippingMethod());

            return this;
        },

        /**
         * Mounts the widget for a configured method, unmounts it for any other.
         *
         * @param {Object|null} method
         */
        onMethodChange: function (method) {
            var code = methodCode(method),
                show = config.enabled === true && code !== null && config.shippingMethods.indexOf(code) !== -1;

            if (code === this.currentMethod) {
                return;
            }
            this.currentMethod = code;
            this.visible(show);

            if (show) {
                this.mount();
            } else {
                this.unmount();
            }
        },

        /**
         * Loads the widget with a new session. Clears the point first.
         */
        mount: function () {
            var self = this,
                sequence = this.unmount(),
                data = {'form_key': $.mage.cookies.get('form_key')},
                milyAnalytics = consent();

            if (typeof milyAnalytics === 'string') {
                data.milyAnalytics = milyAnalytics;
            }
            this.status('loading');

            $.ajax({
                url: config.sessionUrl,
                type: 'POST',
                dataType: 'json',
                data: data,
                timeout: SESSION_TIMEOUT_MS
            }).done(function (data) {
                if (sequence !== self.mountSequence) {
                    return;
                }
                if (!data || typeof data.embedUrl !== 'string') {
                    self.markUnavailable();

                    return;
                }
                self.widgetOrigin = new URL(data.embedUrl).origin;
                self.iframeSrc(data.embedUrl);
                self.status('ready');
            }).fail(function () {
                if (sequence === self.mountSequence) {
                    self.markUnavailable();
                }
            });
        },

        /**
         * Removes the widget and, unless told to keep it, the point; a session request still
         * running is ignored.
         *
         * @param {Boolean} [keepPoint]
         * @return {Number} the new mount sequence
         */
        unmount: function (keepPoint) {
            this.mountSequence += 1;
            this.iframeSrc('');
            this.iframe = null;
            this.widgetOrigin = null;

            if (!keepPoint) {
                this.point(null);
            }
            this.status('idle');

            return this.mountSequence;
        },

        /**
         * The widget cannot be used: hide it. A point already selected stays valid when the
         * widget says so; without one the shopper chooses another method.
         *
         * @param {Boolean} [keepPoint]
         */
        markUnavailable: function (keepPoint) {
            this.unmount(keepPoint);
            this.status(this.point() ? 'point-kept' : 'unavailable');
        },

        /**
         * @param {HTMLIFrameElement} element
         */
        setIframe: function (element) {
            this.iframe = element;
        },

        /**
         * @param {MessageEvent} event
         */
        onMessage: function (event) {
            var message = event.data;

            if (!this.widgetOrigin || event.origin !== this.widgetOrigin ||
                !this.iframe || event.source !== this.iframe.contentWindow ||
                !message || typeof message !== 'object'
            ) {
                return;
            }

            switch (message.type) {
                case 'mily:point-selected':
                    if (typeof message.id === 'string' && typeof message.carrier === 'string') {
                        this.point(pickPoint(message));
                    }
                    break;

                case 'mily:token-expired':
                    this.mount();
                    break;

                case 'mily:unavailable':
                    this.markUnavailable(true);
                    break;
            }
        },

        /**
         * @return {String}
         */
        getIframeTitle: function () {
            return $t('Pickup point selection');
        }
    });
});
