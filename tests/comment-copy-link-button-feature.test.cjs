const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = name => fs.readFileSync(path.join(__dirname, '..', 'view', name), 'utf8');
const page = read('videoComments.php');
const template = read('videoComments_template.php');

function setup(clipboard, secure = true) {
    const start = page.indexOf('function copyCommentLink(event)');
    const end = page.indexOf('function parseCommentHash()', start);
    assert.ok(start >= 0 && end > start);
    const source = page.slice(start, end).replace("<?php echo json_encode(__('Copied!')); ?>", JSON.stringify('Copied!'));
    const fallbacks = [];
    const messages = [];
    const context = {
        webSiteRootURL: 'https://example.test/streamer/',
        window: {isSecureContext: secure},
        navigator: {clipboard},
        copyToClipboard: url => fallbacks.push(url),
        avideoToastSuccess: message => messages.push(message)
    };
    vm.runInNewContext(source, context);
    async function click(copyCommentId, videosId) {
        let stopped = false;
        await context.copyCommentLink.call({dataset: {copyCommentId, videosId}}, {
            stopPropagation() { stopped = true; }
        });
        assert.equal(stopped, true);
    }
    return {click, fallbacks, messages};
}

test('the shared template has an accessible, translated copy action independent of My Comments card selectors', () => {
    const group = template.indexOf('<div class="commentsButtonsGroup">');
    const end = template.indexOf('<div class="repliesArea', group);
    const actions = template.slice(group, end);
    const pos = actions.indexOf('commentCopyLinkBtn');
    assert.ok(pos >= 0);
    const button = actions.slice(actions.lastIndexOf('<button', pos), actions.indexOf('</button>', pos));
    for (const part of ['type="button"', 'data-copy-comment-id="{id}"', 'data-videos-id="{videos_id}"', 'fa-link', 'aria-hidden="true"', 'title="{copyLinkText}"', '>{copyLinkText}</span>']) {
        assert.ok(button.includes(part), part);
    }
    assert.ok(!button.includes('hideIf'));
    assert.ok(!button.includes('data-comment-id='));
    assert.ok(page.includes("htmlspecialchars(__('Copy link'), ENT_QUOTES, 'UTF-8')"));
    assert.ok(page.includes("$(document).on('click', '.commentCopyLinkBtn', copyCommentLink);"));
});

test('copies each row’s permanent URL and confirms only after the write succeeds', async () => {
    const writes = [];
    let finish;
    const state = setup({writeText(url) {
        writes.push(url);
        return new Promise(resolve => { finish = resolve; });
    }});
    const first = state.click('41', '7');
    assert.deepEqual(state.messages, []);
    finish();
    await first;
    const reply = state.click('52', '9');
    finish();
    await reply;
    assert.deepEqual(writes, ['https://example.test/streamer/video/7#comment_41', 'https://example.test/streamer/video/9#comment_52']);
    assert.deepEqual(state.messages, ['Copied!', 'Copied!']);
    assert.deepEqual(state.fallbacks, []);
});

test('unavailable, insecure and rejected clipboard writes delegate feedback to the existing helper', async () => {
    for (const state of [setup(undefined), setup({}), setup({writeText: () => assert.fail('insecure write')}, false), setup({writeText: () => Promise.reject(new Error('denied'))})]) {
        await state.click('13', '2');
        assert.deepEqual(state.fallbacks, ['https://example.test/streamer/video/2#comment_13']);
        assert.deepEqual(state.messages, []);
    }
});

test('missing or invalid identifiers never produce a link', async () => {
    const state = setup({writeText: () => assert.fail('invalid link')});
    for (const value of [undefined, '', '0', '-1', '1.5', '2/3', '1e3', '{id}', '9007199254740992']) {
        await state.click(value, '1');
        await state.click('1', value);
    }
    assert.deepEqual(state.fallbacks, []);
    assert.deepEqual(state.messages, []);
});
