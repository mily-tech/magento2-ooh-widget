'use strict';

const { describe, it } = require('node:test');
const assert = require('node:assert/strict');
const { browser, load, pickupPointModel, point, state } = require('./harness');

/**
 * point-saver.js with its stand-ins.
 *
 * @param {Object} [milyOoh] checkoutConfig.milyOoh
 */
function setUp(milyOoh = {}) {
    const env = browser({ checkoutConfig: { milyOoh: { pointUrl: '/mily_ooh/point/save', ...milyOoh } } });
    const pickupPoint = pickupPointModel(env);
    const paymentReloads = [];
    const saver = load('js/model/point-saver.js', env, {
        'Mily_OohWidget/js/model/pickup-point': pickupPoint,
        'Magento_Checkout/js/action/get-payment-information': () => {
            const deferred = env.$.Deferred();
            paymentReloads.push(deferred);

            return deferred;
        }
    });

    return {
        env,
        pickupPoint,
        saver,
        paymentReloads,
        /** Point saves sent so far, by point ID. */
        saves: () => env.requests.map((request) => request.body.point.id),
        last: () => env.requests[env.requests.length - 1],
        /** A shipping information request the checkout sends with the given point ID, or none. */
        shippingSave(pointId, status = 200) {
            const body = { addressInformation: {} };
            if (pointId) {
                body.addressInformation.extension_attributes = { mily_ooh_point: { id: pointId, carrier: 'test-carrier' } };
            }
            const settings = { url: '/rest/default/V1/guest-carts/abc/shipping-information', data: JSON.stringify(body) };
            const $document = env.$(env.window.document);

            $document.trigger('ajaxSend', [{}, settings]);

            return () => $document.trigger('ajaxComplete', [{ status }, settings]);
        }
    };
}

describe('point-saver', () => {
    it('sends a picked point with what the shop server takes', () => {
        const t = setUp();

        t.pickupPoint.point(point('A', { payByCash: false }));

        assert.deepEqual(t.saves(), ['A']);
        assert.equal(t.last().settings.url, '/mily_ooh/point/save');
        assert.equal(t.last().settings.contentType, 'application/json');
        assert.deepEqual(t.last().body.point, {
            id: 'A',
            carrier: 'test-carrier',
            name: 'Point A',
            address: 'Ulica 1',
            town: 'Beograd',
            town_id: null,
            kind: 'parcel_locker',
            pay_by_cash: false,
            pay_by_card: true
        });
    });

    it('sends one request at a time and the last pick wins when the point changes during a save', () => {
        const t = setUp();

        t.pickupPoint.point(point('A'));
        t.pickupPoint.point(point('B'));
        t.pickupPoint.point(point('C'));
        assert.deepEqual(t.saves(), ['A']);

        t.last().succeed({ saved: true });
        assert.deepEqual(t.saves(), ['A', 'C']);

        t.last().succeed({ saved: true });
        assert.equal(state(t.saver.whenSaved()), 'resolved');
    });

    it('sends the point again when a shipping save completes during a point save', () => {
        const t = setUp();
        t.pickupPoint.point(point('A'));

        // The shipping save carried an older point; the server may apply it after A.
        t.shippingSave('OLD')();
        t.env.requests[0].succeed({ saved: true });

        assert.deepEqual(t.saves(), ['A', 'A']);
        t.last().succeed({ saved: true });
        assert.equal(state(t.saver.whenSaved()), 'resolved');
    });

    it('takes a shipping save that carried the shown point as saved', () => {
        const t = setUp();
        t.pickupPoint.point(point('A'));
        t.env.requests[0].succeed({ saved: false });

        t.shippingSave('A')();

        assert.deepEqual(t.saves(), ['A']);
        assert.equal(state(t.saver.whenSaved()), 'resolved');
    });

    it('does not take a failed shipping save as saved', () => {
        const t = setUp();
        t.pickupPoint.point(point('A'));
        t.last().succeed({ saved: false });

        t.shippingSave('A', 500)();
        const saved = t.saver.whenSaved();

        assert.deepEqual(t.saves(), ['A', 'A']);
        assert.equal(state(saved), 'pending');
    });

    it('does not take a point the server left unsaved as saved', () => {
        const t = setUp();
        t.pickupPoint.point(point('A'));
        t.last().succeed({ saved: false });

        const saved = t.saver.whenSaved();
        assert.deepEqual(t.saves(), ['A', 'A']);

        t.last().succeed({ saved: false });
        assert.equal(state(saved), 'rejected');
    });

    it('lets an order through after a saved point is cleared', () => {
        const t = setUp();
        t.pickupPoint.point(point('A'));
        t.last().succeed({ saved: true });

        t.pickupPoint.point(null);

        assert.equal(state(t.saver.whenSaved()), 'resolved');
        assert.deepEqual(t.saves(), ['A']);
    });

    it('clears the point on the quote when asked to forget it, and saves the same point again', () => {
        const t = setUp();
        t.pickupPoint.point(point('A'));
        t.last().succeed({ saved: true });

        t.pickupPoint.point(null);
        t.saver.forget();
        assert.deepEqual(t.last().body, { clear: true });

        t.pickupPoint.point(point('A'));
        assert.equal(t.env.requests.length, 3);
        assert.equal(t.last().body.point.id, 'A');
    });

    it('sends a failed save once more, then stops', () => {
        const t = setUp();
        t.pickupPoint.point(point('A'));

        t.last().fail();
        assert.deepEqual(t.saves(), ['A', 'A']);

        t.last().fail();
        assert.deepEqual(t.saves(), ['A', 'A']);
    });

    it('waits before an order while a point save is in flight', () => {
        const t = setUp();
        t.pickupPoint.point(point('A'));

        const saved = t.saver.whenSaved();
        assert.equal(state(saved), 'pending');

        t.last().succeed({ saved: true });
        assert.equal(state(saved), 'resolved');
    });

    it('waits before an order while a shipping save is in flight', () => {
        const t = setUp();
        t.pickupPoint.point(point('A'));
        t.last().succeed({ saved: true });

        const complete = t.shippingSave('OLD');
        const saved = t.saver.whenSaved();
        assert.equal(state(saved), 'pending');

        complete();
        // The shipping save carried OLD, so A is sent again before the order goes.
        assert.deepEqual(t.saves(), ['A', 'A']);
        assert.equal(state(saved), 'pending');

        t.last().succeed({ saved: true });
        assert.equal(state(saved), 'resolved');
    });

    it('tries once more before an order, and rejects when that fails too', () => {
        const t = setUp();
        t.pickupPoint.point(point('A'));
        t.last().fail();
        t.last().fail();

        const saved = t.saver.whenSaved();
        assert.deepEqual(t.saves(), ['A', 'A', 'A']);
        assert.equal(state(saved), 'pending');

        t.last().fail();
        // The failed try earns one retry of its own.
        t.last().fail();
        assert.equal(state(saved), 'rejected');
    });

    it('does not send again the point the quote already has', () => {
        const t = setUp({ point: point('A') });

        t.pickupPoint.point(point('A'));
        assert.deepEqual(t.saves(), []);
        assert.equal(state(t.saver.whenSaved()), 'resolved');

        t.pickupPoint.point(point('B'));
        assert.deepEqual(t.saves(), ['B']);
    });

    it('lets an order without a picked point through', () => {
        const t = setUp();

        assert.equal(state(t.saver.whenSaved()), 'resolved');
        assert.deepEqual(t.saves(), []);
    });

    it('lets an order through when the point is cleared while it waits', () => {
        const t = setUp();
        t.pickupPoint.point(point('A'));
        const saved = t.saver.whenSaved();

        t.pickupPoint.point(null);
        t.last().fail();

        assert.equal(state(saved), 'resolved');
    });

    it('reloads payment methods after a save only when cash on delivery can be hidden', () => {
        const off = setUp();
        off.pickupPoint.point(point('A'));
        off.last().succeed({ saved: true });
        assert.equal(off.paymentReloads.length, 0);

        const on = setUp({ hidesCashOnDelivery: true });
        on.pickupPoint.point(point('A'));
        on.last().succeed({ saved: true });
        assert.equal(on.paymentReloads.length, 1);
    });

    it('runs one payment reload at a time and one more for the saves that came meanwhile', () => {
        const t = setUp({ hidesCashOnDelivery: true });
        t.pickupPoint.point(point('A'));
        t.last().succeed({ saved: true });
        t.pickupPoint.point(point('B'));
        t.last().succeed({ saved: true });
        t.pickupPoint.point(point('C'));
        t.last().succeed({ saved: true });
        assert.equal(t.paymentReloads.length, 1);

        t.paymentReloads[0].resolve();
        assert.equal(t.paymentReloads.length, 2);
    });
});
