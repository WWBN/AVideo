const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'videoComments.php'), 'utf8');
const css = fs.readFileSync(path.join(__dirname, '..', 'view', 'css', 'comments.css'), 'utf8');

function section(from, to) {
    const start = source.indexOf(from);
    const end = source.indexOf(to, start);
    assert.ok(start >= 0 && end > start, from);
    return source.slice(start, end);
}

test('the translated heading precedes the sort controls', () => {
    const heading = section('<h3 id="commentsHeading"', '<div id="commentSortToggle"');
    assert.ok(heading.includes("htmlspecialchars(__('Comments'), ENT_QUOTES, 'UTF-8')"));
    assert.ok(heading.includes('id="commentsCount" class="badge"'));
    assert.ok(heading.includes('display:none'));
    assert.ok(heading.includes('fa-comments" aria-hidden="true"'));
    assert.ok(!heading.includes('tabindex'));
});

test('the older section title is hidden when the new heading follows it', () => {
    assert.ok(css.includes('.videoDetailsSectionTitle:has(~ #commentsHeading)'));
    const rule = css.slice(css.indexOf('.videoDetailsSectionTitle:has(~ #commentsHeading)'));
    assert.ok(rule.slice(0, rule.indexOf('}')).includes('display: none'));
});

function discussion() {
    const cards = new Map();
    const state = {badge: '', visible: false, status: '', more: false};
    let request;
    function $(selector) {
        const id = typeof selector === 'string' && selector.startsWith('#comment_') ? Number(selector.slice(9)) : selector;
        return {
            length: selector === '#commentsArea > .commentCard' ? [...cards.values()].filter(parent => !parent).length : 0,
            text(value) {
                if (selector === '#commentsCount') state.badge = String(value);
                if (selector === '#commentStatus') state.status = value;
                return this;
            },
            toggle(value) {
                if (selector === '#commentsCount') state.visible = value;
                if (selector === '#commentLoadMoreBtn') state.more = value;
                return this;
            },
            prop() { return this; },
            show() { if (selector === '#commentLoadMoreBtn') state.more = true; },
            val() { return ''; },
            empty() { if (selector === '#commentsArea') cards.clear(); },
            find() { return {length: cards.size}; },
            parent() { return {is: name => name === '#commentsArea' && cards.get(id) === 0}; },
            slideUp(speed, done) { done.call(id); },
            remove() { cards.delete(Number(id)); }
        };
    }
    $.ajax = options => { request = options; };
    const context = vm.createContext({
        $, webSiteRootURL: '', addQueryStringParameter: url => url,
        addComment(row, parent) {
            cards.set(row.id, parent);
            for (const reply of row.responses || []) cards.set(reply.id, row.id);
        },
        movePinnedCommentsFirst() {}, resolveCommentTarget() {},
        modal: {showPleaseWait() {}, hidePleaseWait() {}},
        avideoResponse() {}, empty: value => !value,
        swal: () => ({then: callback => callback(true)})
    });
    let script = section('var lastLoadedPage = 0;', 'function copyCommentLink(') +
        section('function getComments(comments_id, page, forTarget)', 'function editComment(id)') +
        section('var commentSavePending = false;', 'function pinComment(');
    let start;
    while ((start = script.indexOf('<?php')) !== -1) {
        const end = script.indexOf('?>', start);
        assert.ok(end > start);
        const php = script.slice(start, end);
        const first = php.indexOf("'");
        const last = php.lastIndexOf("'");
        const label = first >= 0 && last > first ? JSON.stringify(php.slice(first + 1, last)) : '';
        script = script.slice(0, start) + label + script.slice(end + 2);
    }
    vm.runInContext(script, context);
    return {
        state, context,
        load(page, total, rows, hiddenRows = 0, parent = 0, target = false) {
            context.getComments(parent, page, target);
            request.success({total, rowCount: 10, rows, hiddenRows});
            request.complete();
        },
        fail() {
            context.getComments(0, 1);
            request.error();
            request.complete();
        },
        save(parent = 0, edit = 0, error = false) {
            context._saveComment('A discussion comment', 1, parent, edit);
            request.success({error, comment: {id: edit || (parent ? 51 : 50)}, replyed_to: parent});
            request.complete();
        },
        remove(id, error = false) {
            context.deleteComment(id);
            request.success({error});
        }
    };
}

const rows = count => Array.from({length: count}, (_, i) => ({id: i + 1}));

test('ordinary pages use the server total and reply loads leave it alone', () => {
    const d = discussion();
    d.load(1, '32', rows(10));
    assert.equal(d.state.badge, '32');
    assert.equal(d.state.visible, true);
    d.load(1, 1, [{id: 40}], 0, 1);
    d.load(1, 1, [{id: 41}], 0, 1, true);
    assert.equal(d.state.badge, '32');
    d.save(1);
    d.save(0, 1);
    d.remove(51);
    d.save(0, 0, true);
    d.remove(1, true);
    assert.equal(d.state.badge, '32');
    d.save();
    assert.equal(d.state.badge, '33');
    d.remove(50);
    assert.equal(d.state.badge, '32');
});

test('a short page hides an uncertain total until the final page', () => {
    const d = discussion();
    d.load(1, 11, rows(9));
    assert.equal(d.state.more, true);
    assert.equal(d.state.visible, false);
    d.load(2, 11, []);
    assert.equal(d.state.badge, '9');
    assert.equal(d.state.visible, true);
    d.load(1, 1, []);
    assert.equal(d.state.status, '');
    assert.equal(d.state.visible, false);
});

test('filtered pages retain pagination and exclude nested replies from the final count', () => {
    const d = discussion();
    d.load(1, 12, [], 10);
    assert.equal(d.state.more, true);
    assert.equal(d.state.visible, false);
    assert.equal(d.state.status, '');
    d.load(2, 12, [{id: 11, responses: [{id: 21}, {id: 22}]}], 1);
    assert.equal(d.state.badge, '1');
    assert.equal(d.state.visible, true);
    d.remove(21);
    assert.equal(d.state.badge, '1');
    d.remove(11);
    assert.equal(d.state.visible, false);
    d.load(1, 3, [], 3);
    assert.equal(d.state.status, 'No comments yet');
    assert.equal(d.state.visible, false);
    d.load(1, 2, rows(2));
    assert.equal(d.state.badge, '2');
});

test('failed initial loads preserve an unknown count until recovery', () => {
    const d = discussion();
    d.fail();
    d.save();
    assert.equal(d.state.status, 'An error occurred');
    assert.equal(d.state.visible, false);
    d.load(1, 0, []);
    assert.equal(d.state.status, 'No comments yet');
    assert.equal(d.state.visible, false);
    d.save();
    assert.equal(d.state.status, '');
    assert.equal(d.state.badge, '1');
    assert.equal(d.state.visible, true);
    d.remove(50);
    assert.equal(d.state.visible, false);
    d.context.updateCommentsCount(-1);
    assert.equal(d.state.badge, '0');
    d.context.updateCommentsCount('12 invalid');
    assert.equal(d.state.visible, false);
});
