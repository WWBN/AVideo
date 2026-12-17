// node --test tests/didit-admin-confirmation.test.cjs
// plugin/CustomizeAdvanced/diditAdmin.js asks the administrator to confirm a manual age-verification change.
// avideoConfirm() shows its text with textContent, so the confirmation must name the action and the account
// as plain text, without HTML entities from the translation helper.
const assert = require('node:assert/strict');
const test = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..');
const adminScript = fs.readFileSync(path.join(root, 'plugin/CustomizeAdvanced/diditAdmin.js'), 'utf8');
const coreScript = fs.readFileSync(path.join(root, 'view/js/script.js'), 'utf8');

// The real translation helper from view/js/script.js.
function extractFunction(source, signature) {
    const start = source.indexOf(signature);
    assert.notEqual(start, -1, signature);
    let depth = 0;
    for (let i = source.indexOf('{', start); i < source.length; i++) {
        if (source[i] === '{') { depth++; }
        if (source[i] === '}' && --depth === 0) { return source.slice(start, i + 1); }
    }
    throw new Error('Unterminated ' + signature);
}

function load(values) {
    const handlers = {};
    const confirmations = [];
    const requests = [];
    let autocomplete;
    function element(selector) {
        return {
            autocomplete(options) { autocomplete = options; return this; },
            on(name, fn) { handlers[selector + ' ' + name] = fn; return this; },
            val(value) { return value === undefined ? (values[selector] || '') : this; },
            text(value) { return value === undefined ? (values[selector] || '') : this; },
            prop() { return this; }, toggleClass() { return this; }, addClass() { return this; },
            empty() { return this; }, attr() { return ''; },
        };
    }
    const $ = function (arg) {
        if (typeof arg === 'function') { arg(); return undefined; }
        return element(arg);
    };
    const chain = { done() { return chain; }, fail() { return chain; }, always() { return chain; } };
    $.ajax = function (options) { requests.push(options); return chain; };
    const context = {
        jQuery: $, translations: {}, webSiteRootURL: 'https://site.test/', adminSaveToken: 'token',
        adminSettingsMessages: { error: 'error' }, modal: { showPleaseWait() {}, hidePleaseWait() {} },
        avideoConfirm: async function (msg) { confirmations.push(context.__(msg, true)); return false; },
        window: { location: { reload() {} } }, Number, String, Object,
    };
    vm.createContext(context);
    vm.runInContext(extractFunction(coreScript, 'function __(str, allowHTML = false)'), context);
    vm.runInContext(adminScript, context);
    return { handlers, confirmations, requests, select: (item) => autocomplete.select({}, { item }) };
}

test('manual change confirmation names the action and account as plain text', async () => {
    const page = load({
        '#didit-admin-action': 'approve',
        '#didit-admin-action option:selected': 'Approve manually',
        '#didit-admin-reason': 'Support ticket 12',
        '#didit-admin-user': 'Ana (@ana) #5',
    });
    page.select({ id: 5, label: 'Ana (@ana) #5' });
    await page.handlers['#didit-admin-action-form submit']({ preventDefault() {} });
    assert.deepEqual(page.confirmations, ['Apply "Approve manually" to Ana (@ana) #5?']);
    // Cancelled: nothing beyond the account lookup was sent.
    assert.deepEqual(page.requests.map((r) => r.data.action), ['info']);
});

test('account names containing replacement patterns or placeholders are shown unchanged', async () => {
    // Users choose their own display name; String.prototype.replace() would expand "$&", "$`" and "$'".
    const label = "Ana $& $` $' $$ %s (@ana) #5";
    const page = load({
        '#didit-admin-action': 'block',
        '#didit-admin-action option:selected': 'Block manually',
        '#didit-admin-reason': 'Support ticket 13',
        '#didit-admin-user': label,
    });
    page.select({ id: 5, label });
    await page.handlers['#didit-admin-action-form submit']({ preventDefault() {} });
    assert.deepEqual(page.confirmations, ['Apply "Block manually" to ' + label + '?']);
});
