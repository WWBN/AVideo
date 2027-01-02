const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'plugin', 'AI', file), 'utf8');
const source = read('View/costConfirm.js');
const start = source.indexOf('function estimate(');
const end = source.indexOf('var dialog;', start);
assert.ok(start >= 0 && end > start);
const helpers = vm.runInNewContext(source.slice(start, end) + '\n({estimate, duration})');

test('per-minute rates use fractional minutes and selected language count', () => {
    const config = {durationSeconds: 45, prices: {translation: 2, captions: 0.00004}};
    assert.equal(helpers.estimate(config, 'translation', 3), 4.5);
    assert.equal(helpers.estimate(config, 'captions', 1), 0.00003);
    assert.equal(helpers.duration(45, '?'), '00:45');
    assert.equal(helpers.duration(3661, '?'), '61:01');
    assert.equal(helpers.duration(null, '?'), '?');
});

test('configured local prices match the existing user charge units', () => {
    const config = {durationSeconds: 45, localPrices: {description: 1, captions: 0.3, translation: 0.1, dubbing: 0.02, all: 2}};
    assert.equal(helpers.estimate(config, 'description', 1), 1);
    assert.equal(helpers.estimate(config, 'captions', 1), 0.3);
    assert.equal(helpers.estimate(config, 'translation', 3), 0.3);
    assert.equal(helpers.estimate(config, 'dubbing', 1), 0.9);
    assert.equal(helpers.estimate(config, 'all', 1), 2);
    config.durationSeconds = null;
    assert.equal(helpers.estimate(config, 'dubbing', 1), 12);
});

test('unavailable or malformed inputs never produce an invented estimate', () => {
    for (const rate of [undefined, null, -1, NaN, Infinity, '', '2', true]) {
        assert.equal(helpers.estimate({durationSeconds: 45, prices: {description: rate}}, 'description', 1), null);
    }
    assert.equal(helpers.estimate({prices: null, localPrices: {}, durationSeconds: 45}, 'description', 1), null);
    assert.equal(helpers.estimate({prices: {captions: 1}, durationSeconds: null}, 'captions', 1), null);
    assert.equal(helpers.estimate({prices: {captions: 0}, durationSeconds: 45}, 'captions', 1), 0);
    for (const units of [0, -1, 1.5, Infinity]) {
        assert.equal(helpers.estimate({localPrices: {translation: 1}}, 'translation', units), null);
    }
});

test('capture opens the modal explicitly, validates languages and replays once', () => {
    let listener;
    let started = 0;
    let selected = 0;
    const nodes = [];
    const document = {
        body: {},
        addEventListener(type, callback, capture) {
            assert.equal(type, 'click');
            assert.equal(capture, true);
            listener = callback;
        },
        querySelectorAll() { return {length: selected}; }
    };
    function $(markup) {
        const events = {};
        const node = {
            markup, events, attrs: {}, visible: true,
            appendTo(parent) { this.container = parent; return this; },
            addClass(name) { this.name = name; return this; },
            text(value) { this.value = value; return this; },
            parent() { return this.container; },
            toggle(value) { this.visible = value; return this; },
            on(name, callback) { events[name] = callback; return this; },
            prop(key, value) { if (arguments.length === 1) return this[key]; this[key] = value; return this; },
            attr(key, value) { this.attrs[key] = value; return this; },
            removeAttr(key) { delete this.attrs[key]; return this; },
            focus() { document.activeElement = this; },
            modal(option) {
                if (option === 'show' || option === 'hide') {
                    this.visible = option === 'show';
                    events[this.visible ? 'shown.bs.modal' : 'hidden.bs.modal']();
                }
                return this;
            }
        };
        node[0] = node;
        nodes.push(node);
        return node;
    }
    const config = {
        durationSeconds: 45, balance: 1, prices: {translation: 2},
        walletUrl: 'https://example.test/wallet',
        labels: {translation: 'Translate', unknown: 'Unknown', selectLanguage: 'Choose a language', low: 'Low', missing: 'Missing'}
    };
    const window = {aiCostConfirm: config, location: {href: 'https://example.test/', origin: 'https://example.test'}};
    vm.runInNewContext(source, {document, window, $, URL});
    const button = {
        dataset: {aiAction: 'translation', aiUnits: 'languages'}, isConnected: true,
        focus() { document.activeElement = this; },
        click() {
            let prevented = false;
            let stopped = false;
            listener({target: {closest: () => button}, preventDefault() { prevented = true; }, stopImmediatePropagation() { stopped = true; }});
            assert.equal(prevented, stopped);
            if (!prevented) started++;
        }
    };
    button.click();
    const find = name => nodes.find(node => node.markup.includes(name));
    const confirm = find('ai-cost-confirm');
    const cancel = find('ai-cost-cancel');
    const wallet = find('ai-cost-wallet');
    const warning = find('ai-cost-warning');
    const reason = nodes.find(node => node.container === warning && node.markup === '<p></p>');
    assert.equal(started, 0);
    assert.equal(document.activeElement, cancel);
    assert.equal(confirm.disabled, true);
    assert.equal(confirm.attrs['aria-disabled'], 'true');
    assert.equal(warning.visible, true);
    assert.equal(reason.value, config.labels.selectLanguage);
    assert.equal(wallet.attrs.href, undefined);
    confirm.events.click.call(confirm);
    assert.equal(started, 0);
    cancel.events.click();
    assert.equal(document.activeElement, button);
    selected = 2;
    button.click();
    assert.equal(confirm.disabled, true);
    assert.equal(reason.value, config.labels.low);
    assert.equal(wallet.attrs.href, config.walletUrl);
    assert.equal(document.activeElement, cancel);
    confirm.events.click.call(confirm);
    assert.equal(started, 0);
    cancel.events.click();
    config.balance = null;
    button.click();
    assert.equal(confirm.disabled, true);
    assert.equal(reason.value, config.labels.missing);
    cancel.events.click();
    config.balance = 3;
    button.click();
    assert.equal(confirm.disabled, false);
    assert.equal(document.activeElement, confirm);
    assert.equal(wallet.attrs.href, undefined);
    selected = 3;
    confirm.events.click.call(confirm);
    assert.equal(started, 0);
    assert.equal(confirm.disabled, true);
    cancel.events.click();
    config.prices = null;
    button.click();
    assert.equal(nodes.find(node => node.name === 'ai-cost-estimate').value, 'Unknown');
    assert.equal(confirm.disabled, false);
    confirm.events.click.call(confirm);
    assert.equal(started, 1);
    button.click();
    assert.equal(started, 1);
    assert.equal(nodes.filter(node => node.markup.includes('ai-cost-modal')).length, 1);
});

test('the preview is scoped to the authorized editor and preserves existing handlers', () => {
    const page = read('page.php');
    assert.ok(page.indexOf('window.aiCostConfirm') > page.indexOf('if (!Video::canEdit($videos_id))'));
    assert.ok(page.includes("loadPluginIfEnabled('YPTWallet')"));
    assert.ok(page.includes('$video->getDuration_in_seconds()'));
    assert.ok(page.includes('JSON_HEX_TAG'));
    assert.ok(page.includes("'selectLanguage' => __("));
    assert.equal(page.split('url_get_contents_with_cache(').length, 2);
    for (const [file, action, handler] of [['basic', 'description', 'generateAIIdeas'], ['transcription', 'captions', 'generateAITranscription'], ['translation', 'translation', 'generateAITranslations'], ['dubbing.panel', 'dubbing', 'generateDubbing']]) {
        const tab = read('tabs/' + file + '.php');
        assert.ok(tab.includes('data-ai-action="' + action + '"'));
        assert.ok(tab.includes('onclick="' + handler + '()"'));
    }
});
