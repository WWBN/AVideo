const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

function browser() {
    const timers = new Map(), sockets = [], requests = [], statuses = [], events = [];
    let now = 1000000, sequence = 0;
    const noop = () => {};
    const jq = () => new Proxy({}, { get: () => () => jq() });
    jq.ajax = options => requests.push(options);
    const c = { console: { log: noop, error: noop, debug: noop }, document: { title: 'Chat', dispatchEvent: event => events.push(event) },
        window: {}, URL, $: jq, webSocketURL: 'https://test.invalid', webSocketToken: 'old-token',
        webSiteRootURL: 'https://test.invalid/', webSocketSelfURI: '/', webSocketVideos_id: 0, webSocketLiveKey: '',
        webSocketTypes: { MSG_BATCH: 'MSG_BATCH', MSG_TO_ALL: 'MSG_TO_ALL', TESTING: 'TESTING' },
        isOnline: () => true, isUserOnline: () => false, inIframe: () => false,
        addGetParam: url => url, isValidURL: () => true, CustomEvent: function (type, init) { this.type = type; this.detail = init?.detail; },
        Date: { now: () => now },
        setTimeout: (fn, delay) => { const id = ++sequence; timers.set(id, { fn, at: now + (delay || 0) }); return id; },
        clearTimeout: id => timers.delete(id),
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
    function ready() { c.socketConnect(); const s = sockets.at(-1); s.connected = true; s.listeners.connect(); s.listeners.yptReady(); return s; }
    return { c, timers, sockets, requests, statuses, events, advance, ready };
}

for (const protocol of ['wss', 'ws']) {
    test(`${protocol} keeps the full signed query on long URLs and reconnects`, () => {
        const { c, advance, requests } = browser();
        const globals = fs.readFileSync(path.join(__dirname, '../../../view/js/script.js'), 'utf8');
        vm.runInContext(globals.slice(globals.indexOf('function addGetParam('), globals.indexOf('function removeGetParam(')), c);
        // Use the bundled Socket.IO parser and capture the handshakes without opening a connection.
        const handshakes = [];
        const client = { setTimeout: () => 1, clearTimeout() {}, WebSocket: class {
            constructor(url) { handshakes.push(new URL(url)); }
            close() {}
        } };
        client.self = client;
        vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../../node_modules/socket.io-client/dist/socket.io.min.js'), 'utf8'), client);
        c.io = client.io;
        const endpoint = protocol + '://example.test:2053';
        const tokens = ['a'.repeat(7968), 'b'.repeat(7995) + '=', 'c'.repeat(8022) + '=='];
        c.startSocket();
        for (const [i, token] of tokens.entries()) {
            if (i) {
                const delay = c.socketConnectRetryTimeout;
                c.socketScheduleReconnect();
                advance(delay);
            }
            c.document.title = 'Live show ' + i + ' – 100% & café + music';
            const webSocketURL = endpoint + '?webSocketToken=' + token + '&isCommandLine=0';
            // getWebSocket.json.php issues the handshake URL and the message token separately.
            requests[i].success({ webSocketURL, webSocketToken: 'message-token-' + i });
            assert.equal(handshakes.length, i + 1);
            const handshake = handshakes[i];
            assert.equal(handshake.origin, endpoint);
            assert.equal(handshake.searchParams.get('webSocketToken').length, token.length);
            assert.equal(handshake.searchParams.get('webSocketToken'), token);
            assert.equal(handshake.searchParams.get('isCommandLine'), '0');
            assert.equal(handshake.searchParams.get('page_title'), encodeURIComponent(c.document.title));
        }
    });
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

test('the server batch is parsed and autoEvalCodeOnHTML is never evaluated, whoever sends it', () => {
    const { c, ready } = browser(); const s = ready(); const processed = []; let batches = 0;
    c.parseSocketResponse = () => { batches++; return c.realParseSocketResponse(); };
    c.processSocketJson = msg => processed.push(msg.n);
    s.listeners.message({ type: 'MSG_BATCH', messages: [{ n: 1 }, { n: 2 }], msg: { autoEvalCodeOnHTML: 'socketPwned = 1' } });
    s.listeners.message({ webSocketToken: 'relayed', n: 3, msg: { autoEvalCodeOnHTML: 'socketPwned = 1' } });
    assert.equal(batches, 1); assert.deepEqual(processed, [1, 2, 3]); assert.equal(c.socketPwned, undefined);
});

// GHSA-79j5-8373-p8pp: presence and viewer-count types are honored only when the socket server built the message.
// Server-built presence/statistics never carry a webSocketToken; a relayed client message always does.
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
    return { ...env, presence, labels, callbacks };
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

test('server-built presence and viewer-count messages still reach the plugin hooks and labels', () => {
    const { ready, presence, labels } = presenceBrowser(); const s = ready();
    // Node server batch.
    s.listeners.message({ type: 'MSG_BATCH', users_id_online: [], messages: [
        { id: 'a1', type: 'NEW_CONNECTION', users_id: 7, resourceId: 'a1', autoUpdateOnHTML: {} },
        { id: 'a1', type: 'NEW_DISCONNECTION', reason: 'transport close', users_id: 7 }
    ] });
    s.listeners.message({ type: 'ON_VIDEO_MSG', msg: {}, videos_id: 4, total: 3 });
    s.listeners.message({ type: 'ON_LIVE_MSG', msg: {}, is_live: true, live_key: { key: 'k', live_servers_id: 1 } });
    assert.deepEqual(presence.map(([kind]) => kind), ['connect', 'disconnect']);
    assert.deepEqual(labels, [['video', '.videoUsersOnline, .videoUsersOnline_4', 3], ['live-on', '#liveViewStatusID_k_1']]);
});

test('client messages using a presence type still dispatch allowlisted callbacks but wrapped messages are not unwrapped', () => {
    const { ready, presence, callbacks } = presenceBrowser(); const s = ready();
    // AVideo-Socket 64+ relays the marker instead of the sender's token; older servers relay the token.
    s.listeners.message({ webSocketToken: 'relayed', type: 'NEW_CONNECTION', callback: 'socketCDNStorageMoved', msg: 'marker' });
    s.listeners.message({ webSocketToken: 'client-token', type: 'NEW_CONNECTION', callback: 'socketCDNStorageMoved', msg: 'token' });
    s.listeners.message({ webSocketToken: 'relayed', type: 'UNDEFINED', msg: { type: 'NEW_CONNECTION', callback: 'socketCDNStorageMoved', msg: 'wrapped' } });
    assert.deepEqual(callbacks, ['marker', 'token']);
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

test('presence titles are escaped exactly once', async () => {
    const { c, appended } = userCardBrowser();
    const title = 'Rock &amp; Roll "Live" <img src=x onerror=1>';
    await c.updateSocketUserCard({ users_id: 1, resourceId: 'node-id', selfURI: '/video/1', page_title: title }, 'node-id', new Set(), 'a1');
    const html = appended.join('');
    assert.ok(html.includes(c.socketEscapeHtml(title)));
    assert.equal(html.includes('<img'), false);
    assert.match(html, /<strong>\(YOU\)<\/strong>/);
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

for (const [start, target, latest] of [[0, 10, 7], [11, 1, 4], [0, 10, 0]]) {
    test(`notification badge stops counting from ${start} toward ${target} when the total becomes ${latest}`, () => {
        const { c, advance } = notificationBrowser();
        const globals = fs.readFileSync(path.join(__dirname, '../../../view/js/script.js'), 'utf8');
        vm.runInContext(globals.slice(globals.indexOf('function countToOrRevesrse('), globals.indexOf('if (typeof showPleaseWaitTimeOut')), c);

        let text = String(start), total = target;
        const data = new Map(), jq = c.$;
        const badge = {
            text(value) { if (value === undefined) return text; text = String(value); },
            data(key, value) { if (value === undefined) return data.get(key); data.set(key, value); },
            addClass() {}, removeClass() {}, hide() {}, show() {}
        };
        c.$ = selector => {
            if (selector === '#topMenuUserNotifications > ul .list-group a') return { length: total };
            if (selector.includes('span.badge')) return badge;
            return jq(selector);
        };
        c.animateChilds = () => {};
        c.createFilterButtons = () => {};
        c.updateUserNotificationCount();
        advance(501);
        assert.equal(text, String(start < target ? start + 1 : start - 1));
        total = latest;
        c.updateUserNotificationCount();
        // After the debounce the old animation is at 7 or 4, with another step still queued.
        advance(500);
        assert.equal(text, String(latest));
        advance(5000);
        assert.equal(text, String(latest), 'the old animation must not overwrite the latest count');
    });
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

test('a disabled notification filter returns unchecked while other filters remain available', () => {
    const { c } = notificationBrowser();
    const jq = c.$, checked = new Map();
    let change;
    c.$ = selector => {
        if (selector === '.check-with-label') return { on(event, fn) { change = fn; } };
        if (typeof selector !== 'string') return selector;
        if (selector.startsWith('<input')) return {
            attr(name, value) {
                if (name === 'data-filter') checked.set(value, selector.includes(' checked'));
                return this;
            }
        };
        return jq(selector);
    };
    const icons = { video: [['n1', 'info', 'fa-video']], comment: [['n2', 'success', 'fa-comment']] };
    const bell = [['n3', 'warning', 'fa-bell']];
    c.getCountNotificationIcons = () => icons;
    function rebuild() {
        checked.clear();
        c.createFilterButtons();
    }
    icons.bell = bell;
    rebuild();
    change.call({ is: () => false, attr: () => 'bell' });
    delete icons.bell;
    rebuild();
    assert.equal(checked.size, 2);
    icons.bell = bell;
    rebuild();
    assert.equal(checked.get('bell'), false);
    assert.equal(checked.get('video'), true);
    change.call({ is: () => true, attr: () => 'bell' });
    delete icons.bell;
    rebuild();
    icons.bell = bell;
    rebuild();
    assert.equal(checked.get('bell'), true, 'explicitly re-enabling the filter also persists');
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

// jQuery.escapeSelector() for the names used here (they start with a letter)
const escapeSelector = value => String(value).replace(/[^\w\u0080-\uFFFF-]/g, '\\$&');

function liveSocketPage(elements, publicKeys, extra = {}) {
    const listeners = {}, calls = [];
    const $ = selector => {
        const matched = String(selector).split(',').map(part => part.trim()).filter(part => elements.includes(part));
        calls.push(['$', selector, matched.length]);
        return { length: matched.length, not() { return this; }, slideDown: () => calls.push(['slideDown', matched]),
            slideUp: () => calls.push(['slideUp', matched]), attr: () => '' };
    };
    $.escapeSelector = escapeSelector;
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
        let names = typeof selector === 'string' ? matching(selector) : [];
        const element = {
            length: names.length,
            addClass(name) { if (name === 'notificationLiveItemRemoveThis') names.forEach(n => { cards.get(n).marked = true; }); return element; },
            removeClass(name) { if (name === 'notificationLiveItemRemoveThis') names.forEach(n => { if (cards.has(n)) cards.get(n).marked = false; }); return element; },
            remove() { names.forEach(n => cards.delete(n)); return element; },
            slideUp() { names.forEach(n => cards.delete(n)); return element; },
            not(selector) {
                names = names.filter(n => selector !== '.userNotificationsFilteredOut' || !cards.get(n).filtered);
                return element;
            },
            slideDown() { names.forEach(n => { cards.get(n).hidden = false; }); return element; }, text() { return element; }, attr() { return ''; }
        };
        return element;
    }, {ajax: c.$.ajax, escapeSelector});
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
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../LiveLinks/view/socket.js'), 'utf8'), c);
    c.document.dispatchEvent = event => listeners[event.type]?.(event);
    const fire = (state, detail) => listeners['socketLive' + state + 'Callback']({detail});
    return { c, advance, requests, cards, notFound, fire };
}

const restrictedRow = {key: 'planned', socket_id: pagePublicId, live_servers_id: 1, className: 'LiveSchedule_12'};
const publicRow = {key: 'public', live_servers_id: 1, className: 'live_1_public'};

test('a repeated ON keeps a filtered notification hidden but still shows unfiltered live cards', () => {
    const { c, advance, cards, fire } = liveMenuPage();
    const stats = {applications: [publicRow], countLiveStream: 1};
    c.processViewerLiveStats(stats);
    const card = cards.get(publicRow.className);
    card.filtered = card.hidden = true;
    advance(250);
    fire('ON', {...publicRow, stats});
    assert.equal(card.hidden, true);
    card.filtered = false;
    advance(250);
    fire('ON', {...publicRow, stats});
    assert.equal(card.hidden, false);
});

test('a Live Link expiring in transit does not remove later entries in the same poll', () => {
    const { c, cards, requests } = liveMenuPage();
    const menu = fs.readFileSync(path.join(__dirname, '../../Live/view/menuRight.php'), 'utf8');
    vm.runInContext(menu.slice(menu.indexOf('async function processApplicationLive('), menu.indexOf('function availableLiveStreamIsLoading(')), c);
    const processed = [];
    Object.assign(c, {
        avideoSocketIsActive: () => false, _serverTime: 1700000001, empty: value => !value,
        amILive() {}, mouseEffect() {}, processApplication(app) { processed.push(app.className); }
    });
    const links = [5, 6].map(id => ({className: 'liveLink_' + id, type: 'LiveLink',
        html: '<div id="videoList_liveLink_' + id + '"></div>', expires: id === 5 ? 1700000000 : 1700000060}));
    for (const link of links) cards.set(link.className, {stats_app: true, marked: false});
    c.getStatsMenu(true);
    requests[0].success({applications: links, countLiveStream: 2});
    requests[0].complete();
    assert.deepEqual([...cards.keys()], ['liveLink_6']);
    assert.deepEqual(processed, ['liveLink_6']);
});

test('a poll removing the last live card refreshes notifications without a socket', () => {
    const { c, cards, requests } = liveMenuPage();
    c.avideoSocketIsActive = () => false;
    cards.set('liveLink_5', {stats_app: true, marked: false});
    const counts = [];
    c.updateUserNotificationCount = () => counts.push(cards.size);
    c.getStatsMenu(true);
    requests[0].success({applications: [], countLiveStream: 0});
    requests[0].complete();
    assert.equal(cards.size, 0);
    assert.deepEqual(counts, [0], 'recount after removing the stale card');
});

test('a fresh snapshot can restore a Live Link even during the old card animation', () => {
    const { c, advance, cards, fire } = liveMenuPage();
    const stats = {applications: [{className: 'liveLink_5'}], countLiveStream: 1};
    c.processViewerLiveStats(stats);
    advance(250);
    const select = c.$;
    c.$ = Object.assign(selector => {
        const elements = select(selector);
        // jQuery keeps the old node (and its id) in the DOM until slideUp completes.
        if (selector === '.liveLink_5') {
            elements.slideUp = () => c.setTimeout(() => elements.remove(), 200);
        }
        return elements;
    }, {escapeSelector});
    c.processSocketJson({type: 'MSG_TO_ALL', callback: 'socketRemoveLiveLinks', msg: {liveLinks_id: 5}});
    advance(100);
    fire('ON', {key: 'new', live_servers_id: 1, stats});
    advance(600);
    assert.ok(cards.has('liveLink_5'));
});

test('an older poll and delayed OFF cannot clear a reactivated Live Link', () => {
    const { c, advance, cards, fire, requests } = liveMenuPage();
    c.avideoSocketIsActive = () => false;
    c.getStatsMenu(false);
    c.avideoSocketIsActive = () => true;
    const stats = {applications: [{className: 'liveLink_5'}], countLiveStream: 1};
    c.processViewerLiveStats(stats);
    advance(250);
    fire('OFF', {key: 'ended', live_servers_id: 1, stats});
    c.processSocketJson({type: 'MSG_TO_ALL', callback: 'socketRemoveLiveLinks', msg: {liveLinks_id: 5}});
    advance(250);
    fire('ON', {key: 'new', live_servers_id: 1, stats});
    assert.ok(cards.has('liveLink_5'));
    advance(500);
    assert.ok(cards.has('liveLink_5'), 'after the delayed OFF');
    requests[0].success(stats);
    requests[0].complete();
    assert.ok(cards.has('liveLink_5'), 'after the older poll');
    assert.equal(c.pendingLiveStats.size, 0);
});

test('a menu poll in flight when the socket connects cannot restore a removed Live Link', () => {
    const { c, advance, requests, cards } = liveMenuPage();
    const link = {className: 'liveLink_5', liveLinks_id: '5'};
    const other = {className: 'liveLink_55', liveLinks_id: '55'};
    c.avideoSocketIsActive = () => false;
    c.getStatsMenu(true);
    c.processViewerLiveStats({applications: [link, other], countLiveStream: 2});
    advance(250);
    c.avideoSocketIsActive = () => true;
    c.processSocketJson({type: 'MSG_TO_ALL', callback: 'socketRemoveLiveLinks', msg: {liveLinks_id: 5}});
    advance(600);
    assert.deepEqual([...cards.keys()], ['liveLink_55']);
    requests[0].success({applications: {1: link, 3: other, 4: publicRow}, countLiveStream: 3});
    requests[0].complete();
    assert.equal(c.pendingLiveStats.size, 0);
    assert.deepEqual([...cards.keys()], ['liveLink_55', 'live_1_public']);
    assert.equal(c.lastProcessLiveStats.countLiveStream, 2);
    advance(250);
    c.avideoSocketIsActive = () => false;
    c.getStatsMenu(false);
    requests[1].success({applications: [link], countLiveStream: 1});
    requests[1].complete();
    assert.deepEqual([...cards.keys()], ['liveLink_5'], 'a fresh poll may show a reactivated link');
    c.getStatsMenu(false);
    requests[2].complete(); // failed poll, no success callback
    assert.equal(c.pendingLiveStats.size, 0);
});

test('responsive row dividers left after Live Link removal do not keep empty sections open', async () => {
    const { c } = browser();
    const menu = fs.readFileSync(path.join(__dirname, '../../Live/view/menuRight.php'), 'utf8');
    const start = menu.indexOf('async function hideExtraVideosIfEmpty(');
    vm.runInNewContext(menu.slice(start, menu.indexOf('$(document).ready', start)), c);
    const sections = ['#liveVideos', '#liveScheduleVideos', '#rebroadcastVideos'];
    const hidden = [];
    // insertClearfix adds a visible-sm-block div after two cards. At tablet width it has a layout box.
    const divider = {className: 'clearfix visible-sm-block'};
    const card = {className: 'liveVideo liveLink_55'};
    const children = [divider, card];
    c.$ = target => ({
        each(fn) { fn.call(target); },
        children(selector) {
            assert.ok(['div', 'div:not(.clearfix)'].includes(selector));
            const matches = children.filter(child => selector === 'div' || !child.className.split(' ').includes('clearfix'));
            return {each(fn) { matches.some(child => fn.call(child) === false); }};
        },
        is(selector) { return selector === ':visible'; },
        slideUp() { hidden.push(target); }
    });
    await c.hideExtraVideosIfEmpty();
    assert.deepEqual(hidden, [], 'a remaining card keeps the section visible');
    children.pop();
    await c.hideExtraVideosIfEmpty();
    assert.deepEqual(hidden.sort(), sections.sort());
});

test('an earlier OFF snapshot in the same batch cannot restore a removed Live Link', () => {
    const { c, advance, cards, fire } = liveMenuPage();
    const link = {className: 'liveLink_5', liveLinks_id: '5'};
    const other = {className: 'liveLink_55', liveLinks_id: '55'};
    const stats = {applications: {1: link, 3: other}, countLiveStream: 2};
    c.processViewerLiveStats(stats);
    advance(250);
    fire('OFF', {key: 'ended', live_servers_id: 1, stats});
    c.processSocketJson({type: 'MSG_TO_ALL', callback: 'socketRemoveLiveLinks', msg: '{"liveLinks_id":5}'});
    assert.deepEqual([...cards.keys()], ['liveLink_55']);
    advance(800);
    assert.deepEqual([...cards.keys()], ['liveLink_55']);
    assert.equal(c.lastProcessLiveStats.countLiveStream, 1);
    assert.equal(stats.countLiveStream, 2);
    fire('ON', {key: 'new', live_servers_id: 1, stats});
    assert.ok(cards.has('liveLink_5'), 'a subsequent snapshot can list a reactivated link');
});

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

test('unrelated broadcasts keep viewer-only cards until their own OFF or removal', () => {
    const { c, advance, cards, fire } = liveMenuPage();
    const own = {key: 'own', live_servers_id: 1, className: 'live_1_own', isPrivate: true};
    const link = {className: 'liveLink_5', liveLinks_id: 5, loggedOnly: true};
    const publicLink = {className: 'liveLink_7', liveLinks_id: '7', loggedOnly: false};
    c.processViewerLiveStats({applications: [own, link, publicLink, publicRow], countLiveStream: 4});
    advance(250);
    const stats = {applications: [], countLiveStream: 0};
    fire('ON', {key: 'other', live_servers_id: 1, stats});
    advance(250);
    assert.deepEqual([...cards.keys()], [own.className, link.className, publicLink.className]);
    assert.equal(c.lastProcessLiveStats.countLiveStream, 3);
    assert.deepEqual(stats, {applications: [], countLiveStream: 0});
    fire('OFF', {...own, cleanKey: own.key, stats});
    advance(600);
    assert.deepEqual([...cards.keys()], [link.className, publicLink.className]);
    c.processSocketJson({type: 'MSG_TO_ALL', callback: 'socketRemoveLiveLinks', msg: {liveLinks_id: 5}});
    c.processSocketJson({type: 'MSG_TO_ALL', callback: 'socketRemoveLiveLinks', msg: {liveLinks_id: 7}});
    fire('ON', {key: 'other', live_servers_id: 1, stats});
    advance(250);
    assert.equal(cards.size, 0);
});

test('a viewer poll updates local cards before the socket reconnects', () => {
    const { c, advance, cards, fire, requests } = liveMenuPage();
    c.processViewerLiveStats({applications: [restrictedRow, publicRow], countLiveStream: 2});
    advance(250);
    c.avideoSocketIsActive = () => false;
    c.getStatsMenu(false);
    // The poll does not include the page-load socket_id on group-restricted rows.
    const group = {...restrictedRow};
    delete group.socket_id;
    const link = {className: 'liveLink_6', liveLinks_id: 6, loggedOnly: true};
    const own = {key: 'own', live_servers_id: 1, className: 'live_1_own', isPrivate: true};
    requests[0].success({applications: [group, link, own, publicRow], countLiveStream: 4});
    requests[0].complete();
    advance(250);
    c.avideoSocketIsActive = () => true;
    fire('ON', {key: 'other', live_servers_id: 1, stats: {applications: [], countLiveStream: 0}});
    assert.deepEqual([...cards.keys()], [group.className, link.className, own.className]);
});

test('a fast viewer poll renders new local cards before the socket reconnects', () => {
    const { c, advance, cards, fire, requests } = liveMenuPage();
    const link = {className: 'liveLink_6', liveLinks_id: 6, loggedOnly: true};
    const own = {key: 'own', className: 'live_1_own', isPrivate: true, groupRestricted: false};
    // On page load the poll can finish inside the initial menu render's 200 ms throttle.
    c.avideoSocketIsActive = () => false;
    c.getStatsMenu(true);
    c.processViewerLiveStats({applications: [publicRow], countLiveStream: 1});
    advance(50);
    requests[0].success({applications: [link, own, publicRow], countLiveStream: 3});
    requests[0].complete();
    c.avideoSocketIsActive = () => true;
    advance(250);
    fire('ON', {key: 'other', live_servers_id: 1, stats: {applications: [], countLiveStream: 0}});
    advance(250);
    assert.deepEqual([...cards.keys()], [link.className, own.className]);
    assert.equal(c.lastProcessLiveStats.countLiveStream, 2);
});

test('group cards first seen by a poll survive reconnect only while restricted', () => {
    const { c, advance, cards, fire, requests } = liveMenuPage();
    const group = {key: 'new', className: 'live_1_new', groupRestricted: true};
    const protectedGroup = {className: 'live_1_locked', isPasswordProtected: true, groupRestricted: true};
    const poll = (applications) => {
        c.avideoSocketIsActive = () => false;
        c.getStatsMenu(false);
        const request = requests.shift();
        request.success({applications, countLiveStream: applications.length});
        request.complete();
        advance(250);
        c.avideoSocketIsActive = () => true;
        fire('ON', {key: 'other', live_servers_id: 1, stats: {applications: [], countLiveStream: 0}});
        advance(250);
    };
    c.processViewerLiveStats({applications: [publicRow], countLiveStream: 1});
    advance(250);
    poll([group, protectedGroup, publicRow]);
    assert.deepEqual([...cards.keys()], [group.className, protectedGroup.className]);
    poll([{...group, groupRestricted: false}, {...protectedGroup, groupRestricted: false}]);
    assert.equal(cards.size, 0);
});

test('a password-protected group card survives a poll that omits its key', () => {
    const { c, advance, cards, fire, requests } = liveMenuPage();
    const row = {className: 'live_1_planned', isPasswordProtected: true, live_servers_id: 1};
    c.processViewerLiveStats({applications: [{...row, key: 'planned', socket_id: pagePublicId}], countLiveStream: 1});
    advance(250);
    c.avideoSocketIsActive = () => false;
    c.getStatsMenu(false);
    requests[0].success({applications: [row], countLiveStream: 1});
    requests[0].complete();
    advance(250);
    c.avideoSocketIsActive = () => true;
    fire('ON', {key: 'other', live_servers_id: 1, stats: {applications: [], countLiveStream: 0}});
    assert.deepEqual([...cards.keys()], [row.className]);
    assert.equal(c.lastProcessLiveStats.applications[0].key, undefined);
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

test('the live menu puts the exact Live Link class on the notification wrapper', () => {
    const { c } = notificationBrowser();
    const menu = fs.readFileSync(path.join(__dirname, '../../Live/view/menuRight.php'), 'utf8');
    const start = menu.indexOf('function processUserNotificationFromApplication(');
    vm.runInContext(menu.slice(start, menu.indexOf('<?php', start)), c);
    let html;
    c.addTemplateFromArray = fields => { html = c.getTemplateFromArray(fields); };
    for (const id of [5, 55]) {
        c.processUserNotificationFromApplication({className: 'liveLink_' + id, type: 'LiveLink', title: 'Live'});
        const classes = html.match(/^<div class="([^"]+)"/)[1].split(/\s+/);
        assert.equal(classes.includes('liveLink_5'), id === 5);
        assert.ok(classes.includes('liveLink_' + id));
    }
});

test('the live menu keeps a stream name inside the notification attributes', () => {
    const { c } = notificationBrowser();
    const menu = fs.readFileSync(path.join(__dirname, '../../Live/view/menuRight.php'), 'utf8');
    const start = menu.indexOf('function processUserNotificationFromApplication(');
    vm.runInContext(menu.slice(start, menu.indexOf('<?php', start)), c);
    let html;
    c.addTemplateFromArray = fields => { html = c.getTemplateFromArray(fields); };
    const encoded = 'live_1_key-x&quot;&gt;&lt;u&gt;&#39;y';
    // raw from the page or a poll, and already encoded by sanitizeSocketLiveCards()
    for (const [className, expected] of [['live_1_key-2', 'live_1_key-2'], ['live_1_key-x"><u>\'y', encoded], [encoded, encoded]]) {
        c.processUserNotificationFromApplication({className, type: 'live', title: 'Live'});
        const wrapper = html.match(/^<div class="([^"]*)" id="([^"]*)">/);
        assert.ok(wrapper[1].includes(expected + ' live_app stats_app'));
        assert.equal(wrapper[2], expected);
    }
});

test('live notifications match the decoded DOM id on both polls and socket updates', () => {
    const { c } = notificationBrowser();
    const menu = fs.readFileSync(path.join(__dirname, '../../Live/view/menuRight.php'), 'utf8');
    const start = menu.indexOf('function processUserNotificationFromApplication(');
    vm.runInContext(menu.slice(start, menu.indexOf('<?php', start)), c);
    const id = "live_1_key-Ann's Cam.1";
    const existing = { marked: true };
    c.document.getElementById = value => value === id ? existing : null;
    let added = 0;
    c.$ = target => ({
        length: target === existing ? 1 : 0,
        removeClass(name) { if (target === existing && name === 'notificationLiveItemRemoveThis') existing.marked = false; },
        append() { added++; }
    });
    c.updateUserNotificationCount = () => {};
    for (const className of [id, c.socketEscapeHtml(id)]) {
        existing.marked = true;
        c.processUserNotificationFromApplication({className, type: 'live', title: 'Live'});
        assert.equal(added, 0, 'an existing notification must not be added again');
        assert.equal(existing.marked, false);
    }
});

test('published stream selectors keep punctuation literal and spaces on the same card', () => {
    const key = "abc-Ann's Cam.1";
    const classSelector = ".live_1_abc-Ann\\'s.Cam\\.1";
    const page = liveSocketPage([classSelector, ".liveViewStatusClass_abc-Ann\\'s.Cam\\.1_1"], {});
    const message = {key, cleanKey: 'abc', live_servers_id: 1};
    page.fire('socketLiveONCallback', message);
    page.fire('socketLiveOFFCallback', message);
    for (const action of ['slideDown', 'slideUp']) {
        assert.deepEqual(page.calls.find(call => call[0] === action)[1], [classSelector]);
    }
    for (const action of ['online', 'offline']) {
        assert.ok(page.calls.find(call => call[0] === action)[1].includes(".liveViewStatusClass_abc-Ann\\'s.Cam\\.1_1"));
    }
    assert.ok(page.calls.some(call => call[0] === 'play'));
    assert.equal(message.key, key);
});

test('the live menu uses a stream name only as a literal class or id in its selectors', () => {
    const { c } = notificationBrowser();
    c.document.addEventListener = () => {};
    vm.runInContext(fs.readFileSync(path.join(__dirname, '../../Live/view/socket.js'), 'utf8'), c);
    const menu = fs.readFileSync(path.join(__dirname, '../../Live/view/menuRight.php'), 'utf8');
    vm.runInContext(menu.slice(menu.indexOf('async function processApplicationLive('), menu.indexOf('function insertClearfix('))
        .replace(/<\?php[\s\S]*?\?>/g, ''), c);
    let selectors = [];
    c.$ = Object.assign(value => {
        const isCard = String(value).startsWith('<');
        if (!isCard) selectors.push(value);
        const id = isCard && value.match(/id="([^"]*)"/)[1];
        return new Proxy({}, { get: (_, name) => name === 'length' ? 0 : name === 'attr' ? () => id : () => c.$('#chained') });
    }, {escapeSelector});
    Object.assign(c, {_serverTime: 1, onlineLabelOnline: selector => selectors.push(selector), amILive() {}, mouseEffect() {},
        insertClearfix() {}, animateChilds() {}, avideoSocket() {}, processUserNotificationFromApplication() {}});
    const run = (key, className = 'live_1_' + key) => {
        selectors = [];
        const html = '<div id="videoList_live_1_' + key + '"></div>';
        c.processApplicationLive({applications: [{key, live_cleanKey: 'abc', className, type: 'Live', html, htmlExtra: html,
            htmlExtraVideoPage: html, htmlExtraVideoListItem: html, users: {online: 1, views: 2, transmition_key: key, live_servers_id: 1}}]});
        return selectors;
    };
    const plain = run('abc-2');
    for (const selector of ['.live_abc-2', '#live_1_abc-2', '#videoList_live_1_abc-2', '#videoList_live_1_abc-2_notification',
        '.liveViewStatusClass_abc-2', '.views_on_total_on_live_abc-2_1']) {
        assert.ok(plain.includes(selector), selector);
    }
    const literal = run('abc-x,main');
    assert.equal(literal.length, plain.length, 'every step still runs');
    for (const selector of literal) {
        assert.ok(!selector.replace(/\\./g, '').includes(','), selector);
    }
    const named = run("abc-Ann's Cam.1", 'live_1_abc-Ann&#39;s Cam.1');
    assert.ok(named.includes(".live_abc-Ann\\'s.Cam\\.1"));
    assert.ok(named.includes("#live_1_abc-Ann\\'s\\ Cam\\.1"), 'the encoded class of a socket message finds the decoded id');
    assert.ok(named.includes("#videoList_live_1_abc-Ann\\'s\\ Cam\\.1"));
    // Only ASCII spaces separate classes in HTML
    assert.ok(run('abc-Main\u3000cam\u00a0').includes('.live_abc-Main\u3000cam\u00a0'));
});

test('the active restream list displays literal stream names without reinterpreting template fields', () => {
    const { c } = browser();
    const read = file => fs.readFileSync(path.join(__dirname, '../../Live/view/', file), 'utf8');
    const globals = fs.readFileSync(path.join(__dirname, '../../../view/js/script.js'), 'utf8');
    vm.runInContext(globals.match(/function arrayToTemplate\([\s\S]*?\r?\n\}/)[0], c);
    const page = read('Live_restreams/activeLives.php');
    vm.runInContext(page.slice(page.indexOf('function activeLivesToTable('), page.indexOf('function loadIfRestreamIsActive('))
        .replace(/<\?php[\s\S]*?\?>/g, '"No live streams"'), c);
    c.activeLiveTemplate = read('getActiveLives.template.html');
    c.activeLiveRestreamTemplate = read('getActiveLivesRestreams.template.html');
    c.activeLivesLabels = {};
    c.empty = value => !value;
    const rendered = [];
    c.$ = html => {
        const node = c.document.createElement('div');
        return {
            empty() {}, toggleClass() { return this; },
            text(value) { node.textContent = value; return this; }, html() { return node.innerHTML; },
            append(row) { rendered.push(typeof row === 'string' ? row : row.markup); },
            markup: html,
            find(selector) {
                assert.equal(selector, '.restream-key');
                return {text: value => {
                    node.textContent = value;
                    this.markup = html.replace(/(<dd class="restream-key">).*?(<\/dd>)/, (_, start, end) => start + node.innerHTML + end);
                }};
            }
        };
    };
    const keys = ['abc-2', 'abc-Cam <B>', 'abc-$$', 'abc-{total_viewers}'];
    const rows = keys.map(key => ({id: 1, key, total_viewers: 5, restream: []}));
    c.activeLivesToTable(rows);
    assert.deepEqual(rendered.map(html => html.match(/<dd class="restream-key">(.*?)<\/dd>/)[1]),
        ['abc-2', 'abc-Cam &lt;B&gt;', 'abc-$$', 'abc-{total_viewers}']);
    assert.deepEqual(rows.map(row => row.key), keys);
});

test('a removed or deactivated Live Link removes only its own cards and invalid ids are ignored', () => {
    const { c } = browser();
    const listeners = {}, timers = [], selectors = [], texts = [], calls = [];
    // live menu card, gallery card and notification of link 5, plus cards that must stay
    let cards = ['liveLink_5', 'liveLink_5', 'liveLink_5', 'liveLink_55', 'liveLink_1', 'live_1_key'].map((name, i) => ({ name, menu: i === 0 || i === 3 }));
    c.document.addEventListener = (name, fn) => { listeners[name] = fn; };
    let received;
    c.document.dispatchEvent = event => { received = event.detail; listeners[event.type]?.(event); };
    c.setTimeout = fn => timers.push(fn);
    c.hideExtraVideosIfEmpty = () => calls.push('sections');
    c.updateUserNotificationCount = () => calls.push('notifications');
    c.availableLiveStreamNotFound = () => calls.push('menuEmpty');
    c.$ = target => {
        selectors.push(target);
        if (target === '#availableLiveStream > div') return { length: cards.filter(card => card.menu).length };
        if (target === '.onlineApplications') return { text: value => texts.push(value) };
        const found = cards.filter(card => '.' + card.name === target);
        return { length: found.length, remove: () => { cards = cards.filter(card => !found.includes(card)); } };
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../LiveLinks/view/socket.js'), 'utf8'), c);
    const send = msg => c.processSocketJson({ type: 'MSG_TO_ALL', callback: 'socketRemoveLiveLinks', msg });

    for (const id of [0, -5, 5.5, '5', '5, .liveLink_1', [5], { a: 5 }, true, null, undefined, 1e300]) {
        send({ liveLinks_id: id });
        listeners.socketRemoveLiveLinks({ detail: { liveLinks_id: id } });
    }
    for (const msg of [null, 'text', 5, [], '<b>5</b>']) send(msg);
    listeners.socketRemoveLiveLinks({ detail: null });
    assert.deepEqual(selectors, []);

    // a link this page does not show
    send(JSON.stringify({ liveLinks_id: 99 }));
    assert.equal(cards.length, 6);
    assert.equal(timers.length, 0);

    // as PHP sends it: msg is a JSON string
    send(JSON.stringify({ liveLinks_id: 5 }));
    assert.deepEqual(cards.map(card => card.name), ['liveLink_55', 'liveLink_1', 'live_1_key']);
    assert.deepEqual(texts, [1]);
    timers.splice(0).forEach(fn => fn());
    assert.deepEqual(calls, ['notifications', 'sections']);

    send({ liveLinks_id: 55, html: '<img src=x>', stats: { applications: [] } });
    assert.deepEqual({ ...received }, { liveLinks_id: 55 }, 'listeners get only the id');
    assert.deepEqual(cards.map(card => card.name), ['liveLink_1', 'live_1_key']);
    timers.splice(0).forEach(fn => fn());
    assert.deepEqual(texts, [1, 0]);
    assert.ok(calls.includes('menuEmpty'));

    assert.deepEqual({ ...c.sanitizeSocketRemoveLiveLinks({ liveLinks_id: 5, html: '<b></b>', stats: {} }) }, { liveLinks_id: 5 });
});
