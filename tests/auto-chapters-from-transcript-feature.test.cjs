const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'plugin', 'Bookmark', 'editorVideo.php'), 'utf8');
const start = source.indexOf('function suggestedChapterTimes(');
const end = source.indexOf('function updateChapterControls(', start);
assert.ok(start >= 0 && end > start, 'The bookmark editor must implement chapter suggestions');
const context = vm.createContext({});
vm.runInContext(source.slice(start, end), context);
const times = duration => Array.from(context.suggestedChapterTimes(duration));

test('draft starts at zero and excludes the end of the video', () => {
    assert.deepEqual(times(1), [0]);
    assert.deepEqual(times(10), [0]);
    assert.deepEqual(times(45), [0, 10, 20, 30, 40]);
    assert.deepEqual(times(40), [0, 10, 20, 30]);
});

test('smallest suitable interval is selected at every boundary', () => {
    for (const [duration, step] of [[100, 10], [101, 15], [150, 15], [151, 30], [301, 60], [601, 120], [1201, 300], [3001, 600], [6000, 600], [6001, 601], [14400, 1440]]) {
        const result = times(duration);
        assert.equal(result.length, Math.ceil(duration / step));
        assert.ok(result.length <= 10);
        assert.ok(result.every((value, index) => value === index * step && value < duration));
    }
});

test('unknown, invalid or out-of-range durations cannot produce a draft', () => {
    for (const duration of [0, -1, NaN, Infinity, 1.5, undefined, null, '45', 2147483648]) {
        assert.deepEqual(times(duration), []);
    }
});

function draft(transcriptChapters, duration) {
    const begin = source.indexOf('function suggestChapters()');
    const finish = source.indexOf('function removeChapterDraftRow()', begin);
    assert.ok(begin > 0 && finish > begin);
    const rows = [];
    let status = '';
    const node = () => ({
        addClass() { return this; }, attr() { return this; }, text() { return this; }, appendTo() { return this; },
        data(key, value) { rows.push({time: value}); return this; },
        val(value) { rows[rows.length - 1].title = value; return this; }
    });
    const sandbox = vm.createContext({
        $(target) {
            if (target.startsWith('<')) return node();
            return {
                prop(key, value) { return value === undefined ? true : this; }, empty() { return this; },
                text(value) { if (target === '#chapterStatus') status = value; return this; },
                find() { return this; }, first() { return this; }, trigger() { return this; }
            };
        },
        document: {getElementById: () => null},
        __: value => value,
        updateChapterControls() {},
        allBookmarksArray: {rows: []}, bookmarksArray: [], transcriptChapters
    });
    // The page prints the duration of the video here.
    const code = source.slice(begin, finish).replace(/<\?php echo intval\(\$chapterDuration\); \?>/, String(duration));
    vm.runInContext(source.slice(start, end) + code + 'suggestChapters();', sandbox);
    return {rows, status};
}

test('subtitles give the draft its times and names', () => {
    const {rows, status} = draft([{time: 0, title: ''}, {time: 37, title: 'Install the server'}], 45);
    assert.deepEqual(rows, [{time: 0, title: 'Part 1'}, {time: 37, title: 'Install the server'}]);
    assert.match(status, /^Suggested from the subtitles/);
});

test('without subtitles the video is divided into equal parts and the page says so', () => {
    const {rows, status} = draft([], 30);
    assert.deepEqual(rows, [{time: 0, title: 'Part 1'}, {time: 10, title: 'Part 2'}, {time: 20, title: 'Part 3'}]);
    assert.match(status, /^No subtitles to use/);
});

test('accept saves sequentially, stops at an error and retries only pending chapters', async () => {
    const begin = source.indexOf('async function acceptChapters(');
    const finish = source.indexOf('function createList()', begin);
    assert.ok(begin > 0 && finish > begin);
    const rows = [0, 10, 20].map(time => ({
        time,
        querySelector() { return {value: '  Part ' + time + '  '}; },
        remove() { rows.splice(rows.indexOf(this), 1); }
    }));
    let disabled = false;
    let status = '';
    let refreshes = 0;
    let active = 0;
    let fail = true;
    const calls = [];
    const controls = {
        prop(key, value) {
            if (arguments.length === 1) return disabled;
            if (key === 'disabled') disabled = value;
            return this;
        },
        find() { return this; },
        toArray() { return rows.slice(); },
        text(value) { status = value; return this; },
        trigger() { return this; }
    };
    const sandbox = {
        $(target) {
            if (typeof target === 'object') return {data: () => target.time};
            return Object.assign({}, controls, {empty() {
                if (target === '#chapterDraftRows') rows.length = 0;
                if (target === '#chapterStatus') status = '';
                return this;
            }});
        },
        __: value => value,
        modal: {showPleaseWait() {}, hidePleaseWait() {}},
        loadBookmark() { refreshes++; },
        async saveBookmark(time, name) {
            assert.equal(disabled, true);
            assert.equal(active++, 0);
            calls.push([time, name]);
            await Promise.resolve();
            active--;
            return fail && time === 10 ? {error: true, msg: 'Try again'} : {error: false};
        }
    };
    vm.runInNewContext(source.slice(begin, finish), sandbox);
    await sandbox.acceptChapters();
    assert.deepEqual(calls, [[0, 'Part 0'], [10, 'Part 10']]);
    assert.deepEqual(rows.map(row => row.time), [10, 20]);
    assert.ok(status.includes('Try again'));
    assert.equal(disabled, false);
    fail = false;
    await sandbox.acceptChapters();
    assert.deepEqual(calls.slice(2), [[10, 'Part 10'], [20, 'Part 20']]);
    assert.equal(rows.length, 0);
    assert.equal(status, 'Saved');
    assert.equal(refreshes, 2);
});
