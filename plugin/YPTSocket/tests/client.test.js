const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

function browser() {
    const timers = new Map(), sockets = [], requests = [], statuses = [], events = [], legacy = [];
    let now = 1000000, sequence = 0;
    const noop = () => {};
    const jq = () => new Proxy({}, { get: () => () => jq() });
    jq.ajax = options => requests.push(options);
    const c = { console: { log: noop, error: noop, debug: noop }, document: { title: 'Chat', dispatchEvent: event => events.push(event) },
        window: {}, $: jq, useSocketIO: true, webSocketURL: 'https://test.invalid', webSocketToken: 'old-token',
        webSiteRootURL: 'https://test.invalid/', webSocketSelfURI: '/', webSocketVideos_id: 0, webSocketLiveKey: '',
        webSocketTypes: { MSG_BATCH: 'MSG_BATCH', MSG_TO_ALL: 'MSG_TO_ALL', TESTING: 'TESTING' },
        isOnline: () => true, isUserOnline: () => false, inIframe: () => false,
        addGetParam: url => url, isValidURL: () => true, CustomEvent: function (type, init) { this.type = type; this.detail = init?.detail; },
        Date: { now: () => now },
        setTimeout: (fn, delay) => { const id = ++sequence; timers.set(id, { fn, at: now + (delay || 0) }); return id; },
        clearTimeout: id => timers.delete(id),
        WebSocket: function () { this.readyState = 0; this.sent = []; this.send = text => this.sent.push(JSON.parse(text)); this.close = () => { this.readyState = 3; this.onclose?.(); }; legacy.push(this); },
        io: () => {
            const listeners = {}, emitted = [];
            const socket = { id: 'socket-' + sockets.length, connected: false, listeners, emitted,
                on: (event, fn) => listeners[event] = fn, emit: (...args) => emitted.push(args),
                disconnect() { this.connected = false; listeners.disconnect?.('io client disconnect'); } };
            sockets.push(socket); return socket;
        }
    };
    c.document.createElement = () => ({
        textContent: '',
        get innerHTML() { return String(this.textContent).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
    });
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../script.js'), 'utf8'), c);
    c.setSocketIconStatus = status => statuses.push(status);
    c.realParseSocketResponse = c.parseSocketResponse;
    c.parseSocketResponse = function () {
        if (c.yptSocketResponse.users_id_online !== undefined) c.socketApplyOnlineUsers(c.yptSocketResponse.users_id_online);
    };
    function advance(ms) {
        const target = now + ms; let safety = 0;
        while (true) {
            const entry = [...timers.entries()].filter(([, t]) => t.at <= target).sort((a, b) => a[1].at - b[1].at)[0];
            if (!entry) break;
            if (++safety > 10000) throw Error('Timer loop');
            timers.delete(entry[0]); now = entry[1].at; entry[1].fn();
        }
        now = target;
    }
    function ready() { c.socketConnectIO(); const s = sockets.at(-1); s.connected = true; s.listeners.connect(); s.listeners.yptReady(); return s; }
    return { c, timers, sockets, requests, statuses, events, legacy, advance, ready };
}

test('connect_error releases state and reconnects once with a new token', () => {
    const { c, sockets, requests, statuses, advance } = browser();
    c.socketConnectIO(); sockets[0].listeners.connect_error(new Error('offline'));
    assert.equal(c.socketConnectRequested, false); assert.equal(statuses.at(-1), 'disconnected');
    advance(2000); assert.equal(requests.length, 1);
    c.startSocket(); assert.equal(requests.length, 1);
    requests[0].success({ webSocketToken: 'fresh', webSocketURL: 'https://test.invalid' });
    assert.equal(sockets.length, 2); assert.equal(c.webSocketToken, 'fresh');
});

test('token request has a timeout, shares concurrent refreshes and retries on failure', () => {
    const { c, requests, advance } = browser();
    c.startSocket(); c.startSocket(); c.fetchWebSocketToken(() => {});
    assert.equal(requests.length, 1); assert.equal(requests[0].timeout, 10000);
    requests[0].error(); advance(2000); assert.equal(requests.length, 2);
    requests[1].success({ error: false }); advance(4000); assert.equal(requests.length, 3);
});

test('proactive refresh renews server authorization without interrupting the connection', () => {
    const { c, ready, requests, advance, sockets } = browser();
    const old = ready();
    advance(11 * 60 * 60 * 1000);
    assert.equal(requests.length, 1);
    requests[0].success({ webSocketToken: 'renewed', webSocketURL: 'https://test.invalid' });
    advance(0);
    assert.equal(old.connected, true);
    assert.equal(sockets.length, 1);
    assert.equal(c.socketReady, true);
    assert.equal(old.emitted.at(-1)[1].webSocketToken, 'renewed');
    assert.equal(old.emitted.at(-1)[1].type, 'TESTING');
    advance(11 * 60 * 60 * 1000);
    assert.equal(requests.length, 2);
});

test('connected status and queued messages wait for authentication, preserving resource ID', () => {
    const { c, sockets, statuses, advance, events } = browser();
    c.sendSocketMessageToUser('hello', 'test', 7); c.socketConnectIO();
    const s = sockets[0]; s.connected = true; s.listeners.connect(); advance(0);
    assert.equal(statuses.at(-1), 'loading'); assert.equal(s.emitted.length, 0);
    s.listeners.yptReady(); assert.equal(statuses.at(-1), 'connected'); assert.equal(s.emitted.length, 1);
    s.listeners.message({ type: 'MSG_BATCH', users_id_online: [], messages: [] });
    assert.equal(c.socketResourceId, s.id);
    assert.equal(events.filter(e => e.type === 'YPTSocketReady').length, 1);
});

test('older Socket.IO servers become ready on the first authenticated message', () => {
    const { c, sockets, statuses } = browser(); c.socketConnectIO();
    const s = sockets[0]; s.connected = true; s.listeners.connect();
    s.listeners.message({ type: 'MSG_BATCH', users_id_online: [{ users_id: 7 }], messages: [] });
    assert.equal(statuses.at(-1), 'connected'); assert.equal(c.users_id_online[0].users_id, 7);
});

test('failed authentication and stale transport events cannot strand or close a new connection', () => {
    const { c, sockets, advance, requests } = browser(); c.socketConnectIO();
    const old = sockets[0]; old.connected = true; old.listeners.connect();
    advance(35000); assert.equal(c.socketReady, false); advance(2000);
    requests[0].success({ webSocketToken: 'fresh', webSocketURL: 'https://test.invalid' });
    const current = sockets[1]; current.connected = true; current.listeners.connect(); current.listeners.yptReady();
    old.listeners.disconnect('transport close'); assert.equal(c.socket, current); assert.equal(c.socketReady, true);
});

test('offline queue is bounded, uses one timer, expires and reports rejected sends', () => {
    const { c, timers, events, advance } = browser();
    for (let i = 0; i < 1000; i++) assert.equal(c.sendSocketMessageToUser({ i }, 'test', 7), true);
    assert.equal(c.sendSocketMessageToUser('overflow', 'test', 7), false);
    assert.equal(timers.size, 1); assert.equal(c.socketSendQueue.length, 1000);
    advance(30000); assert.equal(c.socketSendQueue.length, 0); assert.equal(timers.size, 0);
    assert.equal(events.filter(e => e.type === 'YPTSocketSendError').length, 2);
});

test('queued sends retain FIFO order, refresh tokens and yield between chunks', () => {
    const { c, ready, advance } = browser();
    for (let i = 0; i < 100; i++) c.sendSocketMessageToUser({ i }, 'test', 7);
    c.webSocketToken = 'fresh'; const s = ready();
    assert.equal(s.emitted.length, 32); advance(100);
    assert.deepEqual(s.emitted.map(e => e[1].msg.i), Array.from({ length: 100 }, (_, i) => i));
    assert.ok(s.emitted.every(e => e[1].webSocketToken === 'fresh'));
});

test('legacy WebSocket initializes and delivers queued sends after its first server response', () => {
    const { c, legacy, advance } = browser(); c.useSocketIO = false;
    c.sendSocketMessageToUser('hello', 'test', 7); c.socketConnectOld();
    const ws = legacy[0]; assert.equal(c.connWS, ws); ws.readyState = 1; ws.onopen();
    ws.onmessage({ data: JSON.stringify({ resourceId: 42, type: 'OPEN_CONNECTION' }) });
    assert.equal(c.isSocketActive(), true); assert.equal(ws.sent.length, 2); assert.equal(ws.sent[0].type, 'TESTING'); assert.equal(c.socketResourceId, 42);
    ws.close(); assert.equal(c.isSocketActive(), false); advance(2000);
});

test('queued payload is a snapshot and invalid payload does not block following messages', () => {
    const { c, ready } = browser(); const msg = { nested: { value: 1 } };
    c.sendSocketMessageToUser(msg, 'test', 7); msg.nested.value = 2;
    const circular = {}; circular.self = circular;
    assert.equal(c.sendSocketMessageToUser(circular, 'test', 7), false);
    const s = ready(); assert.equal(s.emitted.length, 1); assert.equal(s.emitted[0][1].msg.nested.value, 1);
});

test('online labels use IDs in arrays and legacy maps and clear departed users', () => {
    const { c } = browser(); const seen = []; c.setUserOnlineStatus = id => seen.push(id);
    c.socketApplyOnlineUsers([{ users_id: 7 }, { users_id: 42 }]); assert.deepEqual(seen, [7, 42]);
    seen.length = 0; c.socketApplyOnlineUsers({ 42: true }); assert.deepEqual(seen, [7, 42]);
    seen.length = 0; c.setInitialOnlineStatus(); assert.deepEqual(seen, [42]);
    seen.length = 0; c.socketApplyOnlineUsers([]); assert.deepEqual(seen, [42]);
});

test('one failed callback does not prevent later messages in the same batch', () => {
    const { c, ready } = browser(); const seen = []; const s = ready();
    c.processSocketJson = msg => { if (msg.fail) throw Error('plugin callback'); seen.push(msg.n); };
    s.listeners.message({ type: 'MSG_BATCH', messages: [null, { fail: true }, { n: 3 }] });
    assert.deepEqual(seen, [3]);
});

test('a client message relayed with type MSG_BATCH is not treated as the server batch and is never evaluated', () => {
    const { c, ready } = browser(); const s = ready(); const batches = [], processed = [];
    c.parseSocketResponse = allow => { batches.push(allow); return c.realParseSocketResponse(allow); };
    c.processSocketJson = msg => processed.push(msg);
    s.listeners.message({ webSocketToken: 'sender-token', type: 'MSG_BATCH', to_users_id: 1, messages: [{ n: 1 }],
        msg: { autoEvalCodeOnHTML: 'socketPwned = 1' }, users_uri: { g: { d: { x: { selfURI: '/', resourceId: 'r' } } } } });
    assert.equal(c.socketPwned, undefined); assert.deepEqual(batches, []);
    assert.equal(processed.length, 1); assert.equal(processed[0].to_users_id, 1);
});

test('the Socket.IO server batch is still parsed but autoEvalCodeOnHTML is only evaluated from the PHP WebSocket server', () => {
    const { c, ready } = browser(); const s = ready(); const batches = [], processed = [];
    c.parseSocketResponse = allow => { batches.push(allow); return c.realParseSocketResponse(allow); };
    c.processSocketJson = msg => processed.push(msg.n);
    s.listeners.message({ type: 'MSG_BATCH', messages: [{ n: 1 }, { n: 2 }], msg: { autoEvalCodeOnHTML: 'socketPwned = 1' } });
    assert.deepEqual(batches, [false]); assert.deepEqual(processed, [1, 2]); assert.equal(c.socketPwned, undefined);
});

test('the PHP WebSocket server path still evaluates autoEvalCodeOnHTML (LiveLinks, Live image refresh)', () => {
    const { c, legacy } = browser(); c.useSocketIO = false; c.parseSocketResponse = c.realParseSocketResponse;
    c.processSocketJson = () => {};
    c.socketConnectOld(); const ws = legacy[0]; ws.readyState = 1; ws.onopen();
    ws.onmessage({ data: JSON.stringify({ type: 'socketRemoveLiveLinks', msg: { autoEvalCodeOnHTML: 'socketLegacyEval = 1' } }) });
    assert.equal(c.socketLegacyEval, 1);
});

// GHSA-79j5-8373-p8pp: presence and viewer-count types are honored only when the socket server built the message.
// Server-built presence/statistics never carry a webSocketToken; a relayed client message always does, and anything
// reached through an UNDEFINED wrapper is a relayed client message.
function presenceBrowser() {
    const env = browser(), presence = [], labels = [], callbacks = [];
    const c = env.c;
    Object.assign(c.webSocketTypes, { UNDEFINED: 'UNDEFINED', ON_VIDEO_MSG: 'ON_VIDEO_MSG', ON_LIVE_MSG: 'ON_LIVE_MSG',
        NEW_CONNECTION: 'NEW_CONNECTION', NEW_DISCONNECTION: 'NEW_DISCONNECTION' });
    c.onUserSocketConnect = response => presence.push(['connect', response]);
    c.onUserSocketDisconnect = response => presence.push(['disconnect', response]);
    c.onlineLabelOnline = selector => labels.push(['live-on', selector]);
    c.onlineLabelOffline = selector => labels.push(['live-off', selector]);
    const jq = c.$;
    c.$ = selector => typeof selector === 'string' && selector.includes('videoUsersOnline')
        ? { text: value => labels.push(['video', selector, value]) } : jq(selector);
    c.window.socketCDNStorageMoved = details => callbacks.push(details);
    let ws;
    function phpServer(json) {
        if (!ws) {
            c.useSocketIO = false; c.socketConnectOld(); ws = env.legacy.at(-1); ws.readyState = 1; ws.onopen();
        }
        ws.onmessage({ data: JSON.stringify(json) });
    }
    return { ...env, presence, labels, callbacks, phpServer };
}

function forgedPresenceMessages() {
    const token = 'client-token', other = { users_id: 2, yptDeviceId: 'other-device' };
    return [
        { webSocketToken: token, callback: 'notRegistered', type: 'NEW_CONNECTION', msg: other, users_id: 3 },
        { webSocketToken: token, callback: 'notRegistered', type: 'NEW_DISCONNECTION', msg: other },
        { webSocketToken: token, callback: 'notRegistered', type: 'ON_VIDEO_MSG', videos_id: 1, total: 99 },
        { webSocketToken: token, callback: 'notRegistered', type: 'ON_LIVE_MSG', is_live: true, live_key: { key: 'k', live_servers_id: 0 } },
        // The client wraps its own message; the inner object has no token of its own.
        { webSocketToken: token, callback: 'notRegistered', type: 'UNDEFINED', msg: { callback: 'notRegistered', type: 'NEW_CONNECTION', msg: other } },
        { webSocketToken: token, callback: 'notRegistered', type: 'UNDEFINED', msg: { callback: 'notRegistered', type: 'UNDEFINED',
            msg: { callback: 'notRegistered', type: 'ON_LIVE_MSG', is_live: false, live_key: { key: 'k', live_servers_id: 0 } } } }
    ];
}

test('presence and viewer-count types relayed from a client are ignored on the Node server path (GHSA-79j5-8373-p8pp)', () => {
    const { ready, presence, labels } = presenceBrowser(); const s = ready();
    for (const message of forgedPresenceMessages()) s.listeners.message(message);
    s.listeners.message({ type: 'MSG_BATCH', messages: forgedPresenceMessages() });
    s.listeners.broadcast(forgedPresenceMessages()[0]);
    assert.deepEqual(presence, []);
    assert.deepEqual(labels, []);
});

test('presence and viewer-count types relayed from a client are ignored on the PHP server paths (GHSA-79j5-8373-p8pp)', () => {
    const { phpServer, presence, labels } = presenceBrowser();
    // MessageSQLiteV2 queues a client broadcast as {msg: <client message>, type: UNDEFINED}.
    phpServer({ type: 'MSG_TO_ALL', msg: forgedPresenceMessages().map(msg => ({ msg, type: 'UNDEFINED' })) });
    for (const msg of forgedPresenceMessages()) phpServer({ type: 'UNDEFINED', callback: '', msg });
    assert.deepEqual(presence, []);
    assert.deepEqual(labels, []);
});

test('server-built presence and viewer-count messages still reach the plugin hooks and labels', () => {
    const { ready, phpServer, presence, labels } = presenceBrowser(); const s = ready();
    // Node server batch.
    s.listeners.message({ type: 'MSG_BATCH', users_id_online: [], messages: [
        { id: 'a1', type: 'NEW_CONNECTION', users_id: 7, resourceId: 'a1', autoUpdateOnHTML: {} },
        { id: 'a1', type: 'NEW_DISCONNECTION', reason: 'transport close', users_id: 7 }
    ] });
    // MessageSQLiteV2 batch items.
    phpServer({ type: 'MSG_TO_ALL', msg: [
        { msg: { users_id: 7, yptDeviceId: 'd1', resourceId: 5 }, type: 'NEW_CONNECTION' },
        { msg: { users_id: 7, disconnected: 5 }, type: 'NEW_DISCONNECTION' }
    ] });
    // Message.php / MessageSQLite envelopes (msgToResourceId).
    phpServer({ type: 'NEW_CONNECTION', callback: '', msg: { users_id: 7, yptDeviceId: 'd1' }, users_id: 8, resourceId: 9 });
    phpServer({ type: 'NEW_DISCONNECTION', callback: '', msg: { users_id: 7 }, users_id: 8, resourceId: 9 });
    phpServer({ type: 'ON_VIDEO_MSG', callback: '', msg: {}, videos_id: 4, total: 3, resourceId: 9 });
    phpServer({ type: 'ON_LIVE_MSG', callback: '', msg: {}, is_live: true, live_key: { key: 'k', live_servers_id: 1 }, resourceId: 9 });
    assert.deepEqual(presence.map(([kind]) => kind), ['connect', 'disconnect', 'connect', 'disconnect', 'connect', 'disconnect']);
    assert.equal(presence[2][1].msg.yptDeviceId, 'd1');
    assert.deepEqual(labels, [['video', '.videoUsersOnline, .videoUsersOnline_4', 3], ['live-on', '#liveViewStatusID_k_1']]);
});

test('client messages using a presence type and PHP callbacks wrapped as UNDEFINED still dispatch allowlisted callbacks', () => {
    const { ready, phpServer, presence, callbacks } = presenceBrowser(); const s = ready();
    s.listeners.message({ webSocketToken: 'client-token', type: 'NEW_CONNECTION', callback: 'socketCDNStorageMoved', msg: 'node' });
    phpServer({ type: 'MSG_TO_ALL', msg: [{ type: 'UNDEFINED', msg: { webSocketToken: 'php-token', callback: 'socketCDNStorageMoved', msg: 'v2', to_users_id: 0 } }] });
    phpServer({ type: 'MSG_TO_ALL', msg: [{ type: 'UNDEFINED', msg: { webSocketToken: 'client-token', type: 'NEW_DISCONNECTION', callback: 'socketCDNStorageMoved', msg: 'v2 typed' } }] });
    assert.deepEqual(callbacks, ['node', 'v2', 'v2 typed']);
    assert.deepEqual(presence, []);
});

function userCardBrowser() {
    const env = browser(), appended = [];
    const el = () => ({ length: 0, append: html => appended.push(html), filter: () => ({ length: 0 }), addClass: () => {} });
    env.c.$ = () => el();
    env.c.Cookies = { get: () => undefined };
    return { ...env, appended };
}

function liveRedirectBrowser() {
    const env = browser(), dialogs = [];
    let confirmation, intervals = 0;
    env.c.URL = URL;
    Object.assign(env.c.webSocketTypes, { UNDEFINED: 'UNDEFINED', ON_VIDEO_MSG: 'ON_VIDEO_MSG',
        ON_LIVE_MSG: 'ON_LIVE_MSG', NEW_CONNECTION: 'NEW_CONNECTION', NEW_DISCONNECTION: 'NEW_DISCONNECTION' });
    env.c.window.location = { href: 'https://test.invalid/live/0/owner' };
    env.c.document.addEventListener = () => {};
    env.c.__ = value => value;
    env.c.isLive = () => ({ users_id: 9 });
    const jq = env.c.$;
    env.c.$ = selector => selector === '<div>' ? {
        text(value) { this.value = value == null ? '' : String(value); return this; },
        html() { return this.value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
    } : jq(selector);
    env.c.setInterval = () => ++intervals;
    env.c.clearInterval = () => {};
    env.c.avideoConfirmHTML = html => {
        dialogs.push(html);
        return { then(callback) { confirmation = callback; } };
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../Live/view/socket.js'), 'utf8'), env.c);
    env.c.window.redirectLive = env.c.redirectLive;
    return { ...env, dialogs, confirm: value => confirmation(value), intervals: () => intervals };
}

test('minimal live redirects display text safely and navigate only after confirmation', () => {
    const { c, dialogs, confirm, intervals } = liveRedirectBrowser();
    const viewerUrl = 'https://example.invalid/next?q=<b>next</b>&label=&lt;next&gt;';
    c.processSocketJson({ type: 'MSG_TO_ALL', callback: 'redirectLive', msg: { redirectLive: {
        viewerUrl, customMessage: '<img src=x onerror=1> &lt;b&gt;', users_id: 9,
        live_servers_id: 3, row: { users_id: 9 }
    } } });
    assert.equal(dialogs.length, 1);
    assert.match(dialogs[0], /&lt;img src=x onerror=1&gt; &amp;lt;b&amp;gt;/);
    assert.ok(dialogs[0].includes(new URL(viewerUrl).href));
    assert.doesNotMatch(dialogs[0], /<img|<b>next/);
    assert.equal(intervals(), 0);
    confirm(false);
    assert.equal(c.window.location.href, 'https://test.invalid/live/0/owner');
    confirm(true);
    assert.equal(c.window.location.href, new URL(viewerUrl).href);
});

test('redirect callbacks ignore another live owner and unsupported destination protocols', () => {
    const { c, dialogs, intervals } = liveRedirectBrowser();
    for (const redirectLive of [
        { viewerUrl: 'https://example.invalid/next', users_id: 8 },
        { viewerUrl: 'javascript:alert(1)', users_id: 9 },
        { viewerUrl: 'data:text/html,example', users_id: 9 }
    ]) {
        c.processSocketJson({ type: 'MSG_TO_ALL', callback: 'redirectLive', msg: { redirectLive } });
    }
    assert.equal(dialogs.length, 0);
    assert.equal(intervals(), 0);
});

test('legacy broadcast batches dispatch the canonical redirect callback data', () => {
    const { c, dialogs, legacy, intervals } = liveRedirectBrowser();
    c.useSocketIO = false;
    c.socketConnectOld();
    const ws = legacy[0];
    ws.readyState = 1;
    ws.onopen();
    ws.onmessage({ data: JSON.stringify({ type: 'MSG_TO_ALL', msg: [{ type: 'UNDEFINED', msg: {
        callback: 'redirectLive', msg: { redirectLive: {
            viewerUrl: 'https://example.invalid/next', customMessage: 'Watch next', users_id: 9
        } }
    } }] }) });
    assert.equal(dialogs.length, 1);
    assert.match(dialogs[0], /Watch next/);
    assert.equal(intervals(), 0);
});

test('presence card escapes selfURI, page_title and user name relayed from the socket token (GHSA-87w3-h5xx-x49x)', async () => {
    const { c, appended } = userCardBrowser(); const hrefs = new Set();
    await c.updateSocketUserCard({ users_id: '5', resourceId: 'r1', user_name: '<b>name</b>', page_title: '<img src=x onerror=1>',
        selfURI: '"><img src=x onerror=1>', location: { country_code: '"x', country_name: '<i>c</i>' } }, 'other', hrefs, 'a1');
    const html = appended.join('');
    assert.equal(/<img|<b>|<i>c/.test(html), false);
    assert.match(html, /href="#"/); assert.match(html, /&lt;img src=x onerror=1&gt;/); assert.match(html, /&lt;b&gt;name/);
    assert.ok(hrefs.has('r1-#'));
});

test('presence card keeps http(s) and site-relative links and replaces other schemes', async () => {
    const { c, appended } = userCardBrowser(); const hrefs = new Set();
    await c.updateSocketUserCard({ users_id: 1, resourceId: 7, selfURI: 'https://site.test/video/1?a=1&b=2' }, 7, hrefs, 'a1');
    assert.match(appended.join(''), /href="https:\/\/site\.test\/video\/1\?a=1&amp;b=2"/); assert.ok(hrefs.has('7-https://site.test/video/1?a=1&b=2'));
    assert.equal(c.socketSafeHref('/channel/x'), '/channel/x');
    for (const bad of ['javascript:alert(1)', ' JavaScript:alert(1)', 'data:text/html,x', '//evil.test/', 'TESTING-terminal', null]) {
        assert.equal(c.socketSafeHref(bad), '#');
    }
});

test('presence links reject browser-normalized network paths and control characters', () => {
    const { c } = userCardBrowser();
    for (const bad of ['/\\evil.test/', '/\t/evil.test/', '/\n/evil.test/', '/\r/evil.test/',
        'https://site.test/a\u0000b', 'https://site.test/a\rb', 'java\tscript:alert(1)']) {
        assert.equal(c.socketSafeHref(bad), '#', JSON.stringify(bad));
    }
    assert.equal(c.socketSafeHref(' HTTPS://site.test/two words?a=1&b=2 '), 'HTTPS://site.test/two words?a=1&b=2');
    assert.equal(c.socketSafeHref('/channel/two words'), '/channel/two words');
});

test('PHP presence titles keep their text without double encoding and remain escaped', async () => {
    const { c, appended } = userCardBrowser();
    c.useSocketIO = false;
    const title = 'Rock &amp; Roll &quot;Live&quot; &apos;Now&apos; &lt;img src=x onerror=1&gt; &amp;lt;b&amp;gt;';
    await c.updateSocketUserCard({ users_id: 1, resourceId: 42, selfURI: '/video/1', page_title: title }, 42, new Set(), 'a1');
    const html = appended.join('');
    assert.ok(html.includes(title));
    assert.equal(html.includes('<img'), false);
    assert.match(html, /<strong>\(YOU\)<\/strong>/);

    appended.length = 0;
    c.useSocketIO = true;
    await c.updateSocketUserCard({ users_id: 1, resourceId: 'node-id', selfURI: '/video/1', page_title: title }, 'other', new Set(), 'a1');
    assert.ok(appended.join('').includes(c.socketEscapeHtml(title)));
});

// GHSA-3rwg-4wfq-73v2: the call JSON is embedded in a single-quoted onclick attribute, and the browser decodes
// character references in that attribute before compiling the handler, so the handler must receive the exact JSON.
function decodeCallAttributeValue(value) {
    // Decode only the two references emitted by this encoder, once. Reject any raw
    // ampersand instead of approximating the browser's full HTML attribute parser.
    assert.doesNotMatch(value, /&(?!(?:amp|#39);)/);
    return value.replace(/&(amp|#39);/g, (match, ref) => ref === 'amp' ? '&' : "'");
}

for (const file of ['../caller.js', '../../WebRTC/call/caller.js']) {
    test(`call toast buttons pass the call JSON unchanged to their handlers (${file})`, () => {
        const jq = () => new Proxy({}, { get: () => () => jq() });
        const c = { console: { log: () => {} }, $: jq, document: {}, webSiteRootURL: 'https://test.invalid/', my_users_id: 2 };
        vm.runInNewContext(fs.readFileSync(path.join(__dirname, file), 'utf8'), c);
        for (const name of ['x&quot;});alert(1);//', 'x&quot});alert(1);//', 'x&#34;});alert(1);//', 'x&#x22;});alert(1);//',
            "O'Brien", 'Tom & Jerry', '&amp;quot;', '&quotx &quot= &QuOt; &apos', '&#0; &#x110000; &#128;',
            '<img src=x onerror=alert(1)>', 'João 日本語 😀 "quoted" \\ path', 'plain']) {
          for (const outgoing of [false, true]) {
            const json = { from_users_id: outgoing ? 2 : 7, to_users_id: outgoing ? 7 : 2,
                from_identification: name, to_identification: name, from_socketResourceId: name, to_socketResourceId: name,
                nested: { value: name }, playCallBusySound: 1 };
            const html = c.getImageAndButton(json);
            const handlers = [...html.matchAll(/onclick='([^']*)'/g)].map(m => decodeCallAttributeValue(m[1]));
            const expected = JSON.stringify(json);
            assert.equal(json.playCallBusySound, 0);
            assert.deepEqual(handlers, outgoing ? [`hangUpCall(${expected})`] : [`hangUpCall(${expected})`, `acceptCall(${expected})`], name);
            for (const handler of handlers) {
                const calls = [];
                vm.runInNewContext(handler, { hangUpCall: value => calls.push(value), acceptCall: value => calls.push(value) });
                assert.deepEqual(JSON.parse(JSON.stringify(calls)), [json], name);
            }
          }
        }
    });
}

// GHSA-xmc9-vj2h-rhhm: the escaping sanitizers must cover strings at any depth and double/single quotes,
// because the notification template puts values inside quoted attributes and the sinks turn arrays into text.
function notificationBrowser() {
    const t = browser(), c = t.c;
    Object.assign(c, {
        empty: value => value === undefined || value === null || value === '' || value === 0 || value === false || (Array.isArray(value) && value.length === 0),
        user_notification_template: fs.readFileSync(path.join(__dirname, '../../UserNotifications/template.html'), 'utf8'),
        user_notification_template_placeholder_image: 'https://test.invalid/placeholder.png',
        requiredUserNotificationTemplateFields: ['href', 'onclick', 'status', 'element_class', 'element_id', 'type', 'image', 'icon', 'title', 'msg', 'html', 'id', 'created']
    });
    const globals = fs.readFileSync(path.join(__dirname, '../../../view/js/script.js'), 'utf8');
    vm.runInContext(globals.slice(globals.indexOf('function isValidURL('), globals.indexOf('function blobToURL(')), c);
    vm.runInContext(fs.readFileSync(path.join(__dirname, '../../UserNotifications/script.js'), 'utf8'), c);
    return t;
}

test('socket callback string sanitizers escape nested values and quotes (GHSA-xmc9-vj2h-rhhm)', () => {
    const { c } = browser();
    const markup = '<img src="x" onerror="alert(1)">';
    const ai = c.sanitizeSocketCallbackStrings({ type: [markup], nested: { list: [{ deep: markup }] }, count: 3, ok: true });
    assert.equal('AI ' + ai.type + ' received', 'AI ' + c.socketEscapeHtml(markup) + ' received');
    assert.equal(ai.nested.list[0].deep, c.socketEscapeHtml(markup));
    assert.equal(ai.count, 3);
    assert.equal(ai.ok, true);

    const n = c.sanitizeSocketUserNotification({ id: '5', title: [markup], image: 'https://x.test/a.png" onload="alert(1)" x="', icon: "fa' x='1", html: markup, onclick: 'alert(1)' });
    assert.equal(String(n.title).includes('<'), false);
    assert.equal(n.image.includes('"'), false);
    assert.equal(n.icon.includes("'"), false);
    assert.equal(n.html, '');
    assert.equal(n.onclick, '');
    assert.equal(n.id, 5);
});

test('notification template stays well formed for crafted socket notifications (GHSA-xmc9-vj2h-rhhm)', () => {
    const { c } = notificationBrowser();
    const render = details => c.getTemplateFromArray(c.sanitizeSocketUserNotification(details));
    const markup = '<img src="x" onerror="alert(1)">';
    for (const details of [
        { id: 1, msg: 'poc', title: [markup] },
        { id: 2, msg: 'poc', title: 'poc', image: 'https://127.0.0.1/x.png" id="q" onload="alert(1)" x="' },
        { id: 3, msg: 'poc', title: 'poc', href: 'https://x.test/" onmouseover="alert(1)', element_class: 'a" onclick="alert(1)', type: ['b" x="'] },
        { id: 4, msg: "$` $' $&", title: '$`', image: "$'", type: '$&' }
    ]) {
        const html = render(details);
        assert.equal((html.match(/<img /g) || []).length, 1, JSON.stringify(details));
        assert.equal((html.match(/<div class="userNotifications /g) || []).length, 1, JSON.stringify(details));
        assert.doesNotMatch(html, /\son(error|load|mouseover|click)="(?!deleteUserNotification|")/, JSON.stringify(details));
    }
    assert.match(render({ id: 4, msg: 'Earn $$ and $`', title: 't' }), /<p>Earn \$\$ and \$`<\/p>/);

    // A legitimate server notification keeps its fields.
    const html = render({ id: 7, title: 'New video', msg: 'Tom & Jerry "Live"', type: 'success', icon: 'fas fa-video',
        image: 'https://test.invalid/img.jpg?a=1&b=2', href: 'https://test.invalid/v/7', element_class: 'n', element_id: 'el7', priority: 2 });
    assert.match(html, /data-src="https:\/\/test\.invalid\/img\.jpg\?a=1&amp;b=2"/);
    assert.match(html, /href="https:\/\/test\.invalid\/v\/7"/);
    assert.match(html, /<i class="fas fa-video"><\/i>/);
    assert.match(html, /<p>Tom &amp; Jerry &quot;Live&quot;<\/p>/);
    assert.match(html, /class="userNotifications n UserNotificationsJS_7 success" id="el7"/);
});

test('notification fields use exact placeholder names and never expand inserted values', () => {
    const { c } = notificationBrowser();
    const render = details => c.getTemplateFromArray(c.sanitizeSocketUserNotification(details));
    const html = render({ 'oncli[c]k': 'unexpected()', 'i[d]': 'unexpected()', title: '{icon}',
        type: '{icon}', icon: 'fas fa-video', msg: 'Keep {created} and $& literally', id: 9 });
    assert.doesNotMatch(html, /unexpected\(\)/);
    assert.match(html, /class="userNotifications  \{icon\}"/);
    assert.match(html, /<p>Keep \{created\} and \$&amp; literally<\/p>/);
    assert.match(html, /\{icon\}\s*<\/strong>/);
    assert.match(html, /deleteUserNotification\(9, this\)/);
});

test('notification filters keep DOM attribute values out of parsed markup', () => {
    const { c } = notificationBrowser();
    const attributes = [], parsed = [], appended = [];
    // Model the jQuery operations at the second rendering boundary. Attribute setters
    // receive text; only strings passed to $()/append() are interpreted as markup.
    const node = () => ({
        attr(name, value) { attributes.push([name, value]); return this; },
        append(value) { if (typeof value === 'string') parsed.push(value); return this; },
        empty() { return this; }
    });
    c.$ = value => {
        if (typeof value === 'string' && value.startsWith('<')) parsed.push(value);
        if (value === '#userNotificationsFilterButtons') return {
            empty() {}, append(value) { appended.push(value); if (typeof value === 'string') parsed.push(value); }
        };
        return node();
    };
    // These are the decoded .attr('class') values returned by getCountNotificationIcons().
    const icon = 'fas fa-video" data-review="icon', type = 'success" data-review="type';
    c.getCountNotificationIcons = () => ({ first: [['n1', type, icon]], second: [['n2', 'info', 'fas fa-info']] });
    c.setCheckboxOnChange = () => {};
    c.createFilterButtons();
    assert.equal(appended.length, 1);
    assert.ok(parsed.every(html => !html.includes('data-review')), parsed.join('\n'));
    assert.ok(attributes.some(([name, value]) => name === 'value' && value === icon));
    assert.ok(attributes.some(([name, value]) => name === 'class' && value === 'btn btn-' + type + ' btn-xs label-for-check'));
    assert.ok(attributes.some(([name, value]) => name === 'class' && value === icon));
});

test('notification rendering preserves dates, relative URLs, AJAX markup and socket toast text', () => {
    const { c } = notificationBrowser();
    const moment = require('moment-timezone');
    Object.assign(c, { moment, _serverSystemTimezone: 'UTC' });
    const fields = { id: 7, created: '2020-01-01 12:00:00', href: 'video/7', image: 'images/photo.png',
        title: 'New video', msg: '<strong>Creator</strong> liked your video', icon: 'fas fa-video', type: 'success',
        element_class: 'canDelete', element_id: 'notice_7', priority: 2, status: 'a' };
    const ajax = c.getTemplateFromArray(fields);
    assert.match(ajax, /<p><strong>Creator<\/strong> liked your video<\/p>/);
    assert.match(ajax, /href="https:\/\/test.invalid\/video\/7"/);
    assert.match(ajax, /data-src="https:\/\/test.invalid\/images\/photo.png"/);
    assert.ok(ajax.includes(moment.tz(fields.created, 'UTC').local().fromNow()));
    const safe = c.sanitizeSocketUserNotification(fields);
    assert.equal(safe.created, fields.created);
    assert.equal(safe.element_id, fields.element_id);
    assert.equal(safe.type, fields.type);
    const toasts = [];
    c.addTemplateFromArray = () => {};
    c.avideoToastSuccess = value => toasts.push(value);
    c.socketUserNotificationCallback(c.sanitizeSocketUserNotification({ ...fields, toast: true, customTitle: 'Tom & Jerry "Live"' }));
    assert.deepEqual(toasts, ['Tom &amp; Jerry &quot;Live&quot;']);
});

test('AI completion types and Bitcoin invoice identities still reach their real listeners', () => {
    const { c, events } = browser(), seen = [], toasts = [], calls = [];
    Object.assign(c.webSocketTypes, { UNDEFINED: 'UNDEFINED', ON_VIDEO_MSG: 'ON_VIDEO_MSG', ON_LIVE_MSG: 'ON_LIVE_MSG',
        NEW_CONNECTION: 'NEW_CONNECTION', NEW_DISCONNECTION: 'NEW_DISCONNECTION' });
    const ai = fs.readFileSync(path.join(__dirname, '../../AI/AI.php'), 'utf8');
    const types = Object.fromEntries([...ai.matchAll(/static \$(type\w+) = '([^']+)';/g)].map(match => [match[1], match[2]]));
    const footer = fs.readFileSync(path.join(__dirname, '../../AI/footer.php'), 'utf8')
        .replace(/<\/?script>/g, '').replace(/<\?php echo AI::\$(\w+); \?>/g, (_, name) => types[name]);
    for (const name of ['loadLangs', 'loadAIBasic', 'loadAITranscriptions', 'loadAIShorts', 'loadAIImage', 'loadAIUsage']) {
        c[name] = () => calls.push(name);
    }
    c.avideoToastSuccess = value => toasts.push(value);
    vm.runInContext(footer, c);
    c.window.aiSocketMessage = c.aiSocketMessage;
    for (const type of ['typeTranslation', 'typeBasic', 'typeTranscription', 'typeShorts', 'typeImage']) {
        c.processSocketJson({ callback: 'aiSocketMessage', msg: { type: types[type] } });
    }
    assert.equal(calls.filter(name => name === 'loadAIUsage').length, 5);
    assert.equal(calls.length, 10);
    assert.equal(toasts.length, 5);
    c.document.addEventListener = (name, callback) => { if (name === 'BTCPayments') seen.push(callback); };
    c.BTCPaymentsTexts = { settled: 'Payment confirmed' };
    c.updateYPTWallet = () => calls.push('wallet');
    vm.runInContext(fs.readFileSync(path.join(__dirname, '../../BTCPayments/script.js'), 'utf8'), c);
    c.processSocketJson({ callback: 'BTCPayments', msg: { id: 'InvoiceABC123', status: 'Settled', metadata: { note: 'Tom & Jerry' } } });
    const event = events.at(-1);
    assert.equal(event.detail.id, 'InvoiceABC123');
    assert.equal(event.detail.status, 'Settled');
    assert.equal(event.detail.metadata.note, 'Tom &amp; Jerry');
    seen[0](event);
    assert.equal(calls.at(-1), 'wallet');
    assert.equal(toasts.at(-1), 'Payment confirmed');
});

// GHSA-6hmv-7wwx-cgch: the HTML checks themselves need a real parser and run in tests/liveCallback.browser.js.
test('live on/off callbacks use the live card sanitizer', () => {
    const { c } = browser();
    for (const name of ['socketLiveONCallback', 'socketLiveOFFCallback']) {
        assert.equal(c.socketCallbackAllowlist[name].sanitizeDetails, c.sanitizeSocketLiveCallback);
    }
    assert.equal(c.isSocketLiveCardURL('https://site.test/live/1?a=1&b=2'), true);
    assert.equal(c.isSocketLiveCardURL('/videos/userPhoto/photo1.png'), true);
    assert.equal(c.isSocketLiveCardURL('img/placeholder.png'), true);
    for (const url of ['javascript:void(0)', ' JavaScript:void(0)', 'java\tscript:void(0)', 'data:text/html,x', 'vbscript:x']) {
        assert.equal(c.isSocketLiveCardURL(url), false, url);
    }
});

test('showImage reads the per-live variables and never evaluates the key', async () => {
    const source = fs.readFileSync(path.join(__dirname, '../../Live/view/live.js'), 'utf8');
    assert.doesNotMatch(source, /\beval\s*\(/);
    const appended = [];
    const c = { console: { log: () => {} }, player: { paused: () => false }, setTimeout: () => 0, empty: () => true, liveImageBGTemplate: '<div class="{class}" src="{src}"></div>' };
    c.window = c;
    c.$ = value => ({ remove: () => {}, appendTo: () => appended.push(value) });
    vm.runInNewContext(source, c);
    c.marker = 0;
    const key = 'a=1\nx:empty(marker=1)';
    c['prerollPoster_' + key] = 'https://site.test/x.png';
    assert.equal(await c.showImage('prerollPoster', key), false);
    assert.equal(await c.showImage('prerollPoster', 'missing'), false);
    assert.equal(c.marker, 0);
    assert.equal(appended.length, 0);

    const values = { prerollPoster: false, postrollPoster: 'https://site.test/post.png', liveImgCloseTimeInSecondsPreroll: false,
        liveImgTimeInSecondsPreroll: false, liveImgCloseTimeInSecondsPostroll: 5, liveImgTimeInSecondsPostroll: 30 };
    for (const [name, value] of Object.entries(values)) c[name + '_abc123'] = value;
    await c.showImage('postrollPoster', 'abc123');
    assert.equal(c.postrollPoster, 'https://site.test/post.png');
    assert.equal(c.liveImgTimeInSecondsPostroll, 30);
    assert.deepEqual(appended, ['<div class="postrollPoster" src="https://site.test/post.png"></div>']);
});

test('showImage leaves an active poster and globals unchanged for invalid or incomplete keys', async () => {
    const source = fs.readFileSync(path.join(__dirname, '../../Live/view/live.js'), 'utf8');
    const effects = [];
    const c = { console: { log() {} }, player: { paused: () => false },
        closeLiveImageRoll: () => effects.push('close'),
        $: () => ({ remove: () => effects.push('remove') }),
        prerollPoster: 'current-poster', postrollPoster: 'current-postroll' };
    c.window = c;
    vm.runInNewContext(source, c);
    c.prerollPoster_partial = 'another-poster';
    for (const key of ['invalid-key', 'missing', 'partial']) {
        assert.equal(await c.showImage('prerollPoster', key), false);
        assert.deepEqual(effects, [], key);
        assert.equal(c.prerollPoster, 'current-poster');
        assert.equal(c.postrollPoster, 'current-postroll');
    }
});

test('showImage retries a paused preroll and marks it played only when it is displayed', async () => {
    const source = fs.readFileSync(path.join(__dirname, '../../Live/view/live.js'), 'utf8');
    const timers = [];
    const appended = [];
    let paused = true;
    const c = { console: { log() {} }, player: { paused: () => paused },
        setTimeout: fn => timers.push(fn), liveImageBGTemplate: '<div class="{class}" src="{src}"></div>' };
    c.window = c;
    c.$ = value => ({ remove() {}, appendTo: () => appended.push(value) });
    vm.runInNewContext(source, c);
    for (const [name, value] of Object.entries({ prerollPoster: '/poster.png', postrollPoster: false,
        liveImgCloseTimeInSecondsPreroll: 5, liveImgTimeInSecondsPreroll: 30,
        liveImgCloseTimeInSecondsPostroll: false, liveImgTimeInSecondsPostroll: false })) {
        c[name + '_abc123'] = value;
    }
    await c.showImage('prerollPoster', 'abc123');
    assert.equal(c.prerollPosterAlreadyPlayed, false);
    assert.equal(appended.length, 0);
    paused = false;
    await timers.shift()();
    assert.equal(c.prerollPosterAlreadyPlayed, true);
    assert.deepEqual(appended, ['<div class="prerollPoster" src="/poster.png"></div>']);
});

test('LiveUsers heartbeat updates only the matching public total with an integer', () => {
    const { c } = browser();
    const updates = [];
    c.$ = selector => ({ text: value => updates.push([selector, value]) });
    const id = 'a'.repeat(64);
    const send = msg => c.processSocketJson({ type: 'MSG_TO_ALL', callback: 'socketLiveUsersBeat', msg });
    send({ socket_id: id, live_servers_id: 2, total: 0 });
    send({ socket_id: 'invalid', live_servers_id: 2, total: 1 });
    send({ socket_id: id, live_servers_id: 2, total: 'text' });
    assert.deepEqual(updates, [['[data-live-views="' + id + '_2"]', 0]]);
});

function liveSocketPage(elements, publicKeys, extra = {}) {
    const listeners = {}, calls = [];
    const $ = selector => {
        const matched = String(selector).split(',').map(part => part.trim()).filter(part => elements.includes(part));
        calls.push(['$', selector, matched.length]);
        return { length: matched.length, slideDown: () => calls.push(['slideDown', matched]),
            slideUp: () => calls.push(['slideUp', matched]), attr: () => '' };
    };
    const c = { console: { log() {}, error() {} }, window: { socketLivePublicKeys: publicKeys }, $,
        document: { addEventListener: (name, fn) => { listeners[name] = fn; } },
        setTimeout: () => 0, clearTimeout() {},
        playerPlay: () => calls.push(['play']), showImage: (type, key) => calls.push(['showImage', type, key]),
        onlineLabelOnline: selector => calls.push(['online', selector]), onlineLabelOffline: selector => calls.push(['offline', selector]) };
    Object.assign(c, extra);
    const live = fs.readFileSync(path.join(__dirname, '../../Live/view/live.js'), 'utf8');
    vm.runInNewContext(live.slice(live.indexOf('function isInLive('), live.indexOf('var prerollPosterAlreadyPlayed')), c);
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../Live/view/socket.js'), 'utf8'), c);
    return { calls, fire: (name, detail) => listeners[name]({ detail }) };
}

const ownLivePage = ['#liveViewStatusID_pagekey_1', '.liveViewStatusClass_pagekey', '.liveViewStatusClass_pagekey_1'];
const pagePublicId = 'a'.repeat(64);

test('a key-bearing live callback is handled exactly as before', () => {
    const page = liveSocketPage(ownLivePage, {});
    page.fire('socketLiveONCallback', { key: 'pagekey', cleanKey: 'pagekey', live_servers_id: 1 });
    assert.deepEqual(page.calls.filter(call => call[0] === 'play' || call[0] === 'showImage'), [['play'], ['showImage', 'prerollPoster', 'pagekey']]);
    const other = liveSocketPage(ownLivePage, {});
    other.fire('socketLiveONCallback', { key: 'otherkey', cleanKey: 'otherkey', live_servers_id: 1 });
    assert.equal(other.calls.some(call => call[0] === 'play' || call[0] === 'showImage'), false);
});

test('a key-free restricted live callback reaches only the page that registered its public id', () => {
    const msg = { socket_id: pagePublicId, clean_socket_id: pagePublicId, live_servers_id: 1, users_id: 9 };
    const own = liveSocketPage(ownLivePage, { [pagePublicId]: 'pagekey' });
    own.fire('socketLiveONCallback', msg);
    assert.deepEqual(own.calls.filter(call => call[0] === 'play' || call[0] === 'showImage'), [['play'], ['showImage', 'prerollPoster', 'pagekey']]);
    assert.ok(own.calls.some(call => call[0] === 'online' && call[1].includes('.liveViewStatusClass_pagekey_1')));
    own.fire('socketLiveOFFCallback', msg);
    assert.deepEqual(own.calls.filter(call => call[0] === 'showImage').pop(), ['showImage', 'postrollPoster', 'pagekey']);
    assert.equal(msg.key, undefined, 'the shared event detail is not modified');

    const other = liveSocketPage(ownLivePage, { ['b'.repeat(64)]: 'pagekey' });
    other.fire('socketLiveONCallback', msg);
    other.fire('socketLiveOFFCallback', msg);
    assert.equal(other.calls.some(call => call[0] === 'play' || call[0] === 'showImage'), false);
    assert.equal(other.calls.some(call => call[0] === '$' && call[2] > 0), false);

    const invalid = liveSocketPage(ownLivePage, { notahex: 'pagekey' });
    invalid.fire('socketLiveONCallback', { socket_id: 'notahex', live_servers_id: 1 });
    assert.deepEqual(invalid.calls, []);
});

test('a key-free OFF callback removes the gallery card that carries the public id', () => {
    const page = liveSocketPage(['.live_1_' + pagePublicId], {});
    page.fire('socketLiveOFFCallback', { socket_id: pagePublicId, live_servers_id: 1 });
    assert.deepEqual(page.calls.find(call => call[0] === 'slideUp'), ['slideUp', ['.live_1_' + pagePublicId]]);
});

test('a restricted sibling ending keeps the base player online without listing the sibling', () => {
    const page = liveSocketPage(ownLivePage, {[pagePublicId]: 'pagekey'});
    page.fire('socketLiveOFFCallback', {socket_id: 'b'.repeat(64), clean_socket_id: pagePublicId,
        live_servers_id: 1, hasOtherStream: true, stats: {applications: []}});
    assert.ok(!page.calls.find(call => call[0] === 'offline')[1].split(', ').includes('.liveViewStatusClass_pagekey'));
    assert.equal(page.calls.some(call => call[0] === 'showImage'), false);
});

test('a restricted stream continuing on another server keeps its shared labels and cards', () => {
    const page = liveSocketPage(['.live_1_pagekey', '.live_pagekey'], {[pagePublicId]: 'pagekey'});
    page.fire('socketLiveOFFCallback', {socket_id: pagePublicId, clean_socket_id: pagePublicId,
        live_servers_id: 1, sameKeyElsewhere: true, stats: {applications: []}});
    assert.deepEqual(page.calls.find(call => call[0] === 'slideUp'), ['slideUp', ['.live_1_pagekey']]);
    assert.ok(!page.calls.find(call => call[0] === 'offline')[1].split(', ').includes('.liveViewStatusClass_pagekey'));
});

test('a restricted OFF uses the base key for an indexed postroll', () => {
    const baseId = 'c'.repeat(64);
    const page = liveSocketPage(['.liveViewStatusClass_channel-2_1'], {[pagePublicId]: 'channel-2', [baseId]: 'channel'});
    page.fire('socketLiveOFFCallback', {socket_id: pagePublicId, clean_socket_id: baseId, live_servers_id: 1, stats: {applications: []}});
    assert.deepEqual(page.calls.find(call => call[0] === 'showImage'), ['showImage', 'postrollPoster', 'channel']);
});

// Right menu with the real processLiveStats()/processViewerLiveStats() and a minimal card list.
function liveMenuPage() {
    const { c, advance, requests } = browser();
    const listeners = {}, cards = new Map(), notFound = [];
    const parts = selector => String(selector).split(',').map(part => part.trim());
    const matching = selector => parts(selector).flatMap(part => [...cards.keys()].filter(name =>
        part === '.' + name || part === '#' + name || (part === '.stats_app' && cards.get(name).stats_app)
        || (part === '.notificationLiveItemRemoveThis' && cards.get(name).marked)));
    c.$ = Object.assign(selector => {
        const names = typeof selector === 'string' ? matching(selector) : [];
        const element = {
            length: names.length,
            addClass(name) { if (name === 'notificationLiveItemRemoveThis') names.forEach(n => { cards.get(n).marked = true; }); return element; },
            removeClass(name) { if (name === 'notificationLiveItemRemoveThis') names.forEach(n => { if (cards.has(n)) cards.get(n).marked = false; }); return element; },
            remove() { names.forEach(n => cards.delete(n)); return element; },
            slideUp() { names.forEach(n => cards.delete(n)); return element; },
            slideDown() { return element; }, text() { return element; }, attr() { return ''; }
        };
        return element;
    }, {ajax: c.$.ajax});
    c.document.addEventListener = (name, fn) => { listeners[name] = fn; };
    c.document.getElementsByClassName = name => (cards.has(name) ? [cards.get(name)] : []);
    Object.assign(c, {
        my_users_id: 3, avideoSocketIsActive: () => true, isInLive: () => false, isArray: Array.isArray,
        availableLiveStreamIsLoading() {}, availableLiveStreamNotFound() { notFound.push(true); }, updateLiveTitlesFromServerStats() {},
        onlineLabelOnline() {}, onlineLabelOffline() {},
        // what processApplicationLive() does to the menu: add a missing card, keep the listed ones
        processApplicationLive(stats) {
            Object.values(stats.applications).forEach(app => {
                if (!cards.has(app.className)) cards.set(app.className, {stats_app: true, marked: false});
                c.$('#' + app.className).removeClass('notificationLiveItemRemoveThis');
            });
        }
    });
    const menu = fs.readFileSync(path.join(__dirname, '../../Live/view/menuRight.php'), 'utf8');
    vm.runInNewContext(menu.slice(menu.indexOf('var _processLiveStats_processingNow'), menu.indexOf('function updateLiveTitlesFromServerStats'))
        .replace(/<\?php[\s\S]*?\?>/g, '1000'), c);
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../Live/view/socket.js'), 'utf8'), c);
    const fire = (state, detail) => listeners['socketLive' + state + 'Callback']({detail});
    return { c, advance, requests, cards, notFound, fire };
}

const restrictedRow = {key: 'planned', socket_id: pagePublicId, live_servers_id: 1, className: 'LiveSchedule_12'};
const publicRow = {key: 'public', live_servers_id: 1, className: 'live_1_public'};

test('a shared snapshot keeps the restricted card the page already shows and updates public cards as before', () => {
    const { c, advance, requests, cards, notFound, fire } = liveMenuPage();
    c.processViewerLiveStats({applications: [restrictedRow, publicRow], countLiveStream: 2});
    advance(250);
    assert.deepEqual([...cards.keys()], ['LiveSchedule_12', 'live_1_public']);
    const stats = {applications: [{key: 'other', live_servers_id: 1, className: 'live_1_other'}], countLiveStream: 1};
    const detail = {key: 'other', live_servers_id: 1, stats};
    fire('ON', detail);
    advance(250);
    // the public card missing from the snapshot is removed (as before), the restricted card stays as rendered
    assert.deepEqual([...cards.keys()].sort(), ['LiveSchedule_12', 'live_1_other']);
    assert.equal(cards.get('LiveSchedule_12').marked, false);
    assert.deepEqual(stats, {applications: [{key: 'other', live_servers_id: 1, className: 'live_1_other'}], countLiveStream: 1});
    assert.equal(detail.stats, stats, 'the shared event detail is not modified');
    // an empty shared snapshot does not empty a menu that still shows a restricted card
    fire('OFF', {key: 'other', live_servers_id: 1, stats: {applications: [], countLiveStream: 0}});
    advance(600);
    assert.deepEqual([...cards.keys()], ['LiveSchedule_12']);
    assert.deepEqual(notFound, []);
    // key-free restricted notifications only update in-page elements: no menu request (reload updates the menu)
    fire('ON', {socket_id: pagePublicId, live_servers_id: 1, stats: {applications: [], countLiveStream: 0}});
    fire('OFF', {socket_id: pagePublicId, live_servers_id: 1, stats: {applications: [], countLiveStream: 0}});
    advance(2000);
    assert.equal(requests.length, 0);
    assert.deepEqual([...cards.keys()], ['LiveSchedule_12']);
});

test('without restricted rows the shared snapshot reaches the menu unchanged', () => {
    const { c, advance, cards, notFound, fire } = liveMenuPage();
    const seen = [];
    c.processViewerLiveStats({applications: [publicRow], countLiveStream: 1});
    advance(250);
    const original = c.processLiveStats;
    c.processLiveStats = stats => { seen.push(stats); return original(stats); };
    const stats = {applications: [], countLiveStream: 0};
    fire('ON', {key: 'other', live_servers_id: 1, stats});
    assert.equal(seen[0], stats);
    assert.deepEqual([...cards.keys()], []);
    assert.deepEqual(notFound, [true]);
});

test('a restricted card removed by the OFF of the live this page shows is not added back', () => {
    const { c, advance, cards, fire } = liveMenuPage();
    c.window.socketLivePublicKeys = {[pagePublicId]: 'planned'};
    const row = {...restrictedRow, className: 'live_1_planned'};
    c.processViewerLiveStats({applications: [row, publicRow], countLiveStream: 2});
    advance(250);
    fire('OFF', {socket_id: pagePublicId, live_servers_id: 1, stats: {applications: [publicRow], countLiveStream: 1}});
    advance(600);
    assert.deepEqual([...cards.keys()], ['live_1_public']);
});
