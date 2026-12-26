const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8').replace(/\r\n/g, '\n');

test('standard grids scroll only the table and preserve custom layouts and native scrolling', () => {
    const $ = () => ({each() {}, on() {return this;}, DataTable: options => options});
    $.fn = {DataTable: {isDataTable: () => false}};
    $.extend = Object.assign;
    const window = {};
    vm.runInNewContext(read('view/js/avideoDataTableTheme.js'), {window, document: {}, jQuery: $});
    vm.runInNewContext(read('view/js/avideoDataTable.js'), {window, document: {}, jQuery: $});
    const options = extra => window.avideoDataTable('#grid', {avideoControls: true, ...extra});
    assert.equal(options().dom, 'Blfr<"avideo-table-scroll"t>ip');
    assert.equal(options({dom: 'Bfrtip'}).dom, 'Bfrtip');
    assert.equal(options({scrollX: true}).dom, 'Blfrtip');
    assert.equal(options({scrollY: 250}).dom, 'Blfrtip');
    assert.equal(options().buttons.length, 2);
});

test('user tabs retain independent query and group filters when an inactive grid reloads', () => {
    const src = read('view/managerUsers_body.php');
    const grids = {}, filters = {};
    const $ = id => ({
        data(key, value) {
            if (value !== undefined) filters[id] = value;
            return filters[id];
        },
        text: () => 'Dynamic (details)', tooltip() {},
        DataTable: () => ({ajax: {reload() {}}})
    });
    $.fn = {DataTable: {isDataTable: id => !!grids[id]}};
    const ctx = { $, console, webSiteRootURL: '/', avideoDataTableAjax: config => config,
        avideoDataTable: (id, options) => { grids[id] = options.ajax; } };
    const filter = src.slice(src.indexOf('function userGroupFilter('), src.indexOf('var userManagerFormatters'));
    const start = src.slice(src.indexOf('function startUserGrid('), src.indexOf('var grid = $(selector);'));
    vm.runInNewContext(filter + start.replace(/<\?php.*?\?>/g, '') + '}', ctx);
    ctx.startUserGrid('#userGroupGrid4', '?status=a&user_groups_id=4', 4);
    ctx.userGroupFilter(4, 'dynamic');
    ctx.startUserGrid('#gridInactive', '?status=i', 0);
    ctx.startUserGrid('#userGroupGrid8', '?status=a&user_groups_id=8', 8);
    ctx.userGroupFilter(8, 'permanent');
    assert.equal(grids['#userGroupGrid4'].extraParams().userGroupShowOnly, 'dynamic');
    assert.equal(grids['#userGroupGrid8'].extraParams().userGroupShowOnly, 'permanent');
    assert.equal(grids['#gridInactive'].extraParams().userGroupShowOnly, '');
    assert.equal(grids['#userGroupGrid4'].url, '/objects/users.json.php?status=a&user_groups_id=4');
    assert.equal(grids['#gridInactive'].url, '/objects/users.json.php?status=i');
});

test('a new category resets prior metadata and clears the hidden edit id', () => {
    const src = read('view/managerCategories_body.php');
    const handler = src.split("$('#addCategoryBtn').click(function(evt) {")[1].split('<?php')[0];
    const calls = [];
    vm.runInNewContext(handler, {$: id => ({
        0: {reset: () => calls.push(id)}, val: value => calls.push([id, value]), trigger() {}
    })});
    assert.equal(calls[0], '#updateCategoryForm');
    assert.deepEqual(calls[1], ['#inputCategoryId', '']);
});

test('bookmark editor uses one video id for selection, edit and reset', () => {
    const form = read('plugin/Bookmark/page/editorForm.php');
    const table = read('plugin/Bookmark/page/editorTable.php');
    assert.match(form, /Layout::getVideoAutocomplete\(0, 'videos_id'\)/);
    assert.doesNotMatch(form, /name="videos_id"|\.autocomplete\((?!'option')/);
    assert.match(form, /\.autocomplete\('option', 'focus'/);
    assert.match(form, /resetvideoAutocompletevideos_id\(\)/);
    assert.match(table, /'#videos_id'\).val\(data.videos_id\)/);
    assert.match(table, /'#videoAutocompletevideos_id'\).val\(data.title\)/);
    assert.match(table, /await avideoConfirm[\s\S]+bookmarkDelete\.json\.php/);
});

test('contact confirmation is outside the hidden form and About uses minutes', () => {
    const contact = read('view/contact.php');
    assert.match(contact, /<\/form>[\s\S]*id="messageSuccess"/);
    assert.match(contact, /complete: function\(\) \{\s*modal.hidePleaseWait\(\)/);
    assert.match(read('view/about.php'), /number_format\(getMinutesTotalVideosLength\(\)\)/);
});

test('tag deletion handles cancellation, network failure and clearing the edited record', async () => {
    const src = read('plugin/VideoTags/index_body.php');
    const handler = src.slice(src.indexOf("$('#campaignTable').on('click', 'button.editor_delete_link'"),
        src.indexOf("$('#campaignTable').on('click', 'button.editor_edit_link'"));
    let run, request, confirmed = false, waits = 0, errors = 0, resets = 0, reloads = 0;
    const $ = () => ({
        on(event, button, fn) {run = fn;}, closest() {}, val: () => '5', 0: {reset() { resets++; }}
    });
    $.ajax = options => { request = options; };
    vm.runInNewContext(handler, {
        $, webSiteRootURL: '/', __: t => t, avideoConfirm: () => confirmed,
        modal: {showPleaseWait() { waits++; }, hidePleaseWait() { waits--; }},
        avideoToastError() { errors++; }, avideoToastSuccess() {},
        tableLinks: {row: () => ({data: () => ({id: 5})}), ajax: {reload() { reloads++; }}}
    });
    const click = () => run({preventDefault() {}});
    await click();
    assert.equal(request, undefined);
    confirmed = true;
    await click();
    assert.equal(request.data.id, 5);
    assert.equal(waits, 1);
    request.error();
    request.complete();
    assert.deepEqual([errors, waits, reloads, resets], [1, 0, 0, 0]);
    await click();
    request.success({error: false});
    request.complete();
    assert.deepEqual([errors, waits, reloads, resets], [1, 0, 1, 1]);
});

test('comment tabs prevent duplicate requests and retry the same page after an error', () => {
    const source = read('view/myComments.php');
    const script = source.slice(source.indexOf('var commentTabs ='), source.indexOf('function openDownloadCommentsModal'))
        .replace(/<\?php printJSString\('([^']+)'\) \?>/g, "'$1'");
    const calls = [], rows = [], labels = {};
    const $ = selector => ({
        find() {return this;}, prop() {return this;}, show() {}, toggle() {}, empty() {},
        text(v) {labels[selector] = v; return this;}, children() {return {length: 0};},
        append(row) {rows.push(row);}
    });
    $.ajax = req => calls.push(req);
    const ctx = {$, webSiteRootURL: '/', modal: {showPleaseWait() {}, hidePleaseWait() {}},
        avideoSetContainerLoading() {}, avideoToastError() {}, processCommentRow: row => row.id};
    vm.runInNewContext(script, ctx);
    ctx.loadMyComments('posted');
    ctx.loadMyComments('posted');
    assert.equal(calls.length, 1);
    calls[0].success({rows: [{id: 1}], rowCount: 1, total: 3});
    calls[0].complete();
    ctx.loadMyComments('posted');
    assert.equal(calls[1].data.current, 2);
    calls[1].error();
    calls[1].complete();
    assert.equal(labels['#postedLoadMoreBtn'], 'Retry');
    ctx.loadMyComments('received');
    calls[2].success({error: true});
    calls[2].complete();
    ctx.loadMyComments('received');
    assert.equal(calls[3].data.current, 1);
    ctx.loadMyComments('posted');
    assert.equal(calls[4].data.current, 2);
    calls[4].success({rows: [{id: 2}], rowCount: 1, total: 3});
    calls[4].complete();
    assert.equal(labels['#postedLoadMoreBtn'], 'Load More');
    assert.deepEqual(rows, [1, 2]);
});

test('user category changes require an explicit owner and failures restore the previous option', () => {
    const source = read('plugin/PredefinedCategory/page/editor.php');
    const script = source.slice(source.indexOf('function selectCategoryOwner'), source.indexOf('</script>'));
    const radios = [{value: '0'}, {value: '7'}];
    let owner = '0', change, request, disabled;
    const $ = key => {
        if (typeof key === 'function') return key();
        return {
            attr() {}, val: () => key === '#categoryOwner' ? owner : '1',
            hasClass: cls => cls === 'categoryGroupRadio',
            autocomplete() {return this;}, on(event, fn) {if (event === 'change') change = fn; return this;},
            prop(name, value) {disabled = value; return this;}, each(fn) {radios.forEach(el => fn.call(el));}
        };
    };
    $.ajax = req => {request = req;};
    const ctx = {$, userCategory: {'15': '7'}, webSiteRootURL: '/', __: s => s,
        modal: {showPleaseWait() {}, hidePleaseWait() {}}, avideoToastError() {}};
    vm.runInNewContext(script, ctx);
    for (owner of ['0', '', 'bad', '-1']) {
        change.call(radios[0]);
        assert.equal(request, undefined);
        assert.equal(disabled, true);
    }
    owner = '15';
    ctx.selectCategoryOwner();
    assert.equal(disabled, false);
    assert.equal(radios[1].checked, true);
    radios[1].checked = false;
    change.call(radios[0]);
    assert.equal(request.data.user_id, 15);
    assert.equal(request.data.category_id, '0');
    request.error();
    request.complete();
    assert.equal(radios[1].checked, true);
});

test('watch history keeps invalid individual ids separate from delete all', async () => {
    const source = read('plugin/VideosStatistics/historyContent.php');
    const script = source.slice(source.indexOf('async function deleteHistory'), source.lastIndexOf('    });'));
    const calls = [], handlers = {};
    let row, confirmed = false;
    const ctx = {
        $: key => ({on(event, ...args) {handlers[key] = args.at(-1);}, closest() {}}),
        historyTable: {row: () => ({data: () => row})},
        avideoConfirm: async () => confirmed, avideoAjaxWithResponse: (url, data) => calls.push(data.id)
    };
    vm.runInNewContext(script, ctx);
    for (row of [undefined, {}, {id: 0}, {id: 'not-an-id'}, {id: 37}]) {
        handlers['#video-history tbody']();
    }
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(calls, []);
    confirmed = true;
    for (row of [undefined, {}, {id: 0}, {id: 'not-an-id'}, {id: '37'}]) {
        handlers['#video-history tbody']();
    }
    handlers['#delete-all']();
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(calls, [37, 0]);
});
