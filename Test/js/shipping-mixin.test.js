'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { describe, it } = require('node:test');
const assert = require('node:assert/strict');
const { browser, load, observable, pickupPointModel, point } = require('./harness');

function setUp() {
    const env = browser();
    const pickupPoint = pickupPointModel(env);
    const quote = { shippingMethod: observable(null) };
    const mixin = load('js/view/shipping-mixin.js', env, {
        'Mily_OohWidget/js/model/pickup-point': pickupPoint,
        'Magento_Checkout/js/model/quote': quote,
        'mage/translate': (text) => text
    });
    const shipping = mixin({ extend: (component) => component });
    const view = Object.create(shipping);
    view.errorValidationMessage = observable(false);
    // The checkout's own initialize drops any message when the shipping method is set.
    view._super = () => quote.shippingMethod.subscribe(() => view.errorValidationMessage(false));
    view.initialize();
    view._super = () => true;

    return { view, pickupPoint, quote };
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

    it('keeps asking for a point when saving a new address sets the same method again', () => {
        const t = setUp();
        t.pickupPoint.required(true);
        t.view.validateShippingInformation();

        t.quote.shippingMethod({ carrier_code: 'milyooh', method_code: 'pickup' });
        assert.equal(t.view.errorValidationMessage(), 'Select pickup point');
    });

    it('shows no message when a method is set before the shopper goes on', () => {
        const t = setUp();
        t.pickupPoint.required(true);

        t.quote.shippingMethod({ carrier_code: 'milyooh', method_code: 'pickup' });
        assert.equal(t.view.errorValidationMessage(), false);
    });

    it('drops the message when the method no longer needs a point', () => {
        const t = setUp();
        t.pickupPoint.required(true);
        t.view.validateShippingInformation();

        t.pickupPoint.required(false);
        assert.equal(t.view.errorValidationMessage(), false);
    });

    it('runs the checkout\'s own validation, which copies the address form to the quote, also without a point', () => {
        const t = setUp();
        const calls = [];
        t.view._super = (hideError) => {
            calls.push(hideError);

            return true;
        };
        t.pickupPoint.required(true);

        assert.equal(t.view.validateShippingInformation(true), false);
        assert.deepEqual(calls, [true]);
    });

    it('fails when the checkout\'s own validation fails, also with a point', () => {
        const t = setUp();
        t.view._super = () => false;
        t.pickupPoint.required(true);
        t.pickupPoint.point(point('A'));

        assert.equal(t.view.validateShippingInformation(), false);
    });

    it('asks for no point on a background validation', () => {
        const t = setUp();
        t.pickupPoint.required(true);

        assert.equal(t.view.validateShippingInformation(true), false);
        assert.equal(t.view.errorValidationMessage(), false);
    });

    it('asks for no point while a method is picked, only once the shopper goes on', () => {
        const t = setUp();
        t.pickupPoint.required(true);
        // Amasty One Step Checkout validates without hideError when a method is picked.
        t.view._super = (method) => (method ? t.view.validateShippingInformation() : true);
        const rate = { carrier_code: 'milyooh', method_code: 'milyooh', _super: t.view._super };

        // The checkout's click binding calls it with the rate as this.
        t.view.selectShippingMethod.call(rate, rate);
        assert.equal('pickingMethod' in rate, false);
        assert.equal(t.view.errorValidationMessage(), false);

        assert.equal(t.view.validateShippingInformation(), false);
        assert.equal(t.view.errorValidationMessage(), 'Select pickup point');
    });

    it('loads after Amasty One Step Checkout, so its mixin wraps Amasty\'s', () => {
        const moduleXml = fs.readFileSync(path.join(__dirname, '../../etc/module.xml'), 'utf8');

        assert.match(moduleXml, /<module name="Amasty_CheckoutCore"\s*\/>/);
    });

    it('keeps a message that is not its own', () => {
        const t = setUp();
        t.view.errorValidationMessage('Please specify a shipping method.');

        t.pickupPoint.point(point('A'));
        assert.equal(t.view.errorValidationMessage(), 'Please specify a shipping method.');
    });
});
