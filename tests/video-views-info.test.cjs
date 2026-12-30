const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function report(params = {}) {
    const controls = {}, requests = [], messages = [], charts = {};
    const window = {location: {href: ''}};
    const form = '#VideoViewsInfoFilters';
    const fields = ['#viewsInfoFrom', '#viewsInfoTo', '#viewsInfoViewer', '#viewsInfoApp', '#viewsInfoPeriod'];
    function $(selector) {
        if (typeof selector === 'function') return selector();
        if (typeof selector !== 'string') return selector;
        if (controls[selector]) return controls[selector];
        const events = {};
        const api = controls[selector] = {
            0: selector, value: '', events,
            val(value) { if (!arguments.length) return this.value; this.value = value; return this; },
            on(event, target, handler) { (events[event] ||= []).push(handler || target); return this; },
            add(other) { return group([this, other]); },
            find(name) { return name === 'input, select' ? group(fields.map($)) : this; },
            serializeArray() { return [{name: 'dateFrom', value: $(fields[0]).val()}, {name: 'dateTo', value: $(fields[1]).val()}]; },
            data() { return 'seconds'; }
        };
        api.addClass = name => { api.addedClass = name; return api; };
        for (const method of ['attr', 'each', 'parent', 'remove', 'toggleClass', 'siblings', 'removeClass', 'text', 'appendTo']) {
            api[method] = () => api;
        }
        return api;
    }
    function group(items) {
        return {on(event, handler) { items.forEach(item => item.on(event, handler)); }};
    }
    function change(selector, value) {
        const control = $(selector).val(value);
        let stopped = false;
        const event = {stopPropagation() { stopped = true; }};
        for (const fn of control.events.change || []) fn.call(control, event);
        if (!stopped) for (const fn of $(form).events.change) fn.call($(form), event);
        return stopped;
    }
    Object.assign($, {extend: Object.assign, ajax: config => requests.push(config), param: data => new URLSearchParams(data).toString()});
    const context = {
        $, window, webSiteRootURL: '/', avideoToastError: text => messages.push(text),
        avideoEditor: {extend() {}, plain: value => value},
        AVideoReports: {
            registrationSeries: days => ({labels: Object.keys(days), values: Object.values(days), ranges: []}),
            chart(canvas, labels, data) { charts[canvas] = data[0].data; }
        }
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../view/js/videoViewsInfo.js'), 'utf8'), context);
    context.videoViewsInfo({params, texts: {invalidDates: 'invalid dates'}});
    return {requests, messages, charts, window, change, click(selector) {
        $(selector).events.click[0].call($(selector));
        return $(selector).addedClass;
    }};
}

test('a reversed range also blocks changing another filter and exporting until corrected', () => {
    const page = report();
    page.change('#viewsInfoFrom', '2026-12-12');
    const before = page.requests.length;
    assert.equal(page.change('#viewsInfoTo', '2026-12-10'), true);
    assert.equal(page.change('#viewsInfoApp', 'web'), true);
    assert.equal(page.requests.length, before);
    assert.equal(page.click('#viewsInfoMetric'), undefined, 'keep the selected metric in sync with the displayed chart');
    page.click('#videoViewsInfoCSV');
    assert.equal(page.window.location.href, '');
    assert.equal(page.messages.at(-1), 'invalid dates');
    assert.equal(page.change('#viewsInfoTo', '2026-12-12'), false);
    assert.equal(page.requests.length, before + 1);
    assert.equal(page.click('#viewsInfoMetric'), 'active');
    page.click('#videoViewsInfoCSV');
    assert.equal(page.window.location.href, '/view/videoViewsInfo.csv.php?dateFrom=2026-12-12&dateTo=2026-12-12');
});

test('changing dates preserves the full share hash in the summary and CSV', () => {
    const params = {videos_id: 7, hash: 'c2hhcmU='};
    const page = report(params);
    page.change('#viewsInfoFrom', '2026-12-01');
    page.change('#viewsInfoTo', '2026-12-31');
    const filters = {dateFrom: '2026-12-01', dateTo: '2026-12-31'};
    const summary = page.requests.at(-1);
    assert.equal(summary.url, '/view/videoViewsInfo.json.php');
    assert.deepEqual({...summary.data}, {summary: 1, ...params, ...filters});
    page.click('#videoViewsInfoCSV');
    const url = new URL(page.window.location.href, 'https://example.com');
    assert.equal(url.pathname, '/view/videoViewsInfo.csv.php');
    assert.deepEqual(Object.fromEntries(url.searchParams), {...params, videos_id: '7', ...filters});
});

test('one second of watch time does not turn into an empty chart', () => {
    const page = report();
    page.requests[0].success({
        totals: {views: 1, seconds: 1, usersViews: 1, viewers: 1},
        daily: [{date: '2026-01-01', views: 1, seconds: 1}], hours: [1], watched: [1], apps: [],
        viewers: [{name: 'Viewer', seconds: 1}]
    });
    page.click('#viewsInfoMetric');
    assert.equal(page.charts['#viewsInfoChartDaily']?.[0], 0.02);
    assert.equal(page.charts['#viewsInfoChartViewers']?.[0], 0.02);
});
