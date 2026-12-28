// The /tv page script (plugin/PlayLists/tv.php) in a real browser (headless Chrome) with the real jQuery: the refresh
// of the channels every 60 s and the remote control keys. The AJAX response and the player are stubs.
// Usage: node --test tests/tv-page-refresh.test.cjs   (CHROME_BIN overrides the browser; skipped without one)
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const { execFileSync } = require('node:child_process');

const root = path.resolve(__dirname, '..');
const tv = fs.readFileSync(path.join(root, 'plugin/PlayLists/tv.php'), 'utf8');
const jquery = path.join(root, 'node_modules/jquery/dist/jquery.min.js');
const chrome = process.env.CHROME_BIN || [
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
    '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser'
].find(file => fs.existsSync(file));
const skip = !chrome ? 'Chrome not found' : (!fs.existsSync(jquery) ? 'node_modules/jquery not found' : false);

const pageScript = tv.slice(tv.indexOf('var undoArray = [];'), tv.lastIndexOf('</script>')).replace(/<\?php echo \$itemsPerRow \?>/g, '6');

// Runs in the browser before the page script. Same markup as tv_body.php, one row per channel.
function setup() {
    window.webSiteRootURL = 'https://site.test/';
    window.isIframe = false;
    window.opened = [];
    window.loadLiveVideo = source => opened.push(source);
    window.loadLiveVideoIframe = href => opened.push(href);
    window.intervals = {};
    window.setInterval = (callback, time) => { intervals[time] = callback; };
    // each item is 'name' or 'name*' (live)
    window.body = (...rows) => {
        let tabindex = 1;
        return '\n<div id="tvChannels">\n' + rows.map(row => '<div class="row"><hr>' + row.map((item, index) => {
            const name = item.replace('*', '');
            return `<div class="col-sm-2 videoLinkCol"><div class="videoLinkDiv" tabindex="${tabindex++}" tabindexCol="${index % 6}" channelNumber="${index + 1}">
                <a tabindex="-1" href="https://site.test/${name}" source="${name}.m3u8" class="videoLink ${item === name ? '' : 'playListIsLive'}">
                <img src="data:," originalSrc="data:,${name}"><h5>${name}</h5></a></div></div>`;
        }).join('') + '</div>').join('') + '</div>';
    };
    window.refresh = response => {
        $.ajax = options => { window.requested = options.url; options.success(response); };
        intervals[60000]();
    };
    window.press = key => $(document).trigger($.Event('keyup', {key}));
    window.names = () => $('#tvChannels h5').map(function () { return $(this).text(); }).get().join();
    window.selected = () => $('.videoLinkDiv.focus h5').text();
    window.start = html => { $('.container-fluid').html(html); };
}

function run(initial, scenario) {
    const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'avideo-tv-refresh-'));
    try {
        const file = path.join(temp, 'fixture.html');
        fs.writeFileSync(file, `<!doctype html><meta charset="utf-8"><body><div id="leftNav"><ul><li class="active" nabBarIndex="1"></li></ul></div>
            <div class="container-fluid"></div><div id="channelTop"></div><div id="player" role="slider" tabindex="0"></div>
            <script src="${pathToFileURL(jquery).href}"></script>
            <script>(${setup})(); start(body(...${JSON.stringify(initial)}));</script>
            <script>${pageScript}</script>
            <script>$(function () {
                let result;
                try { result = (${scenario})(); } catch (error) { result = {error: String(error)}; }
                $('body').empty().append($('<pre id="test-results">').text(encodeURIComponent(JSON.stringify(result))));
            });</script></body>`);
        const output = execFileSync(chrome, ['--headless', '--disable-gpu', '--no-first-run', '--disable-background-networking',
            '--user-data-dir=' + path.join(temp, 'profile'), '--virtual-time-budget=5000', '--dump-dom', pathToFileURL(file).href],
        { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'], timeout: 60000 });
        const result = output.match(/<pre id="test-results">([^<]*)<\/pre>/);
        assert.ok(result, 'missing browser results');
        return JSON.parse(decodeURIComponent(result[1]));
    } finally {
        fs.rmSync(temp, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 });
    }
}

test('tv.php defines the site URL used by the refresh', () => {
    const definition = tv.indexOf("var webSiteRootURL = <?php echo json_encode($global['webSiteRootURL']");
    assert.notEqual(definition, -1);
    assert.ok(definition < tv.indexOf("url: webSiteRootURL+'plugin/PlayLists/tv_body.php'"));
});

test('a refresh without channels keeps the grid and the selection', { skip }, () => {
    const result = run([['a', 'b*'], ['c']], () => {
        press('ArrowRight');
        press('ArrowRight');
        const node = $('#tvChannels .videoLinkDiv')[1];
        const states = ['', '\n', body(), 'Service Unavailable', '<html><body><h1>502 Bad Gateway</h1></body></html>'].map(response => {
            refresh(response);
            return [names(), selected(), tabindex, totalItems, $('#tvChannels .videoLinkDiv')[1] === node].join('|');
        });
        return {requested, states};
    });
    assert.deepEqual(result, {
        requested: 'https://site.test/plugin/PlayLists/tv_body.php',
        states: Array(5).fill('a,b,c|b|2|3|true'),
    });
});

test('a refresh with the same list changes only the items whose live state changed', { skip }, () => {
    const result = run([['a', 'b*', 'c']], () => {
        press('ArrowRight');
        const links = $('.videoLink').get();
        refresh(body(['a', 'b', 'c']));
        const now = $('.videoLink').get();
        now[1].click();
        return {kept: links.map((link, index) => link === now[index]), live: $('.playListIsLive').length, opened, tabindex};
    });
    assert.deepEqual(result, { kept: [true, false, true], live: 0, opened: ['b.m3u8'], tabindex: 2 });
});

test('a click never plays the embed page as HLS when the key is missing', { skip }, () => {
    const result = run([['a']], () => {
        $('.videoLink').attr('source', '')[0].click();
        return opened.filter(Boolean);
    });
    assert.deepEqual(result, []);
});

test('refresh updates a selected source when only the key disappears or returns', { skip }, () => {
    const result = run([['a*']], () => {
        press('ArrowRight');
        refresh(body(['a*']).replace('a.m3u8', ''));
        const missing = $('.videoLink').attr('source');
        refresh(body(['a*']).replace('a.m3u8', 'new.m3u8'));
        press('Enter');
        return {missing, opened, selected: selected()};
    });
    assert.deepEqual(result, {missing: '', opened: ['new.m3u8'], selected: 'a'});
});

test('a changed list replaces the grid, keeps the selection and still works', { skip }, () => {
    const result = run([['a', 'b'], ['c']], () => {
        press('ArrowRight');
        press('ArrowRight');
        press('ArrowRight');
        refresh(body(['new', 'a'], ['x', 'c*', 'd']));
        const after = {names: names(), selected: selected(), focused: $(document.activeElement).find('h5').text(), tabindex, totalItems,
            wrappers: $('[id=tvChannels]').length};
        press('Enter');
        press('ArrowRight');
        after.right = selected();
        press('ArrowUp');
        after.up = tabindex;
        $('.videoLink')[1].click();
        press('ArrowDown');
        after.down = selected();
        intervals[30000]();
        after.opened = opened;
        return after;
    });
    assert.deepEqual(result, {
        names: 'new,a,x,c,d', selected: 'c', focused: 'c', tabindex: 4, totalItems: 5, wrappers: 1,
        right: 'd', up: 5, down: 'c', opened: ['c.m3u8', 'a.m3u8'],
    });
});

test('the same number of items with another link is a changed list, and it does not take the focus from the player', { skip }, () => {
    const result = run([['a', 'b']], () => {
        press('ArrowRight');
        $('#player').trigger('focus');
        refresh(body(['a', 'c']));
        return {names: names(), selected: selected(), focus: document.activeElement.id};
    });
    assert.deepEqual(result, { names: 'a,c', selected: 'a', focus: 'player' });
});

test('when the selected item is gone nothing is selected and the keys start again', { skip }, () => {
    const result = run([['a', 'b']], () => {
        press('ArrowRight');
        press('ArrowRight');
        refresh(body(['a']));
        const gone = {names: names(), selected: selected(), tabindex,
            playerFocused: $('#player').is(':focus, .focus')};
        press('Enter');
        gone.opened = opened.length;
        press('ArrowRight');
        gone.next = selected();
        return gone;
    });
    assert.deepEqual(result, { names: 'a', selected: '', tabindex: 0, playerFocused: false, opened: 0, next: 'a' });
});

test('Enter without an item does nothing, and the first channels appear on a refresh', { skip }, () => {
    const result = run([], () => {
        press('Enter');
        press('ArrowRight');
        press('Enter');
        isIframe = true;
        press('Enter');
        const empty = opened.length;
        isIframe = false;
        refresh(body(['a']));
        const playerFocused = $('#player').is(':focus, .focus');
        press('Tab');
        press('Enter');
        return {empty, playerFocused, opened};
    });
    assert.deepEqual(result, { empty: 0, playerFocused: false, opened: ['a.m3u8'] });
});
