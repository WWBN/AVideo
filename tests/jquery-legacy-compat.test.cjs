const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.join(__dirname, '..');

test('bundled Bootstrap accepts jQuery 4 without changing its reported version', () => {
    for (const name of ['bootstrap.js', 'bootstrap.min.js']) {
        const source = fs.readFileSync(path.join(root, 'view/bootstrap/js', name), 'utf8');
        const end = source.indexOf('}(jQuery)');
        const minEnd = source.indexOf('}()');
        const guard = source.slice(0, name === 'bootstrap.js' ? end + '}(jQuery);'.length : minEnd + 3);
        assert.ok(guard.includes('requires jQuery'), name);
        const jQuery = {fn: {jquery: '4.1.0'}};
        assert.doesNotThrow(() => vm.runInNewContext(guard, {jQuery}), name);
        assert.equal(jQuery.fn.jquery, '4.1.0');
        assert.throws(() => vm.runInNewContext(guard, {jQuery: {fn: {jquery: '1.8.3'}}}), /requires jQuery/);
    }
});

test('legacy library helpers are available on jQuery 4 and existing implementations stay intact', () => {
    const source = fs.readFileSync(path.join(root, 'view/js/jquery-legacy-compat.js'), 'utf8');
    const jQuery = {};
    vm.runInNewContext(source, {jQuery});
    assert.equal(jQuery.isFunction(() => {}), true);
    assert.equal(jQuery.isFunction({}), false);
    assert.equal(jQuery.isArray([]), true);
    assert.equal(jQuery.type('image'), 'string');
    assert.equal(jQuery.type([]), 'array');
    assert.equal(jQuery.type(null), 'null');
    assert.equal(jQuery.type(undefined), 'undefined');
    assert.equal(jQuery.camelCase('scroll-height'), 'scrollHeight');
    const window = {}; window.window = window;
    assert.equal(jQuery.isWindow(window), true);
    assert.equal(jQuery.isWindow({}), false);
    assert.equal(jQuery.trim, undefined, 'application code must use native trim');
    const existing = () => 'original';
    jQuery.isFunction = existing;
    vm.runInNewContext(source, {jQuery});
    assert.equal(jQuery.isFunction, existing);
});

test('Bootstrap tooltips accept jQuery 4 data dictionaries without allowing sanitizer overrides', () => {
    for (const name of ['bootstrap.js', 'bootstrap.min.js']) {
        const source = fs.readFileSync(path.join(root, 'view/bootstrap/js', name), 'utf8').replace(/\r\n/g, '\n');
        const minified = name.endsWith('.min.js');
        const marker = minified ? '.prototype.getOptions=' : 'Tooltip.prototype.getOptions = ';
        const start = source.indexOf(marker) + marker.length;
        const end = source.indexOf(minified ? ',m.prototype.getDelegateOptions' : '\n\n  Tooltip.prototype.getDelegateOptions', start);
        const expression = source.slice(start, end).trim();
        const $ = {inArray: (value, array) => array.indexOf(value), extend: Object.assign};
        const disallowed = ['sanitize', 'whiteList', 'sanitizeFn'];
        const sanitize = value => value;
        const getOptions = vm.runInNewContext('(' + expression + ')', {
            $, g: $, DISALLOWED_ATTRIBUTES: disallowed, o: disallowed, sanitizeHtml: sanitize, n: sanitize
        });
        const data = Object.assign(Object.create(null), {title: 'Browser QA', sanitize: false, whiteList: {}, sanitizeFn() {}});
        const options = getOptions.call({$element: {data: () => data}, getDefaults: () => ({sanitize: true, template: 'safe'})}, {});
        assert.equal(options.title, 'Browser QA', name);
        assert.equal(options.sanitize, true, name);
        assert.equal(options.whiteList, undefined, name);
        assert.equal(options.sanitizeFn, undefined, name);
    }
});
