const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = name => fs.readFileSync(path.join(__dirname, '..', 'plugin', 'Live', name), 'utf8');
const script = read('view/signalPanel.js');
const view = read('tabs/tabStreamSettings.software.php');

function fixture(key = 'own', signalIndex = '') {
    const elements = {};
    function element(name, dataset = {}) {
        const attrs = {};
        const item = {
            dataset, hidden: true, textContent: '',
            querySelector: selector => elements[selector],
            getAttribute: key => attrs[key],
            setAttribute: (key, value) => { attrs[key] = value; },
            removeAttribute: key => { delete attrs[key]; },
            classList: {add() {}, remove() {}}
        };
        elements[name] = item;
        return item;
    }
    const panel = element('panel', {
        state: 'waiting', key, signalIndex, usersId: '7',
        statsUrl: '/stats', infoUrl: '/info', watchUrl: '/watch'
    });
    for (const selector of ['.active', '.liveSignalWatch', '.liveSignalStatus', '.liveSignalWaiting', '.liveSignalDetected', 'span']) {
        element(selector);
    }
    const details = element('.liveSignalDetails');
    const resolution = element('.liveSignalResolution', {label: 'Resolution'});
    const fps = element('.liveSignalFps', {label: 'Frame rate', unit: 'FPS'});
    const bitrate = element('.liveSignalBitrate', {label: 'Bitrate', unit: 'Kbps'});
    const warning = element('.liveSignalWarning', {message: 'Low bitrate'});
    const intervals = new Map();
    const listeners = {};
    const document = {
        baseURI: 'https://example.test/', hidden: false, readyState: 'complete',
        querySelectorAll: () => [panel],
        addEventListener: (name, fn) => { listeners[name] = fn; }
    };
    let ajax;
    const requests = [];
    let reply = {active: true, width: 1280, height: 720, fps: 30, bitrateKbps: 800};
    vm.runInNewContext(script, {
        document, URL, AbortController, location: {origin: 'https://example.test'},
        window: {jQuery: {ajax: options => { ajax = options; }}},
        setInterval(fn, ms) { intervals.set(ms, fn); return ms; },
        clearInterval(id) { intervals.delete(id); },
        setTimeout() { return 1; }, clearTimeout() {},
        async fetch(url, options) {
            requests.push({url, signal: options.signal});
            if (reply instanceof Error) throw reply;
            const result = reply;
            return {ok: true, json: async () => result};
        }
    });
    return {
        panel, details, resolution, fps, bitrate, warning, intervals, requests,
        get calls() { return requests.length; },
        get signal() { return requests.at(-1).signal; },
        stats(applications) { ajax.success({applications}); ajax.complete(); },
        visible(value) { document.hidden = !value; listeners.visibilitychange(); },
        async next(value) { reply = value; await intervals.get(5000)(); }
    };
}

const own = [{key: 'own', users_id: 7, type: 'live'}];
async function flush() {
    for (let i = 0; i < 12; i++) await Promise.resolve();
}

test('only a detected own signal starts the five second health poll', async () => {
    const f = fixture();
    f.stats([{key: 'own', users_id: 8}]);
    assert.equal(f.calls, 0);
    assert.equal(f.details.hidden, true);
    f.stats(own);
    await flush();
    assert.equal(f.calls, 1);
    assert.equal(f.requests[0].url, 'https://example.test/info');
    assert.equal(f.panel.dataset.state, 'online');
    assert.equal(f.details.hidden, false);
    assert.equal(f.resolution.textContent, 'Resolution 1280x720');
    assert.equal(f.fps.textContent, 'Frame rate 30 FPS');
    assert.equal(f.bitrate.textContent, 'Bitrate 800 Kbps');
    assert.equal(f.warning.hidden, false);
    f.stats(own);
    assert.equal(f.calls, 1);
    await f.next({active: true, bitrateKbps: 4000, fps: 29.97});
    assert.equal(f.bitrate.textContent, 'Bitrate 4000 Kbps');
    assert.equal(f.warning.hidden, true);
    assert.equal(f.resolution.hidden, true);
    assert.equal(f.fps.textContent, 'Frame rate 29.97 FPS');
    await f.next({active: true, bitrateKbps: 1500});
    assert.equal(f.warning.hidden, true);
    await f.next({active: true, bitrateKbps: 0});
    assert.equal(f.warning.hidden, false);
    f.stats([]);
    assert.equal(f.panel.dataset.state, 'waiting');
    assert.equal(f.intervals.has(5000), false);
    assert.equal(f.details.hidden, true);
    assert.equal(f.warning.hidden, true);
    assert.equal(f.bitrate.textContent, '');
});

test('indexed broadcasts use only the detected numeric suffix and invalidate old readings', async () => {
    const f = fixture();
    f.stats([{key: 'own-2', users_id: 7}]);
    assert.equal(f.requests[0].url, 'https://example.test/info?index=2');
    const old = f.signal;
    f.stats([{key: 'own-10', users_id: 7}]);
    assert.equal(old.aborted, true);
    assert.equal(f.details.hidden, true);
    assert.equal(f.requests[1].url, 'https://example.test/info?index=10');
    await flush();
    assert.equal(f.details.hidden, false);
    f.stats([{key: 'own-10', users_id: 7}, ...own]);
    assert.equal(f.requests[2].url, 'https://example.test/info');
    assert.equal(f.details.hidden, true);
    await flush();
    assert.equal(f.details.hidden, false);
    f.stats([{key: 'own-RB-1', users_id: 7}]);
    assert.equal(f.details.hidden, true);
    assert.equal(f.intervals.has(5000), false);
    const indexed = fixture('own-5', '5');
    indexed.stats([{key: 'own-5', users_id: 7}]);
    assert.equal(indexed.requests[0].url, 'https://example.test/info?index=5');
});

test('missing or malformed readings clear the display without disrupting detection', async () => {
    const f = fixture();
    f.stats(own);
    await flush();
    for (const reply of [null, {}, {active: false, bitrateKbps: 800}, {active: true},
        {active: true, error: true, fps: 30}, {active: true, width: 720},
        {active: true, bitrateKbps: '<img>', fps: 30}, {active: true, fps: Infinity},
        {active: true, bitrateKbps: -1}, new Error('offline')]) {
        await f.next(reply);
        assert.equal(f.details.hidden, true);
        assert.equal(f.warning.hidden, true);
        assert.equal(f.bitrate.textContent, '');
        assert.equal(f.panel.dataset.state, 'online');
    }
    await f.next({active: true, width: 1920, height: 1080});
    assert.equal(f.details.hidden, false);
    assert.equal(f.resolution.textContent, 'Resolution 1920x1080');
    assert.equal(f.bitrate.hidden, true);
});

test('hidden pages cancel requests and ignore late replies until detection resumes', async () => {
    const f = fixture();
    f.stats(own);
    f.visible(false);
    assert.equal(f.signal.aborted, true);
    assert.equal(f.intervals.size, 0);
    await flush();
    assert.equal(f.details.hidden, true);
    f.visible(true);
    f.stats(own);
    await flush();
    assert.equal(f.calls, 2);
    assert.equal(f.details.hidden, false);
    const late = f.next({active: true, bitrateKbps: 600});
    f.stats([]);
    await late;
    assert.equal(f.details.hidden, true);
    assert.equal(f.warning.hidden, true);
});

test('PHP source requires an exact publishing stream derived from the saved key', () => {
    const php = read('signalInfo.json.php');
    assert.ok(php.includes('User::isLogged()'));
    assert.ok(php.includes('LiveTransmition::getSettingsByUser(User::getId())'));
    assert.ok(php.includes('Live::cleanUpKey($indexedKey) !== $key'));
    assert.ok(php.includes("$indexedKey = $key . '-' . $index"));
    assert.ok(php.includes('!isset($stream->publishing)'));
    assert.ok(php.includes('($stream->name ?? null) !== $key'));
    assert.ok(php.includes('getStatsObject('));
    assert.ok(php.includes('->bw_in'));
    assert.ok(php.includes('->frame_rate'));
    assert.ok(php.includes('round((float) $value / 1000)'));
    assert.ok(php.includes('round((float) $value, 2)'));
    assert.doesNotMatch(php, /\$_(?:REQUEST|POST|COOKIE)\b/);
    assert.doesNotMatch(php.replaceAll("$_GET['index']", ''), /\$_GET\b/);
});

test('software settings template wires the actual panel to the health assets', () => {
    const start = view.indexOf('<div class="liveSignalPanel ');
    const end = view.indexOf('</ol>', start);
    assert.ok(start >= 0 && end > start);
    const panel = view.slice(start, end);
    assert.ok(view.includes('plugin/Live/view/signalPanel.js'));
    assert.ok(view.includes('plugin/Live/view/signalPanel.css'));
    assert.ok(panel.includes('data-info-url='));
    assert.ok(panel.includes('plugin/Live/signalInfo.json.php'));
    assert.ok(panel.includes('data-signal-index='));
    const detected = panel.indexOf('class="liveSignalDetected"');
    const details = panel.indexOf('class="liveSignalDetails" hidden role="status" aria-live="polite"');
    assert.ok(detected >= 0 && details > detected);
    for (const name of ['Resolution', 'Fps', 'Bitrate', 'Warning']) {
        assert.ok(panel.indexOf('class="liveSignal' + name, details) > details);
    }
});
