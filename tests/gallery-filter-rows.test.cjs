// node --test tests/gallery-filter-rows.test.cjs
// galleryFilterRows() (plugin/Gallery/view/displayOptions.php) runs while the home rows are parsed and again from
// discovery.js: it hides repeated videos and the extra cards of personal rows, so both passes must agree.
const assert = require('node:assert/strict');
const test = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../plugin/Gallery/view/displayOptions.php'), 'utf8');
const discovery = fs.readFileSync(path.join(__dirname, '../plugin/Gallery/view/discovery.js'), 'utf8');
const early = source.match(/<script class="doNotSepareteTag">([\s\S]*?)<\/script>/)[1];
const key = 'avideo.gallery.galleryRepeats';

function classes(list = []) {
    const set = new Set(list);
    return {
        contains: name => set.has(name), add: name => set.add(name), remove: name => set.delete(name),
        toggle(name, on = !set.has(name)) { if (on) set.add(name); else set.delete(name); return on; },
    };
}
function control() {
    const attributes = new Map();
    return {
        children: [], dataset: {}, classList: classes(), hidden: false,
        append(child) { this.children.push(child); },
        querySelector(selector) { return this.children.find(c => c.classList?.contains(selector.slice(1))); },
        getAttribute: name => attributes.get(name), setAttribute: (name, value) => attributes.set(name, value),
    };
}
function card(id) {
    return {hidden: false, querySelector: () => id == null ? null : {getAttribute: () => String(id)}};
}
function row(name, ids, {limit = null, all = false} = {}) {
    const personal = limit === null ? null : {dataset: {limit: String(limit)}, classList: classes(all ? ['galleryAll'] : [])};
    const heading = control();
    const result = {
        dataset: {galleryRow: name}, classList: classes(), cards: ids.map(card), personal, heading,
        get actions() { return heading.children[0]; },
        get fold() { return this.actions.querySelector('.galleryFold'); },
        get more() { return this.actions?.querySelector('.galleryAllToggle'); },
        querySelector(selector) {
            if (selector === ':scope > .galleryPersonal') return personal;
            if (selector === ':scope > .galleryRepeatNotice') return this.notice;
            if (selector === '.galleryRepeatNotice button') return this.notice.button;
            if (selector === '.galleryAllToggle') return this.more;
            if (selector === '.galleryGrid' || selector === ':scope > :not(.galleryTitle)') return this.cards;
        },
        querySelectorAll: () => result.cards,
        insertBefore(notice, sibling) {
            assert.equal(sibling, this.cards);
            assert.equal(this.notice, undefined, 'each section can create at most one notice');
            this.notice = notice;
            notice.button.closest = selector => selector === '[data-gallery-row]' ? this : notice.button;
        },
    };
    heading.parentElement = result;
    heading.querySelector = () => personal ? null : {href: '/' + name, getAttribute: () => '/' + name};
    return result;
}
function sharedRows() {
    return [row('TrendingOrder', [1, 2, 3, 4, 5, 6]), row('dateAddedOrder', [6, 5, 4, 3, 2, 1]), row('mostWatchedOrder', [5, 3, 1, 6, 2, 4])];
}

// Run the real parser script and discovery.js against the same rows and storage.
function gallery(rows, {width = 1366, saved, blocked = false, folded = [], featured = null, home = true, backTo = null} = {}) {
    const stored = new Map(folded.map(name => ['avideo.gallery.fold.' + name, '1']));
    if (saved != null) stored.set(key, saved);
    const repeats = {name: 'galleryRepeats', type: 'checkbox', checked: /name="galleryRepeats" checked/.test(source)};
    const template = {content: {firstElementChild: {cloneNode() {
        const button = control();
        button.setAttribute('aria-expanded', 'false');
        return {button, hidden: false, querySelector: () => button};
    }}}};
    const options = {
        querySelectorAll: () => [],
        querySelector: selector => selector === '[name=galleryRepeats]' ? repeats : {value: 'comfortable', addEventListener() {}},
    };
    const sources = {...control(), addEventListener() {}};
    const bar = {
        dataset: {home: home ? '1' : '0', viewAll: 'View all', less: 'Show Less'},
        querySelector: selector => ({'.galleryOptions': options, '.gallerySources': sources,
            '[name=galleryRepeats]': repeats, '.galleryRepeatTemplate': template})[selector],
    };
    const listeners = {}, resize = [], style = {setProperty() {}};
    const root = {
        dataset: {}, classList: classes(), style,
        querySelector: selector => ({'.galleryToolbar': bar, '.gallery-featured-wrap': featured})[selector],
        querySelectorAll(selector) {
            if (selector === '[data-gallery-row]') return rows;
            if (selector === '.galleryTitle') return rows.map(r => r.heading);
            if (selector === '.galleryRepeatNotice button[aria-expanded=true]') {
                return rows.filter(r => r.notice?.button.getAttribute('aria-expanded') === 'true').map(r => r.notice.button);
            }
            return [];
        },
        addEventListener(name, handler, capture) { if (!capture) listeners[name] = handler; },
    };
    if (featured) Object.assign(featured, {classList: classes(['gallery-featured-wrap']), addEventListener() {}});
    let parser, ready, loads = 0;
    const context = vm.createContext({
        window: {addEventListener() {}, history: {state: {galleryPosition: backTo}}},
        performance: {getEntriesByType: () => [{type: 'back_forward'}]},
        document: {
            currentScript: {closest: () => root, previousElementSibling: bar},
            head: {append() {}}, body: {style}, createElement: control, createTextNode: text => ({text}),
            querySelector: selector => selector === '.galleryCards' ? root : null, getElementById: () => null,
            addEventListener(name, handler) { if (name === 'DOMContentLoaded') ready = handler; },
        },
        localStorage: {
            get length() { return stored.size; }, key: i => Array.from(stored.keys())[i],
            getItem(name) { if (blocked) throw Error('blocked'); return stored.get(name) ?? null; },
            setItem(name, value) { if (blocked) throw Error('blocked'); stored.set(name, String(value)); },
        },
        MutationObserver: class {
            constructor(fn) { parser = fn; }
            observe() {} takeRecords() {} disconnect() { parser = null; }
        },
        matchMedia: query => ({matches: width <= Number(query.match(/\d+/)?.[0]), addEventListener(_, fn) { resize.push(fn); }}),
        lazyImage: () => loads++, getComputedStyle: () => ({backgroundColor: 'rgb(255,255,255)'}),
        $: value => typeof value === 'function' ? value() : {on() {}, find: () => ({on() {}})},
    });
    vm.runInContext(early, context);
    parser?.();
    return {
        stored, repeats, get loads() { return loads; },
        state: () => rows.map(r => r.cards.map(c => c.hidden ? '-' : 'v').join('')),
        initialize() { ready?.(); vm.runInContext(discovery, context); },
        resize(size) { width = size; resize.forEach(fn => fn({matches: true})); },
        toggle(r) { listeners.click({target: r.notice.button}); },
        change(checked) { repeats.checked = checked; options.onchange({target: repeats}); },
    };
}
function run(rows, {showRepeats = false, ...options} = {}) {
    return gallery(rows, {...options, saved: showRepeats ? '1' : '0'}).state();
}

for (const [label, options, checked] of [
    ['new visitor', {}, true], ['explicit show', {saved: '1'}, true],
    ['explicit hide', {saved: '0'}, false], ['blocked storage', {blocked: true}, true],
]) {
    test(label + ' gets the same six-video sections during parsing and after initialization', () => {
        const rows = sharedRows();
        const page = gallery(rows, options);
        function check() {
            assert.equal(page.repeats.checked, checked);
            assert.deepEqual(page.state(), checked ? ['vvvvvv', 'vvvvvv', 'vvvvvv'] : ['vvvvvv', '------', '------']);
            assert.deepEqual(rows.map(r => !!r.notice && !r.notice.hidden), [false, !checked, !checked]);
            assert.equal(page.stored.get(key), options.saved);
        }
        check();
        page.initialize();
        check();
        for (const r of rows) {
            assert.ok(r.fold);
            assert.ok(r.actions.children.find(child => child.className === 'galleryMore'));
        }
        if (options.blocked) {
            page.change(false);
            assert.deepEqual(page.state(), ['vvvvvv', '------', '------']);
            assert.equal(page.stored.size, 0);
        }
    });
}

test('the exhausted style hides only the row content and keeps the heading and translated action available', () => {
    const css = fs.readFileSync(path.join(__dirname, '../plugin/Gallery/view/discovery.css'), 'utf8');
    assert.match(css, /\.galleryExhausted > :not\(\.galleryTitle, \.galleryRepeatNotice\)\s*\{\s*display: none !important/);
    assert.doesNotMatch(css, /\.galleryExhausted\s*\{[^}]*display:\s*none/);
    const notice = source.match(/<template class="galleryRepeatTemplate">([\s\S]*?)<\/template>/)[1];
    assert.match(notice, /<button type="button"[^>]+aria-expanded="false"/);
    for (const text of ['All videos in this section are already displayed above.', 'Show repeated videos', 'Hide repeated videos']) {
        assert.ok(notice.includes("__('" + text + "')"));
    }
});

test('a local reveal survives re-filtering and folding, remains reversible and never writes the global preference', () => {
    const rows = sharedRows();
    const [first, second, last] = rows;
    const page = gallery(rows, {saved: '0'});
    page.initialize();
    const notice = second.notice;
    page.toggle(second);
    assert.equal(notice.button.getAttribute('aria-expanded'), 'true');
    assert.deepEqual(page.state(), ['vvvvvv', 'vvvvvv', '------']);
    assert.equal(page.loads, 1);
    assert.equal(page.repeats.checked, false);
    assert.deepEqual([...page.stored], [[key, '0']]);
    second.fold.onclick();
    assert.equal(notice.hidden, true);
    assert.equal(second.classList.contains('galleryFolded'), true);
    assert.equal(page.stored.get('avideo.gallery.fold.dateAddedOrder'), '1');
    second.fold.onclick();
    first.fold.onclick();
    assert.equal(notice.hidden, true);
    assert.equal(last.notice.hidden, false);
    first.fold.onclick();
    for (const size of [390, 768, 998, 320, 1400]) page.resize(size);
    assert.equal(second.notice, notice);
    assert.equal(notice.hidden, false);
    assert.deepEqual(page.state(), ['vvvvvv', 'vvvvvv', '------']);
    page.toggle(second);
    assert.equal(notice.button.getAttribute('aria-expanded'), 'false');
    assert.deepEqual(page.state(), ['vvvvvv', '------', '------']);
    page.toggle(last);
    page.change(true);
    assert.equal(page.stored.get(key), '1');
    assert.deepEqual(page.state(), ['vvvvvv', 'vvvvvv', 'vvvvvv']);
    assert.ok(notice.hidden && last.notice.hidden);
    page.change(false);
    assert.equal(page.stored.get(key), '0');
    assert.deepEqual(page.state(), ['vvvvvv', '------', '------']);
});

test('empty rows stay empty, partial rows keep their order and an unidentifiable card is never a repeat', () => {
    const rows = [row('A', [1, 2]), row('B', []), row('C', [2, 4, 1, 3, null]), row('D', [3, 4])];
    const page = gallery(rows, {saved: '0'});
    page.initialize();
    assert.deepEqual(page.state(), ['vv', '', '-v-vv', '--']);
    assert.deepEqual(rows.map(r => r.classList.contains('galleryExhausted')), [false, false, false, true]);
    assert.ok(!rows[1].notice && !rows[2].notice);
    rows[3].cards.push(card(5));
    page.resize(390);
    assert.ok(rows[3].notice.hidden);
    assert.equal(page.state()[3], '--v');
    rows[3].cards.pop();
    page.resize(1024);
    assert.equal(rows[3].notice.hidden, false);
});

test('only visible personal cards claim their IDs across phone, tablet and desktop breakpoints', () => {
    const rows = [row('ContinueWatching', [1, 2, 3, 4, 5], {limit: 5}), row('TrendingOrder', [4, 5])];
    const page = gallery(rows, {saved: '0', width: 390});
    page.initialize();
    assert.deepEqual(page.state(), ['vv---', 'vv']);
    page.resize(820);
    assert.deepEqual(page.state(), ['vvvv-', '-v']);
    page.resize(1366);
    assert.deepEqual(page.state(), ['vvvvv', '--']);
    assert.equal(rows[1].notice.hidden, false);
    page.resize(390);
    assert.equal(rows[1].notice.hidden, true);
    page.change(true);
    assert.deepEqual(page.state(), ['vv---', 'vv']);
});

test('a local reveal stays active when a resize makes some of the repeated videos unique', () => {
    const rows = [row('ContinueWatching', [1, 2, 3, 4], {limit: 4}), row('A', [2, 3, 4]), row('B', [4, 5])];
    const page = gallery(rows, {saved: '0'});
    page.initialize();
    page.toggle(rows[1]);
    page.resize(390);
    assert.deepEqual(page.state(), ['vv--', 'vvv', '-v']);
    assert.equal(rows[1].notice.hidden, false);
    page.toggle(rows[1]);
    assert.deepEqual(page.state(), ['vv--', '-vv', '-v']);
    assert.equal(rows[1].notice.hidden, true);

    const back = gallery([row('ContinueWatching', [1, 2, 3, 4], {limit: 4}), row('A', [2, 3, 4])],
        {saved: '0', width: 390, backTo: {repeatRows: ['A']}});
    assert.deepEqual(back.state(), ['vv--', 'vvv']);
});

test('Back restores a local reveal before the first paint without changing the browser preference', () => {
    const page = gallery(sharedRows(), {saved: '0', backTo: {repeatRows: ['dateAddedOrder']}});
    assert.deepEqual(page.state(), ['vvvvvv', 'vvvvvv', '------']);
    page.initialize();
    assert.deepEqual(page.state(), ['vvvvvv', 'vvvvvv', '------']);
    assert.deepEqual([...page.stored], [[key, '0']]);
});

test('View all, Hide repeated videos and the phone limit work on a fully repeated personal row', () => {
    const personal = row('ForYou', [3, 2, 1], {limit: 3});
    const page = gallery([row('A', [1, 2, 3]), personal], {saved: '0', width: 360});
    page.initialize();
    assert.equal(personal.more.hidden, false);
    personal.more.onclick();
    assert.equal(page.state()[1], 'vvv');
    page.toggle(personal);
    assert.equal(page.state()[1], '---');
    assert.equal(personal.more.getAttribute('aria-expanded'), 'false');
    page.toggle(personal);
    assert.equal(page.state()[1], 'vv-');
});

test('the local button does not pick up an automatic change of the featured slide in other rows', () => {
    let active = '1';
    const featured = {hidden: false, querySelector: () => ({getAttribute: () => active})};
    const rows = [row('A', [1, 2]), row('B', [2]), row('C', [3])];
    const page = gallery(rows, {saved: '0', featured});
    page.initialize();
    active = '3';
    page.toggle(rows[1]);
    assert.deepEqual(page.state(), ['-v', 'v', 'v']);
});

test('an initially folded row has no notice until opened and internal lists never filter', () => {
    const rows = sharedRows();
    const page = gallery(rows, {saved: '0', folded: ['dateAddedOrder']});
    assert.equal(rows[1].notice, undefined);
    page.initialize();
    assert.equal(rows[1].notice, undefined);
    rows[1].fold.onclick();
    assert.equal(rows[1].notice.hidden, false);
    const listing = gallery(sharedRows(), {saved: '0', home: false});
    listing.initialize();
    listing.resize(390);
    assert.deepEqual(listing.state(), ['vvvvvv', 'vvvvvv', 'vvvvvv']);
});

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
    // Only a slide the viewer chose re-filters; the automatic cycle must not move the cards below.
    assert.match(discovery, /carousel\.on\('slide\.bs\.carousel', \(\) => \{ chosenSlide = performance\.now\(\) - slideInput < 1000; \}\)/);
    assert.match(discovery, /carousel\.on\('slid\.bs\.carousel', \(\) => \{\s*if \(chosenSlide\) filterRows\(\);/);
    assert.doesNotMatch(discovery, /carousel\.on\('slid\.bs\.carousel', filterRows\)/);
    // A live that ends hands its space to the featured videos: the rows are filtered again.
    assert.match(discovery, /if \(featured && featured\.hidden !== wasHidden\) filterRows\(\);/);
    assert.match(discovery, /window\.galleryFilterRows\(root, repeats\.checked, row => row\.classList\.contains\('galleryFolded'\), repeatRow\)/);
});
