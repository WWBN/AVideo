const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'videoComments.php'), 'utf8');

function load(sort, order) {
    const start = source.indexOf('function movePinnedCommentsFirst');
    const end = source.indexOf('function changeCommentSort', start);
    assert.ok(start >= 0 && end > start, 'pin ordering function is missing');
    const cards = order.map(([id, pinned]) => ({id, pinned}));
    const area = {
        querySelectorAll() { return cards.filter(c => c.pinned); },
        get firstElementChild() { return cards[0] || null; },
        insertBefore(card, next) {
            cards.splice(cards.indexOf(card), 1);
            cards.splice(next ? cards.indexOf(next) : cards.length, 0, card);
        }
    };
    cards.forEach(card => Object.defineProperty(card, 'nextElementSibling', {
        get() { return cards[cards.indexOf(card) + 1] || null; }
    }));
    const context = {commentSort: sort, document: {getElementById: () => area}};
    vm.runInNewContext(source.slice(start, end) + '\nthis.run = movePinnedCommentsFirst;', context);
    return {run: context.run, ids: () => cards.map(c => c.id)};
}

test('popular mode moves pinned cards first and keeps their relative order', () => {
    const f = load('likes', [[1, false], [2, true], [3, false], [4, true]]);
    f.run();
    assert.deepEqual(f.ids(), [2, 4, 1, 3]);
});

test('newest mode also keeps pinned cards first', () => {
    const f = load('created', [[1, false], [2, true], [3, false]]);
    f.run();
    assert.deepEqual(f.ids(), [2, 1, 3]);
});

test('the toggle posts the likes sort only for top-level popular requests', () => {
    assert.ok(source.includes("popular ? 'POST' : 'GET'"));
    assert.ok(source.includes("likes: 'DESC'"));
});
