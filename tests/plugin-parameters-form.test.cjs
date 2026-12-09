// node --test tests/plugin-parameters-form.test.cjs
// view/js/form2JSON.js builds the plugin manager's "Edit parameters" form. Saving it must send back the plugin data
// object unchanged except for what the admin edited: same keys and order, same value types (numbers stay numbers,
// select values keep their type), values the form cannot edit kept as they are, and the display-only
// avideoPluginHTML_* blocks left out as before. The DOM part was checked in a real browser; this covers the rules.
const assert = require('node:assert/strict');
const test = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../view/js/form2JSON.js'), 'utf8');

function load() {
    const context = vm.createContext({ console, JSON, Object, Array, Number, String, Math, isFinite });
    vm.runInContext(source, context);
    return context;
}

// A field as pluginParametersFormRender() makes it, with an input that holds `current`.
function field(ctx, key, original, current) {
    const kind = ctx.pluginParamKind(key, original);
    return {
        key, kind, original, categories: [],
        $input: { val: () => current, prop: () => current },
    };
}

function formWith(ctx, source, currentValues) {
    const state = ctx.pluginParametersForm;
    state.source = JSON.parse(JSON.stringify(source));
    state.fields = Object.create(null);
    state.order = [];
    Object.keys(state.source).forEach((key) => {
        const original = state.source[key];
        const current = Object.prototype.hasOwnProperty.call(currentValues, key) ? currentValues[key] : undefined;
        state.fields[key] = field(ctx, key, original, current);
        state.order.push(key);
    });
}

test('each value shape gets the right control', () => {
    const ctx = load();
    assert.equal(ctx.pluginParamKind('a', true), 'boolean');
    assert.equal(ctx.pluginParamKind('a', 5), 'number');
    assert.equal(ctx.pluginParamKind('a', 'x'), 'text');
    assert.equal(ctx.pluginParamKind('a', null), 'text');
    assert.equal(ctx.pluginParamKind('a', { type: 'textarea', value: 'x' }), 'textarea');
    assert.equal(ctx.pluginParamKind('a', { type: { a: 'A' }, value: 'a' }), 'select');
    assert.equal(ctx.pluginParamKind('a', { type: ['Zero', 'One'], value: 1 }), 'select');
    assert.equal(ctx.pluginParamKind('a', { type: 'encrypted', value: 'x' }), 'input');
    assert.equal(ctx.pluginParamKind('a', [1, 2]), 'readonly');
    assert.equal(ctx.pluginParamKind('a', { foo: 'bar' }), 'readonly');
    assert.equal(ctx.pluginParamKind('a', { type: 'text', value: { nested: 1 } }), 'readonly');
    assert.equal(ctx.pluginParamKind('avideoPluginHTML_1', '<h2>Tag</h2>'), 'html');
});

test('settings without a helper name get a readable label made from the key', () => {
    const ctx = load();
    const cases = {
        hidePrivateVideos: 'Hide private videos',
        SuggestedCustomTitle: 'Suggested custom title',
        backgroundRGB: 'Background RGB',
        titleLabelCSS: 'Title label CSS',
        show_in_menu: 'Show in menu',
        RTMPServer: 'RTMP server',
        hlsURL: 'HLS URL',
        API_KEY: 'API key',
        Tag1: 'Tag 1',
        a: 'A',
    };
    Object.keys(cases).forEach((key) => assert.equal(ctx.pluginParamHumanizeKey(key), cases[key], key));
    assert.equal(ctx.pluginParamHumanizeKey('___'), '___', 'a key with no words is shown as it is');
});

test('jsonToForm keeps the plugin description it is given and tolerates its absence', () => {
    const ctx = load();
    const renders = [];
    ctx.pluginParametersFormRender = (json, keepSaved) => renders.push(keepSaved);
    ctx.jsonToForm({ a: 1 }, {}, {}, { description: 'About <b>it</b>' });
    assert.equal(ctx.pluginParametersForm.about.description, 'About <b>it</b>');
    ctx.jsonToForm({ a: 1 }, {}, {});
    assert.equal(JSON.stringify(ctx.pluginParametersForm.about), '{}');
    assert.deepEqual(renders, [false, false]);
});

test('an untouched form gives back the same object, without the display-only HTML blocks', () => {
    const ctx = load();
    const source = {
        flag: true, count: 5, name: 'x', empty: null, crlf: 'a\r\nb',
        area: { type: 'textarea', value: 'multi\nline' },
        sel: { type: ['Zero', 'One', 'Two'], value: 1 },
        selStr: { type: { a: 'A', b: 'B' }, value: 'b' },
        list: [1, { x: 2 }], nested: { foo: 'bar' },
        avideoPluginHTML_1: '<h2>Tag 1</h2>', last: 'end',
    };
    // What the browser inputs hold: numbers and select values as text, a textarea with \n line breaks.
    formWith(ctx, source, {
        flag: true, count: '5', name: 'x', empty: '', crlf: 'a\nb',
        area: 'multi\nline', sel: '1', selStr: 'b', last: 'end',
    });
    const expected = Object.assign({}, source);
    delete expected.avideoPluginHTML_1;
    assert.equal(JSON.stringify(ctx.formToJson()), JSON.stringify(expected));
});

test('edited values keep the type of the saved value', () => {
    const ctx = load();
    formWith(ctx, {
        count: 5, sel: { type: ['Zero', 'One', 'Two'], value: 1 }, selStr: { type: { 1: 'A', 2: 'B' }, value: '1' },
        name: 'x', empty: null, numObj: { type: 'number', value: '3' },
    }, { count: '7.5', sel: '2', selStr: '2', name: 'y', empty: 'set', numObj: '4' });
    const json = ctx.formToJson();
    assert.strictEqual(json.count, 7.5);
    assert.deepEqual(json.sel, { type: ['Zero', 'One', 'Two'], value: 2 });
    assert.deepEqual(json.selStr, { type: { 1: 'A', 2: 'B' }, value: '2' });
    assert.strictEqual(json.name, 'y');
    assert.strictEqual(json.empty, 'set');
    assert.deepEqual(json.numObj, { type: 'number', value: '4' });
});

test('a number field that is not a number cannot be saved', () => {
    const ctx = load();
    formWith(ctx, { count: 5 }, { count: 'abc' });
    assert.notEqual(ctx.pluginParamValidationError(ctx.pluginParametersForm.fields.count), '');
    formWith(ctx, { count: 5 }, { count: '' });
    assert.notEqual(ctx.pluginParamValidationError(ctx.pluginParametersForm.fields.count), '');
    formWith(ctx, { count: 5 }, { count: '-2' });
    assert.equal(ctx.pluginParamValidationError(ctx.pluginParametersForm.fields.count), '');
});

test('a key named __proto__ is kept as a normal key', () => {
    const ctx = load();
    const source = JSON.parse('{"a":1,"__proto__":{"x":1}}');
    formWith(ctx, source, { a: '1' });
    const json = ctx.formToJson();
    assert.ok(Object.prototype.hasOwnProperty.call(json, '__proto__'));
    assert.equal(JSON.stringify(json), '{"a":1,"__proto__":{"x":1}}');
});

test('advanced/experimental/deprecated flags tolerate missing or empty info', () => {
    const ctx = load();
    assert.equal(ctx.isPluginParameterAdvanced('a', []), false);
    assert.equal(ctx.isPluginParameterAdvanced('a', null), false);
    assert.equal(ctx.isPluginParameterAdvanced('constructor', {}), false);
    assert.equal(ctx.isPluginParameterAdvanced('a', { a: { is_advanced: true } }), true);
    assert.equal(ctx.isPluginParameterDeprecated('a', { a: { is_deprecated: 1 } }), true);
    assert.equal(ctx.isPluginParameterExperimental('a', { a: { is_experimental: false } }), false);
});

test('structured numeric controls reject empty and nonnumeric edits but preserve legacy text', () => {
    const ctx = load();
    for (const current of ['', 'abc', 'Infinity']) {
        const f = field(ctx, 'count', { type: 'number', value: 3 }, current);
        f.$input.attr = () => 'number';
        assert.notEqual(ctx.pluginParamValidationError(f), '', current);
    }
    const legacy = field(ctx, 'count', { type: 'number', value: 'abc' }, 'abc');
    legacy.$input.attr = () => 'text';
    assert.equal(ctx.pluginParamValidationError(legacy), '');
    const valid = field(ctx, 'count', { type: 'number', value: '3' }, '-2.5');
    valid.$input.attr = () => 'number';
    assert.equal(ctx.pluginParamValidationError(valid), '');
    const nullable = field(ctx, 'count', { type: 'number', value: null }, '');
    nullable.$input.attr = () => 'number';
    assert.equal(ctx.pluginParamValidationError(nullable), '');
});

test('selects with compound values remain read-only', () => {
    const ctx = load();
    assert.equal(ctx.pluginParamKind('a', { type: ['One'], value: [1] }), 'readonly');
    assert.equal(ctx.pluginParamKind('a', { type: { one: 'One' }, value: { one: 1 } }), 'readonly');
});

test('boolean select edits preserve their boolean value type', () => {
    const ctx = load();
    const f = field(ctx, 'choice', { type: { true: 'Yes', false: 'No' }, value: true }, 'false');
    assert.strictEqual(ctx.pluginParamRead(f).value, false);
});

test('a lone carriage return uses a textarea and survives an untouched round trip', () => {
    const ctx = load();
    // Model the relevant HTML input behavior: text inputs strip CR/LF, textareas normalize CR to LF.
    ctx.$ = (tag, attributes) => ({
        tag, attributes, value: '',
        attr() { return this; },
        val(value) {
            if (arguments.length === 0) return this.value;
            this.value = tag === '<textarea/>' ? value.replace(/\r\n?/g, '\n') : value.replace(/[\r\n]/g, '');
            return this;
        },
    });
    const f = field(ctx, 'text', 'first\rsecond', '');
    f.$input = ctx.pluginParamBuildControl(f, 'example');
    assert.equal(f.$input.tag, '<textarea/>');
    assert.strictEqual(ctx.pluginParamRead(f), 'first\rsecond');
});

function managerContext() {
    const ctx = load();
    const manager = fs.readFileSync(path.join(__dirname, '../view/managerPlugins_body.php'), 'utf8');
    const start = manager.indexOf('    function getPluginParametersPayload()');
    const end = manager.indexOf('    var pluginParametersFormAllowClose', start);
    vm.runInContext(manager.slice(start, end), ctx);
    return ctx;
}

test('the cached saved object preserves Code key order and special keys before grid reload', () => {
    const ctx = managerContext();
    const row = { id: 7, data_object: { first: 1, second: 2, avideoPluginHTML_intro: '<h2>Intro</h2>' } };
    ctx.$ = () => ({ DataTable: () => ({ rows: () => ({ every: (fn) => fn.call({ data: () => row }) }) }) });
    ctx.updatePluginRowDataObject(7, '{"second":2,"first":3,"__proto__":{"value":1}}');
    const data = JSON.parse(JSON.stringify(row.data_object));
    delete data.avideoPluginHTML_intro;
    assert.equal(JSON.stringify(data), '{"second":2,"first":3,"__proto__":{"value":1}}');
    assert.equal(row.data_object.avideoPluginHTML_intro, '<h2>Intro</h2>');
});

test('cached HTML section headings stay between their settings on an immediate reopen', () => {
    const ctx = managerContext();
    const row = { id: 7, data_object: { avideoPluginHTML_intro: 'Intro', first: 1, avideoPluginHTML_section: 'Section', second: 2 } };
    ctx.$ = () => ({ DataTable: () => ({ rows: () => ({ every: (fn) => fn.call({ data: () => row }) }) }) });
    ctx.updatePluginRowDataObject(7, '{"first":3,"second":2}');
    assert.deepEqual(Object.keys(row.data_object), ['avideoPluginHTML_intro', 'first', 'avideoPluginHTML_section', 'second']);
});

test('Code saving preserves typed JSON and the documented empty reset', () => {
    const ctx = managerContext();
    let text = '  {"title": "Example"}\n';
    const errors = [];
    ctx.pluginParametersFormText = { invalidJSON: 'Invalid JSON' };
    ctx.avideoAlertError = (message) => errors.push(message);
    ctx.$ = () => ({ hasClass: () => true, val: () => text });
    assert.equal(ctx.getPluginParametersPayload(), text);
    text = '';
    assert.strictEqual(ctx.getPluginParametersPayload(), '');
    for (text of ['{', '[]', 'null', 'true']) {
        assert.strictEqual(ctx.getPluginParametersPayload(), false);
    }
    assert.equal(errors.length, 4);
});

test('invalid Code cannot replace the Visual form and valid Code keeps the saved baseline', () => {
    const ctx = load();
    let text = '{';
    const renders = [];
    ctx.$ = () => ({ val: () => text });
    ctx.pluginParametersFormRender = (data, keepSaved) => renders.push({ data, keepSaved });
    assert.notEqual(ctx.pluginParametersFormApplyCode(), '');
    assert.equal(renders.length, 0);
    text = '{"title":"Example"}';
    assert.equal(ctx.pluginParametersFormApplyCode(), '');
    assert.equal(JSON.stringify(renders), '[{"data":{"title":"Example"},"keepSaved":true}]');
});

function saveContext() {
    const ctx = managerContext();
    const manager = fs.readFileSync(path.join(__dirname, '../view/managerPlugins_body.php'), 'utf8');
    const start = manager.indexOf('    var pluginParametersFormAllowClose');
    const end = manager.indexOf('    $(function()', start);
    vm.runInContext(manager.slice(start, end), ctx);
    const state = { waiting: false, closed: false, reloads: 0, messages: [], requests: [] };
    ctx.webSiteRootURL = 'https://video.example.invalid/';
    ctx.pluginParametersFormText = { saved: 'Saved', saveError: 'Not saved' };
    ctx.getPluginParametersPayload = () => '{"title":"Example"}';
    ctx.updatePluginRowDataObject = (id, text) => { state.cached = { id, text }; };
    ctx.avideoAlertError = (message) => state.messages.push(message);
    ctx.avideoToastSuccess = (message) => state.messages.push(message);
    ctx.modal = { showPleaseWait: () => { state.waiting = true; }, hidePleaseWait: () => { state.waiting = false; } };
    ctx.$ = () => ({
        val: () => '7', modal: () => { state.closed = true; }, bootgrid: () => { state.reloads++; },
    });
    ctx.$.ajax = (request) => state.requests.push(request);
    return { ctx, state };
}

test('a refused save retains the modal and releases the overlay', () => {
    const { ctx, state } = saveContext();
    ctx.savePluginParameters();
    ctx.savePluginParameters();
    assert.equal(state.requests.length, 1, 'ignore duplicate saves in flight');
    const request = state.requests[0];
    request.success({ error: 'Settings refused' });
    request.complete();
    assert.equal(state.closed, false);
    assert.equal(state.reloads, 0);
    assert.equal(state.waiting, false);
    assert.deepEqual(state.messages, ['Settings refused']);
});

test('transport errors retain the modal and a successful save updates the cache before reload', () => {
    const { ctx, state } = saveContext();
    ctx.savePluginParameters();
    state.requests[0].error({ responseJSON: { msg: 'Please sign in again' } });
    state.requests[0].complete();
    assert.equal(state.closed, false);
    assert.equal(state.waiting, false);
    assert.deepEqual(state.messages, ['Please sign in again']);
    ctx.savePluginParameters();
    state.requests[1].success({ status: '7' });
    state.requests[1].complete();
    assert.deepEqual(state.cached, { id: '7', text: '{"title":"Example"}' });
    assert.equal(state.closed, true);
    assert.equal(state.reloads, 1);
    assert.equal(state.waiting, false);
    assert.deepEqual(state.messages, ['Please sign in again', 'Saved']);
});

test('boolean switches override the global display:none rule and expose keyboard focus', () => {
    const css = fs.readFileSync(path.join(__dirname, '../view/css/pluginParametersForm.css'), 'utf8');
    const main = fs.readFileSync(path.join(__dirname, '../view/css/main.css'), 'utf8');
    // Source-level cascade guard; actual Tab/Space interaction still requires Chrome validation.
    assert.match(main, /\.material-switch\s*>\s*input\[type="checkbox"\]\s*\{\s*display:\s*none/);
    assert.match(css, /\.plugin-param-boolean\s+\.material-switch\s*>\s*input\[type="checkbox"\]\s*\{\s*display:\s*block/);
    assert.match(css, /input\[type="checkbox"\]:focus\s*\+\s*label::before\s*\{[^}]*outline:/);
    const ctx = load();
    ctx.$ = (tag, attributes) => ({ attributes, prop() { return this; } });
    const control = ctx.pluginParamBuildControl(field(ctx, 'flag', true, true), 'flag');
    assert.ok(control.attributes.class.split(' ').includes('sr-only'));
});
