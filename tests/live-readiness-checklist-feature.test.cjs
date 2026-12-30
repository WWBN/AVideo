const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..', 'plugin', 'Live');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

function element(active = false, label = '') {
    const attrs = new Map();
    const classes = new Set();
    if (active) {
        attrs.set('aria-current', 'step');
        classes.add('active');
    }
    return {
        hidden: true,
        querySelector: selector => selector === 'span' ? {textContent: label} : null,
        classList: {
            add: name => classes.add(name),
            remove: name => classes.delete(name),
            contains: name => classes.has(name)
        },
        getAttribute: name => attrs.get(name) ?? null,
        setAttribute: (name, value) => attrs.set(name, value),
        removeAttribute: name => attrs.delete(name)
    };
}

function makePanel(key, usersId) {
    const waiting = element(true, 'Aguardando sinal');
    const detected = element(false, 'Sinal detectado');
    const watch = element();
    const announcements = [];
    const status = {set textContent(value) { announcements.push(value); }};
    return {
        waiting, detected, watch, announcements,
        dataset: {key, usersId, state: 'waiting', statsUrl: '/plugin/Live/stats.json.php?Menu', watchUrl: '/live/0/creator'},
        querySelector(selector) {
            if (selector === '.active') return waiting.classList.contains('active') ? waiting : detected;
            return {'.liveSignalWaiting': waiting, '.liveSignalDetected': detected, '.liveSignalWatch': watch, '.liveSignalStatus': status}[selector];
        }
    };
}

function fixture() {
    const panels = [makePanel('sample', '7'), makePanel('other', '8')];
    const calls = [];
    const events = {};
    const timers = new Map();
    let id = 0;
    const document = {
        baseURI: 'https://example.test/plugin/Live/', readyState: 'complete', hidden: false,
        querySelectorAll: selector => selector === '.liveSignalPanel' ? panels : [],
        addEventListener: (name, fn) => { events[name] = fn; }
    };
    const context = {
        document, URL, location: {origin: 'https://example.test'},
        window: {jQuery: {ajax: options => calls.push(options)}},
        setInterval(fn, delay) {
            assert.equal(delay, 10000);
            timers.set(++id, fn);
            return id;
        },
        clearInterval: token => timers.delete(token)
    };
    vm.runInNewContext(read('view/signalPanel.js'), context);
    return {
        panels, calls, timers,
        tick() { for (const fn of timers.values()) fn(); },
        respond(value) {
            const request = calls.at(-1);
            if (value !== undefined) request.success(value);
            request.complete();
        },
        hide(hidden) { document.hidden = hidden; events.visibilitychange(); }
    };
}

test('the translated checklist and dedicated status precede the unchanged RTMP controls', () => {
    const php = read('tabs/tabStreamSettings.software.php');
    assert.match(php, /class="liveSignalPanel [^"]*" data-state="waiting"/);
    assert.match(php, /<span class="liveSignalStatus [^"]*" role="status" aria-live="polite" aria-atomic="true">[^\n]*__\('Waiting for signal'\)[^\n]*<\/span>/);
    assert.ok(php.indexOf('class="liveSignalPanel') < php.indexOf('id="RTMPSettings"'));
    for (const label of ['Copy the server and key', 'Waiting for signal', 'Signal detected', 'Watch your live']) {
        assert.ok(php.includes(`__('${label}')`));
    }
    assert.ok(php.includes("getInputCopyToClipboard('streamkey', $keyForStreamSettingTab)"));
    assert.match(read('view/signalPanel.css'), /prefers-reduced-motion: reduce/);
});

test('announces only the translated current state once per transition', () => {
    const f = fixture();
    const [first, second] = f.panels;
    f.respond({applications: []});
    assert.deepEqual(first.announcements, []);
    for (const href of ['/live/0/creator', '/live/1/creator']) {
        f.tick();
        f.respond({applications: [{key: 'sample', href}]});
    }
    assert.deepEqual(first.announcements, ['Sinal detectado']);
    f.tick();
    f.respond(undefined);
    assert.deepEqual(first.announcements, ['Sinal detectado']);
    for (let i = 0; i < 2; i++) {
        f.tick();
        f.respond({applications: []});
    }
    assert.deepEqual(first.announcements, ['Sinal detectado', 'Aguardando sinal']);
    assert.deepEqual(second.announcements, []);
});

test('one poll updates both panels independently and keeps the key out of requests', () => {
    const f = fixture();
    const [first, second] = f.panels;
    assert.equal(f.calls.length, 1);
    assert.equal(f.calls[0].url, 'https://example.test/plugin/Live/stats.json.php?Menu');
    assert.equal(f.calls[0].type, 'GET');
    assert.equal(f.calls[0].data, undefined);
    f.tick();
    assert.equal(f.calls.length, 1);
    f.respond({applications: {a: {key: 'sample-2', href: '/live/2/creator'}}});
    assert.equal(first.dataset.state, 'online');
    assert.equal(second.dataset.state, 'waiting');
    assert.equal(first.detected.classList.contains('active'), true);
    assert.equal(first.waiting.classList.contains('active'), false);
    assert.equal(first.detected.getAttribute('aria-current'), 'step');
    assert.equal(first.waiting.getAttribute('aria-current'), null);
    assert.equal(first.watch.hidden, false);
    assert.equal(first.watch.getAttribute('href'), 'https://example.test/live/2/creator');
    f.tick();
    f.respond({0: {applications: [{users_id: 8, type: 'LiveObject'}]}, applications: []});
    assert.equal(second.dataset.state, 'online');
    assert.equal(first.dataset.state, 'waiting');
    assert.equal(first.waiting.classList.contains('active'), true);
    assert.equal(first.detected.classList.contains('active'), false);
    assert.equal(first.waiting.getAttribute('aria-current'), 'step');
    assert.equal(first.detected.getAttribute('aria-current'), null);
    assert.equal(first.watch.hidden, true);
    assert.equal(first.watch.getAttribute('href'), null);
});

test('the displayed key takes priority over other streams and prefix collisions', () => {
    const f = fixture();
    const [panel] = f.panels;
    const sibling = {users_id: 7, key: 'sample-10', href: '/live/10/creator'};
    const exact = {users_id: '7', key: 'sample', href: '/live/1/creator'};
    f.respond({applications: [{users_id: 7}, sibling, exact]});
    assert.equal(panel.watch.getAttribute('href'), 'https://example.test/live/1/creator');
    panel.dataset.key = 'sample-1';
    f.tick();
    f.respond({applications: [sibling, exact, {key: 'sample-11'}, {key: 'sample-1', users_id: 8}]});
    assert.equal(panel.dataset.state, 'waiting');
    assert.equal(panel.watch.hidden, true);
    f.tick();
    f.respond({applications: [sibling], 0: {applications: [{...exact, key: 'sample-1'}]}});
    assert.equal(panel.dataset.state, 'online');
    assert.equal(panel.watch.getAttribute('href'), 'https://example.test/live/1/creator');
    f.tick();
    f.respond({applications: [sibling]});
    assert.equal(panel.dataset.state, 'waiting');
    assert.equal(panel.watch.getAttribute('href'), null);
});

test('ignores future, expired and unrelated entries and rejects unsafe watch URLs', () => {
    const f = fixture();
    const [panel] = f.panels;
    f.respond({applications: [null, {users_id: 7, comingsoon: true}, {key: 'sample', expires: 1}, {users_id: 7, type: 'LiveLink'}, {key: 'someone'}, {key: 'sampleExtra'}]});
    assert.equal(panel.dataset.state, 'waiting');
    for (const href of ['javascript:alert(1)', '//elsewhere.test/watch', 'https://example.test@elsewhere.test/']) {
        f.tick();
        f.respond([{applications: [{users_id: '7', href}]}]);
        assert.equal(panel.dataset.state, 'online');
        assert.equal(panel.watch.getAttribute('href'), 'https://example.test/live/0/creator');
    }
    f.tick();
    f.respond({applications: []});
    assert.equal(panel.dataset.state, 'waiting');
    panel.dataset.key = '';
    panel.dataset.usersId = '0';
    f.tick();
    f.respond({applications: [{key: 'random', users_id: 0}]});
    assert.equal(panel.dataset.state, 'waiting');
});

test('failures preserve state and hidden documents pause polling until visible', () => {
    const f = fixture();
    const [panel] = f.panels;
    f.respond({applications: [{key: 'sample'}]});
    for (const response of [undefined, 'Plugin disabled', null, {error: true}, {applications: 'invalid'}]) {
        f.tick();
        f.respond(response);
        assert.equal(panel.dataset.state, 'online');
    }
    const count = f.calls.length;
    f.hide(true);
    assert.equal(f.timers.size, 0);
    f.tick();
    assert.equal(f.calls.length, count);
    f.hide(false);
    assert.equal(f.calls.length, count + 1);
    assert.equal(f.timers.size, 1);
    f.respond([]);
    assert.equal(panel.dataset.state, 'waiting');
});
