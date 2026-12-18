// node --test tests/gallery-filter-rows.test.cjs
// galleryFilterRows() (plugin/Gallery/view/displayOptions.php) runs while the home rows are parsed and again from
// discovery.js: it hides repeated videos and the extra cards of personal rows, so both passes must agree.
const assert = require('node:assert/strict');
const test = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../plugin/Gallery/view/displayOptions.php'), 'utf8');
const start = source.indexOf('window.galleryFilterRows = function');
assert.notEqual(start, -1);
let depth = 0;
let end = source.indexOf('{', start);
for (; end < source.length; end++) {
    if (source[end] === '{') depth++;
    else if (source[end] === '}' && --depth === 0) break;
}
const code = source.slice(start, end + 1) + ';';

function classes(list = []) {
    const set = new Set(list);
    return {contains: name => set.has(name), toggle: (name, on) => (on ? set.add(name) : set.delete(name)), set};
}
function card(id) {
    return {hidden: false, querySelector: () => ({getAttribute: () => String(id)})};
}
function row(name, ids, {limit = null, all = false} = {}) {
    const cards = ids.map(card);
    const personal = limit === null ? null : {dataset: {limit: String(limit)}, classList: classes(all ? ['galleryAll'] : [])};
    const more = {hidden: false};
    return {
        dataset: {galleryRow: name}, classList: classes(), cards, more,
        querySelector: selector => selector === '.galleryPersonal' ? personal : selector === '.galleryAllToggle' ? more : null,
        querySelectorAll: () => cards,
    };
}
function run(rows, {width = 1366, showRepeats = false, folded = [], featured = null} = {}) {
    const root = {
        querySelector: selector => selector === '.gallery-featured-wrap' ? featured : null,
        querySelectorAll: () => rows,
    };
    const context = {
        window: {},
        matchMedia: query => ({matches: width <= Number(query.match(/\d+/)[0])}),
    };
    vm.createContext(context);
    vm.runInContext(code, context);
    // The showcase has no data-gallery-row: its fold key is "highlights", as in displayOptions.php savedFold().
    context.window.galleryFilterRows(root, showRepeats, r => folded.includes(r.dataset?.galleryRow ?? 'highlights'));
    return rows.map(r => r.cards.map(c => (c.hidden ? '-' : 'v')).join(''));
}

test('later rows drop videos already shown above, except Continue watching', () => {
    const rows = [row('SuggestedOrder', [1, 2, 3]), row('dateAddedOrder', [3, 4, 1]), row('ContinueWatching', [1, 5], {limit: 12})];
    assert.deepEqual(run(rows), ['vvv', '-v-', 'vv']);
});

test('the viewer preference shows repeats and a folded row does not claim its videos', () => {
    assert.deepEqual(run([row('SuggestedOrder', [1, 2]), row('dateAddedOrder', [1, 2])], {showRepeats: true}), ['vv', 'vv']);
    assert.deepEqual(run([row('SuggestedOrder', [1, 2]), row('dateAddedOrder', [1, 2])], {folded: ['SuggestedOrder']}), ['vv', 'vv']);
});

test('personal rows show their limit, two on phones and four on tablets, all after View all', () => {
    const ids = [1, 2, 3, 4, 5, 6, 7];
    assert.deepEqual(run([row('ForYou', ids, {limit: 6})]), ['vvvvvv-']);
    assert.deepEqual(run([row('ForYou', ids, {limit: 6})], {width: 768}), ['vvvv---']);
    assert.deepEqual(run([row('ForYou', ids, {limit: 6})], {width: 390}), ['vv-----']);
    assert.deepEqual(run([row('ForYou', ids, {limit: 6, all: true})], {width: 390}), ['vvvvvvv']);
});

test('a row whose videos all repeat is marked exhausted and the featured video counts as shown', () => {
    const featured = {hidden: false, querySelector: selector => selector === '.active .galleryLink' ? {getAttribute: () => '9'} : null};
    const rows = [row('SuggestedOrder', [9, 1]), row('dateAddedOrder', [1])];
    assert.deepEqual(run(rows, {featured}), ['-v', '-']);
    assert.equal(rows[1].classList.contains('galleryExhausted'), true);
    assert.equal(rows[0].classList.contains('galleryExhausted'), false);
});

test('a folded showcase does not hide its video from the rows while the page is parsed', () => {
    // Before discovery.js runs, a saved fold hides the showcase only through the galleryEarlyPrefs style.
    const featured = {hidden: false, querySelector: selector => selector === '.active .galleryLink' ? {getAttribute: () => '9'} : null};
    assert.deepEqual(run([row('SuggestedOrder', [9, 1])], {featured, folded: ['highlights']}), ['vv']);
    assert.match(source, /function savedFold\(row\) \{\s*var key = row\.classList\.contains\('gallery-featured-wrap'\) \? 'highlights' : row\.dataset\.galleryRow;/);
});

test('discovery.js reuses the same function', () => {
    const discovery = fs.readFileSync(path.join(__dirname, '../plugin/Gallery/view/discovery.js'), 'utf8');
    // Only a slide the viewer chose re-filters; the automatic cycle must not move the cards below.
    assert.match(discovery, /carousel\.on\('slide\.bs\.carousel', \(\) => \{ chosenSlide = performance\.now\(\) - slideInput < 1000; \}\)/);
    assert.match(discovery, /carousel\.on\('slid\.bs\.carousel', \(\) => \{\s*if \(chosenSlide\) filterRows\(\);/);
    assert.doesNotMatch(discovery, /carousel\.on\('slid\.bs\.carousel', filterRows\)/);
    // A live that ends hands its space to the featured videos: the rows are filtered again.
    assert.match(discovery, /if \(featured && featured\.hidden !== wasHidden\) filterRows\(\);/);
    assert.match(discovery, /window\.galleryFilterRows\(root, !!repeats\?\.checked, row => row\.classList\.contains\('galleryFolded'\)\)/);
});
