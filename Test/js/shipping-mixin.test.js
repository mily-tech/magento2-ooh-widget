'use strict';

const { describe, it } = require('node:test');
const assert = require('node:assert/strict');
const { browser, load, observable, pickupPointModel, point } = require('./harness');

function setUp() {
    const env = browser();
    const pickupPoint = pickupPointModel(env);
    const mixin = load('js/view/shipping-mixin.js', env, {
        'Mily_OohWidget/js/model/pickup-point': pickupPoint,
        'mage/translate': (text) => text
    });
    const shipping = mixin({ extend: (component) => component });
    const view = Object.create(shipping);
    view._super = () => true;
    view.errorValidationMessage = observable(false);
    view.initialize();

    return { view, pickupPoint };
}

describe('shipping mixin', () => {
    it('asks for a point, and drops the message once one is picked', () => {
        const t = setUp();
        t.pickupPoint.required(true);

        assert.equal(t.view.validateShippingInformation(), false);
        assert.equal(t.view.errorValidationMessage(), 'Select pickup point');

        t.pickupPoint.point(point('A'));
        assert.equal(t.view.errorValidationMessage(), false);
    });

    it('drops the message when the method no longer needs a point', () => {
        const t = setUp();
        t.pickupPoint.required(true);
        t.view.validateShippingInformation();

        t.pickupPoint.required(false);
        assert.equal(t.view.errorValidationMessage(), false);
    });

    it('keeps a message that is not its own', () => {
        const t = setUp();
        t.view.errorValidationMessage('Please specify a shipping method.');

        t.pickupPoint.point(point('A'));
        assert.equal(t.view.errorValidationMessage(), 'Please specify a shipping method.');
    });
});
