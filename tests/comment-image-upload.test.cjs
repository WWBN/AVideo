const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const callers = [
    ['view/videoComments_textarea.php', 'commentUploadImage', '#comment'],
    ['view/videoComments.php', 'commentUploadImagePopup', '#popupCommentTextarea'],
];

function uploadCaller(file, functionName, selector) {
    const source = fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
    const match = source.match(new RegExp(`^([ \\t]*)function ${functionName}\\(formData\\) \\{[\\s\\S]*?^\\1\\}`, 'm'));
    assert.ok(match, `Upload function not found in ${file}`);
    let request;
    let text = 'Existing comment';
    const alerts = [];
    const overlay = [];
    const $ = (target) => {
        assert.equal(target, selector);
        return {
            val(value) {
                if (value === undefined) return text;
                text = value;
            },
        };
    };
    $.ajax = (options) => { request = options; };
    const context = {
        $, uploadCommentImageURL: '/view/mini-upload-form/imageUpload.json.php',
        modal: {
            showPleaseWait() { overlay.push('show'); },
            hidePleaseWait() { overlay.push('hide'); },
        },
        avideoAlertError(message) { alerts.push(message); },
        updateTextareaMaxLength(target) { assert.equal(target, selector); },
    };
    vm.runInNewContext(match[0], context, { filename: file });
    const formData = {};
    context[functionName](formData);
    assert.equal(request.type, 'POST');
    assert.equal(request.data, formData);
    assert.equal(request.processData, false);
    assert.equal(request.contentType, false);
    return { request, alerts, overlay, text: () => text };
}

for (const [file, functionName, selector] of callers) {
    test(`${functionName}: successful upload appends the attachment`, () => {
        const caller = uploadCaller(file, functionName, selector);
        caller.request.success(JSON.stringify({ error: false, commentText: '![image](/image.jpg)' }));
        assert.equal(caller.text(), 'Existing comment![image](/image.jpg)');
        assert.deepEqual(caller.alerts, []);
        assert.deepEqual(caller.overlay, ['show', 'hide']);
    });

    test(`${functionName}: HTTP 200 validation error shows msg`, () => {
        const caller = uploadCaller(file, functionName, selector);
        caller.request.success(JSON.stringify({ error: true, msg: 'Invalid file type' }));
        assert.deepEqual(caller.alerts, ['Invalid file type']);
        assert.equal(caller.text(), 'Existing comment');
        assert.deepEqual(caller.overlay, ['show', 'hide']);
    });

    for (const msg of ['Video password required', 'You cannot access this video']) {
        test(`${functionName}: HTTP 403 shows ${msg}`, () => {
            const caller = uploadCaller(file, functionName, selector);
            caller.request.error({ status: 403, responseJSON: { error: true, msg, forbiddenPage: true } });
            assert.deepEqual(caller.alerts, [msg]);
            assert.equal(caller.text(), 'Existing comment');
            assert.deepEqual(caller.overlay, ['show', 'hide']);
        });
    }

    for (const response of [{ status: 0 }, { status: 500, responseText: '<html>Server error</html>' }]) {
        test(`${functionName}: HTTP ${response.status} keeps the fallback message`, () => {
            const caller = uploadCaller(file, functionName, selector);
            caller.request.error(response);
            assert.deepEqual(caller.alerts, ['An error occurred while uploading the image']);
            assert.equal(caller.text(), 'Existing comment');
            assert.deepEqual(caller.overlay, ['show', 'hide']);
        });
    }
}
