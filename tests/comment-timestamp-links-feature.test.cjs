const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view/js/commentTimestamps.js'), 'utf8');

function setup({text = '', excluded = false, missing = false, reduced = true, legacy = false} = {}) {
    let parts = [text];
    let click, observe, scroll, focus;
    let duration = 0, position = 0, plays = 0, seeks = 0;
    const handlers = new Map();
    const element = {
        scrollIntoView(options) { scroll = options; },
        focus(options) { focus = options; }
    };
    const video = {
        el: () => element,
        duration: () => duration,
        currentTime(value) {
            if (value !== undefined) {
                position = value;
                seeks++;
            }
            return position;
        },
        play() { plays++; return Promise.resolve(); },
        on(name, callback) {
            if (!handlers.has(name)) handlers.set(name, new Set());
            handlers.get(name).add(callback);
        },
        off(name, callback) { handlers.get(name)?.delete(callback); }
    };
    const oldLink = {
        children: [],
        textContent: text,
        getAttribute: name => name === 'onclick' ? 'player.currentTime(30);' : null,
        replaceWith(value) {
            legacy = false;
            node.data = value;
            parts = [value];
        }
    };
    const comment = {
        nodeType: 1,
        closest: selector => selector === '.commentText' ? comment : (excluded || legacy ? {} : null),
        querySelectorAll: selector => legacy && selector === 'a[href="javascript:void(0)"]' ? [oldLink] : [],
        normalize() {}
    };
    const node = {
        data: text,
        parentElement: comment,
        replaceWith(...items) { parts = items; }
    };
    const area = {
        dataset: {},
        contains: () => true,
        querySelectorAll: () => [comment],
        addEventListener(name, callback) { if (name === 'click') click = callback; }
    };
    const document = {
        readyState: 'complete',
        getElementById: id => id === 'commentsArea' ? area : null,
        createElement(tag) { assert.equal(tag, 'a'); return {dataset: {}}; },
        createTreeWalker() {
            let available = true;
            return {currentNode: node, nextNode() { const result = available; available = false; return result; }};
        }
    };
    const window = {matchMedia: () => ({matches: reduced})};
    if (!missing) window.player = video;
    class MutationObserver {
        constructor(callback) { observe = callback; }
        observe(root, options) { assert.equal(root, area); assert.ok(options.childList && options.subtree); }
        takeRecords() {}
    }
    vm.runInNewContext(source, {$: ready => ready(), document, window, MutationObserver, NodeFilter: {SHOW_TEXT: 4}, console});
    return {
        parts: () => parts,
        legacy: () => legacy,
        addReply(value) {
            node.data = value;
            observe([{addedNodes: [comment]}]);
        },
        fallback() { window.videojs = {getPlayer: id => id === 'mainVideo' ? video : null}; },
        activate(seconds = '30', detail = 1) {
            const link = {dataset: {seek: seconds}, closest: () => link};
            let prevented = false;
            click({target: link, detail, preventDefault() { prevented = true; }});
            assert.ok(prevented);
        },
        fire(name) { for (const callback of [...(handlers.get(name) || [])]) callback({type: name}); },
        setDuration(value) { duration = value; },
        setPosition(value) { position = value; },
        position: () => position,
        plays: () => plays,
        seeks: () => seeks,
        focus: () => focus,
        scroll: () => scroll
    };
}

test('validates timestamp boundaries and preserves surrounding text literally', () => {
    const text = '<b> 0:30, 1:23 and 1:02:03. 10:99 1:2 1.2:34 12:345 60:01 a2:34 2:34x 1:60:01';
    const f = setup({text});
    const links = f.parts().filter(part => typeof part !== 'string');
    assert.deepEqual(links.map(link => [link.textContent, link.dataset.seek, link.href]), [
        ['0:30', '30', '#t=30'], ['1:23', '83', '#t=83'], ['1:02:03', '3723', '#t=3723']
    ]);
    assert.ok(links.every(link => link.className === 'commentTimestamp'));
    assert.equal(f.parts().map(part => typeof part === 'string' ? part : part.textContent).join(''), text);
});

test('leaves ordinary text and excluded content unchanged', () => {
    assert.deepEqual(setup({text: 'Great explanation'}).parts(), ['Great explanation']);
    assert.deepEqual(setup({text: '0:30', excluded: true}).parts(), ['0:30']);
});

test('restores legacy links and only creates valid links with a player', () => {
    const absent = setup({text: '0:30', legacy: true, missing: true});
    assert.equal(absent.legacy(), false);
    assert.deepEqual(absent.parts(), ['0:30']);
    const valid = setup({text: '0:30', legacy: true});
    assert.equal(valid.legacy(), false);
    assert.equal(valid.parts()[1].dataset.seek, '30');
    assert.deepEqual(setup({text: '10:99', legacy: true}).parts(), ['10:99']);
});

test('does nothing without a player and links later replies once the player exists', () => {
    const f = setup({text: 'see 0:30', missing: true});
    assert.deepEqual(f.parts(), ['see 0:30']);
    f.activate();
    assert.equal(f.plays(), 0);
    f.fallback();
    f.addReply('replay 0:06');
    assert.equal(f.parts()[1].dataset.seek, '6');
});

test('seeks once on metadata and preserves a subsequent viewer seek', () => {
    const f = setup();
    f.activate();
    assert.equal(f.plays(), 1);
    assert.equal(f.position(), 0);
    assert.equal(f.scroll().block, 'center');
    assert.equal(f.scroll().behavior, 'auto');
    f.setDuration(45);
    f.fire('loadedmetadata');
    assert.equal(f.position(), 30);
    f.setPosition(5);
    f.fire('canplay');
    f.fire('loadedmetadata');
    assert.equal(f.position(), 5);
    assert.equal(f.seeks(), 1);
});

test('canplay can complete a pending seek if it arrives first', () => {
    const f = setup();
    f.activate();
    f.setDuration(45);
    f.fire('canplay');
    f.fire('loadedmetadata');
    assert.equal(f.position(), 30);
    assert.equal(f.seeks(), 1);
});

test('seeks at once when the length is known, clamps and lets the latest request win', () => {
    const f = setup({reduced: false});
    f.activate('30');
    f.activate('6');
    f.setDuration(45);
    f.fire('loadedmetadata');
    assert.equal(f.position(), 6);
    assert.equal(f.seeks(), 1);
    assert.equal(f.scroll().behavior, 'smooth');
    f.activate('83');
    assert.equal(f.position(), 45);
    f.activate('bad');
    assert.equal(f.plays(), 3);
});

test('keyboard activation moves focus to the player', () => {
    const f = setup();
    f.setDuration(45);
    f.activate('30', 1);
    assert.equal(f.focus(), undefined);
    f.activate('6', 0);
    assert.equal(f.focus().preventScroll, true);
    assert.equal(f.position(), 6);
});
