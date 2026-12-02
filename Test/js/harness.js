'use strict';

/**
 * Loads one of the module's RequireJS (AMD) scripts in a fresh jsdom window, with its dependencies
 * replaced by the ones a test passes, and keeps the AJAX requests it makes for the test to answer.
 */
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { JSDOM } = require('jsdom');
const createJQuery = require('jquery');

const WEB = path.join(__dirname, '../../view/frontend/web');

/**
 * A Knockout-like observable: call it to read, call it with a value to write.
 *
 * @param {*} value
 * @return {Function}
 */
function observable(value) {
    const subscribers = [];
    const read = function (next) {
        if (arguments.length === 0) {
            return value;
        }
        value = next;
        subscribers.forEach((callback) => callback(next));
    };
    read.subscribe = (callback, context) => subscribers.push(callback.bind(context));

    return read;
}

/** A stand-in for Knockout with what the module's scripts use. */
const ko = {
    observable,
    pureComputed: (read, context) => () => read.call(context)
};

/**
 * @param {Object} options
 * @param {Object} [options.checkoutConfig] window.checkoutConfig
 * @return {{window: Window, $: Function, requests: Object[]}}
 */
function browser(options = {}) {
    const { window } = new JSDOM('<!doctype html><body></body>', { url: 'https://shop.example/checkout/' });
    window.checkoutConfig = options.checkoutConfig || {};
    const $ = createJQuery(window);
    const requests = [];

    // Every request stays open until the test answers it.
    $.ajax = (settings) => {
        const deferred = $.Deferred();
        const request = {
            settings,
            body: typeof settings.data === 'string' ? JSON.parse(settings.data) : settings.data,
            succeed: (data) => deferred.resolve(data),
            fail: (status = 500) => deferred.reject({ status })
        };
        requests.push(request);

        return deferred.promise();
    };

    return { window, $, requests };
}

/**
 * Runs `view/frontend/web/<file>` and returns its module.
 *
 * @param {string} file e.g. 'js/model/point-saver.js'
 * @param {Object} env from browser()
 * @param {Object<string, *>} dependencies by RequireJS name
 * @param {Object<string, *>} [globals] browser globals the script uses, e.g. ResizeObserver
 * @return {*}
 */
function load(file, env, dependencies, globals = {}) {
    let module;
    const define = (names, factory) => {
        module = factory(...names.map((name) => {
            if (name === 'jquery') {
                return env.$;
            }
            if (!(name in dependencies)) {
                throw new Error(`No stand-in for ${name}`);
            }

            return dependencies[name];
        }));
    };
    vm.runInNewContext(fs.readFileSync(path.join(WEB, file), 'utf8'), {
        define,
        window: env.window,
        document: env.window.document,
        JSON,
        ...globals
    });

    return module;
}

/**
 * The module's own pickup-point model, which the other scripts share.
 *
 * @param {Object} env from browser()
 * @return {Object}
 */
function pickupPointModel(env) {
    return load('js/model/pickup-point.js', env, { ko });
}

/**
 * @param {string} id
 * @param {Object} [fields]
 * @return {Object} a point as mily:point-selected gives it
 */
function point(id, fields = {}) {
    return {
        id,
        carrier: 'test-carrier',
        name: `Point ${id}`,
        address: 'Ulica 1',
        town: 'Beograd',
        townId: null,
        kind: 'parcel_locker',
        payByCash: true,
        payByCard: true,
        ...fields
    };
}

/**
 * @param {Object} promise a jQuery promise
 * @return {string} 'pending', 'resolved' or 'rejected'
 */
function state(promise) {
    return promise.state();
}

module.exports = { browser, ko, load, observable, pickupPointModel, point, state };
