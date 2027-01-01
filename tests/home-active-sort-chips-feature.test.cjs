const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view/videosList.php'), 'utf8');
const css = fs.readFileSync(path.join(__dirname, '..', 'view/css/videosList.css'), 'utf8');

function fixture() {
    const start = source.indexOf('function updateVideosListChips()');
    const end = source.indexOf('$(function () {', start);
    assert.ok(start >= 0 && end > start, 'missing chip renderer');
    class Element {
        constructor(tag) {
            this.tag = tag;
            this.dataset = {};
            this.attributes = {};
            this.children = [];
            this.textContent = '';
        }
        append(...nodes) {
            for (const node of nodes) {
                node.parentElement = this;
                this.children.push(node);
            }
        }
        prepend(node) {
            node.parentElement = this;
            this.children.unshift(node);
        }
        remove() {
            const siblings = this.parentElement.children;
            siblings.splice(siblings.indexOf(this), 1);
        }
        querySelector(selector) {
            return this.children.find(node => selector === '[data-control="' + node.dataset.control + '"]');
        }
        setAttribute(key, value) { this.attributes[key] = value; }
        get firstElementChild() { return this.children[0]; }
        get lastElementChild() { return this.children[this.children.length - 1]; }
        get childElementCount() { return this.children.length; }
    }
    const row = new Element('div');
    const sortBy = {selectedIndex: 0, options: [{value: 'titleAZ'}, {value: 'views_count'}, {value: 'newest'}]};
    const rowCount = {selectedIndex: 0, options: [{value: '25', text: '25'}, {value: '-1', text: 'All'}]};
    const nodes = {videosListChips: row, sortBy, rowCount};
    const context = {
        document: {getElementById: id => nodes[id], createElement: tag => new Element(tag)},
        videosListChipOptions: {
            defaults: {sortBy: 'titleAZ', rowCount: '25'},
            labels: {sortBy: 'Sort by', rowCount: 'Items per page'},
            sortLabels: {titleAZ: 'Title (A-Z)', views_count: 'Most watched', newest: '<b>Newest</b>'},
            reset: 'Reset'
        }
    };
    vm.runInNewContext(source.slice(start, end), context);
    return {row, sortBy, rowCount, update: context.updateVideosListChips};
}

test('only non-default controls have chips and refreshing preserves the buttons', () => {
    const {row, sortBy, rowCount, update} = fixture();
    update();
    assert.equal(row.hidden, true);
    assert.equal(row.childElementCount, 0);
    rowCount.selectedIndex = 1;
    update();
    assert.equal(row.hidden, false);
    const count = row.firstElementChild;
    assert.equal(count.firstElementChild.textContent, 'Items per page: All');
    sortBy.selectedIndex = 1;
    update();
    const sort = row.firstElementChild;
    assert.equal(sort.firstElementChild.textContent, 'Sort by: Most watched');
    assert.equal(sort.lastElementChild.tag, 'button');
    assert.equal(sort.lastElementChild.type, 'button');
    assert.equal(sort.lastElementChild.attributes['aria-label'], 'Reset Sort by: Most watched');
    update();
    assert.equal(row.childElementCount, 2);
    assert.equal(row.firstElementChild, sort);
    assert.equal(row.lastElementChild, count);
    sortBy.selectedIndex = 2;
    update();
    assert.equal(sort.firstElementChild.textContent, 'Sort by: <b>Newest</b>');
    assert.equal(sort.firstElementChild.childElementCount, 0);
    assert.equal(sort.lastElementChild.attributes['aria-label'], 'Reset Sort by: <b>Newest</b>');
    sortBy.selectedIndex = 0;
    update();
    assert.equal(row.childElementCount, 1);
    assert.equal(row.firstElementChild, count);
    rowCount.selectedIndex = 0;
    update();
    assert.equal(row.hidden, true);
    assert.equal(row.childElementCount, 0);
});

test('missing selections do not leave stale chips', () => {
    const {row, sortBy, update} = fixture();
    sortBy.selectedIndex = 1;
    update();
    sortBy.selectedIndex = -1;
    update();
    assert.equal(row.hidden, true);
});

test('the toolbar is followed by a hidden live group with wrapping and keyboard focus styles', () => {
    const toolbar = source.indexOf('class="videosListToolbar"');
    const chips = source.indexOf('id="videosListChips"');
    const status = source.indexOf('id="videosListStatus"');
    assert.ok(toolbar >= 0 && toolbar < chips && chips < status);
    const group = source.slice(chips, status);
    assert.ok(group.includes('aria-live="polite"') && group.includes('role="group"') && group.includes('hidden'));
    assert.match(css, /\.videosListChips\s*\{[^}]*flex-wrap:\s*wrap/);
    assert.match(css, /\.videosListChips\[hidden\]\s*\{[^}]*display:\s*none/);
    assert.match(css, /\.videosListChipReset:focus-visible\s*\{[^}]*outline:/);
});
