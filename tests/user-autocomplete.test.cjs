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
        data() {}, each() {},
        empty() {},
        length: selector === '#topMenuUserNotifications > ul .list-group a' ? 1 : 0,
        addClass(name) { classes.add(name); },
        removeClass(name) { classes.delete(name); }
    });
    const context = {$, document: {}, clearTimeout() {}, setTimeout(fn) { fn(); }};
    vm.runInNewContext(read('plugin/UserNotifications/script.js'), context);
    context.updateUserNotificationCount();
    // The delete state is now refreshed too: this card cannot be deleted.
    assert.deepEqual([...classes].sort(), ['hasNothingToDelete', 'hasSomethingToShow']);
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

test('an incomplete affiliation edit keeps its row id for the corrected submission', () => {
    const source = read('plugin/CustomizeUser/View/Users_affiliations/index_body.php')
        .split('<script type="text/javascript">').pop().split('</script>')[0].replace(/<\?php[\s\S]*?\?>/g, '');
    let id = '3', submit, request;
    const $ = selector => ({
        ready(fn) { fn(); }, click() {}, DataTable: () => ({ajax: {reload() {}}}),
        on(event, fn) { if (event === 'submit') submit = fn; },
        val(value) { if (selector === '#Users_affiliationsid') id = value; },
        serialize() { return 'id=' + id; }, trigger() {}, html() { return ''; }
    });
    $.ajax = options => { request = options; };
    vm.runInNewContext(source, {$, document: {}, webSiteRootURL: '/', avideoToast() {}, avideoAlertError() {},
        modal: {showPleaseWait() {}, hidePleaseWait() {}}});
    submit({preventDefault() {}});
    request.success({error: true});
    submit({preventDefault() {}});
    assert.equal(request.data, 'id=3');
    request.success({error: false});
    assert.equal(id, '');
});

test('a saved affiliation does not leave its hidden affiliate for the next submission', () => {
    const source = read('plugin/CustomizeUser/View/Users_affiliations/index_body.php')
        .split('<script type="text/javascript">').pop().split('</script>')[0]
        .replace(/<\?php echo \$updateUserAutocomplete; \?>/g, 'updateUserAutocomplete();').replace(/<\?php[\s\S]*?\?>/g, '');
    // A native form reset restores the visible fields, but not the values of the hidden ones.
    const field = ownerField();
    const values = {};
    const row = {id: '3', users_id_company: '5', users_id_affiliate: '6', status: 'a',
        company_agree_date: '2026-11-27 10:00', affiliate_agree_date: '2026-11-27 10:00'};
    let submit, edit, request;
    const $ = selector => ({
        ready(fn) { fn(); }, click() {}, closest: () => [row],
        DataTable: () => ({ajax: {reload() {}}, row: tr => ({data: () => tr})}),
        on(event, target, fn) {
            if (event === 'submit') submit = target;
            if (target === 'button.edit_Users_affiliations') edit = fn;
        },
        val(value) { values[selector] = value; },
        serialize() {
            const company = values['#Users_affiliationsusers_id_company'];
            return 'id=' + values['#Users_affiliationsid'] + '&users_id_affiliate=' + values['#users_id_affiliate']
                + (company ? '&users_id_company=' + company : '');
        },
        trigger() {}, html() { return ''; }
    });
    $.ajax = options => { request = options; };
    const context = {$, document: {}, webSiteRootURL: '/', avideoToast() {}, avideoAlertError() {},
        updateUserAutocomplete() {
            field.change(values['#users_id_affiliate']);
            values['#users_id_affiliate'] = field.values['#owner'];
        },
        modal: {showPleaseWait() {}, hidePleaseWait() {}}};
    vm.runInNewContext(source, context);
    const event = {preventDefault() {}};
    edit(event);
    field.requests[0].success({rows: [{identification: 'Affiliate'}]});
    submit(event);
    request.success({error: true});
    assert.equal(field.values['#userowner'], 'Affiliate');
    submit(event);
    assert.equal(request.data, 'id=3&users_id_affiliate=6&users_id_company=5');
    request.success({error: false});
    submit(event);
    assert.equal(request.data, 'id=&users_id_affiliate=0');
    assert.equal(field.values['#userowner'], '');
    edit(event);
    context.clearUsers_affiliationsForm();
    field.requests[1].success({rows: [{identification: 'Late reply'}]});
    submit(event);
    assert.equal(request.data, 'id=&users_id_affiliate=0');
    assert.equal(field.values['#userowner'], '');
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

test('notification controls follow replacement and removal even when the badge is unchanged', () => {
    const classes = new Set(['hasNothingToShow', 'hasNothingToDelete']);
    let total = 2, deletable = 1, filters = 0, animations = 0;
    const $ = selector => ({
        ready() {}, text: () => '2', data() {},
        attr() { return this; }, append() { return this; }, each() {},
        empty() { if (selector === '#userNotificationsFilterButtons') filters++; },
        length: String(selector).endsWith('.canDelete') ? deletable : total,
        addClass(name) { classes.add(name); }, removeClass(name) { classes.delete(name); }
    });
    const context = {$, document: {}, clearTimeout() {}, setTimeout(fn) { fn(); }, animateChilds() { animations++; }};
    vm.runInNewContext(read('plugin/UserNotifications/script.js'), context);
    context.getCountNotificationIcons = () => total ? {
        live: [['live1', 'info', 'video']], comment: [['saved2', 'success', 'comment']]
    } : {};
    context.setCheckboxOnChange = () => {};
    context.updateUserNotificationCount();
    assert.ok(classes.has('hasSomethingToShow') && !classes.has('hasNothingToShow'));
    assert.ok(classes.has('hasSomethingToDelete') && !classes.has('hasNothingToDelete'));
    assert.equal(filters, 1);
    assert.equal(animations, 0);
    context.updateUserNotificationCount();
    assert.equal(filters, 1, 'a repeated count must not reset the selected filters');
    // A second live replaces the only saved notification before the delayed count runs.
    deletable = 0;
    context.getCountNotificationIcons = () => total ? {live: [['live1', 'info', 'video'], ['live2', 'info', 'video']]} : {};
    context.updateUserNotificationCount();
    assert.ok(classes.has('hasSomethingToShow') && !classes.has('hasNothingToShow'));
    assert.ok(classes.has('hasNothingToDelete') && !classes.has('hasSomethingToDelete'));
    assert.equal(filters, 2, 'the two live cards need no filter buttons');
    assert.equal(animations, 0);
    total = 0;
    context.updateUserNotificationCount();
    assert.ok(classes.has('hasNothingToShow') && !classes.has('hasSomethingToShow'));
    assert.ok(classes.has('hasNothingToDelete') && !classes.has('hasSomethingToDelete'));
    assert.equal(filters, 3);
});

function notificationFilterMenu(cards) {
    // Minimal model of the jQuery calls made by the notification filter code.
    let filters = [], buttons = null;
    const handlers = [];
    const card = item => ({
        attr(name) { return name === 'id' ? item.id : undefined; },
        hasClass(name) { return item.classes.has(name); },
        addClass(name) { item.classes.add(name); return this; },
        removeClass(name) { item.classes.delete(name); return this; },
        slideUp() { item.hidden = true; return this; },
        slideDown() { item.hidden = false; return this; }
    });
    const icon = item => ({
        attr() { return item.icon; },
        parent() { return {attr: () => 'icon bg-' + item.type}; },
        closest() { return card(item); }
    });
    const each = list => fn => list.forEach((value, index) => fn.call(value, index));
    const $ = selector => {
        if (selector && selector.isCheckbox) return {val: () => selector.value, attr: name => selector[name], is: () => selector.checked};
        if (selector && selector.slideUp) return selector;
        if (selector && selector.isIcon) return icon(selector.item);
        if (typeof selector === 'string' && selector.startsWith('<input')) {
            const box = {isCheckbox: true, checked: / checked[ >]/.test(selector)};
            return {box, attr(name, value) { box[name] = value; return this; }};
        }
        if (typeof selector === 'string' && selector.startsWith('<div')) {
            buttons = [];
            return {append(value) { if (value && value.box) buttons.push(value.box); return this; }};
        }
        if (typeof selector === 'string' && selector.startsWith('<')) return {attr() { return this; }, append() { return this; }};
        switch (selector) {
            case '#userNotificationsFilterButtons':
                return {empty() { filters = []; handlers.length = 0; }, append() { filters = buttons; }};
            case '#userNotificationsFilterButtons .check-with-label':
                return {length: filters.length};
            case '#userNotificationsFilterButtons .check-with-label:checked':
                return {each: each(filters.filter(box => box.checked))};
            case '.check-with-label':
                return {on(event, fn) { handlers.push(fn); }};
            case '#topMenuUserNotifications > ul .list-group .icon i':
                return {each: each(cards.map(item => ({isIcon: true, item})))};
        }
        return {ready() {}};
    };
    const context = {$, document: {}, empty: value => !value || (Array.isArray(value) && !value.length)};
    vm.runInNewContext(read('plugin/UserNotifications/script.js'), context);
    return {
        context,
        filter: value => filters.find(box => box.value === value),
        filters: () => filters,
        toggle(value, checked, index = 0) {
            const box = filters.filter(item => item.value === value)[index];
            box.checked = checked;
            handlers.forEach(fn => fn.call(box));
        }
    };
}

test('notification filters keep their state and keep every card reachable when the list changes', () => {
    const item = (id, type, icon) => ({id, type, icon, hidden: false, classes: new Set()});
    const cards = [item('n1', 'success', 'fas fa-check'), item('n2', 'info', 'fas fa-info')];
    const menu = notificationFilterMenu(cards);
    menu.context.createFilterButtons();
    assert.equal(menu.filters().length, 2);
    menu.toggle('fas fa-info', false);
    assert.equal(cards[1].hidden, true);

    cards.push(item('n3', 'success', 'fas fa-check'));
    menu.context.createFilterButtons();
    assert.equal(menu.filter('fas fa-info').checked, false, 'a filter turned off stays off when cards change');
    assert.equal(cards[1].hidden, true);

    cards.push(item('n4', 'info', 'fas fa-info'));
    menu.context.createFilterButtons();
    assert.equal(cards[3].hidden, true, 'a new card follows the filter that is turned off');
    assert.equal(cards[2].hidden, false);

    cards.splice(0, 1);
    cards.splice(1, 1);
    menu.context.createFilterButtons();
    assert.equal(menu.filters().length, 0);
    assert.ok(cards.every(card => !card.hidden), 'without filter buttons no card may stay hidden');
});

test('filters that share an icon but not a type keep separate states', () => {
    const item = (id, type) => ({id, type, icon: 'fas fa-user-friends', hidden: false, classes: new Set()});
    // Affiliation notifications: a new request is a warning and a confirmation is a success, with the same icon.
    const cards = [item('request', 'warning'), item('confirmed', 'success')];
    const menu = notificationFilterMenu(cards);
    menu.context.createFilterButtons();
    menu.toggle('fas fa-user-friends', false);
    assert.deepEqual(cards.map(card => card.hidden), [true, false]);
    cards.push(item('confirmed2', 'success'));
    menu.context.createFilterButtons();
    assert.deepEqual(menu.filters().map(box => box.checked), [false, true]);
    assert.deepEqual(cards.map(card => card.hidden), [true, false, false]);
});

test('a card removed and added back with the same id still follows a filter that is turned off', () => {
    const item = (id, type, icon) => ({id, type, icon, hidden: false, classes: new Set()});
    const cards = [item('n1', 'success', 'fas fa-check'), item('live_1', 'info', 'fas fa-video')];
    const menu = notificationFilterMenu(cards);
    menu.context.createFilterButtons();
    menu.toggle('fas fa-video', false);
    // The live restarts before the delayed count runs: a new element, the same list.
    cards[1] = item('live_1', 'info', 'fas fa-video');
    menu.context.createFilterButtons();
    assert.equal(menu.filter('fas fa-video').checked, false);
    assert.equal(cards[1].hidden, true);
    assert.ok(cards[1].classes.has('userNotificationsFilteredOut'), 'a later socket ON must respect this filter');
    menu.toggle('fas fa-video', true);
    assert.equal(cards[1].classes.has('userNotificationsFilteredOut'), false);
    assert.equal(cards[1].hidden, false);
});

test('a disabled filter survives losing its last card and the filter toolbar', () => {
    const item = type => ({id: type, type, icon: 'fas fa-user-friends', hidden: false, classes: new Set()});
    const cards = [item('warning'), item('success'), item('info')];
    const menu = notificationFilterMenu(cards);
    menu.context.createFilterButtons();
    menu.toggle(cards[0].icon, false);
    cards.shift();
    menu.context.createFilterButtons();
    cards.pop();
    menu.context.createFilterButtons();
    assert.equal(menu.filters().length, 0);
    cards.push(item('warning'));
    menu.context.createFilterButtons();
    assert.deepEqual(menu.filters().map(box => box.checked), [true, false]);
    assert.deepEqual(cards.map(card => card.hidden), [false, true]);
});

function liveLinkEditor() {
    const source = read('plugin/LiveLinks/view/panel.php').split('function submitLiveLinks(')[1].split('</script>')[0]
        .replace('<?php echo intval(User::getId()); ?>', '1')
        .replace(/<\?php[\s\S]*?\?>/g, '');
    const fields = {linkId: '9', users_id: '42'}, changes = [], requests = [];
    const $ = selector => ({
        serializeArray: () => Object.entries(fields).map(([name, value]) => ({name, value}))
            .concat(['3', '8'].map(value => ({name: 'userGroups[]', value}))),
        val(value) { fields[selector.slice(1)] = String(value); return this; },
        trigger(event) {
            // A native reset leaves hidden fields unchanged.
            if (selector === '#users_id' && event === 'change') changes.push(fields.users_id);
        }
    });
    $.each = (list, fn) => list.forEach((value, i) => fn(i, value));
    $.ajax = request => requests.push(request);
    const context = {$, webSiteRootURL: '/', modal: {showPleaseWait() {}, hidePleaseWait() {}},
        tableLinks: {ajax: {reload() {}}}, avideoAlertError() {}, avideoToastSuccess() {}, __: text => text};
    vm.runInNewContext('function submitLiveLinks(' + source, context);
    return {changes, save() { context.submitLiveLinks('poster'); return requests.at(-1); }};
}

test('retrying a rejected Live Link edit submits the original id and owner', () => {
    const editor = liveLinkEditor();
    editor.save().success({error: true});
    const retry = editor.save();
    assert.equal(retry.data.linkId, '9');
    assert.equal(retry.data.users_id, '42');
    assert.deepEqual([...retry.data['userGroups[]']], ['3', '8'], 'every checked group is submitted');
    assert.deepEqual(editor.changes, []);
});

test('a successful Live Link save resets both the submitted owner and the visible autocomplete', () => {
    const editor = liveLinkEditor();
    editor.save().success({error: false});
    const next = editor.save();
    assert.equal(next.data.linkId, '');
    assert.equal(next.data.users_id, '1');
    assert.deepEqual(editor.changes, ['1']);
});

test('a new live link belongs to the current user after editing a link of another user', () => {
    const handler = read('plugin/LiveLinks/view/panel.php')
        .match(/\$\('#newLiveLink'\)\.on\('click', (function[\s\S]*?\n {8}\})\);/)[1]
        .replace('<?php echo intval(User::getId()); ?>', '1')
        .replace(/<\?php[\s\S]*?\?>/g, '');
    // The hidden owner keeps the edited link's user: a native form reset does not change it.
    const values = {'#users_id': '42', '#linkId': '9'}, lookups = [];
    const $ = selector => ({
        val(value) { values[selector] = String(value); return this; },
        prop() { return this; },
        trigger(event) {
            // plugin/Layout/userAutocomplete.php reloads the visible name from the hidden id on change.
            if (selector === '#users_id' && event === 'change') lookups.push(values[selector]);
            return this;
        }
    });
    vm.runInNewContext('(' + handler + ')', {$, webSiteRootURL: '/'})({preventDefault() {}});
    assert.equal(values['#linkId'], '');
    assert.equal(values['#users_id'], '1');
    assert.deepEqual(lookups, ['1'], 'the visible name must be loaded for the same user that will be saved');
});
