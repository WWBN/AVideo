const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

function fixture() {
    const window = {addEventListener() {}};
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../view/js/video-editor.js'), 'utf8'), {
        window, document: {readyState: 'loading', addEventListener() {}}
    });
    let done, fail, submissions = 0, errors = 0, aborted = false;
    const reservation = {
        done(callback) { done = callback; return this; },
        fail(callback) { fail = callback; return this; }
    };
    const data = {formData: {title: 'Local editor test', videos_id: 0}, submit() {
        submissions++;
        return {abort() { aborted = true; }};
    }};
    return {
        data, reservation, start: window.videoEditorQueueUpload,
        resolve: response => done(response), reject: () => fail(),
        error: () => errors++,
        state: () => ({submissions, errors, aborted})
    };
}

test('a selected file waits for the draft and uses its authoritative ID', () => {
    const f = fixture();
    f.start(f.data, f.reservation, () => 0, f.error);
    assert.equal(f.state().submissions, 0);
    f.resolve({status: true, videos_id: 81});
    assert.equal(f.state().submissions, 1);
    assert.equal(f.data.formData.videos_id, 81);
    assert.equal(f.data.formData.title, 'Local editor test');
});

test('failed reservations never send an orphan file', () => {
    for (const response of [{status: false, videos_id: 81}, {status: true, videos_id: 0}, {status: true, videos_id: 'invalid'}]) {
        const f = fixture();
        f.start(f.data, f.reservation, () => 999, f.error);
        f.resolve(response);
        assert.equal(f.state().submissions, 0);
        assert.equal(f.state().errors, 1);
    }
    const f = fixture();
    f.start(f.data, f.reservation, () => 0, f.error);
    f.reject();
    assert.equal(f.state().errors, 1);
    assert.equal(f.state().submissions, 0);
});

test('cancel before the draft finishes prevents the queued upload', () => {
    const f = fixture();
    const upload = f.start(f.data, f.reservation, () => 0, f.error);
    upload.abort();
    f.resolve({status: '1', videos_id: 81});
    assert.equal(f.state().submissions, 0);
    assert.equal(f.state().errors, 0);
});

test('an existing draft submits immediately and remains cancellable', () => {
    const f = fixture();
    const upload = f.start(f.data, null, () => '81', f.error);
    assert.equal(f.state().submissions, 1);
    assert.equal(f.data.formData.videos_id, 81);
    upload.abort();
    assert.equal(f.state().aborted, true);
});
