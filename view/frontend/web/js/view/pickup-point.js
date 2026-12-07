/**
 * Shows the Mily pickup point widget under the shipping methods when the shopper selects one of
 * the configured methods, and keeps the point they pick.
 *
 * Follows the widget's integration rules: messages are trusted only from the widget's own iframe
 * and origin, token-expired mounts again, unavailable hides it. A picked point stays until the
 * shopper picks another or the widget finds it gone, also over a reload; another shipping method
 * only sets it aside.
 */
define([
    'jquery',
    'ko',
    'uiComponent',
    'Magento_Checkout/js/model/quote',
    'Mily_OohWidget/js/model/pickup-point',
    'Mily_OohWidget/js/consent',
    'mage/translate',
    'Magento_Ui/js/modal/modal',
    'mage/cookies',
    'Mily_OohWidget/js/model/point-saver' // also starts saving picked points
], function ($, ko, Component, quote, pickupPoint, consent, $t, modal, cookies, pointSaver) {
    'use strict';

    var config = window.checkoutConfig.milyOoh || {},
        SESSION_TIMEOUT_MS = 15000,
        // The widget's own breakpoint: narrower than this its list is a bottom sheet over the map,
        // which needs the taller frame, whatever the width of the page.
        NARROW_BELOW_PX = 720,
        // A device with a mouse, whatever the width of its window.
        DESKTOP_QUERY = '(hover: hover) and (pointer: fine)',
        // Room for the widget's list beside its map; set here, since a theme may not load the
        // module's styles.
        WINDOW_WIDTH = 'min(1100px, 94%)',
        WINDOW_FRAME_HEIGHT = 'min(720px, calc(100vh - 220px))',
        // The same space on every side of the widget, inside the window.
        WINDOW_PADDING = '24px';

    /**
     * @param {Number} width the space the widget gets
     * @return {String} a CSS length
     */
    function heightFor(width) {
        return width < NARROW_BELOW_PX ? config.heightMobile : config.heightDesktop;
    }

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
            this._super();

            this.visible = pickupPoint.required;
            this.status = ko.observable('idle'); // idle, loading, ready, unavailable, point-kept
            this.iframeSrc = ko.observable('');
            this.point = pickupPoint.point;
            // The point while a method without the widget is selected; at first the quote's own.
            this.pointSetAside = config.point || null;
            // Until the container is measured: the page is at least as wide as the widget.
            this.height = ko.observable(heightFor(window.innerWidth));
            this.pointLabel = ko.pureComputed(function () {
                var point = this.point();

                return point ? [point.name, point.address, point.town].filter(Boolean).join(', ') : '';
            }, this);

            // On a desktop the shop can show the widget in a window, opened from a button.
            this.inWindow = config.display === 'window' && window.matchMedia(DESKTOP_QUERY).matches;
            this.frameHeight = ko.pureComputed(function () {
                return this.inWindow ? WINDOW_FRAME_HEIGHT : this.height();
            }, this);
            this.buttonLabel = ko.pureComputed(function () {
                return this.point() ? $t('Change pickup point') : $t('Select pickup point');
            }, this);

            this.iframe = null;
            this.windowElement = null;
            this.widgetOrigin = null;
            this.mountSequence = 0;
            // The point the widget's session was asked for with.
            this.sessionPoint = null;
            this.currentMethod = null;

            window.addEventListener('message', this.onMessage.bind(this));
            window.addEventListener('mily-ooh:consent-changed', function () {
                if (this.visible() && (!this.inWindow || this.isMounted())) {
                    this.mount();
                }
            }.bind(this));
            quote.shippingMethod.subscribe(this.onMethodChange, this);
            this.onMethodChange(quote.shippingMethod());

            return this;
        },

        /**
         * Keeps the frame's height right for the width the widget gets. A hidden container has no
         * width and is left as it is.
         *
         * @param {HTMLElement} container
         */
        observeWidth: function (container) {
            var self = this;

            if (typeof ResizeObserver !== 'function') {
                return;
            }
            new ResizeObserver(function (entries) {
                var width = entries[0].contentRect.width;

                if (width > 0) {
                    self.height(heightFor(width));
                }
            }).observe(container);
        },

        /**
         * Mounts the widget for a configured method, unmounts it for any other. The point is set
         * aside for another method, whose order carries none, and comes back with a configured one.
         *
         * @param {Object|null} method
         */
        onMethodChange: function (method) {
            var code = methodCode(method),
                show = config.enabled === true && code !== null && config.shippingMethods.indexOf(code) !== -1,
                wasShown = this.visible();

            if (code === this.currentMethod) {
                return;
            }
            this.currentMethod = code;
            this.visible(show);

            if (show && !wasShown) {
                this.point(this.pointSetAside);
            } else if (!show && wasShown) {
                this.pointSetAside = this.point();
                this.point(null);
            }

            if (!show) {
                this.unmount();
                this.closeWindow();
            } else if (!this.inWindow) {
                this.mount();
            }
        },

        /**
         * @return {Boolean} whether the widget is loading or loaded
         */
        isMounted: function () {
            return this.status() === 'loading' || this.status() === 'ready';
        },

        /**
         * Turns the element that holds the widget into a window.
         *
         * @param {HTMLElement} element
         */
        initWindow: function (element) {
            var frame;

            this.windowElement = element;
            modal({
                type: 'popup',
                responsive: false,
                title: this.getIframeTitle(),
                buttons: [],
                modalClass: 'mily-ooh-window'
            }, $(element));
            frame = $(element).closest('.modal-inner-wrap');
            // Wider than a theme's popup, and centred however the theme centres its own.
            frame.css({
                width: WINDOW_WIDTH,
                maxWidth: 'none',
                left: 0,
                right: 0,
                marginLeft: 'auto',
                marginRight: 'auto'
            });
            frame.find('.modal-header').css({padding: WINDOW_PADDING + ' ' + WINDOW_PADDING + ' 0'});
            frame.find('.modal-content').css({padding: WINDOW_PADDING});
        },

        /**
         * Opens the window, loading the widget the first time. A widget already loaded still shows
         * the point the shopper picked.
         */
        openWindow: function () {
            if (!this.isMounted()) {
                this.mount();
            }
            $(this.windowElement).modal('openModal');
        },

        /**
         * Closes the window if it is open. Magento keeps the close of a window that is not open
         * pending and runs it on the next opening, which puts the window under its own overlay.
         */
        closeWindow: function () {
            if (this.windowElement && $(this.windowElement).closest('.modal-popup').hasClass('_show')) {
                $(this.windowElement).modal('closeModal');
            }
        },

        /**
         * Loads the widget with a new session. It opens the point saved on the quote, so the
         * session waits until the point the shopper sees is saved; the point picked before stays
         * until the shopper picks another or the widget finds it gone.
         */
        mount: function () {
            var self = this,
                sequence = this.unmount();

            this.status('loading');
            pointSaver.whenSaved().always(function () {
                if (sequence === self.mountSequence) {
                    self.requestSession(sequence);
                }
            });
        },

        /**
         * @param {Number} sequence the mount it is for
         */
        requestSession: function (sequence) {
            var self = this,
                data = {'form_key': $.mage.cookies.get('form_key')},
                milyAnalytics = consent();

            if (typeof milyAnalytics === 'string') {
                data.milyAnalytics = milyAnalytics;
            }
            this.sessionPoint = this.point();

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
                try {
                    self.widgetOrigin = new URL(data.embedUrl).origin;
                } catch (e) {
                    self.markUnavailable();

                    return;
                }
                self.iframeSrc(data.embedUrl);
                self.status('ready');
            }).fail(function () {
                if (sequence === self.mountSequence) {
                    self.markUnavailable();
                }
            });
        },

        /**
         * Removes the widget; a session request still running is ignored.
         *
         * @return {Number} the new mount sequence
         */
        unmount: function () {
            this.mountSequence += 1;
            this.iframeSrc('');
            this.iframe = null;
            this.widgetOrigin = null;
            this.status('idle');

            return this.mountSequence;
        },

        /**
         * The widget cannot be used: hide it. A point already selected stays valid; without one
         * the shopper chooses another method.
         */
        markUnavailable: function () {
            this.unmount();
            this.status(this.point() ? 'point-kept' : 'unavailable');
            this.closeWindow();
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
                        this.closeWindow();
                    }
                    break;

                case 'mily:point-not-found':
                    // The message names no point: a point picked since is not the one gone.
                    if (this.point() === this.sessionPoint) {
                        this.point(null);
                        pointSaver.forget();
                    }
                    break;

                case 'mily:token-expired':
                    this.mount();
                    break;

                case 'mily:unavailable':
                    this.markUnavailable();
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
