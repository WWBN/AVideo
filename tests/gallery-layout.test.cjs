const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const read = file => fs.readFileSync(path.join(__dirname, '..', 'plugin', file), 'utf8');

test('the Flix link handler leaves chat geometry to Chat2 and the catalog has a heading', () => {
    assert.doesNotMatch(read('YouPHPFlix2/view/js/fullscreen.js'), /Chat2StaticRight/);
    assert.match(read('YouPHPFlix2/view/modeFlix.php'), /<h1 class="sr-only">/);
});

test('Animated keeps a fixed layout origin and respects reduced motion', () => {
    const source = read('Layout/animatedBackGrounds/Animated.php');
    const animation = source.split('@keyframes floatUp')[1].split('@media')[0];
    assert.doesNotMatch(animation, /\btop:/);
    assert.match(animation, /translate: 0 -100vh/);
    assert.match(source, /prefers-reduced-motion: reduce[\s\S]*\.AnimatedLight\s*\{\s*animation: none/);
});

// A stray "}" at the top level makes the browser drop the next rule: it once removed .galleryCards
// { --gallery-line; --gallery-wash }, and with them every Gallery hover, pressed and chip background.
test('Gallery and catalog style sheets have balanced braces', () => {
    const files = ['plugin/Gallery/view/discovery.css', 'plugin/Gallery/style.css', 'plugin/PlayLists/style.css',
        'view/css/directory.css', 'view/css/main.css', 'view/css/videoDetails.css', 'view/css/videosList.css',
        'plugin/YouPHPFlix2/view/css/style.css', 'plugin/YouPHPFlix2/view/css/channel.css'];
    for (const file of files) {
        const css = fs.readFileSync(path.join(__dirname, '..', file), 'utf8')
            .replace(/\/\*[\s\S]*?\*\//g, '')
            .replace(/"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'/g, '""');
        let depth = 0;
        for (const char of css) {
            if (char === '{') depth++;
            else if (char === '}') assert.ok(--depth >= 0, file + ' has a "}" without a matching "{"');
        }
        assert.equal(depth, 0, file + ' leaves a block open');
    }
    assert.match(read('Gallery/view/discovery.css'), /^\.galleryCards \{\s*--gallery-line:/m);
});

// Late size changes above a restored scroll position move what the viewer is looking at (reload at 1800 px
// measured 0.0445 / 0.0655 / 0.0381 before these two rules, about 0.002 after).
test('home row titles and card icons keep their final size before the scripts and Font Awesome arrive', () => {
    // discovery.js appends 36px controls to every home row title (20px + 36px + 16px with its padding).
    assert.match(read('Gallery/view/discovery.css'),
        /\.galleryDiscovery:has\(\.galleryToolbar\[data-home="1"\]\) h3\.galleryTitle \{\s*min-height: 72px;/);
    assert.match(read('Gallery/view/discovery.css'), /:is\(h1, h3\)\.galleryTitle \{[^}]*padding: 20px 8px 16px;/);
    assert.match(read('Gallery/view/discovery.css'), /\.galleryControl, \.galleryMore, \.galleryOptions > button \{[^}]*min-height: 36px;/);
    // Font Awesome is not a critical sheet: without a fixed width the card details re-wrap when it loads.
    assert.match(read('Gallery/style.css'),
        /#bigVideoCarousel \.galeryDetails :is\(\.fa, \.fas, \.far, \.fab\),\s*\.galleryCards \.channelPhotoDescription :is\(\.fa, \.fas, \.far, \.fab\) \{\s*display: inline-block;\s*width: 1\.25em;/);
});

function shorts() {
    const source = read('Shorts/row.php');
    const code = source.slice(source.indexOf('var isLoadingShorts'), source.indexOf('function createShortsFlickity'))
        .replace(/<\?php echo json_encode\(getSearchVar\(\).*?\?>/, '"timer"');
    const hidden = {};
    const $ = selector => ({
        addClass() { return this; },
        prop(key, value) { hidden[selector] = value; return this; },
        prev: $
    });
    const context = { $, webSiteRootURL: '/' };
    $.ajax = options => { context.request = options; };
    vm.runInNewContext(code, context);
    context.loadShorts();
    return {context, hidden};
}

test('empty Shorts responses hide both the carousel and its action buttons', () => {
    const {context, hidden} = shorts();
    assert.equal(context.request.data.search, 'timer');
    context.request.success({data: []});
    context.request.complete();
    assert.equal(context.isLoadingShorts, false);
    assert.equal(context.hasMoreShorts, false);
    assert.deepEqual(hidden, {'#Shorts': true, '.galleryTitle': true});
});

test('a Shorts request failure releases the lock without skipping a page or dropping existing cells', () => {
    const {context, hidden} = shorts();
    context.request.complete();
    assert.equal(hidden['#Shorts'], true);
    assert.equal(context.isLoadingShorts, false);
    context.shortVideos.push({});
    context.loadShorts();
    assert.match(context.request.url, /current=1$/);
    context.request.complete();
    assert.equal(hidden['#Shorts'], false);
    assert.equal(hidden['.galleryTitle'], false);
});
