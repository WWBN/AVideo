const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'plugin', 'Bookmark', 'script.js'), 'utf8');

function element() {
    const attrs = new Map();
    return {
        dataset: {}, style: {}, children: [], events: {}, offsetWidth: 40,
        classList: {toggle(name, value) { this[name] = value; }},
        setAttribute(key, value) { attrs.set(key, value); },
        getAttribute(key) { return attrs.get(key) ?? null; },
        removeAttribute(key) { attrs.delete(key); },
        addEventListener(name, callback) { this.events[name] = callback; },
        appendChild(child) { this.children.push(child); child.parentNode = this; },
        remove() {
            if (this.parentNode) {
                this.parentNode.children = this.parentNode.children.filter(child => child !== this);
                this.parentNode = null;
            }
        },
        querySelectorAll(selector) { return this.children.filter(child => '.' + child.className === selector); },
        getBoundingClientRect() { return {left: 20, width: 200}; }
    };
}

function setup(chapters) {
    const root = element();
    const bar = element();
    const control = element();
    root.querySelector = () => control;
    control.querySelector = () => bar;
    const items = (chapters || []).map(chapter => {
        const item = element();
        item.dataset.chapterStart = String(chapter.start);
        return item;
    });
    const events = {};
    const player = {
        time: 0, length: NaN,
        ready(callback) { callback(); }, el: () => root,
        duration() { return this.length; }, currentTime() { return this.time; },
        on(name, callback) { assert.equal(events[name], undefined); events[name] = callback; },
        one(name, callback) { events[name] = callback; }
    };
    const document = {
        readyState: 'complete', addEventListener() {}, createElement: element,
        querySelectorAll: selector => selector === '.bookmark-chapter-item' ? items : []
    };
    const context = vm.createContext({
        window: {player, avideoChapters: chapters, videojs: {formatTime: time => '0:' + String(time).padStart(2, '0')}},
        document,
        MutationObserver: class {
            constructor(callback) { events.label = callback; }
            observe() {}
            disconnect() { delete events.label; }
        }
    });
    const run = () => vm.runInContext(source, context);
    run();
    return {bar, control, items, events, player, run};
}

const chapters = [0, 10, 25, 40].map((start, index) => ({start, title: ['Opening', 'First steps', 'Deep dive', 'Summary'][index]}));

test('waits for metadata, redraws proportionally and initializes once', () => {
    const {bar, events, player, run} = setup(chapters);
    run();
    assert.equal(bar.children.length, 0);
    assert.equal(typeof events.loadedmetadata, 'function');
    player.length = 45;
    events.loadedmetadata();
    events.durationchange();
    assert.equal(bar.children.length, 3);
    bar.children.forEach((tick, index) => {
        assert.equal(tick.className, 'avideo-chapter-tick');
        assert.equal(tick.getAttribute('aria-hidden'), 'true');
        assert.ok(Math.abs(parseFloat(tick.style.left) - chapters[index + 1].start / 45 * 100) < 0.001);
    });
    player.length = 20;
    events.durationchange();
    assert.equal(bar.children.length, 1);
    assert.equal(bar.children[0].style.left, '50%');
    player.length = Infinity;
    events.durationchange();
    assert.equal(bar.children.length, 0);
});

test('mouse and touch use bar geometry, preserve literal titles and dismiss previews', () => {
    const {bar, control, player, events} = setup([{start: 10, title: '<b>A & B</b>'}, {start: 40, title: 'Last'}]);
    const tips = () => bar.querySelectorAll('.avideo-chapter-tip');
    player.length = 45;
    events.loadedmetadata();
    control.events.mousemove({clientX: 21});
    assert.equal(tips().length, 0);
    control.events.mousemove({clientX: 80});
    assert.equal(tips()[0].textContent, '<b>A & B</b>');
    control.events.mousemove({clientX: 210});
    assert.equal(tips().length, 1);
    assert.equal(tips()[0].textContent, 'Last');
    control.events.mouseleave();
    assert.equal(tips().length, 0);
    control.events.touchstart({touches: [{clientX: 80}]});
    assert.equal(tips()[0].textContent, '<b>A & B</b>');
    control.events.touchmove({touches: [{clientX: 240}]});
    assert.equal(tips()[0].textContent, 'Last');
    control.events.touchend();
    assert.equal(tips().length, 0);
});

test('seeks and exact boundaries synchronize the active row and accessible time', () => {
    const {items, events, player, bar} = setup(chapters);
    for (const [time, index] of [[0, 0], [9.99, 0], [10, 1], [26, 2], [40, 3], [5, 0]]) {
        player.time = time;
        events.seeked();
        events.timeupdate();
        assert.deepEqual(items.filter(item => item.classList.active), [items[index]]);
        assert.deepEqual(items.filter(item => item.getAttribute('aria-current') === 'true'), [items[index]]);
        assert.ok(bar.getAttribute('aria-valuetext').endsWith(chapters[index].title));
    }
    bar.setAttribute('aria-valuetext', '0:05 of 0:45');
    events.label();
    events.label();
    assert.equal(bar.getAttribute('aria-valuetext'), '0:05 of 0:45 — Opening');
    events.dispose();
    assert.equal(events.label, undefined);
});

test('no chapters leave player and slider untouched', () => {
    for (const data of [undefined, []]) {
        const {events, bar} = setup(data);
        assert.deepEqual(events, {});
        assert.equal(bar.getAttribute('aria-valuetext'), null);
    }
});
