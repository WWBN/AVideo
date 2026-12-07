const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');

const source = fs.readFileSync(path.join(__dirname, '../view/js/script.js'), 'utf8');
const start = source.indexOf('function playNext(url) {');
const end = source.indexOf('\nfunction formatBytes(', start);
assert.ok(start >= 0 && end > start);
const playNextSource = source.slice(start, end);
const changeSrcStart = source.indexOf('function changeVideoSrc(vid_obj, source) {');
const changeSrcEnd = source.indexOf('\nfunction changeVideoSrcLoad(', changeSrcStart);
assert.ok(changeSrcStart >= 0 && changeSrcEnd > changeSrcStart);
const changeSrcSource = source.slice(changeSrcStart, changeSrcEnd);

function run(response, embed = false) {
    const calls = [];
    const element = { attr() { return this; }, text() { return this; }, length: 0 };
    const jquery = () => element;
    jquery.ajax = ({ success }) => success(response);
    const context = {
        player: { paused: () => true, poster: () => calls.push('poster'), src: sources => calls.push(sources) },
        playerIsPlayingAds: () => false,
        isPlayNextEnabled: () => true,
        modal: { showPleaseWait() {}, hidePleaseWait() {} },
        window: { parent: {} }, document: {}, autoPlayAjax: true, isEmbed: embed,
        webSiteRootURL: 'https://example.test/',
        setCurrentTime() {},
        removeTracks() {}, setTimeout() {},
        avideoPushState: url => calls.push(url),
        $: jquery,
    };
    vm.createContext(context);
    vm.runInContext(changeSrcSource + playNextSource, context);
    context.playNext('https://example.test/video/10');
    return { context, calls };
}

test('empty sources open the password page before changing the player or media ID', () => {
    const { context, calls } = run({ error: false, sources: [], videos_id: 10 });
    assert.equal(context.document.location, 'https://example.test/video/10');
    assert.deepEqual(calls, []);
    assert.equal(context.mediaId, undefined);
});

for (const embed of [false, true]) {
    test(`public sources retain AJAX playback and the next ${embed ? 'embed' : 'watch'} URL`, () => {
        const sources = [{ src: 'https://example.test/video.mp4', type: 'video/mp4' }];
        const { context, calls } = run({ error: false, sources, videos_id: 11,
            nextURL: '/video/12', nextURLEmbed: '/vEmbed/12' }, embed);
        assert.equal(context.document.location, undefined);
        assert.equal(calls[0][0], sources[0]);
        assert.equal(context.mediaId, 11);
        assert.equal(context.playNextURL, embed ? '/vEmbed/12' : '/video/12');
    });
}
