const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'plugin/Live/tabs/tabStreamSettings.software.php'), 'utf8');
const resetUrl = 'https://example.test/plugin/Live/?resetKey=1';
const liveUrl = 'https://example.test/plugin/Live/';

function loadPage(storage = new Map()) {
    const block = source.match(/<script\b[^>]*>([\s\S]*?)<\/script\s*>/i);
    assert.ok(block, 'Live settings must install a reset confirmation');
    const script = block[1].replace(/<\?php echo json_encode\(__\('([^']*)'\), JSON_HEX_TAG\); \?>/g, (_, text) => JSON.stringify(text));
    const handlers = {};
    const ready = [];
    const questions = [];
    const toasts = [];
    const document = {};
    const context = vm.createContext({
        document,
        window: { location: { href: liveUrl } },
        sessionStorage: {
            setItem: (key, value) => storage.set(key, value),
            getItem: key => storage.get(key) ?? null,
            removeItem: key => storage.delete(key)
        },
        avideoConfirm: async message => { questions.push(message); return false; },
        avideoToastSuccess: message => toasts.push(message),
        $(target) {
            if (typeof target === 'function') {
                ready.push(target);
                return;
            }
            assert.equal(target, document);
            return {
                on(events, selector, handler) {
                    assert.equal(selector, '.liveResetKeyLink');
                    for (const name of events.split(' ')) {
                        assert.equal(handlers[name], undefined, 'duplicate event binding');
                        handlers[name] = handler;
                    }
                }
            };
        }
    });
    vm.runInContext(script, context);
    vm.runInContext(script, context);
    assert.equal(ready.length, 1);
    async function activate(options = {}) {
        let prevented = false;
        const event = { type: 'click', button: 0, preventDefault() { prevented = true; }, ...options };
        await handlers.click.call({ href: resetUrl }, event);
        return prevented;
    }
    async function keyEvent(type, key, options = {}) {
        let prevented = false;
        let activation;
        const link = { href: resetUrl, click() { activation = activate(); } };
        handlers[type].call(link, { type, key, preventDefault() { prevented = true; }, ...options });
        await activation;
        return prevented;
    }
    return { context, storage, questions, toasts, activate, keyEvent, ready: ready[0] };
}

test('the original reset destination remains available without JavaScript', () => {
    assert.match(source, /<a class="btn btn-default liveResetKeyLink" href="[^"\n]*plugin\/Live\/\?resetKey=1" data-toggle="tooltip"/);
});

test('cancel explains every consequence and leaves the key URL and reminder untouched', async () => {
    const page = loadPage();
    page.ready();
    assert.equal(await page.activate(), true);
    assert.equal(page.questions.length, 1);
    assert.match(page.questions[0], /old stream key will stop working immediately/i);
    assert.match(page.questions[0], /every encoder.*OBS.*new key/i);
    assert.match(page.questions[0], /reset the chat and view counters/i);
    assert.equal(page.context.window.location.href, liveUrl);
    assert.equal(page.storage.size, 0);
    assert.deepEqual(page.toasts, []);
});

test('confirmation waits, suppresses duplicate dialogs and shows one reminder after redirect', async () => {
    const page = loadPage();
    page.ready();
    let decide;
    let count = 0;
    page.context.avideoConfirm = () => {
        count++;
        return new Promise(resolve => { decide = resolve; });
    };
    const pending = page.activate();
    assert.equal(await page.activate(), true);
    assert.equal(count, 1);
    assert.equal(page.context.window.location.href, liveUrl);
    decide(true);
    assert.equal(await pending, true);
    assert.equal(page.context.window.location.href, resetUrl);
    assert.deepEqual([...page.storage], [['liveResetKeyReminder', '1']]);
    const redirected = loadPage(page.storage);
    redirected.ready();
    assert.deepEqual(redirected.toasts, ['Stream key reset. Copy your new key and update your encoder.']);
    const refreshed = loadPage(page.storage);
    refreshed.ready();
    assert.deepEqual(refreshed.toasts, []);
});

test('Space prevents scrolling and opens one cancellable dialog on release', async () => {
    const page = loadPage();
    assert.equal(await page.keyEvent('keydown', ' '), true);
    assert.equal(await page.keyEvent('keydown', ' ', { repeat: true }), true);
    assert.equal(page.questions.length, 0);
    assert.equal(await page.keyEvent('keyup', ' '), true);
    assert.equal(page.questions.length, 1);
    assert.equal(page.context.window.location.href, liveUrl);
    assert.equal(page.storage.size, 0);
    for (const type of ['keydown', 'keyup']) {
        assert.equal(await page.keyEvent(type, 'Enter'), false);
        assert.equal(await page.keyEvent(type, ' ', { shiftKey: true }), false);
    }
    assert.equal(page.questions.length, 1);
    page.context.avideoConfirm = undefined;
    assert.equal(await page.keyEvent('keydown', ' '), false);
    assert.equal(await page.keyEvent('keyup', ' '), false);
    assert.equal(page.context.window.location.href, liveUrl);
});

test('modified and middle clicks stay native', async () => {
    const page = loadPage();
    for (const options of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 }]) {
        assert.equal(await page.activate(options), false);
    }
    assert.equal(page.questions.length, 0);
    page.context.avideoConfirm = undefined;
    assert.equal(await page.activate(), false);
});

test('blocked storage does not prevent a confirmed reset and missing toast support is harmless', async () => {
    const page = loadPage();
    page.context.sessionStorage = undefined;
    page.ready();
    page.context.avideoConfirm = async () => true;
    await page.activate();
    assert.equal(page.context.window.location.href, resetUrl);
    const next = loadPage(new Map([['liveResetKeyReminder', '1']]));
    next.context.avideoToastSuccess = undefined;
    next.ready();
    assert.equal(next.storage.size, 0);
});
