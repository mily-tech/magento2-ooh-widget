'use strict';

const { describe, it } = require('node:test');
const assert = require('node:assert/strict');
const { browser, load, pickupPointModel, point } = require('./harness');

/**
 * place-order-mixin.js around a stand-in for Magento's place-order model; `saved` is the deferred
 * point-saver's whenSaved() returns, `answer` the one the order request returns.
 */
function setUp() {
    const env = browser();
    const pickupPoint = pickupPointModel(env);
    const saved = env.$.Deferred();
    const answer = env.$.Deferred();
    const placed = [];
    const loader = { started: 0 };
    const mixin = load('js/model/place-order-mixin.js', env, {
        'mage/utils/wrapper': {
            wrap: (original, wrapper) => (...args) => wrapper(original, ...args)
        },
        'Magento_Checkout/js/model/full-screen-loader': {
            startLoader: () => { loader.started += 1; },
            stopLoader: () => { loader.started -= 1; }
        },
        'Mily_OohWidget/js/model/pickup-point': pickupPoint,
        'Mily_OohWidget/js/model/point-saver': { whenSaved: () => saved.promise() }
    });
    const placeOrder = mixin((serviceUrl, payload) => {
        placed.push(payload);

        return answer.promise();
    });

    return { pickupPoint, saved, answer, placeOrder, placed, loader };
}

/** @return {Object} a fresh payload, as Magento's payment method view builds it */
const payload = () => ({
    cartId: 'abc',
    paymentMethod: { method: 'checkmo', extension_attributes: { agreement_ids: ['1'] } }
});

/** What goes to the server; the script's objects come from another realm. */
const sent = (value) => JSON.parse(JSON.stringify(value));

const POINT_B = {
    id: 'B',
    carrier: 'test-carrier',
    name: 'Point B',
    address: 'Ulica 1',
    town: 'Beograd',
    town_id: null,
    kind: 'parcel_locker',
    pay_by_cash: false,
    pay_by_card: true
};

describe('place-order-mixin', () => {
    it('places the order with the picked point once the saves in flight are done', () => {
        const t = setUp();
        const original = payload();
        t.pickupPoint.required(true);
        t.pickupPoint.point(point('B', { payByCash: false }));

        const order = t.placeOrder('/payment-information', original);
        assert.equal(t.loader.started, 1);
        assert.equal(t.placed.length, 0);

        t.saved.resolve();
        assert.equal(t.loader.started, 0);
        assert.deepEqual(sent(t.placed[0].paymentMethod.extension_attributes), {
            agreement_ids: ['1'],
            mily_ooh_point: POINT_B
        });
        assert.deepEqual(original, payload(), 'the caller\'s payload is left as it was');

        assert.equal(order.state(), 'pending');
        t.answer.resolve('order-1');
        assert.equal(order.state(), 'resolved');
    });

    it('places the order with the point even when the point could not be saved on its own', () => {
        const t = setUp();
        t.pickupPoint.required(true);
        t.pickupPoint.point(point('B', { payByCash: false }));

        t.placeOrder('/payment-information', payload());
        t.saved.reject();

        assert.deepEqual(sent(t.placed[0].paymentMethod.extension_attributes.mily_ooh_point), POINT_B);
        assert.equal(t.loader.started, 0);
    });

    it('hands a failed order on to the checkout', () => {
        const t = setUp();
        t.pickupPoint.required(true);
        t.pickupPoint.point(point('B'));
        const failures = [];

        const order = t.placeOrder('/payment-information', payload());
        order.fail((response) => failures.push(response.status));
        t.saved.resolve();
        t.answer.reject({ status: 400 });

        assert.equal(order.state(), 'rejected');
        assert.deepEqual(failures, [400]);
    });

    it('places an order for another shipping method as it is, without waiting', () => {
        const t = setUp();
        t.pickupPoint.point(point('LEFTOVER'));

        t.placeOrder('/payment-information', payload());

        assert.deepEqual(t.placed, [payload()]);
        assert.equal(t.loader.started, 0);
    });

    it('sends no point with an order when none is picked', () => {
        const t = setUp();
        t.pickupPoint.required(true);

        t.placeOrder('/payment-information', payload());
        t.saved.resolve();

        assert.deepEqual(t.placed, [payload()]);
    });
});
