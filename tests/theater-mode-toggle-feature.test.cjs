const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'plugin', 'TheaterButton', 'script.js'), 'utf8');
const key = 'avideo.theater.compressed';

function watch({width = 1366, cookie = false, saved = null, blocked = false, live = false} = {}) {
    const writes = [];
    const classes = new Set();
    const attrs = {};
    const principal = {};
    const bottom = {};
    const top = {parentNode: principal};
    const button = {
        contains(element) { return element === this; },
        focus() { document.activeElement = this; }
    };
    const elements = {modeYoutubePrincipal: principal, modeYoutubeBottomContent: bottom, avideoTheaterButton: button};
    if (!live) elements.modeYoutubeTop = top;
    const document = {activeElement: null, getElementById(id) { return elements[id] || null; }};
    let resize;
    let pending;
    let ready;
    const window = {innerWidth: width, avideoTheaterLabels: {expand: 'Agrandir', compress: 'Réduire'}};
    function $(element) {
        if (typeof element === 'function') {
            ready = element;
            return;
        }
        return {
            toggleClass(name, enabled) {
                if (enabled) classes.add(name);
                else classes.delete(name);
                return this;
            },
            attr(name, value) { attrs[name] = value; return this; },
            find(selector) { assert.equal(selector, '.vjs-control-text'); return this; },
            text(value) { attrs.text = value; return this; },
            prependTo(target) {
                assert.equal(element, top);
                top.parentNode = target;
                document.activeElement = null;
                return this;
            },
            on(event, handler) {
                assert.equal(element, window);
                assert.equal(event, 'resize');
                resize = handler;
            }
        };
    }
    const context = {
        $, window, document, isCompressed: cookie,
        localStorage: {
            getItem(name) {
                assert.equal(name, key);
                if (blocked) throw new Error('blocked');
                return saved;
            },
            setItem(name, value) {
                if (blocked) throw new Error('blocked');
                writes.push([name, value]);
                saved = value;
            }
        },
        Cookies: {set(name, value, options) { writes.push([name, value, options.path, options.expires]); }},
        setTimeout(fn) { pending = fn; return 1; },
        clearTimeout() { pending = undefined; }
    };
    vm.runInNewContext(source, context);
    assert.equal(typeof context.applyTheater, 'function');
    ready();
    return {context, button, document, attrs, writes, classes, top, bottom, principal, elements,
        resize(next) { window.innerWidth = next; resize(); pending(); }};
}

test('user toggles move the player, restore focus and save both choices', () => {
    const page = watch();
    assert.equal(page.attrs['aria-pressed'], 'false');
    assert.equal(page.attrs.title, 'Agrandir');
    assert.deepEqual(page.writes, []);
    page.button.focus();
    page.context.toogleEC();
    assert.equal(page.top.parentNode, page.bottom);
    assert.equal(page.document.activeElement, page.button);
    assert.ok(page.classes.has('ypt-is-compressed'));
    assert.ok(page.classes.has('ypt-expand'));
    assert.equal(page.attrs.title, 'Réduire');
    assert.equal(page.attrs.text, page.attrs.title);
    assert.equal(page.attrs['aria-pressed'], 'true');
    page.context.toogleEC();
    assert.equal(page.document.activeElement, page.button);
    assert.equal(page.top.parentNode, page.principal);
    assert.ok(page.classes.has('ypt-is-expanded'));
    assert.ok(!page.classes.has('ypt-is-compressed'));
    assert.deepEqual(page.writes, [[key, '1'], ['compress', true, '/', 365], [key, '0'], ['compress', false, '/', 365]]);
});

test('stored choices override cookies and survive responsive layout changes without writes', () => {
    const page = watch({saved: '1'});
    assert.equal(page.context.isCompressed, true);
    for (const width of [991, 800, 390]) {
        page.resize(width);
        assert.equal(page.context.isCompressed, false);
        assert.equal(page.top.parentNode, page.principal);
    }
    page.resize(992);
    assert.equal(page.context.isCompressed, true);
    assert.deepEqual(page.writes, []);
    assert.equal(watch({saved: '0', cookie: true}).context.isCompressed, false);
    assert.equal(watch({saved: 'invalid', cookie: true}).context.isCompressed, true);
    assert.equal(watch({cookie: true}).context.isCompressed, true);
});

test('phone and tablet actions leave the desktop choice and normal layout intact', () => {
    for (const width of [390, 768, 800, 991]) {
        for (const blocked of [false, true]) {
            const page = watch({width, saved: '1', cookie: true, blocked});
            assert.equal(page.context.isCompressed, false);
            for (const action of ['compress', 'expand', 'toogleEC']) {
                page.context[action]();
                assert.equal(page.context.isCompressed, false);
                assert.equal(page.top.parentNode, page.principal);
                assert.deepEqual(page.writes, []);
            }
            page.resize(992);
            assert.equal(page.context.isCompressed, true);
            assert.deepEqual(page.writes, []);
            page.context.expand();
            assert.equal(page.context.isCompressed, false);
            assert.deepEqual(page.writes.at(-1), ['compress', false, '/', 365]);
        }
    }
});

test('blocked storage keeps the user choice through resize and uses the cookie', () => {
    const page = watch({blocked: true});
    page.context.compress();
    page.resize(991);
    page.resize(1200);
    assert.equal(page.context.isCompressed, true);
    assert.deepEqual(page.writes, [['compress', true, '/', 365]]);
    page.context.expand();
    assert.equal(page.context.isCompressed, false);
});

test('live pages leave the watch preference alone', () => {
    const page = watch({live: true, saved: '1'});
    page.context.toogleEC();
    assert.equal(page.context.isCompressed, false);
    assert.deepEqual(page.writes, []);
    assert.equal(page.classes.size, 0);
});
