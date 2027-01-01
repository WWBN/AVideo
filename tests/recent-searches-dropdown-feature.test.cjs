const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view/js/searchHistory.js'), 'utf8');
const key = 'avideo.searchHistory';

function fixture(initial, query = '', withFilters = false, viewport) {
    function element() {
        return {
            value: '', hidden: true, children: [], attrs: {}, events: {},
            addEventListener(name, fn) { this.events[name] = fn; },
            setAttribute(name, value) { this.attrs[name] = value; },
            getAttribute(name) { return this.attrs[name] ?? null; },
            removeAttribute(name) { delete this.attrs[name]; },
            appendChild(child) { this.children.push(child); },
            replaceChildren() { this.children = []; },
            get firstElementChild() { return this.children[0]; },
            click() { this.events.click(); },
            scrollIntoView() {}
        };
    }
    const input = element();
    const menu = element();
    menu.dataset = {clearLabel: 'Clear'};
    menu.style = {setProperty(name, value) { this[name] = value; }};
    menu.getBoundingClientRect = () => ({top: 120});
    const form = element();
    const filterButton = withFilters ? element() : null;
    const document = element();
    document.defaultView = {visualViewport: viewport};
    document.activeElement = input;
    document.createElement = element;
    document.getElementById = id => ({searchForm: form, searchFormInput: input, searchHistoryMenu: menu, filterButton})[id];
    const data = new Map([[key, initial]]);
    const localStorage = {
        getItem: name => data.get(name) ?? null,
        setItem: (name, value) => data.set(name, value),
        removeItem: name => data.delete(name)
    };
    const submitted = [];
    function $(target) {
        if (typeof target === 'function') return target();
        return {
            on(name, fn) { if (target === form) form.events[name] = fn; },
            trigger(name) {
                assert.equal(target, form);
                assert.equal(name, 'submit');
                submitted.push(input.value);
                form.events['submit.searchHistory']({});
            }
        };
    }
    vm.runInNewContext(source, {document, $, localStorage, getSearchParam: () => query, isMediaSiteURL: term => term === 'media.example/watch'});
    function submit(term) {
        input.value = term;
        form.events.submit();
    }
    function press(key) {
        let prevented = false;
        input.events.keydown({key, preventDefault() { prevented = true; }, stopPropagation() {}});
        return prevented;
    }
    return {input, menu, form, filterButton, data, localStorage, submit, press, submitted, terms: () => JSON.parse(data.get(key))};
}

test('records URL searches and keeps the eight newest distinct submitted terms', () => {
    const f = fixture('invalid', '  Lab  ');
    assert.deepEqual(f.terms(), ['Lab']);
    for (const term of [' ', 'https://example.org', '//example.org', 'www.example.org', 'media.example/watch']) f.submit(term);
    assert.deepEqual(f.terms(), ['Lab']);
    for (let i = 0; i < 10; i++) f.submit('term' + i);
    f.submit(' TERM5 ');
    assert.deepEqual(f.terms(), ['TERM5', 'term9', 'term8', 'term7', 'term6', 'term4', 'term3', 'term2']);
});

test('renders stored values as text and supports navigation, submission and clearing', () => {
    const f = fixture(JSON.stringify([null, {}, 'Science', 'science', '<b>Lab</b>', 'https://example.org']));
    const {input, menu, press} = f;
    input.events.focus();
    assert.equal(menu.hidden, false);
    assert.deepEqual(menu.children.map(row => row.firstElementChild.textContent), ['Science', '<b>Lab</b>', 'Clear']);
    for (const row of menu.children) {
        assert.equal(row.attrs.role, 'presentation');
        assert.equal(row.firstElementChild.attrs.role, 'option');
        assert.equal(row.firstElementChild.type, 'button');
        assert.equal(row.firstElementChild.tabIndex, -1);
    }
    assert.equal(press('Enter'), false);
    assert.equal(press('ArrowDown'), true);
    const first = menu.children[0].firstElementChild;
    assert.ok(first.id);
    assert.equal(input.attrs['aria-activedescendant'], first.id);
    assert.equal(first.attrs['aria-selected'], 'true');
    press('ArrowDown');
    assert.equal(first.attrs['aria-selected'], 'false');
    assert.equal(menu.children[1].firstElementChild.attrs['aria-selected'], 'true');
    press('Escape');
    assert.equal(menu.hidden, true);
    assert.equal(input.attrs['aria-activedescendant'], undefined);
    press('ArrowDown');
    press('ArrowDown');
    assert.equal(press('Enter'), true);
    assert.deepEqual(f.submitted, ['<b>Lab</b>']);
    assert.deepEqual(f.terms(), ['<b>Lab</b>', 'Science']);
    input.events.click();
    assert.equal(menu.hidden, true);
    input.value = '';
    input.events.input();
    assert.equal(press('Tab'), false);
    assert.equal(menu.hidden, true);
    input.events.focus();
    press('ArrowUp');
    press('Enter');
    assert.equal(f.data.has(key), false);
    input.events.click();
    assert.equal(menu.hidden, true);
});

test('history leaves an expanded filter panel and its Escape handler alone', () => {
    const f = fixture('["lab"]', '', true);
    f.filterButton.setAttribute('aria-expanded', 'true');
    f.input.events.focus();
    assert.equal(f.menu.hidden, true);
    assert.equal(f.press('ArrowDown'), false);
    assert.equal(f.press('Escape'), false);
    f.filterButton.setAttribute('aria-expanded', 'false');
    f.input.events.focus();
    assert.equal(f.menu.hidden, false);
});

test('blocked storage leaves ordinary search available', () => {
    const f = fixture('[]');
    const blocked = () => { throw new Error('Storage disabled'); };
    f.localStorage.getItem = blocked;
    f.localStorage.setItem = blocked;
    f.submit('lab');
    f.input.value = '';
    f.input.events.focus();
    assert.equal(f.menu.hidden, true);
    assert.equal(f.press('Enter'), false);
});

test('an open full history follows the visible area as the phone keyboard opens', () => {
    const listeners = new Map();
    const viewport = {
        height: 844, offsetTop: 0,
        addEventListener(name, fn) { listeners.set(name, fn); },
        removeEventListener(name, fn) {
            assert.equal(listeners.get(name), fn);
            listeners.delete(name);
        }
    };
    const f = fixture(JSON.stringify(Array.from({length: 8}, (_, i) => 'term' + i)), '', false, viewport);
    assert.equal(listeners.size, 0);
    f.input.events.focus();
    assert.equal(f.menu.children.length, 9);
    assert.equal(f.menu.style['--search-history-space'], '716px');
    viewport.height = 380;
    listeners.get('resize')();
    assert.equal(f.menu.style['--search-history-space'], '252px');
    viewport.offsetTop = 20;
    listeners.get('scroll')();
    assert.equal(f.menu.style['--search-history-space'], '272px');
    f.press('Escape');
    assert.equal(listeners.size, 0);
    viewport.height = 844;
    viewport.offsetTop = 0;
    f.input.events.click();
    assert.equal(f.menu.style['--search-history-space'], '716px');
    f.menu.children[8].firstElementChild.click();
    assert.equal(listeners.size, 0);
    assert.equal(f.data.has(key), false);
});
