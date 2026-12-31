'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const dir = path.join(__dirname, '..', 'plugin', 'Hotkeys');

function el(tag) {
    return {
        tagName: String(tag).toUpperCase(),
        children: [],
        hidden: false,
        appendChild(c) { this.children.push(c); c.parentNode = this; return c; },
        setAttribute() {},
        addEventListener() {},
        focus() {},
    };
}

function count(node, tag) {
    let n = node.tagName === tag ? 1 : 0;
    for (const c of node.children || []) n += count(c, tag);
    return n;
}

function load(labels, fullscreenElement) {
    const src = fs.readFileSync(path.join(dir, 'shortcutsHelp.js'), 'utf8');
    const body = el('body');
    const sandbox = {
        document: {
            readyState: 'complete',
            body,
            activeElement: null,
            fullscreenElement: fullscreenElement || null,
            addEventListener() {},
            querySelectorAll() { return []; },
            createElement: el,
            contains() { return true; },
        },
    };
    sandbox.window = sandbox;
    vm.runInNewContext(src, sandbox);
    if (labels) sandbox.window.avideoShortcutsLabels = labels;
    return { api: sandbox.window.avideoKeyboardShortcuts, body };
}

test('help key detection', () => {
    const { api } = load();
    const div = { tagName: 'DIV' };
    assert.equal(api.isHelpKey({ key: '?', target: div }), true);
    assert.equal(api.isHelpKey({ key: '?', target: { tagName: 'INPUT' } }), false);
    assert.equal(api.isHelpKey({ key: '?', ctrlKey: true, target: div }), false);
});

test('a typed slash never opens the help, even with Shift on the Slash key', () => {
    const { api } = load();
    const div = { tagName: 'DIV' };
    assert.equal(api.isHelpKey({ key: '/', code: 'Slash', shiftKey: true, target: div }), false);
    assert.equal(api.isHelpKey({ key: '/', code: 'Slash', shiftKey: false, target: div }), false);
});

test('labels set after the script loaded are listed', () => {
    const { api, body } = load({
        title: 'T', close: 'C',
        items: [1, 2, 3, 4, 5, 6].map((i) => ({ keys: ['k' + i], label: 'l' + i })),
    });
    api.open();
    assert.equal(count(body, 'LI'), 6);
});

test('built-in list is used when labels are missing', () => {
    const { api, body } = load();
    api.open();
    assert.ok(count(body, 'LI') >= 5);
});

test('in fullscreen the dialog is attached to the fullscreen element', () => {
    const fs1 = el('div');
    const { api, body } = load(null, fs1);
    api.open();
    assert.ok(count(fs1, 'LI') >= 5);
    assert.equal(count(body, 'LI'), 0);
});
