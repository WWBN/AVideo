// Behavior of view/js/videoManagerPinnedActions.js in a real browser (headless Chrome), with the real jQuery and
// view/css/content-manager.css. Local file fixtures only: no running AVideo or database is needed.
// Usage: node --test tests/video-manager-pinned-actions.test.cjs   (CHROME_BIN overrides the browser; skipped without one)
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const { execFileSync } = require('node:child_process');

const root = path.resolve(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const fileURL = file => pathToFileURL(path.join(root, file)).href;
const chrome = process.env.CHROME_BIN || [
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
    '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser'
].find(file => fs.existsSync(file));

test('the module only reads the page markup: no eval, no innerHTML rebuild, no forced draw', () => {
    const source = read('view/js/videoManagerPinnedActions.js');
    assert.doesNotMatch(source, /\beval\s*\(|new Function|innerHTML|outerHTML|insertAdjacentHTML|cloneNode|\.draw\s*\(|ajax\.reload|location\.reload/);
    const body = read('view/managerVideos_body.php');
    assert.match(body, /data-manager-action="core\.thumbnail"/);
    assert.match(body, /data-manager-action="core\.download"/);
    assert.match(body, /data-manager-action="core\.titleDescription"/);
    assert.match(body, /hasVideoManagerPinnedActions && videoManagerPinnedActions\.init\(/);
    assert.match(body, /if \(hasVideoManagerPinnedActions\) \{\s*videoManagerPinnedActions\.apply\(\);/);
    assert.match(read('plugin/CustomizeUser/videosManagerListButton.php'), /data-manager-action="CustomizeUser\.sourceFiles"/);
});

test('pin, unpin, limit, restore, failures and redraws in the videos manager rows', { skip: chrome ? false : 'Chrome not found' }, () => {
    const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'avideo-vmpins-js-'));
    try {
        fs.writeFileSync(path.join(temp, 'fixture.html'), '<!doctype html><meta charset="utf-8">' +
            '<meta name="viewport" content="width=device-width, initial-scale=1">' +
            '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; script-src \'unsafe-inline\' file:; style-src \'unsafe-inline\' file:; img-src \'none\'">' +
            '<link rel="stylesheet" href="' + fileURL('view/css/content-manager.css') + '"><body>' +
            '<script src="' + fileURL('node_modules/jquery/dist/jquery.min.js') + '"></script>' +
            '<script>window.addEventListener("error",e=>{const p=document.createElement("pre");p.id="test-results";p.textContent="FAIL "+e.message;document.body.append(p);});</script>' +
            '<script src="' + fileURL('view/js/videoManagerPinnedActions.js') + '"></script>' +
            '<script src="' + fileURL('tests/video-manager-pinned-actions.browser.js') + '"></script></body>');
        const output = execFileSync(chrome, ['--headless', '--disable-gpu', '--no-first-run', '--disable-background-networking',
            '--allow-file-access-from-files', '--window-size=1280,900', '--user-data-dir=' + path.join(temp, 'profile'),
            '--virtual-time-budget=15000', '--dump-dom', pathToFileURL(path.join(temp, 'fixture.html')).href],
        { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'], timeout: 60000 });
        const result = output.match(/<pre id="test-results">([\s\S]*?)<\/pre>/);
        const text = result ? result[1].replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>') : 'FAIL missing browser results';
        if (process.env.VERBOSE) {
            console.log(text);
        }
        assert.ok(text.startsWith('PASS'), text);
    } finally {
        if (path.dirname(path.resolve(temp)) !== path.resolve(os.tmpdir()) || !path.basename(temp).startsWith('avideo-vmpins-js-')) {
            throw Error('Unexpected fixture cleanup path');
        }
        fs.rmSync(temp, { recursive: true, force: true });
    }
});
