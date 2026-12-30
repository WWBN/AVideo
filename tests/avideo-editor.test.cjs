const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8').replace(/\r\n/g, '\n');
const settle = () => new Promise(resolve => setImmediate(resolve));

/** The component over a small jQuery stand-in: one state per screen, with the handlers it registered and the last request. */
function setup(options = {}, extension, rowData = {id: 42, name: 'A &amp; B'}) {
    const state = {values: {Planid: ''}, checked: {}, handlers: {}, toasts: [], reloads: 0, post: [{name: 'id'}]};
    const form = {reset() { state.handlers['#panelPlanForm reset'].call(form); }, scrollIntoView() {}};
    const elements = {};
    const element = selector => {
        if (typeof selector !== 'string') {
            selector = 'dom';
        }
        const key = selector.replace('#', '');
        const missing = selector === '#PlanFilters';
        const api = elements[selector] || (elements[selector] = {length: missing ? 0 : 1});
        api[0] = missing ? undefined : form;
        for (const name of ['text', 'toggleClass', 'each', 'closest', 'find', 'filter', 'append', 'trigger', 'tab', 'focus']) {
            api[name] = () => api;
        }
        return Object.assign(api, {
            is: () => false, attr: () => api,
            prop(name, value) { if (value === undefined) { return !!state.checked[key]; } state.checked[key] = value; return api; },
            val(value) { if (value === undefined) { return state.values[key] ?? ''; } state.values[key] = String(value); return api; },
            on(event, target, handler) { state.handlers[selector + ' ' + event + (handler ? ' ' + target : '')] = handler || target; return api; },
            serializeArray: () => missing ? [] : state.post.map(field => ({name: field.name, value: field.value ?? state.values['Plan' + field.name] ?? ''})),
            DataTable(config) {
                state.table = config;
                return {row: () => ({data: () => rowData}), ajax: {reload() { state.reloads++; }}, columns: {adjust() { return this; }}};
            }
        });
    };
    const $ = selector => typeof selector === 'function' ? selector() : element(selector);
    Object.assign($, {
        fn: {DataTable: {}}, extend: Object.assign, ajax(request) { state.request = request; },
        each(list, fn) { Array.isArray(list) ? list.forEach((value, i) => fn(i, value)) : Object.entries(list).forEach(([key, value]) => fn(key, value)); },
        map: (list, fn) => (Array.isArray(list) ? list.map((value, i) => fn(value, i)) : Object.entries(list).map(([key, value]) => fn(value, key))).flat().filter(value => value !== null && value !== undefined),
        when: value => Promise.resolve(value)
    });
    const context = {
        jQuery: $, $, webSiteRootURL: '/', setTimeout: fn => fn(), Promise, Date, __: text => text, getGlobalToken: () => 'token',
        modal: {showPleaseWait() { state.wait = true; }, hidePleaseWait() { state.wait = false; }},
        avideoAlertError(msg) { state.alert = msg; }, avideoToastSuccess() {}, avideoToastError(msg) { state.toasts.push(msg); }, avideoConfirm: async () => state.confirm !== false
    };
    context.window = context;
    vm.runInNewContext(read('view/js/avideoEditor.js'), context);
    if (extension) {
        context.avideoEditor.extend('Plan', extension);
    }
    context.avideoEditor({name: 'Plan', url: 'plugin/X/View/Plan/', fields: [], columns: [], actions: {}, newTitle: 'New', editTitle: 'Edit', rowTitle: '{name}', deleteMessage: 'Delete {name}?', canCreate: true, canEdit: true, canDelete: true, ...options});
    return {
        state, form, context, editor: context.avideoEditor,
        async submit(button) { state.request = null; state.handlers['#panelPlanForm submit'].call(form, {preventDefault() {}, originalEvent: {submitter: {value: button || ''}}}); await settle(); return state.request; },
        click(name) { const key = Object.keys(state.handlers).find(key => key.startsWith('#PlanTable click') && key.includes(name)); return state.handlers[key].call({}); }
    };
}
const sent = request => Object.fromEntries(Array.from(request.data, field => [field.name, field.value]));

test('Clear and a successful save forget the edited id, a failed save keeps it', async () => {
    const page = setup();
    page.click('content-editor-edit');
    assert.equal(page.state.values.Planid, '42');
    let request = await page.submit();
    request.error({});
    request.complete();
    assert.equal(page.state.values.Planid, '42');
    assert.equal(page.state.wait, false);
    assert.match(page.state.alert, /connection/);
    request = await page.submit();
    request.success({error: true, msg: 'Refused'});
    assert.equal(page.state.values.Planid, '42');
    assert.equal(page.state.alert, 'Refused');
    request = await page.submit();
    request.success({error: false});
    assert.equal(page.state.values.Planid, '');
    assert.equal(page.state.reloads, 1);
    page.click('content-editor-edit');
    page.form.reset();
    assert.equal(page.state.values.Planid, '');
});

test('delete asks first and sends only the id and the CSRF token', async () => {
    const page = setup();
    page.state.confirm = false;
    await page.click('content-editor-delete');
    assert.equal(page.state.request, undefined);
    page.state.confirm = true;
    await page.click('content-editor-delete');
    await settle();
    assert.equal(page.state.request.url, '/plugin/X/View/Plan/delete.json.php');
    assert.deepEqual({...page.state.request.data}, {globalToken: 'token', id: 42});
});

test('Save as creates another record', async () => {
    const page = setup();
    page.click('content-editor-edit');
    assert.equal(sent(await page.submit()).id, '42');
    assert.equal('id' in sent(await page.submit('copy')), false);
});

test('a search box posts the chosen id under the name the endpoint reads', async () => {
    const user = required => ({fields: [{row: 'users_id', name: 'users_id', id: 'Planusers_id', type: 'user', required}]});
    const fields = [{name: 'id'}, {name: 'Planusers_id', value: '7'}, {name: 'userPlanusers_id', value: 'admin'}];
    let page = setup(user(true));
    page.state.post = fields;
    page.state.values.Planusers_id = '7';
    assert.deepEqual(sent(await page.submit()), {id: '', users_id: 7, globalToken: 'token'});
    page.state.values.Planusers_id = '0';
    assert.equal(await page.submit(), null);
    assert.deepEqual(page.state.toasts, ['Please select a user']);
    page = setup(user(false));
    assert.equal(sent(await page.submit()).users_id, 'null');
});

/** A search box with the reset function that plugin/Layout/userAutocomplete.php prints. */
function ownerPage(value) {
    const page = setup({fields: [{row: 'users_id', name: 'users_id', id: 'Planusers_id', type: 'user', required: true, value}]}, null, {id: 9, users_id: 42});
    page.context.resetUserAutocompletePlanusers_id = () => { page.state.values.Planusers_id = '0'; };
    return page;
}

test('a rejected edit keeps the id and the owner, and a saved one does not leave them for the next record', async () => {
    const page = ownerPage(0);
    page.click('content-editor-edit');
    (await page.submit()).success({error: true, msg: 'Refused'});
    const retry = await page.submit();
    assert.deepEqual(sent(retry), {id: '9', users_id: 42, globalToken: 'token'});
    retry.success({error: false});
    assert.equal(await page.submit(), null, 'the next record needs its own user');
    assert.equal(page.state.values.Planid, '');
});

test('a new record gets the default user and an edited one keeps its own', async () => {
    const page = ownerPage(1);
    // The real timers run after the edit filled the form: nothing delayed may change the owner.
    const timers = [];
    page.context.setTimeout = fn => timers.push(fn);
    page.click('content-editor-edit');
    timers.splice(0).forEach(fn => fn());
    const request = await page.submit();
    assert.deepEqual(sent(request), {id: '9', users_id: 42, globalToken: 'token'});
    request.success({error: false});
    timers.splice(0).forEach(fn => fn());
    assert.deepEqual(sent(await page.submit()), {id: '', users_id: 1, globalToken: 'token'});
    const panel = read('plugin/LiveLinks/view/panel.php');
    assert.match(panel, /TYPE_USER, 'value' => User::getId\(\)/);
    assert.equal(panel.includes("$('#liveLinksusers_id')"), false);
});

test('clearing a schedule restores the preset video after editing another one', async () => {
    const fields = [{row: 'videos_id', name: 'videos_id', id: 'Planvideo', type: 'video', value: 12, required: true}];
    const page = setup({fields}, null, {id: 9, videos_id: 42});
    page.context.resetvideoAutocompletePlanvideo = () => { page.state.values.Planvideo = '0'; };
    page.click('content-editor-edit');
    assert.equal(sent(await page.submit()).videos_id, 42);
    page.form.reset();
    assert.equal(page.state.values.Planvideo, '12');
    assert.equal(sent(await page.submit()).videos_id, 12);
});

test('editing an unrelated field preserves the scheduled second', async () => {
    const starts = new Date(2027, 0, 2, 10, 0, 37).getTime() / 1000;
    const page = setup({fields: [{row: 'starts', name: 'starts', id: 'Planstarts', type: 'timestamp'}]}, null, {id: 9, starts});
    page.click('content-editor-edit');
    page.state.post = [{name: 'starts'}];
    assert.equal(sent(await page.submit()).starts, starts);
});

test('unchecked boxes are sent and dates become Unix time', async () => {
    const page = setup({fields: [{row: 'mute', name: 'mute', id: 'Planmute', type: 'checkbox'}, {row: 'starts', name: 'starts', id: 'Planstarts', type: 'timestamp'}]});
    page.state.post = [{name: 'id'}, {name: 'starts', value: '2027-01-02T10:00'}];
    const data = sent(await page.submit());
    assert.equal(data.mute, 0);
    assert.equal(data.starts, new Date(2027, 0, 2, 10, 0).getTime() / 1000);
});

test('beforeSubmit can wait or stop the request', async () => {
    let answer = false;
    const page = setup({}, {beforeSubmit: data => answer && Promise.resolve(data.concat({name: 'image', value: 'png'}))});
    assert.equal(await page.submit(), null);
    answer = true;
    assert.equal(sent(await page.submit()).image, 'png');
});

test('encoded and plain names are shown once and never as HTML', () => {
    const {editor, state} = setup({columns: [
        {data: 'name', type: 'main', sub: ['email']}, {data: 'status', type: 'status', options: {a: 'Active'}}, {data: 'price', type: 'price'}, {data: 'users_id', text: 'users_id_name'}
    ]});
    assert.equal(editor.plain('A &quot;B&quot; &amp; &lt;b&gt;'), 'A "B" & <b>');
    assert.equal(editor.esc('<b>'), '&lt;b&gt;');
    assert.equal(editor.esc('&lt;b&gt;'), '&lt;b&gt;');
    const row = {email: '"><img src=x>', users_id_name: '<i>admin</i>'};
    const [name, status, price, user] = state.table.columns.map(column => value => column.render(value, 'display', row));
    assert.equal(name('<b>x</b>').includes('<b>'), false);
    assert.equal(name('x').includes('<img'), false);
    assert.match(status('a'), /label-success">Active</);
    assert.equal(price('5.0000000000'), '<span class="content-editor-price">5.00</span>');
    assert.equal(user(1), '&lt;i&gt;admin&lt;/i&gt;');
    assert.equal(state.table.columns[0].render('A &amp; B', 'filter', {email: 'a@b'}), ['A & B', '', 'a@b'].join(' '));
});
