// node --test tests/live-native-hls-vhs.test.cjs
// Chrome plays HLS natively, so on a live page Video.js kept the native playback started by the
// <source> tag and never attached VHS. Native HLS reports no seekable range for a live stream, so
// after a pause the LiveTracker stayed "behind live" and the LIVE button did nothing.
// plugin/PlayerSkins/events/playerReadyLiveVhs.js loads the same source again through Video.js.
const assert = require('node:assert/strict');
const test = require('node:test');
const fs = require('node:fs');
const path = require('node:path');

const root = path.join(__dirname, '..');
const script = fs.readFileSync(path.join(root, 'plugin/PlayerSkins/events/playerReadyLiveVhs.js'), 'utf8');
const playerJs = fs.readFileSync(path.join(root, 'plugin/PlayerSkins/player.js'), 'utf8');

function extractFunction(source, name) {
    const match = source.match(new RegExp('function ' + name + '\\([^)]*\\) \\{[\\s\\S]*?\\n\\}'));
    assert.ok(match, name + '() not found in plugin/PlayerSkins/player.js');
    return match[0];
}

const helpers = extractFunction(playerJs, 'getPlayerCurrentSources') + '\n' + extractFunction(playerJs, 'hasHlsSource');

function run({ tech = {}, sources, browser = {}, ads = false }) {
    const calls = [];
    const player = {
        ready: function (fn) { fn.call(player); },
        tech: function () { return tech; },
        currentSources: function () { return sources; },
        src: function (value) { calls.push(value); },
    };
    if (ads) {
        player.ads = function () {};
    }
    const videojs = { browser: Object.assign({ IS_ANY_SAFARI: false, IS_IOS: false }, browser) };
    const consoleStub = { log: function () {}, error: function (label, e) { throw e; } };
    new Function('player', 'videojs', 'console', helpers + '\n' + script)(player, videojs, consoleStub);
    return calls;
}

const liveSources = [{ src: 'https://example.test:8443/live/abc.m3u8', type: 'application/x-mpegURL' }];

test('reloads a natively played live HLS source through Video.js', () => {
    assert.deepEqual(run({ sources: liveSources }), [liveSources]);
});

test('leaves the player alone when VHS already plays the source', () => {
    assert.deepEqual(run({ tech: { vhs: {} }, sources: liveSources }), []);
});

test('keeps native playback on Safari and iOS', () => {
    assert.deepEqual(run({ sources: liveSources, browser: { IS_ANY_SAFARI: true } }), []);
    assert.deepEqual(run({ sources: liveSources, browser: { IS_IOS: true } }), []);
});

test('does not touch non-HLS sources or players with ads', () => {
    assert.deepEqual(run({ sources: [{ src: 'https://example.test/video.mp4', type: 'video/mp4' }] }), []);
    assert.deepEqual(run({ sources: liveSources, ads: true }), []);
});
