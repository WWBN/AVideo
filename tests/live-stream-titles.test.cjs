// node --test tests/live-stream-titles.test.cjs
const assert = require('node:assert/strict');
const test = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../plugin/Live/view/streamTitles.js'), 'utf8');

function panel() {
    const pending = [];
    const rendered = [];
    const context = {
        $: { ajax(options) { pending.push(options); } },
        modal: { showPleaseWait() {}, hidePleaseWait() {} },
        avideoToastSuccess() {},
        show(streams) { rendered.push(streams); }
    };
    // Run the production request handlers with a controllable completion order, without a DOM.
    vm.runInNewContext(source.slice(0, source.indexOf('    $(function () {')) + `
        config = { listURL: 'list', saveURL: 'save' };
        render = show;
        closeEditor = flash = function () {};
        globalThis.handlers = { refresh, save };
    })();`, context);
    return { pending, rendered, ...context.handlers };
}

test('a slow list response cannot replace a saved title', () => {
    const { pending, rendered, refresh, save } = panel();
    const stream = { live_index: 'Cam', title: 'Old' };
    refresh();
    save({ data: () => stream }, 'New');
    pending[1].success({ title: 'New' });
    pending[1].complete();
    pending[0].success({ streams: [{ title: 'Old' }] });
    assert.equal(stream.title, 'New');
    assert.deepEqual(rendered, []);
});

test('only the newest list can update stream statuses', () => {
    const { pending, rendered, refresh } = panel();
    refresh();
    refresh();
    pending[1].success({ streams: [{ status: 'live' }] });
    pending[0].success({ streams: [{ status: 'offline' }] });
    assert.deepEqual(rendered, [[{ status: 'live' }]]);
});
