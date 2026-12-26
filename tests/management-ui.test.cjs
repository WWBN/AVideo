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
