'use strict';

const { describe, it } = require('node:test');
const assert = require('node:assert/strict');
const { browser, ko, load, observable, pickupPointModel, point } = require('./harness');

const PICKUP = { carrier_code: 'pickup', method_code: 'pickup' };
const HOME = { carrier_code: 'flatrate', method_code: 'flatrate' };
const EMBED_URL = 'https://widget.example/?client=shop#s=token';

/**
 * view/pickup-point.js as the checkout creates it.
 *
 * @param {Object} options
 * @param {string} [options.display] the shop's setting: 'inline' or 'window'
 * @param {boolean} [options.desktop] whether the device has a mouse
 * @param {Object|null} [options.savedPoint] the point the quote has when the page loads
 * @param {string[]} [options.shippingMethods] the methods that show the widget
 */
function setUp({ display = 'inline', desktop = true, savedPoint = null, shippingMethods = ['pickup_pickup'] } = {}) {
    const env = browser({
        checkoutConfig: {
            milyOoh: {
                enabled: true,
                shippingMethods,
                display,
                heightDesktop: '600px',
                heightMobile: '85vh',
                sessionUrl: '/mily_ooh/session/create',
                point: savedPoint
            }
        }
    });
    env.window.matchMedia = () => ({ matches: desktop });
    env.$.mage = { cookies: { get: () => 'form-key' } };

    // Magento's popup: the element sits in an <aside class="modal-popup">, shown with _show.
    const windowCommands = [];
    env.$.fn.modal = function (command) {
        windowCommands.push(command);
        this.closest('.modal-popup').toggleClass('_show', command === 'openModal');

        return this;
    };
    const resizeObservers = [];
    class ResizeObserver {
        constructor(callback) {
            resizeObservers.push(callback);
        }

        observe() {}
    }

    const pickupPoint = pickupPointModel(env);
    const quote = { shippingMethod: observable(null) };
    let forgotten = 0;
    // The point saver: done at once, unless a test holds it.
    let saved = env.$.Deferred().resolve();
    const definition = load('js/view/pickup-point.js', env, {
        ko,
        uiComponent: { extend: (component) => component },
        'Magento_Checkout/js/model/quote': quote,
        'Mily_OohWidget/js/model/pickup-point': pickupPoint,
        'Mily_OohWidget/js/consent': () => null,
        'mage/translate': (text) => text,
        'Magento_Ui/js/modal/modal': () => {},
        'mage/cookies': {},
        'Mily_OohWidget/js/model/point-saver': {
            whenSaved: () => saved.promise(),
            forget: () => { forgotten += 1; }
        }
    }, { ResizeObserver, URL });

    const view = Object.create(definition);
    view._super = () => {};
    view.initialize();
    view.observeWidth(env.window.document.body);
    if (view.inWindow) {
        const popup = env.window.document.createElement('aside');
        popup.className = 'modal-popup';
        view.initWindow(popup.appendChild(env.window.document.createElement('div')));
    }

    const widget = {};

    return {
        view,
        pickupPoint,
        quote,
        windowCommands,
        /** How often the saved point was cleared on the quote. */
        forgotten: () => forgotten,
        /** Holds the point saver until the returned Deferred is resolved or rejected. */
        holdSave: () => { saved = env.$.Deferred(); return saved; },
        sessions: () => env.requests.length,
        /** The widget's container gets this width. */
        resize: (width) => resizeObservers.forEach((callback) => callback([{ contentRect: { width } }])),
        /** Answers the session request in flight. */
        answerSession: (data) => env.requests[env.requests.length - 1].succeed(data),
        /** Answers it with a session and lets the frame render. */
        loadWidget() {
            this.answerSession({ embedUrl: EMBED_URL });
            view.setIframe({ contentWindow: widget });
        },
        /** A message from the widget's own frame. */
        message: (data) => view.onMessage({ origin: 'https://widget.example', source: widget, data })
    };
}

describe('pickup-point view, in the checkout', () => {
    it('loads the widget when a method that shows it is selected, and removes it for another', () => {
        const t = setUp();

        t.quote.shippingMethod(PICKUP);
        assert.equal(t.sessions(), 1);
        assert.equal(t.view.status(), 'loading');
        t.loadWidget();
        assert.equal(t.view.iframeSrc(), EMBED_URL);

        t.quote.shippingMethod(HOME);
        assert.equal(t.view.iframeSrc(), '');
        assert.equal(t.view.visible(), false);
    });

    it('gives the frame the taller height when the widget is narrower than its own breakpoint', () => {
        const t = setUp();

        t.resize(797);
        assert.equal(t.view.frameHeight(), '600px');

        t.resize(677);
        assert.equal(t.view.frameHeight(), '85vh');

        t.resize(720);
        assert.equal(t.view.frameHeight(), '600px');

        t.resize(0);
        assert.equal(t.view.frameHeight(), '600px', 'a hidden container is not measured');
    });

    it('hides the widget when the session answers with a URL that is not one', () => {
        const t = setUp();
        t.quote.shippingMethod(PICKUP);

        t.answerSession({ embedUrl: 'not a url' });

        assert.equal(t.view.status(), 'unavailable');
        assert.equal(t.view.iframeSrc(), '');
    });
});

describe('pickup-point view, a point picked earlier', () => {
    it('shows the point the quote has after a reload, without loading the widget in a window', () => {
        const t = setUp({ display: 'window', savedPoint: point('A') });

        assert.equal(t.pickupPoint.point(), null, 'no point until a method that shows the widget is selected');

        t.quote.shippingMethod(PICKUP);
        assert.equal(t.pickupPoint.point().id, 'A');
        assert.equal(t.view.pointLabel(), 'Point A, Ulica 1, Beograd');
        assert.equal(t.view.buttonLabel(), 'Change pickup point');
        assert.equal(t.sessions(), 0);
    });

    it('keeps the point when the widget loads, until the shopper picks another', () => {
        const t = setUp({ display: 'window', savedPoint: point('A') });
        t.quote.shippingMethod(PICKUP);

        t.view.openWindow();
        t.loadWidget();
        assert.equal(t.pickupPoint.point().id, 'A');

        t.message({ type: 'mily:point-selected', id: 'B', carrier: 'test-carrier', name: 'Point B' });
        assert.equal(t.pickupPoint.point().id, 'B');
    });

    it('keeps the point in the checkout too, where the widget loads with the page', () => {
        const t = setUp({ savedPoint: point('A') });

        t.quote.shippingMethod(PICKUP);

        assert.equal(t.sessions(), 1);
        assert.equal(t.pickupPoint.point().id, 'A');
    });

    it('keeps the point while an expired session is replaced', () => {
        const t = setUp();
        t.quote.shippingMethod(PICKUP);
        t.loadWidget();
        t.message({ type: 'mily:point-selected', id: 'A', carrier: 'test-carrier', name: 'Point A' });

        t.message({ type: 'mily:token-expired' });

        assert.equal(t.sessions(), 2);
        assert.equal(t.pickupPoint.point().id, 'A');
    });

    it('keeps the point when no new session can be created', () => {
        const t = setUp({ display: 'window', savedPoint: point('A') });
        t.quote.shippingMethod(PICKUP);
        t.view.openWindow();

        t.answerSession({ embedUrl: 'not a url' });

        assert.equal(t.pickupPoint.point().id, 'A');
        assert.equal(t.view.status(), 'point-kept');

        // The button stays: opening the window again tries a new session.
        t.view.openWindow();
        assert.equal(t.sessions(), 2);
    });

    it('drops a point the widget finds gone, on the quote too', () => {
        const t = setUp({ display: 'window', savedPoint: point('A') });
        t.quote.shippingMethod(PICKUP);
        t.view.openWindow();
        t.loadWidget();

        t.message({ type: 'mily:point-not-found' });

        assert.equal(t.pickupPoint.point(), null);
        assert.equal(t.view.buttonLabel(), 'Select pickup point');
        assert.equal(t.forgotten(), 1);

        t.quote.shippingMethod(HOME);
        t.quote.shippingMethod(PICKUP);
        assert.equal(t.pickupPoint.point(), null, 'the point does not come back');
    });

    it('keeps a point picked after the session started when the widget finds the earlier one gone', () => {
        const t = setUp({ display: 'window', savedPoint: point('A') });
        t.quote.shippingMethod(PICKUP);
        t.view.openWindow();
        t.loadWidget();
        t.message({ type: 'mily:point-selected', id: 'B', carrier: 'test-carrier', name: 'Point B' });

        t.message({ type: 'mily:point-not-found' });

        assert.equal(t.pickupPoint.point().id, 'B');
        assert.equal(t.forgotten(), 0);
    });

    it('asks for a session once the point the shopper sees is saved, so the widget opens that one', () => {
        const t = setUp();
        t.quote.shippingMethod(PICKUP);
        t.loadWidget();
        t.message({ type: 'mily:point-selected', id: 'B', carrier: 'test-carrier', name: 'Point B' });
        const save = t.holdSave();

        t.message({ type: 'mily:token-expired' });
        assert.equal(t.sessions(), 1, 'no session while the point is being saved');
        assert.equal(t.view.status(), 'loading');

        save.resolve();
        assert.equal(t.sessions(), 2);
    });

    it('asks for a session also when the point could not be saved', () => {
        const t = setUp();
        const save = t.holdSave();
        t.quote.shippingMethod(PICKUP);

        save.reject();

        assert.equal(t.sessions(), 1);
    });

    it('asks for no session when the widget is removed while the point is being saved', () => {
        const t = setUp();
        const save = t.holdSave();
        t.quote.shippingMethod(PICKUP);

        t.quote.shippingMethod(HOME);
        save.resolve();

        assert.equal(t.sessions(), 0);
    });

    it('keeps the point between two methods that show the widget', () => {
        const t = setUp({ display: 'window', savedPoint: point('A'), shippingMethods: ['pickup_pickup', 'locker_locker'] });
        t.quote.shippingMethod(PICKUP);

        t.quote.shippingMethod({ carrier_code: 'locker', method_code: 'locker' });

        assert.equal(t.pickupPoint.point().id, 'A');
    });

    it('sets the point aside for another method and brings it back with the widget method', () => {
        const t = setUp({ display: 'window' });
        t.quote.shippingMethod(PICKUP);
        t.view.openWindow();
        t.loadWidget();
        t.message({ type: 'mily:point-selected', id: 'A', carrier: 'test-carrier', name: 'Point A' });

        t.quote.shippingMethod(HOME);
        assert.equal(t.pickupPoint.point(), null, 'an order with another method carries no point');

        t.quote.shippingMethod({ carrier_code: 'tablerate', method_code: 'bestway' });
        assert.equal(t.pickupPoint.point(), null);

        t.quote.shippingMethod(PICKUP);
        assert.equal(t.pickupPoint.point().id, 'A');
        assert.equal(t.view.buttonLabel(), 'Change pickup point');
    });
});

describe('pickup-point view, in a window', () => {
    it('loads the widget only when the shopper opens the window', () => {
        const t = setUp({ display: 'window' });

        t.quote.shippingMethod(PICKUP);
        assert.equal(t.view.inWindow, true);
        assert.equal(t.sessions(), 0);

        t.view.openWindow();
        assert.equal(t.sessions(), 1);
        assert.deepEqual(t.windowCommands, ['openModal']);
    });

    it('closes on a pick and keeps the widget for the next opening', () => {
        const t = setUp({ display: 'window' });
        t.quote.shippingMethod(PICKUP);
        t.view.openWindow();
        t.loadWidget();

        t.message({ type: 'mily:point-selected', id: 'A', carrier: 'test-carrier', name: 'Point A' });
        assert.equal(t.pickupPoint.point().id, 'A');
        assert.equal(t.view.buttonLabel(), 'Change pickup point');
        assert.deepEqual(t.windowCommands, ['openModal', 'closeModal']);

        t.view.openWindow();
        assert.equal(t.sessions(), 1, 'no new session, so the widget still shows the pick');
        assert.equal(t.pickupPoint.point().id, 'A');
    });

    it('stays open while an expired session is replaced', () => {
        const t = setUp({ display: 'window' });
        t.quote.shippingMethod(PICKUP);
        t.view.openWindow();
        t.loadWidget();

        t.message({ type: 'mily:token-expired' });

        assert.equal(t.sessions(), 2);
        assert.deepEqual(t.windowCommands, ['openModal']);
    });

    it('closes when the widget becomes unavailable or the method changes', () => {
        const t = setUp({ display: 'window' });
        t.quote.shippingMethod(PICKUP);
        t.view.openWindow();
        t.loadWidget();

        t.message({ type: 'mily:unavailable' });
        assert.equal(t.view.status(), 'unavailable');
        assert.deepEqual(t.windowCommands, ['openModal', 'closeModal']);

        t.quote.shippingMethod(PICKUP);
        t.view.openWindow();
        t.quote.shippingMethod(HOME);
        assert.deepEqual(t.windowCommands, ['openModal', 'closeModal', 'openModal', 'closeModal']);
    });

    it('sends no close to a window that is not open', () => {
        // Magento keeps such a close pending and runs it on the next opening, which puts the
        // window under its own grey overlay.
        const t = setUp({ display: 'window' });

        t.quote.shippingMethod(PICKUP);
        t.quote.shippingMethod(HOME);
        t.quote.shippingMethod(PICKUP);
        t.view.openWindow();
        t.loadWidget();
        t.message({ type: 'mily:point-selected', id: 'A', carrier: 'test-carrier', name: 'Point A' });
        t.quote.shippingMethod(HOME);

        assert.deepEqual(t.windowCommands, ['openModal', 'closeModal']);
    });

    it('has a fixed frame height, whatever the width of the checkout column', () => {
        const t = setUp({ display: 'window' });

        t.resize(400);

        assert.equal(t.view.frameHeight(), 'min(720px, calc(100vh - 220px))');
    });

    it('is not used on a phone: the widget shows in the checkout', () => {
        const t = setUp({ display: 'window', desktop: false });

        t.quote.shippingMethod(PICKUP);

        assert.equal(t.view.inWindow, false);
        assert.equal(t.sessions(), 1);
    });
});
