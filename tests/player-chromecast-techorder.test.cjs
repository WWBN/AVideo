// node --test tests/player-chromecast-techorder.test.cjs
// @silvermine/videojs-chromecast moves playback to the TV by calling player.src() again after the cast
// session connects, so Video.js picks the 'chromecast' tech only if it is in techOrder before 'html5'.
// With techOrder ['html5'] the TV connected but never received the video (no loadMedia request).
const assert = require('node:assert/strict');
const test = require('node:test');
const fs = require('node:fs');
const path = require('node:path');

const root = path.join(__dirname, '..');
const playerSkins = fs.readFileSync(process.env.PLAYER_SKINS_SOURCE || path.join(root, 'plugin/PlayerSkins/PlayerSkins.php'), 'utf8');

function getChromecastBlock() {
    const start = playerSkins.indexOf('if ($obj->chromeCast) {');
    const end = playerSkins.indexOf('if ($obj->airPlay) {', start);
    assert.ok(start !== -1 && end !== -1, 'chromeCast block not found in PlayerSkins::getHeadCode()');
    return playerSkins.slice(start, end);
}

test('the chromecast tech comes before html5 in techOrder', () => {
    const match = getChromecastBlock().match(/techOrder:\s*\[([^\]]*)\]/);
    assert.ok(match, 'techOrder not set in the chromeCast block');
    const techs = match[1].split(',').map((t) => t.trim().replace(/['"]/g, ''));
    assert.deepEqual(techs.slice(0, 2), ['chromecast', 'html5']);
});

test('the chromecast tech is only chosen while a cast session is connected', (t) => {
    // This is what keeps normal playback on html5 with 'chromecast' listed first.
    const techFile = path.join(root, 'node_modules/@silvermine/videojs-chromecast/src/js/tech/ChromecastTech.js');
    if (!fs.existsSync(techFile)) {
        t.skip('node_modules not installed');
        return;
    }
    const tech = fs.readFileSync(techFile, 'utf8');
    assert.match(tech, /ChromecastTech\.isSupported\s*=\s*\(\)\s*=>\s*\{\s*return ChromecastSessionManager\.isChromecastConnected\(\);/);
    assert.match(tech, /ChromecastTech\.canPlaySource\s*=\s*\(\)\s*=>\s*\{\s*return ChromecastSessionManager\.isChromecastConnected\(\);/);
});

test('Video.js switches HLS and MP4 to Cast and back on session reload', (t) => {
    if (!fs.existsSync(path.join(root, 'node_modules/@silvermine/videojs-chromecast/src/js/tech/ChromecastTech.js'))) {
        t.skip('node_modules not installed');
        return;
    }
    const videojs = require('video.js');
    const SessionManager = require('@silvermine/videojs-chromecast/src/js/chromecast/ChromecastSessionManager');
    require('@silvermine/videojs-chromecast/src/js/tech/ChromecastTech')(videojs);
    const html5 = videojs.getTech('Html5');
    const originalSupported = html5.isSupported;
    const originalCanPlay = html5.canPlaySource;
    const originalConnected = SessionManager.isChromecastConnected;
    let connected = false;
    // Supply browser media support; source selection and Cast session reload are production code.
    html5.isSupported = () => true;
    html5.canPlaySource = () => 'probably';
    SessionManager.isChromecastConnected = () => connected;
    const match = getChromecastBlock().match(/techOrder:\s*(\[[^\]]*\])/);
    assert.ok(match, 'Chromecast techOrder must be configured');
    const techOrder = JSON.parse(match[1].replace(/'/g, '"'));
    const selectSource = videojs.getComponent('Player').prototype.selectSource;
    try {
        for (const type of ['application/x-mpegURL', 'video/mp4']) {
            const sources = [{ src: 'https://media.invalid/video', type }];
            let selected;
            let paused = false;
            let position = 42;
            const player = {
                currentSources: () => sources,
                currentTime(value) { if (value !== undefined) position = value; return position; },
                paused: () => paused,
                src(value) { selected = selectSource.call({ options_: { techOrder } }, value); },
                ready(callback) { callback(); },
                pause() { paused = true; },
                play() { paused = false; }
            };
            for (const state of [false, true, false]) {
                connected = state;
                SessionManager.prototype._reloadTech.call({ player });
                assert.equal(selected.tech, state ? 'chromecast' : 'html5', type);
                assert.equal(selected.source, sources[0], 'Keep the original HLS/MP4 source');
                assert.equal(position, 42, 'Keep playback position');
                assert.equal(paused, false, 'Keep playing across transitions');
            }
            paused = true;
            connected = true;
            SessionManager.prototype._reloadTech.call({ player });
            assert.equal(paused, true, 'A paused video stays paused when connecting');
        }
    } finally {
        html5.isSupported = originalSupported;
        html5.canPlaySource = originalCanPlay;
        SessionManager.isChromecastConnected = originalConnected;
    }
});
