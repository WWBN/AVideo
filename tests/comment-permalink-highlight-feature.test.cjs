const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'videoComments.php'), 'utf8');
const start = source.indexOf('var lastLoadedPage = 0;');
const end = source.indexOf('function saveComment()', start);
assert.ok(start >= 0 && end > start);
const script = source.slice(start, end).replace(/<\?php printJSString\('([^']+)'\); \?>/g, (_, text) => JSON.stringify(text));

function fixture(hash, reduced = false) {
    const requests = [];
    const cards = new Map();
    const events = [];
    let timer;
    let status = '';
    let parent;
    const empty = { length: 0, removeClass() { return this; }, addClass() { return this; }, stop() { return this; }, show() { return this; }, siblings() { return this; }, children() { return this; }, prop() { return this; }, toggle() { return this; }, empty() { return this; }, find() { return this; } };
    const area = { ...empty, length: 1, show() { events.push('open'); return this; }, children(selector) { return selector === '.commentCard' ? {length: 0} : empty; } };
    function $(selector) {
        if (typeof selector !== 'string') return selector;
        if (selector === '#commentStatus') return { text(value) { status = value; } };
        if (selector === '#commentsArea .commentCard') return {length: cards.size};
        if (selector === '#commentsArea .commentHighlight') return { removeClass() { for (const card of cards.values()) card.highlight = false; } };
        if (selector.includes('.allReplies:not')) return parent ? [parent] : [];
        if (selector.startsWith('#commentsArea .commentCard#comment_')) return cards.get(Number(selector.split('_').pop())) || empty;
        return empty;
    }
    $.ajax = options => requests.push(options);
    const ctx = {
        $, location: {hash}, window: {matchMedia: () => ({matches: reduced})}, webSiteRootURL: '/', commentVideos_id: 1,
        addQueryStringParameter: (url, key, value) => url + '&' + key + '=' + value,
        setTimeout(fn, ms) { timer = fn; assert.equal(ms, 3000); return 1; }, clearTimeout() { timer = undefined; },
        addComment(row, parentId) {
            const card = {length: 1, highlight: false, parents: () => parentId ? area : empty,
                attr(name, value) { assert.equal(name, 'tabindex'); assert.equal(value, '-1'); return this; },
                addClass(name) { assert.equal(name, 'commentHighlight'); this.highlight = true; return this; },
                removeClass() { this.highlight = false; },
                0: {scrollIntoView(opts) { events.push([row.id, opts.block, opts.behavior]); }, focus(opts) { assert.equal(opts.preventScroll, true); events.push('focus'); }}
            };
            cards.set(row.id, card);
            if (row.replies) parent = {closest: selector => selector === '.commentCard' ? {attr: () => 'comment_' + row.id} : {siblings: () => area}, find: () => ({text: () => String(row.replies)})};
        }
    };
    vm.runInNewContext(script, ctx);
    function respond(rows, total, hiddenRows = 0) {
        const request = requests.shift();
        assert.ok(request, 'expected a pending comment request');
        request.success({rows, total, rowCount: 10, hiddenRows});
        request.complete();
    }
    return {ctx, cards, requests, events, respond, status: () => status, expire: () => timer()};
}

test('accepts only safe positive comment numbers outside My Comments', () => {
    const {ctx} = fixture('#comment_42');
    assert.equal(ctx.parseCommentHash(), 42);
    for (const hash of ['', '#foo', '#comment_0', '#comment_-2', '#comment_1x', '#comment_1.2', '#comment_9007199254740993']) {
        ctx.location.hash = hash;
        assert.equal(ctx.parseCommentHash(), 0);
    }
    ctx.location.hash = '#comment_42';
    ctx.refreshMyComments = () => {};
    assert.equal(ctx.parseCommentHash(), 0);
});

test('continues after a filtered page, focuses once and removes the highlight', () => {
    const f = fixture('#comment_9');
    f.ctx.resetCommentTarget();
    f.ctx.getComments(0, 1);
    f.respond([], 11, 10);
    assert.ok(f.requests[0].url.endsWith('&comments_id=0&current=2'));
    f.respond([{id: 9}], 11);
    assert.equal(f.ctx.lastLoadedPage, 2);
    assert.equal(f.cards.get(9).highlight, true);
    f.ctx.resolveCommentTarget();
    assert.deepEqual(f.events, [[9, 'center', 'smooth'], 'focus']);
    f.expire();
    assert.equal(f.cards.get(9).highlight, false);
});

test('loads reply pages, opens the thread before focus and respects reduced motion', () => {
    const f = fixture('#comment_33', true);
    f.ctx.resetCommentTarget();
    f.ctx.getComments(0, 1);
    f.respond([{id: 7, replies: 11}], 1);
    assert.ok(f.requests[0].url.endsWith('&comments_id=7&current=1'));
    f.respond([{id: 34}], 11);
    assert.ok(f.requests[0].url.endsWith('&comments_id=7&current=2'));
    f.respond([{id: 33}], 11);
    assert.deepEqual(f.events, ['open', 'open', [33, 'center', 'auto'], 'focus']);
    assert.equal(f.cards.get(33).highlight, true);
    f.ctx.location.hash = '#foo';
    f.ctx.resetCommentTarget();
    assert.equal(f.cards.get(33).highlight, false);
    assert.equal(f.requests.length, 0);
});

test('missing links stop quietly and a changed hash starts a fresh search', () => {
    const f = fixture('#comment_999999');
    f.ctx.resetCommentTarget();
    f.ctx.getComments(0, 1);
    f.respond([{id: 8, replies: 1}], 1);
    f.respond([], 1);
    assert.equal(f.requests.length, 0);
    assert.ok(f.status());
    assert.deepEqual(f.events, ['open']);
    f.ctx.location.hash = '#comment_8';
    f.ctx.resetCommentTarget();
    assert.equal(f.status(), '');
    assert.equal(f.cards.get(8).highlight, true);
});

test('bounds automatic requests and ignores unrelated hashes', () => {
    const f = fixture('#foo');
    f.ctx.resetCommentTarget();
    f.ctx.getComments(0, 1);
    f.respond([{id: 1}], 10000);
    assert.equal(f.requests.length, 0);
    f.ctx.location.hash = '#comment_999999';
    f.ctx.resetCommentTarget();
    for (let i = 0; i < 50; i++) f.respond([{id: i + 2}], 10000);
    assert.equal(f.requests.length, 0);
    assert.ok(f.status());
    assert.deepEqual(f.events, []);
});
