const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

class Element {
    constructor() { this.children = []; this.attributes = {}; this.events = {}; this.disabled = false; this.value = ''; }
    appendChild(child) { child.parentNode = this; this.children.push(child); return child; }
    insertBefore(child) { return this.appendChild(child); }
    setAttribute(key, value) { this.attributes[key] = value; }
    getAttribute(key) { return this.attributes[key]; }
    removeAttribute(key) { delete this.attributes[key]; }
    addEventListener(name, fn) { this.events[name] = fn; }
    fire(name, event = {}) { this.events[name](event); }
}
function setup() {
    const input = new Element();
    Object.assign(input, {id: 'synthetic-key', name: 'ageVerificationDiditAPIKey', value: 'synthetic-ciphertext', type: 'password'});
    new Element().appendChild(input);
    const form = new Element(), save = new Element(), sandbox = new Element(), status = new Element(), label = new Element(), editor = new Element();
    sandbox.checked = true;
    editor.value = 'sandbox';
    const sections = ['sandbox', 'live'].map(name => { const item = new Element(); item.setAttribute('data-environment', name); return item; });
    form.querySelectorAll = selector => selector === '[data-didit-secret]' ? [input] : [save];
    form.querySelector = selector => selector.includes('Sandbox') ? sandbox : null;
    const document = {
        querySelector: selector => selector === '#didit-settings form' ? form : label,
        querySelectorAll: () => sections,
        getElementById: id => id === 'didit-credential-environment' ? editor : status,
        createElement: () => new Element()
    };
    const requests = [];
    function $(value) { if (typeof value === 'function') { value(); return; } return {data: () => form.saving}; }
    $.ajax = options => {
        const callbacks = {};
        const promise = {};
        ['done', 'fail', 'always'].forEach(name => { promise[name] = fn => { callbacks[name] = fn; return promise; }; });
        requests.push({options, success: data => { callbacks.done(data); callbacks.always(); }, fail: () => { callbacks.fail(); callbacks.always(); }});
        return promise;
    };
    vm.runInNewContext(fs.readFileSync('plugin/CustomizeAdvanced/diditSetup.js', 'utf8'), {
        jQuery: $, document, __: value => value, webSiteRootURL: 'https://local.example/',
        adminSaveToken: 'synthetic-token', adminSettingsMessages: {error: 'Unable to save. Please try again.'}
    });
    const button = input.parentNode.children[1].children[0];
    return {input, button, form, save, sandbox, status, sections, requests, editor};
}
test('saved key is decrypted only by an explicit authenticated request and hidden back to ciphertext', () => {
    const ui = setup();
    assert.equal(ui.requests.length, 0);
    ui.button.fire('click');
    assert.equal(ui.input.type, 'password');
    assert.equal(ui.save.disabled, true);
    assert.equal(ui.input.disabled, false);
    assert.equal(ui.input.readOnly, true);
    assert.equal(ui.requests[0].options.type, 'POST');
    assert.deepEqual(JSON.parse(JSON.stringify(ui.requests[0].options.data)), {
        action: 'reveal_secret', field: 'ageVerificationDiditAPIKey', globalToken: 'synthetic-token'
    });
    ui.requests[0].success({error: false, field: ui.input.name, value: 'synthetic-plain-key'});
    assert.equal(ui.input.type, 'text');
    assert.equal(ui.input.value, 'synthetic-plain-key');
    assert.equal(ui.button.getAttribute('aria-pressed'), 'true');
    assert.equal(ui.save.disabled, false);
    ui.button.fire('click');
    assert.equal(ui.input.type, 'password');
    assert.equal(ui.input.value, 'synthetic-ciphertext');
});
test('new or edited keys can be revealed locally and edits survive hiding', () => {
    const ui = setup();
    ui.input.value = 'synthetic-new-key';
    ui.button.fire('click');
    assert.equal(ui.input.type, 'text');
    ui.input.value = 'synthetic-corrected-key';
    ui.button.fire('click');
    assert.equal(ui.input.value, 'synthetic-corrected-key');
    assert.equal(ui.input.type, 'password');
    assert.equal(ui.requests.length, 0);
});
test('authorization failure and an unrelated credential response never reveal or clear the key', () => {
    for (const failure of ['network', 'wrong-field', 'error']) {
        const ui = setup();
        ui.button.fire('click');
        if (failure === 'network') { ui.requests[0].fail(); }
        else { ui.requests[0].success({error: failure === 'error', field: 'other-field', value: 'synthetic-other-key'}); }
        assert.equal(ui.input.value, 'synthetic-ciphertext');
        assert.equal(ui.input.type, 'password');
        assert.equal(ui.save.disabled, false);
        assert.equal(ui.button.disabled, false);
        assert.equal(ui.input.readOnly, false);
        assert.ok(ui.status.textContent);
    }
});
test('implicit submission cannot race a reveal and an ongoing save cannot start a reveal', () => {
    const ui = setup();
    ui.form.saving = true;
    ui.button.fire('click');
    assert.equal(ui.requests.length, 0);
    ui.form.saving = false;
    ui.button.fire('click');
    let prevented = 0;
    ui.form.fire('submit', {preventDefault: () => prevented++, stopPropagation: () => prevented++});
    assert.equal(prevented, 2);
});
test('environment selection masks a revealed key and preserves enabled inactive controls', () => {
    const ui = setup();
    assert.equal(ui.sections[0].hidden, false);
    assert.equal(ui.sections[1].hidden, true);
    ui.button.fire('click');
    ui.requests[0].success({error: false, field: ui.input.name, value: 'synthetic-plain-key'});
    ui.sandbox.checked = false;
    ui.sandbox.fire('change');
    assert.equal(ui.input.type, 'password');
    assert.equal(ui.input.value, 'synthetic-ciphertext');
    assert.equal(ui.input.disabled, false);
    assert.equal(ui.sections[0].hidden, true);
    assert.equal(ui.sections[1].hidden, false);
    assert.equal(ui.requests.length, 1);
});
test('editing Live credentials keeps Sandbox active and discards an outdated reveal response', () => {
    const ui = setup();
    ui.button.fire('click');
    ui.editor.value = 'live';
    ui.editor.fire('change');
    assert.equal(ui.sandbox.checked, true);
    assert.equal(ui.sections[1].hidden, false);
    ui.requests[0].success({error: false, field: ui.input.name, value: 'synthetic-plain-key'});
    assert.equal(ui.input.type, 'password');
    assert.equal(ui.input.value, 'synthetic-ciphertext');
    assert.equal(ui.save.disabled, false);
});
