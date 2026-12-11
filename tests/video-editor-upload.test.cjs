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

// Execute the production thumbnail initializer without a site, session or network request.
function thumbnailFixture({id = 81, friendly = true} = {}) {
    const source = fs.readFileSync(path.join(__dirname, '../view/managerVideos_body.php'), 'utf8');
    const start = source.indexOf('    function createFileInput(');
    const end = source.indexOf('    var modalSaveVideo;', start);
    const handlers = new Map(), timers = new Map(), created = [], revoked = [], uploads = [], alerts = [], cancellations = [], stackClears = [];
    let timerId = 0, plugin, files = [{name: 'poster.png'}];
    const element = {};
    const input = {
        0: element,
        on(names, callback) {
            for (const name of names.split(' ')) {
                handlers.set(name, [...(handlers.get(name) || []), callback]);
            }
            return this;
        },
        off(namespace) {
            for (const name of handlers.keys()) {
                if (name.endsWith(namespace)) handlers.delete(name);
            }
            return this;
        },
        trigger(name, args = []) {
            for (const [key, callbacks] of [...handlers]) {
                if (key.split('.')[0] === name) {
                    for (const callback of callbacks) callback.call(element, {}, ...args);
                }
            }
            return this;
        },
        triggerHandler(name) { return this.trigger(name); },
        each(callback) { callback.call(element); return this; },
        val() { return this; },
        tab() { return this; },
        modal() { return this; },
        addClass() { return this; },
        data(name) { return name === 'fileinput' ? plugin : undefined; },
        fileinput(options) {
            if (typeof options === 'object') plugin = {options};
            else if (options === 'destroy') plugin = undefined;
            else if (options === 'getFileList') return files;
            else if (options === 'upload') uploads.push(plugin.options.uploadExtraData().video_id);
            else if (options === 'cancel') cancellations.push(!!plugin);
            else if (options === 'clearFileStack') { files = []; stackClears.push(true); }
            return this;
        }
    };
    function $(selector) { return input; }
    $.extend = (deep, target, options) => ({...options});
    const pendingDone = [], pendingFail = [];
    const reservation = {
        done(callback) { pendingDone.push(callback); return this; },
        fail(callback) { pendingFail.push(callback); return this; }
    };
    const window = {addEventListener() {}};
    const context = {
        window, document: {readyState: 'loading', addEventListener() {}}, $, videos_id: id,
        videoReservationRequest: reservation, webSiteRootURL: 'https://example.test/',
        addQueryStringParameter: (url, name, value) => `${url}?${name}=${value}`,
        console: {log() {}, trace() {}},
        avideoToastSuccess() {}, avideoToastError: msg => alerts.push(msg),
        avideoAlertError: msg => alerts.push(msg), __: value => value,
        modal: {hidePleaseWait() {}},
        setTimeout(callback) { timers.set(++timerId, callback); return timerId; },
        clearTimeout(timer) { timers.delete(timer); },
        URL: {
            createObjectURL(file) { const url = `blob:${created.length}`; created.push(url); return url; },
            revokeObjectURL(url) { revoked.push(url); }
        }
    };
    window.URL = context.URL;
    if (friendly) context.videoEditorThumbPreview = (type, url) => `${type}:${url}`;
    vm.createContext(context);
    vm.runInContext(fs.readFileSync(path.join(__dirname, '../view/js/video-editor.js'), 'utf8'), context);
    context.videoEditorQueueUpload = window.videoEditorQueueUpload;
    vm.runInContext(source.slice(start, end).replace(/<\?php[\s\S]*?\?>/g, '"Translated"'), context);
    return {
        input, context, uploads, created, revoked, alerts, cancellations, stackClears,
        open(row = {id: context.videos_id, filename: 'video'}) { context.createFileInput('#input-jpg', row, 'jpg'); },
        select(file = {name: 'poster.png'}) { files = [file]; input.trigger('filebatchselected'); },
        success() { input.trigger('fileuploaded', [{response: {posterURL: '/poster.jpg'}}]); },
        resolve(response) { pendingDone.forEach(callback => callback(response)); },
        reject() { pendingFail.forEach(callback => callback()); },
        flush() { for (const [key, callback] of [...timers]) { timers.delete(key); callback(); } },
        preview() { return plugin.options.initialPreview[0]; }
    };
}

test('thumbnail selection uploads once after repeated initialization', () => {
    const f = thumbnailFixture();
    for (let i = 0; i < 4; i++) f.open();
    f.select();
    assert.deepEqual(f.uploads, [81]);
});

test('thumbnail uploads reject a missing or failed draft, including HTTP failures', () => {
    for (const response of [{status: false, videos_id: 81}, {status: true, videos_id: 0}, {status: true, videos_id: 'invalid'}]) {
        const f = thumbnailFixture({id: 0});
        f.open(); f.select(); f.resolve(response);
        assert.deepEqual(f.uploads, []);
        assert.ok(f.alerts.length);
    }
    const f = thumbnailFixture({id: 0});
    f.open(); f.select(); f.reject();
    assert.deepEqual(f.uploads, []);
    assert.ok(f.alerts.length);
});

test('thumbnail upload uses the reserved ID even before global state updates', () => {
    const f = thumbnailFixture({id: 0});
    f.open(); f.select(); f.resolve({status: true, videos_id: 92});
    assert.deepEqual(f.uploads, [92]);
});

test('thumbnail selection without a reservation never uploads to ID zero', () => {
    const f = thumbnailFixture({id: 0});
    f.context.videoReservationRequest = null;
    f.open(); f.select();
    assert.deepEqual(f.uploads, []);
    assert.ok(f.alerts.length);
});

test('reopening the editor cancels a pending thumbnail reservation callback', () => {
    const f = thumbnailFixture({id: 0});
    f.open(); f.select();
    f.context.videos_id = 93; f.open();
    f.resolve({status: true, videos_id: 92});
    assert.deepEqual(f.uploads, []);
});

test('old success timers never overwrite another video or a newly selected file', () => {
    const f = thumbnailFixture();
    f.open(); f.select(); f.success();
    f.context.videos_id = 93; f.open({id: 93, filename: 'another'});
    const expected = f.preview(); f.flush();
    assert.equal(f.preview(), expected);
    assert.deepEqual(f.created, []);

    f.select(); f.success(); f.select({name: 'newer.png'}); f.flush();
    assert.deepEqual(f.created, []);
});

test('thumbnail object URLs are revoked on replacement and editor reload', () => {
    const f = thumbnailFixture();
    f.open(); f.select(); f.success(); f.flush();
    assert.equal(f.created.length, 1);
    f.select(); f.success(); f.flush();
    assert.deepEqual(f.revoked, [f.created[0]]);
    f.open();
    assert.deepEqual(f.revoked, f.created);
});

test('thumbnail cleanup is idempotent before and after the plugin is destroyed', () => {
    const f = thumbnailFixture();
    f.open(); f.select();
    f.input.trigger('videoeditorthumbreset').fileinput('destroy');
    f.open();
    assert.deepEqual(f.cancellations, [true], 'never cancel an already destroyed plugin');
});

test('thumbnail upload error handlers do not accumulate across editor opens', () => {
    const f = thumbnailFixture();
    for (let i = 0; i < 4; i++) f.open();
    f.select();
    f.input.trigger('filebatchuploaderror', [{response: {msg: 'Image conversion failed'}}]);
    assert.deepEqual(f.alerts, ['Image conversion failed']);
});

test('cancelling a closed thumbnail editor suppresses late upload errors', () => {
    const f = thumbnailFixture();
    f.open(); f.select();
    f.input.trigger('videoeditorthumbreset');
    f.input.trigger('fileuploaderror', [{response: {msg: 'Upload aborted'}}, 'abort']);
    f.input.trigger('filebatchuploaderror', [{response: {msg: 'Upload aborted'}}]);
    f.input.trigger('fileerror', [{file: {}}, 'Upload aborted']);
    assert.deepEqual(f.alerts, []);
});

test('an aborted old request cannot report an upload error in a reopened editor', () => {
    const f = thumbnailFixture();
    f.open(); f.select();
    f.context.videos_id = 93; f.open();
    f.input.trigger('fileuploaderror', [{}, 'Upload aborted']);
    f.input.trigger('filebatchuploaderror', [{}]);
    assert.deepEqual(f.alerts, []);
});

test('thumbnail errors show the server or validation message without assuming a context', () => {
    const f = thumbnailFixture();
    f.open(); f.select();
    f.input.trigger('fileuploaderror', [{response: {error: true, msg: 'Invalid image'}}, 'Upload failed']);
    assert.deepEqual(f.alerts, ['Invalid image']);
    f.input.trigger('fileerror', [{file: {}}, 'File extension not allowed']);
    assert.deepEqual(f.alerts, ['Invalid image', 'File extension not allowed']);
    assert.doesNotThrow(() => f.input.trigger('filebatchuploaderror', [{files: []}]));
});

test('a rejected thumbnail leaves room for another selection without cancelling the new upload', () => {
    const f = thumbnailFixture();
    f.open(); f.select({name: 'invalid.jpg'});
    f.input.trigger('fileuploaderror', [{response: {error: true, msg: 'Invalid image'}}, 'Upload failed']);
    f.flush();
    assert.equal(f.stackClears.length, 1, 'the rejected file must not consume maxFileCount');
    assert.deepEqual(f.alerts, ['Invalid image']);
    f.select({name: 'valid.jpg'});
    assert.deepEqual(f.uploads, [81, 81]);
    assert.deepEqual(f.cancellations, [], 'completed errors must not cancel a later selection');
});

test('new video, article and link flows expose their current draft reservation', () => {
    const source = fs.readFileSync(path.join(__dirname, '../view/managerVideos_body.php'), 'utf8');
    for (const name of ['newVideo', 'resetArticleForm', 'newVideoLink']) {
        const f = thumbnailFixture({id: 0});
        const reservation = {done() {}, fail() {}};
        f.context.resetVideoForm = () => { f.context.videoReservationRequest = null; };
        f.context.reloadFileInput = () => f.open();
        f.context.saveVideo = () => reservation;
        const start = source.indexOf(`    function ${name}(`);
        const end = source.indexOf('\n    }', start) + '\n    }'.length;
        vm.runInContext(source.slice(start, end), f.context);
        f.context[name]();
        assert.equal(f.context.videoReservationRequest, reservation, name);
        assert.ok(f.input.data('fileinput'), `${name} keeps thumbnail uploads initialized`);
    }
});

test('legacy thumbnail inputs retain manual upload controls', () => {
    const f = thumbnailFixture({friendly: false});
    f.open(); f.select();
    assert.deepEqual(f.uploads, []);
    const options = f.input.data('fileinput').options;
    assert.equal(options.showUpload, true);
    assert.equal(options.showCaption, true);
});

test('late save callbacks cannot change a replacement editor session', () => {
    const source = fs.readFileSync(path.join(__dirname, '../view/managerVideos_body.php'), 'utf8');
    const start = source.indexOf('    function saveVideo(closeModal)');
    const end = source.indexOf('\n    function resetVideoEditClasses()', start);
    let options, reloads = 0, alerts = 0, afterSaves = 0;
    const values = {'#inputVideoId': '81', '#fileUploadVideos_id': '81'};
    const input = {
        is() { return false; }, each() { return this; }, data() { return false; },
        val(value) { return value === undefined ? '' : this; }, modal() { return this; },
        bootgrid() { reloads++; return this; }
    };
    const $ = selector => selector in values ? {...input, val(value) {
        if (value === undefined) return values[selector];
        values[selector] = value; return this;
    }} : input;
    $.ajax = settings => { options = settings; return {}; };
    const context = {$, waitToSubmit: false, videoEditorFormGeneration: 1, videos_id: 81,
        isArticle: 0, VIDEO_PASSWORD_KEEP: 'keep', webSiteRootURL: '/',
        modalSaveVideo: {showPleaseWait() {}, hidePleaseWait() {}},
        console: {trace() {}}, __: value => value, setTimeout() {},
        tinymce: {get() { return {getContent() { return ''; }}; }},
        avideoAlertError() { alerts++; }, videoEditorAfterSave() { afterSaves++; }};
    vm.createContext(context);
    vm.runInContext(source.slice(start, end).replace(/<\?php[\s\S]*?\?>/g, ''), context);
    context.saveVideo(false);
    context.videoEditorFormGeneration++;
    context.videos_id = 93;
    values['#inputVideoId'] = values['#fileUploadVideos_id'] = '93';
    options.success({status: true, videos_id: 82, video: {id: 82, type: 'video'}});
    options.error();
    assert.equal(context.videos_id, 93);
    assert.equal(values['#inputVideoId'], '93');
    assert.equal(values['#fileUploadVideos_id'], '93');
    assert.equal(reloads, 0);
    assert.equal(alerts, 0);
    assert.equal(afterSaves, 0);
});

test('editor preview text helpers run without jQuery.trim (removed in the locked jQuery 4)', () => {
    const source = fs.readFileSync(path.join(__dirname, '../view/managerVideos_form.php'), 'utf8');
    const start = source.indexOf('        function videoEditorTruncate(');
    const end = source.indexOf('\n        }', start) + '\n        }'.length;
    const context = {$: function () {}};
    vm.runInNewContext(source.slice(start, end), context);
    assert.equal(context.videoEditorTruncate('  Hello \n  world  ', 65), 'Hello world');
    assert.equal(context.videoEditorTruncate('abcdef', 4), 'abc…');
    assert.equal(context.videoEditorTruncate(null, 10), '');
    assert.doesNotMatch(source, /\$\.trim\(/);
});
