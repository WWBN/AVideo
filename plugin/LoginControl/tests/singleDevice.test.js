const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, file), 'utf8');

/** The real socket dispatcher (YPTSocket/script.js) with the hook printed as plugin/YPTSocket/footer.php does. */
function browser(users_id = 7) {
    const requests = [], timers = [], removed = [], alerts = [], errors = [], logoffs = [];
    let reloads = 0;
    const chain = () => new Proxy({}, { get: () => () => chain() });
    const $ = selector => selector === 'video, iframe, audio' ? { remove: () => removed.push(selector) } : chain();
    $.fn = { modal() {} };
    $.ajax = options => requests.push(options);
    const c = {
        console: { log: () => {}, error: () => {} }, window: {}, document: { dispatchEvent: () => {} }, $,
        CustomEvent: function () {}, webSiteRootURL: 'https://test.invalid/', location: { reload: () => reloads++ },
        webSocketTypes: { MSG_BATCH: 'MSG_BATCH', NEW_CONNECTION: 'NEW_CONNECTION', NEW_DISCONNECTION: 'NEW_DISCONNECTION',
            ON_VIDEO_MSG: 'ON_VIDEO_MSG', ON_LIVE_MSG: 'ON_LIVE_MSG' },
        swal() {}, modal: { showPleaseWait: () => {} }, avideoAlertError: msg => alerts.push(msg), hookError: e => errors.push(e.message),
        avideoLogoff: redirect => logoffs.push(redirect),
        setTimeout: (fn, delay) => timers.push({ fn, delay }), clearTimeout: () => {}
    };
    vm.createContext(c);
    vm.runInContext(read('../../YPTSocket/script.js'), c);
    vm.runInContext(`function onUserSocketConnect(response) { try { var loginControlUsersId = ${users_id};\n`
        + read('../onUserSocketConnect.js') + '\nafterHooks = (this.afterHooks || 0) + 1; } catch (e) { hookError(e); } }', c);
    timers.length = 0;
    const runTimers = () => timers.splice(0).forEach(timer => timer.fn());
    return { c, requests, timers, removed, alerts, errors, logoffs, runTimers, reloads: () => reloads };
}

// AVideo-Socket MessageHandler.js finishConnection() + addMetadataToMessage(): no msg and no device id.
const nodeConnection = users_id => ({ id: 'a1', type: 'NEW_CONNECTION', users_id, videos_id: 0, live_key: '',
    isAdmin: false, resourceId: 'a1', autoUpdateOnHTML: { socket_resourceId: 'a1' } });
const oldConnection = users_id => ({ type: 'NEW_CONNECTION', msg: { users_id, yptDeviceId: 'other-device' }, resourceId: 3 });
const denied = { error: false, isAllowedDevice: false, msg: 'Signed in on another device' };

for (const [name, message] of [['Node server', nodeConnection(7)], ['older server', oldConnection('7')]]) {
    test(`${name}: a connection of the same user asks the server and signs out when it refuses this device`, () => {
        const b = browser();
        b.c.processSocketJson(message);
        assert.deepEqual(b.errors, []);
        assert.equal(b.c.afterHooks, 1, 'hooks printed after LoginControl still run');
        b.runTimers();
        assert.equal(b.requests.length, 1);
        assert.equal(b.requests[0].url, 'https://test.invalid/plugin/LoginControl/checkDevice.json.php');
        assert.equal(b.requests[0].data, undefined, 'nothing from the socket message is sent');
        assert.deepEqual(b.removed, []);

        b.requests[0].success(denied);
        assert.deepEqual(b.alerts, [denied.msg]);
        b.runTimers();
        assert.deepEqual(b.logoffs, []);
        assert.equal(b.requests[1].url, b.requests[0].url);
        b.requests[1].success(denied);
        assert.equal(b.removed.length, 1);
        assert.deepEqual(b.logoffs, [true], 'navigate through the standard logoff flow');
        assert.equal(b.reloads(), 0);
    });
}

test('the session is kept unless the server answers that this device is not allowed', () => {
    for (const answer of [{ error: false, isAllowedDevice: true, msg: '' }, { error: true, msg: 'Login required', forbiddenPage: true },
        { error: false }, {}, null]) {
        const b = browser();
        b.c.processSocketJson(nodeConnection(7));
        b.runTimers();
        b.requests[0].success(answer);
        b.runTimers();
        assert.equal(b.requests.length, 1, JSON.stringify(answer));
        assert.deepEqual([b.removed, b.alerts, b.logoffs], [[], [], []]);
    }
});

test('connections of other users and visitors do not ask the server', () => {
    const b = browser();
    for (const id of [8, 0, 77, undefined]) {
        b.c.processSocketJson(nodeConnection(id));
        b.c.processSocketJson(oldConnection(id));
    }
    b.c.processSocketJson({ type: 'NEW_CONNECTION', msg: 'text' });
    assert.deepEqual([b.timers.length, b.requests.length, b.errors.length], [0, 0, 0]);
});

test('a message relayed from another client never reaches the check (GHSA-79j5-8373-p8pp)', () => {
    const b = browser();
    for (const webSocketToken of ['relayed', 'client-token']) {
        b.c.processSocketJson({ ...nodeConnection(7), webSocketToken });
        b.c.processSocketJson({ ...oldConnection(7), webSocketToken });
        b.c.processSocketJson({ type: 'UNDEFINED', webSocketToken, msg: nodeConnection(7) });
    }
    assert.deepEqual([b.timers.length, b.requests.length], [0, 0]);
});

test('several connections together ask once, and a later one asks again', () => {
    const b = browser();
    for (let i = 0; i < 5; i++) b.c.processSocketJson(nodeConnection(7));
    b.runTimers();
    assert.equal(b.requests.length, 1);
    b.c.processSocketJson(nodeConnection(7));
    b.runTimers();
    assert.equal(b.requests.length, 2);
    // Two answers in flight sign out once.
    b.requests[0].success(denied);
    b.requests[1].success(denied);
    b.runTimers();
    b.requests[2].success(denied);
    assert.deepEqual(b.logoffs, [true]);
    assert.equal(b.alerts.length, 1);
});

test('a failed logoff cannot reload the same signed-in page and schedule another logoff', () => {
    const b = browser();
    b.c.processSocketJson(nodeConnection(7));
    b.runTimers();
    b.requests[0].success(denied);
    b.runTimers();
    b.requests[1].success(denied);
    const logoff = b.requests.find(request => request.url.endsWith('/logoff'));
    if (logoff) logoff.complete({ status: 503 }, 'error');
    assert.equal(b.reloads(), 0);
    assert.deepEqual(b.logoffs, [true]);
});

test('a late refusal cannot overrule a newer check that allowed this browser', () => {
    const b = browser();
    b.c.processSocketJson(nodeConnection(7));
    b.runTimers();
    b.c.processSocketJson(nodeConnection(7));
    b.runTimers();
    b.requests[1].success({ error: false, isAllowedDevice: true, msg: '' });
    b.requests[0].success(denied);
    b.runTimers();
    assert.deepEqual([b.removed, b.alerts, b.logoffs], [[], [], []]);
});

test('a paused tab does not sign out a fresh session or stop playback if the final check fails', () => {
    for (const answer of [{ error: false, isAllowedDevice: true }, { error: true, isAllowedDevice: false }, null, 'offline']) {
        const b = browser();
        b.c.processSocketJson(nodeConnection(7));
        b.runTimers();
        b.requests[0].success(denied);
        // Another tab can sign back in with a shared cookie while this tab's timer is suspended.
        b.runTimers();
        assert.deepEqual(b.logoffs, []);
        const last = b.requests[1];
        if (answer === 'offline') last.error();
        else last.success(answer);
        assert.deepEqual([b.removed, b.logoffs, b.reloads()], [[], [], 0]);
        b.c.processSocketJson(nodeConnection(7));
        b.runTimers();
        assert.equal(b.requests.length, 3, 'future connections still get checked');
    }
});

test('connections during the sign-out notice share one final device check', () => {
    const b = browser();
    b.c.processSocketJson(nodeConnection(7));
    b.runTimers();
    b.requests[0].success(denied);
    b.c.processSocketJson(nodeConnection(7));
    b.runTimers();
    assert.equal(b.requests.length, 2);
    b.requests[1].success(denied);
    assert.deepEqual(b.logoffs, [true]);
});

const ended = { status: 403, responseJSON: { error: true, msg: 'Login required', forbiddenPage: true } };

for (const phase of ['first', 'final']) {
    test(`a tab that learns its session ended on the ${phase} check stops playing, other errors do nothing`, () => {
        const unrelated = { status: 403, responseJSON: { error: true, msg: 'Invalid Request', forbiddenPage: true } };
        for (const answer of [ended, unrelated, { status: 429, responseJSON: { error: true } }, { status: 0 }]) {
            const b = browser();
            b.c.processSocketJson(nodeConnection(7));
            b.runTimers();
            if (phase === 'final') {
                b.requests[0].success(denied);
                b.runTimers();
            }
            b.requests.at(-1).error?.(answer);
            assert.deepEqual([b.removed.length, b.reloads()], answer === ended ? [1, 1] : [0, 0]);
            assert.deepEqual(b.logoffs, [], 'a new sign-in in this browser is never ended here');
        }
    });
}

test('a late login-required response cannot interrupt a newer allowed session', () => {
    const b = browser();
    b.c.processSocketJson(nodeConnection(7));
    b.runTimers();
    b.c.processSocketJson(nodeConnection(7));
    b.runTimers();
    b.requests[1].success({ error: false, isAllowedDevice: true });
    b.requests[0].error?.(ended);
    assert.deepEqual([b.removed.length, b.reloads(), b.logoffs.length], [0, 0, 0]);
});

test('a page without the dialog libraries (Live videoEmbededV2.php) still signs out', () => {
    const live = read('../../Live/view/videoEmbededV2.php');
    assert.match(live, /AVideoPlugin::getFooterCode\(\)/, 'the page prints the hook');
    assert.doesNotMatch(live, /sweetalert|bootstrap[\w.]*\.js/, 'swal() and $.fn.modal() do not exist there');
    const b = browser();
    delete b.c.swal;
    delete b.c.$.fn.modal;
    const $ = b.c.$;
    const notice = {
        text(msg) { this.message = msg; return this; },
        prependTo(target) { this.target = target; return this; },
        remove() { this.removed = true; }
    };
    b.c.$ = Object.assign(selector => selector.startsWith('<div') ? notice : $(selector), $);
    b.c.avideoAlertError = () => { throw new ReferenceError('swal is not defined'); };
    b.c.modal.showPleaseWait = () => { throw new TypeError('pleaseWaitDiv.modal is not a function'); };
    b.c.processSocketJson(nodeConnection(7));
    b.runTimers();
    b.requests[0].success(denied);
    assert.equal(notice.message, denied.msg, 'show the reason as plain text without SweetAlert');
    assert.equal(notice.target, 'body');
    b.runTimers();
    assert.equal(notice.removed, true, 'do not leave the notice on screen after the delay');
    assert.equal(b.requests.length, 2, 'the final check does not depend on the notice');
    b.requests[1].success(denied);
    assert.equal(b.removed.length, 1);
    assert.deepEqual(b.logoffs, [true]);
});
