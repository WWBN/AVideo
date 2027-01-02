const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const page = read('view/managerVideosLight_meta.php');

function editorFixture(rich = false) {
    const marker = page.indexOf("document.getElementById('suggestDraft').addEventListener");
    assert.ok(marker >= 0, 'quick editor registers the draft action');
    const end = page.indexOf('</script>', marker);
    assert.ok(end > marker);
    const requests = [];
    const confirmations = [];
    const body = {};
    const elements = {
        draftStatus: {textContent: ''},
        description: {value: 'Original', defaultValue: 'Original'},
        title: {value: 'Existing title', dispatchEvent(event) { this.event = event.type; }},
        suggestDraft: {
            disabled: false,
            dataset: {videoId: '17', richText: rich ? '1' : '0', loading: 'Loading', failure: 'Failed', ai: 'AI draft', transcript: 'Transcript draft', replace: 'Replace edits?', kept: 'Kept'},
            addEventListener(type, handler) { assert.equal(type, 'click'); this.click = handler; },
            focus() { document.activeElement = this; }
        }
    };
    const document = {body, activeElement: body, getElementById: id => elements[id]};
    const editor = {
        initialized: true,
        dirty: false,
        isDirty() { return this.dirty; },
        dom: {encode: text => text.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')},
        undoManager: {transact: fn => fn()},
        setContent(html) { this.html = html; },
        save() { elements.description.value = this.html; this.dirty = false; }
    };
    const context = {
        document, webSiteRootURL: '/site/',
        window: {
            tinymce: {get: id => id === 'description' && editor},
            confirm(message) { confirmations.push(message); return context.accept; }
        },
        Event: class { constructor(type) { this.type = type; } },
        fetch(url, options) {
            requests.push({url, options});
            if (context.reject) return Promise.reject(new Error('offline'));
            return Promise.resolve({ok: context.ok, json: async () => context.reply});
        },
        ok: true, accept: false
    };
    vm.runInNewContext(page.slice(marker, end), context);
    return {...elements, document, editor, context, requests, confirmations};
}

test('plain draft is editable, preserves a title, and never submits the form', async () => {
    const f = editorFixture();
    f.context.reply = {error: false, source: 'ai', title: 'Suggested', description: 'Draft & details'};
    const pending = f.suggestDraft.click();
    assert.equal(f.suggestDraft.disabled, true);
    assert.equal(f.draftStatus.textContent, 'Loading');
    await f.suggestDraft.click();
    await pending;
    assert.equal(f.requests.length, 1);
    assert.equal(f.requests[0].url, '/site/plugin/AI/suggestDraft.json.php?videos_id=17');
    assert.equal(f.description.value, 'Draft & details');
    assert.equal(f.title.value, 'Existing title');
    assert.equal(f.draftStatus.textContent, 'AI draft');
    assert.equal(f.document.activeElement, f.suggestDraft);
    f.title.value = ' ';
    await f.suggestDraft.click();
    assert.equal(f.title.value, 'Suggested');
    assert.equal(f.title.event, 'input');
    assert.equal(f.confirmations.length, 0);
});

test('transcript draft fills a blank title only and TinyMCE receives encoded text', async () => {
    const f = editorFixture(true);
    f.title.value = '';
    f.context.reply = {error: false, source: 'transcript', description: 'A < B & C', title: 'Привет мир'};
    await f.suggestDraft.click();
    assert.equal(f.editor.html, 'A &lt; B &amp; C');
    assert.equal(f.title.value, 'Привет мир');
    assert.equal(f.title.event, 'input');
    assert.equal(f.draftStatus.textContent, 'Transcript draft');
    f.title.value = 'Mine';
    await f.suggestDraft.click();
    assert.equal(f.title.value, 'Mine');
});

for (const rich of [false, true]) {
    test(`unsaved ${rich ? 'rich' : 'plain'} edits survive a cancelled replacement`, async () => {
        const f = editorFixture(rich);
        f.context.reply = {error: false, source: 'transcript', title: 'Spoken title', description: 'Stored draft'};
        f.title.value = '';
        await f.suggestDraft.click();
        assert.equal(f.title.value, 'Spoken title');
        f.title.value = '';
        f.description.value = 'My revisions';
        f.editor.html = 'My revisions';
        f.editor.dirty = true;
        await f.suggestDraft.click();
        assert.deepEqual(f.confirmations, ['Replace edits?']);
        assert.equal(f.description.value, 'My revisions');
        assert.equal(f.title.value, '');
        assert.equal(f.draftStatus.textContent, 'Kept');
        f.context.accept = true;
        await f.suggestDraft.click();
        assert.equal(f.description.value, 'Stored draft');
        assert.equal(f.title.value, 'Spoken title');
    });
}

test('failures allow retry without changing fields', async () => {
    const f = editorFixture();
    for (const [ok, reply, expected] of [
        [true, {error: true, code: 'nodata', msg: 'No stored result'}, 'No stored result'],
        [false, {error: true, msg: 'Access denied'}, 'Access denied'],
        [true, {error: false, source: 'ai', description: '  '}, 'Failed'],
        [true, null, 'Failed']
    ]) {
        f.context.ok = ok;
        f.context.reply = reply;
        await f.suggestDraft.click();
        assert.equal(f.draftStatus.textContent, expected);
        assert.equal(f.suggestDraft.disabled, false);
        assert.equal(f.description.value, 'Original');
    }
    f.context.reject = true;
    await f.suggestDraft.click();
    assert.equal(f.draftStatus.textContent, 'Failed');
    assert.equal(f.suggestDraft.disabled, false);
});

test('endpoint uses Unicode-aware transcript title trimming and checks access before lookup', () => {
    const php = read('plugin/AI/suggestDraft.json.php');
    const marker = php.indexOf("'source' => 'transcript'");
    assert.ok(marker > 0);
    assert.ok(php.slice(marker, php.indexOf(';', marker)).includes("'title' => $title"));
    assert.ok(php.includes("preg_replace('/[ .,;:…-]+$/u', '', $title)"));
    const lookup = php.indexOf('Ai_responses::getAllBasicFromVideo');
    assert.ok(lookup > 0);
    for (const guard of ['AI::canUseAI()', 'Video::canEdit($videos_id)']) {
        const position = php.indexOf(guard);
        assert.ok(position >= 0 && position < lookup, guard);
    }
    for (const call of ['chargeUser(', 'asyncVideosId(', 'postVariables(', '->save(', 'writeSql(', 'file_put_contents(']) {
        assert.equal(php.includes(call), false, call);
    }
});
