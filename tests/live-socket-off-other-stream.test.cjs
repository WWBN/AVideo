// node --test tests/live-socket-off-other-stream.test.cjs
// With simultaneous lives (<key>-1 ... <key>-4) the channel page is labelled with the key without index (cleanKey).
// The OFF event of stream 2 used to turn those labels offline while streams 1, 3 and 4 were still live.
const assert = require('node:assert/strict');
const test = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../plugin/Live/view/socket.js'), 'utf8').replace(/\r\n/g, '\n');
const fn = source.match(/function liveCleanKeyHasOtherStream\(json\) \{[\s\S]*?\n\}\n/);
assert.ok(fn, 'liveCleanKeyHasOtherStream() not found');
const context = {};
vm.runInNewContext(fn[0] + '\nthis.check = liveCleanKeyHasOtherStream;', context);
const check = context.check;

test('another stream of the same key keeps the channel labels online', () => {
    const json = {key: 'abc-2', cleanKey: 'abc', stats: {applications: [{key: 'abc-1'}, {key: 'abc-3'}]}};
    assert.equal(check(json), true);
});

test('the stats may be an object (array with removed indexes encoded as JSON)', () => {
    const json = {key: 'abc-2', cleanKey: 'abc', stats: {applications: {0: {key: 'abc-4'}}}};
    assert.equal(check(json), true);
});

test('the last stream of the key turns the channel labels offline', () => {
    assert.equal(check({key: 'abc-2', cleanKey: 'abc', stats: {applications: [{key: 'abc-2'}, {key: 'xyz-1'}]}}), false);
    assert.equal(check({key: 'abc-2', cleanKey: 'abc', stats: {applications: []}}), false);
    assert.equal(check({key: 'abc-2', cleanKey: 'abc'}), false);
});

test('streams of another key that starts with the same letters are not the same channel', () => {
    assert.equal(check({key: 'abc-2', cleanKey: 'abc', stats: {applications: [{key: 'abcd-1'}, {key: 'abc'}]}}), false);
});

test('a live without index behaves as before', () => {
    assert.equal(check({key: 'abc', cleanKey: 'abc', stats: {applications: [{key: 'abc-1'}]}}), false);
    assert.equal(check(null), false);
    assert.equal(check({key: 'abc-2', cleanKey: 5, stats: {applications: [{key: 'abc-1'}]}}), false);
});

test('the same stream on another server keeps shared labels and cards', () => {
    const listeners = {};
    let cards, labels;
    vm.runInNewContext(source, {
        document: {addEventListener(type, fn) { listeners[type] = fn; }},
        window: {}, setTimeout() {}, $: Object.assign(selector => ({slideUp() { cards = selector; }}), {escapeSelector: value => value}),
        onlineLabelOffline(value) { labels = value; }, isInLive() { return false; }
    });
    listeners.socketLiveOFFCallback({detail: {key: 'abc-2', cleanKey: 'abc', live_servers_id: 1,
        stats: {applications: [{key: 'abc-2', live_servers_id: 2}]}}});
    assert.ok(cards.includes('.live_1_abc-2'));
    assert.ok(!cards.split(', ').includes('.live_abc-2'));
    assert.ok(!labels.split(', ').includes('.liveViewStatusClass_abc-2'));
    assert.ok(!labels.split(', ').includes('.liveViewStatusClass_abc'));
});

test('the ended player still uses the base key for its postroll', () => {
    const listeners = {};
    let poster, selectors, playerKey;
    vm.runInNewContext(source, {
        document: {addEventListener(type, fn) { listeners[type] = fn; }},
        window: {}, setTimeout() {}, $: Object.assign(() => ({slideUp() {}}), {escapeSelector: value => value}),
        onlineLabelOffline(value) { selectors = value; },
        isInLive(value) { playerKey = value.cleanKey; return true; },
        showImage(type, key) { poster = [type, key]; }
    });
    listeners.socketLiveOFFCallback({detail: {key: 'abc-2', cleanKey: 'abc', live_servers_id: 1,
        stats: {applications: [{key: 'abc-1'}]}}});
    assert.equal(playerKey, 'abc-2');
    assert.ok(!selectors.split(', ').includes('.liveViewStatusClass_abc'));
    assert.deepEqual(poster, ['postrollPoster', 'abc']);
});

test('the OFF handler uses it before building the selectors', () => {
    const handler = source.slice(source.indexOf("addEventListener('socketLiveOFFCallback'"));
    assert.ok(handler.indexOf('liveCleanKeyHasOtherStream(json)') < handler.indexOf("let selector = getLiveClassSelector('live_'"));
});

test('socket reconnects coalesce during a slow panel read and still refresh afterwards', () => {
    const titles = fs.readFileSync(path.join(__dirname, '../plugin/Live/view/streamTitles.js'), 'utf8');
    const listeners = {}, pending = [], timers = new Map();
    let seq = 0;
    const context = {
        setTimeout(fn) { timers.set(++seq, fn); return seq; },
        clearTimeout(id) { timers.delete(id); }, setInterval() {},
        document: {addEventListener(type, fn) { listeners[type] = fn; }},
        $: Object.assign(() => ({on() {}}), {ajax(options) { pending.push(options); }})
    };
    vm.runInNewContext(titles.slice(0, titles.indexOf('    $(function () {')) + `
        config = { listURL: 'list' };
        $list = { on() {} };
        bindEvents();
    })();`, context);
    const tick = () => {
        const callbacks = [...timers.values()];
        timers.clear();
        callbacks.forEach(fn => fn());
    };
    listeners.YPTSocketReady();
    tick();
    listeners.YPTSocketReady();
    tick();
    listeners.YPTSocketReady();
    tick();
    assert.equal(pending.length, 1);
    pending[0].complete();
    tick();
    assert.equal(pending.length, 2);
});

test('the stream titles list is read again when the socket (re)connects', () => {
    const titles = fs.readFileSync(path.join(__dirname, '../plugin/Live/view/streamTitles.js'), 'utf8');
    assert.match(titles, /addEventListener\('YPTSocketReady', function \(\) \{ scheduleRefresh\(\d+\); \}\)/);
});
