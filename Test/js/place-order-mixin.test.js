'use strict';

const { describe, it } = require('node:test');
const assert = require('node:assert/strict');
const { browser, load, pickupPointModel, point, state } = require('./harness');

/** jQuery 3 runs `then` callbacks a task later, and a chain takes a few. */
const tick = () => new Promise((resolve) => setTimeout(resolve, 20));

/**
 * place-order-mixin.js around a stand-in for Magento's place-order model; `saved` is the deferred
 * point-saver's whenSaved() returns.
 */
function setUp() {
    const env = browser();
    const pickupPoint = pickupPointModel(env);
    const saved = env.$.Deferred();
    const placed = [];
    const errors = [];
    const loader = { started: 0 };
    const mixin = load('js/model/place-order-mixin.js', env, {
        'mage/utils/wrapper': {
            wrap: (original, wrapper) => (...args) => wrapper(original, ...args)
        },
        'Magento_Checkout/js/model/full-screen-loader': {
            startLoader: () => { loader.started += 1; },
            stopLoader: () => { loader.started -= 1; }
        },
        'Magento_Ui/js/model/messageList': { addErrorMessage: (error) => errors.push(error.message) },
        'Mily_OohWidget/js/model/pickup-point': pickupPoint,
        'Mily_OohWidget/js/model/point-saver': { whenSaved: () => saved.promise() },
        'mage/translate': (text) => text
    });
    const placeOrder = mixin((serviceUrl, payload) => {
        placed.push(payload);

        return env.$.Deferred().resolve('order-1').promise();
    });

    return { pickupPoint, saved, placeOrder, placed, errors, loader };
}

/** @return {Object} a fresh payload, as Magento's payment method view builds it */
const payload = () => ({
    cartId: 'abc',
    paymentMethod: { method: 'checkmo', extension_attributes: { agreement_ids: ['1'] } }
});

describe('place-order-mixin', () => {
    it('places the order with the picked point once it is saved', async () => {
        const t = setUp();
        const sent = payload();
        t.pickupPoint.required(true);
        t.pickupPoint.point(point('B', { payByCash: false }));

        const order = t.placeOrder('/payment-information', sent);
        assert.equal(t.loader.started, 1);
        await tick();
        assert.equal(t.placed.length, 0);

        t.saved.resolve();
        await tick();
        assert.equal(state(order), 'resolved');
        // Through JSON, as it goes to the server: the script's objects come from another realm.
        assert.deepEqual(JSON.parse(JSON.stringify(t.placed[0].paymentMethod.extension_attributes)), {
            agreement_ids: ['1'],
            mily_ooh_point: {
                id: 'B',
                carrier: 'test-carrier',
                name: 'Point B',
                address: 'Ulica 1',
                town: 'Beograd',
                town_id: null,
                kind: 'parcel_locker',
                pay_by_cash: false,
                pay_by_card: true
            }
        });
        assert.deepEqual(sent, payload(), 'the caller\'s payload is left as it was');
        assert.equal(t.loader.started, 0);
    });

    it('stops with a message when the point cannot be saved', async () => {
        const t = setUp();
        t.pickupPoint.required(true);
        t.pickupPoint.point(point('B'));

        const order = t.placeOrder('/payment-information', payload(), undefined);
        t.saved.reject();
        await tick();

        assert.equal(state(order), 'rejected');
        assert.equal(t.placed.length, 0);
        assert.deepEqual(t.errors, ['The pickup point could not be saved. Select it again.']);
        assert.equal(t.loader.started, 0);
    });

    it('places an order for another shipping method as it is, without waiting', () => {
        const t = setUp();
        t.pickupPoint.point(point('LEFTOVER'));

        t.placeOrder('/payment-information', payload());

        assert.deepEqual(t.placed, [payload()]);
        assert.equal(t.loader.started, 0);
    });

    it('sends no point with an order when none is picked', async () => {
        const t = setUp();
        t.pickupPoint.required(true);

        t.placeOrder('/payment-information', payload());
        t.saved.resolve();
        await tick();

        assert.deepEqual(t.placed, [payload()]);
    });
});
