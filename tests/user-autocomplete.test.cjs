const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');

function ownerField() {
    const requests = [], changes = [], values = {};
    let autocomplete, blur, completions = 0;
    const $ = id => ({
        val(value) {
            if (value === undefined) return values[id];
            values[id] = String(value);
            return this;
        },
        attr(key, value) { values[id + key] = value; },
        data(key, value) {
            if (arguments.length === 1) return values[id + key];
            values[id + key] = value;
            return this;
        },
        ready(fn) { fn(); },
        on(event, fn) {
            if (event === 'change') changes.push(fn);
            if (id === '#userowner' && event === 'blur') blur = fn;
            return this;
        },
        bind(event, fn) { this.on(event, fn); },
        change(fn) { this.on('change', fn); },
        autocomplete(options) {
            if (options === 'instance') return autocomplete;
            autocomplete = options;
            return this;
        }
    });
    $.ajax = options => requests.push(options);
    const script = read('plugin/Layout/userAutocomplete.php').split('<script>')[1].split('</script>')[0]
        .replaceAll('<?php echo $id; ?>', 'owner')
        .replace(/<\?php echo _json_encode.*?\?>/g, '{}')
        .replace(/<\?php[\s\S]*?\?>/g, '');
    const context = {$, document: {}, webSiteRootURL: '/', modal: {
        showPleaseWait() {}, hidePleaseWait() { completions++; }
    }};
    vm.runInNewContext(script, context);
    return {
        values, requests, autocomplete,
        change(id) { $('#owner').val(id); changes.forEach(fn => fn()); },
        blur() { blur?.(); },
        reset() { context.resetUserAutocompleteowner(); },
        completions: () => completions
    };
}

test('reset and edit preserve the saved owner even when the first lookup finishes last', () => {
    const field = ownerField();
    field.change(1);
    field.change(42);
    assert.equal(field.values['#owner'], '42');
    assert.equal(field.requests.length, 2);
    for (const request of [...field.requests].reverse()) {
        const id = request.data.users_id;
        request.success({rows: [{identification: 'Owner ' + id, photo: id + '.jpg'}]});
        request.complete();
    }
    assert.equal(field.values['#owner'], '42');
    assert.equal(field.values['#userowner'], 'Owner 42');
    assert.equal(field.values['#user-imgownersrc'], '42.jpg');
    field.change(7);
    field.requests[2].complete(); // Failed HTTP request.
    assert.equal(field.completions(), 3);
    assert.equal(field.values['#owner'], '7');
});

test('a pending lookup cannot undo a manual selection or a cleared field', () => {
    const field = ownerField();
    field.change(1);
    field.autocomplete.select({}, {item: {id: 42, identification: 'Chosen', photo: 'chosen.jpg'}});
    field.requests[0].success({rows: [{identification: 'Admin'}]});
    assert.equal(field.values['#owner'], '42');
    assert.equal(field.values['#userowner'], 'Chosen');
    field.change(7);
    field.reset();
    field.requests[1].success({rows: [{identification: 'Previous'}]});
    assert.equal(field.values['#owner'], '0');
    assert.equal(field.values['#userowner'], '');
});

test('a failed suggestion request completes the jQuery UI search and keeps the owner', () => {
    const field = ownerField();
    field.change(42);
    const answers = [];
    field.autocomplete.source({term: 'ch'}, rows => answers.push(rows.length));
    const search = field.requests[1];
    search.error?.();
    assert.deepEqual(answers, [0]);
    assert.equal(field.values['#owner'], '42');
    field.autocomplete.source({term: 'cha'}, rows => answers.push(rows.length));
    field.requests[2].success({rows: [{id: 7}]});
    assert.deepEqual(answers, [0, 1]);
});

test('highlighting a suggestion cannot display a different owner from the saved id', () => {
    const field = ownerField();
    field.change(42);
    field.requests[0].success({rows: [{identification: 'Owner', photo: '42.jpg'}]});
    assert.equal(field.autocomplete.focus({}, {item: {id: 1, identification: 'Admin'}}), false);
    assert.equal(field.values['#userowner'], 'Owner');
    assert.equal(field.values['#owner'], '42');
});

test('leaving an unfinished owner search restores the last selected name', () => {
    const field = ownerField();
    field.change(42);
    field.requests[0].success({rows: [{identification: 'Owner', photo: '42.jpg'}]});
    field.values['#userowner'] = 'Admin';
    field.blur();
    assert.equal(field.values['#userowner'], 'Owner');
    field.autocomplete.select({}, {item: {id: 7, identification: 'Selected', photo: '7.jpg'}});
    // Returning to the text present at focus does not fire jQuery UI's change callback.
    field.values['#userowner'] = 'Owner';
    field.blur();
    assert.equal(field.values['#userowner'], 'Selected');
    assert.equal(field.values['#owner'], '7');
    assert.equal(field.requests.length, 1);
});

test('a matching notification badge still dismisses the empty menu message', () => {
    const classes = new Set(['hasNothingToShow']);
    const $ = selector => ({
        ready() {},
        text: () => '1',
        length: selector === '#topMenuUserNotifications > ul .list-group a' ? 1 : 0,
        addClass(name) { classes.add(name); },
        removeClass(name) { classes.delete(name); }
    });
    const context = {$, document: {}, clearTimeout() {}, setTimeout(fn) { fn(); }};
    vm.runInNewContext(read('plugin/UserNotifications/script.js'), context);
    context.updateUserNotificationCount();
    assert.deepEqual([...classes], ['hasSomethingToShow']);
});

test('affiliation invitations require a current selection and clear it after success', () => {
    const source = read('plugin/CustomizeUser/View/tabAffiliation.php').split('<script type="text/javascript">').pop()
        .split('</script>')[0].replace('<?php echo $updateUserAutocomplete; ?>', 'refresh();')
        .replace(/<\?php[\s\S]*?\?>/g, '');
    for (const field of ['users_id_company', 'users_id_affiliate']) {
        const handlers = {}, requests = [], values = {};
        const form = '#panelUsers_affiliationsForm';
        const $ = selector => ({
            ready(fn) { fn(); }, click() {}, DataTable: () => ({ajax: {reload() {}}}),
            find() { return $('#' + field); },
            attr(name) { return name === 'id' ? field : 'placeholder.png'; },
            autocomplete() { return this; },
            on(event, fn) { handlers[selector + event] = fn; return this; },
            val(value) {
                if (value === undefined) return values[selector];
                values[selector] = String(value);
                return this;
            },
            // A native form reset restores text inputs but keeps a hidden input's current value.
            trigger() { values['#user' + field] = ''; },
            serialize() { return values['#' + field]; }
        });
        $.ajax = options => requests.push(options);
        vm.runInNewContext(source, {$, document: {}, webSiteRootURL: '/', avideoToast() {}, avideoAlertError() {},
            modal: {showPleaseWait() {}, hidePleaseWait() {}}, refresh() { values['#' + field] = '0'; }});
        const submit = () => handlers[form + 'submit']({preventDefault() {}});
        values['#' + field] = '42';
        submit();
        assert.equal(requests[0].data, '42');
        requests[0].success({error: false});
        submit();
        assert.equal(requests.length, 1, 'reset must not resend the previous invitation');
        values['#' + field] = '7';
        handlers['#user' + field + 'input']();
        submit();
        assert.equal(requests.length, 1, 'typing a different name invalidates the previous choice');
    }
});

test('editor changes the owner once per reset and edit, without a second direct lookup', () => {
    const body = read('view/managerVideos_body.php');
    assert.equal(body.match(/\$\('#inputUserOwner_id'\)\.val\(.+?\.trigger\('change'\)/g).length, 2);
    assert.equal(body.includes('echo $updateUserAutocomplete;'), false);
});

test('the focused section stays above its siblings even without selector support for :has', () => {
    const css = read('view/css/video-editor.css');
    for (const selector of ['.video-editor-section:focus-within', '.video-editor-section:has(.select2-container--open)']) {
        const rules = [...css.matchAll(/([^{}]+)\{([^{}]+)\}/g)];
        assert.ok(rules.some(([, selectors, body]) => selectors.trim().endsWith(selector)
            && /position:\s*relative/.test(body) && /z-index:\s*[1-9]/.test(body)), selector);
    }
});

test('notifications use the database instant even if the page still has the previous timezone', () => {
    const moment = require('moment-timezone');
    const context = {moment, _serverSystemTimezone: 'UTC', user_notification_template: '{created}',
        user_notification_template_placeholder_image: '', document: {}, $: () => ({ready() {}})};
    vm.runInNewContext(read('plugin/UserNotifications/script.js'), context);
    const previousNow = moment.now;
    moment.now = () => Date.UTC(2026, 0, 1, 1, 16);
    try {
        const created_unix = Date.UTC(2026, 0, 1, 1, 15) / 1000;
        const expected = moment.unix(created_unix).fromNow();
        assert.equal(context.getTemplateFromArray({created: '2025-12-31 22:15:00', created_unix}), expected);
        assert.equal(context.getTemplateFromArray({created: '2026-01-01 01:15:00'}), expected);
    } finally {
        moment.now = previousNow;
    }
});

