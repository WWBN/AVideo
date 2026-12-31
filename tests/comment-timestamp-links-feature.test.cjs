const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'videoComments.php'), 'utf8');
const start = source.indexOf('function splitCommentTimestamps');
const end = source.indexOf('function makeCommentTimestampLink');

function load() {
  assert.ok(start >= 0 && end > start, 'splitCommentTimestamps must exist');
  const ctx = {};
  vm.createContext(ctx);
  vm.runInContext(source.slice(start, end) + '\nthis.fn = splitCommentTimestamps;', ctx);
  return (text) => JSON.parse(JSON.stringify(ctx.fn(text)));
}

test('minutes and seconds become seek positions', () => {
  const split = load();
  const parts = split('see 1:23');
  assert.equal(parts.filter((p) => p.seek === 83).length, 1);
  assert.equal(parts.map((p) => p.text).join(''), 'see 1:23');
  assert.equal(parts.find((p) => p.seek === 83).text, '1:23');
});

test('hours are supported', () => {
  const split = load();
  assert.equal(split('1:02:03').find((p) => p.seek !== undefined).seek, 3723);
});

test('several times and surrounding text are kept', () => {
  const split = load();
  const parts = split('0:30, 1:05 and (2:00)');
  assert.deepEqual(parts.filter((p) => p.seek !== undefined).map((p) => p.seek), [30, 65, 120]);
  assert.equal(parts.map((p) => p.text).join(''), '0:30, 1:05 and (2:00)');
});

test('invalid times stay plain text', () => {
  const split = load();
  assert.ok(split('10:99 and 1:2 and 12:345').every((p) => p.seek === undefined));
});

test('splitter avoids regex lookbehind, which old Safari cannot parse', () => {
  assert.ok(!source.slice(start, end).includes('(?<'));
});

test('links carry data-seek and the stylesheet styles them', () => {
  assert.ok(source.includes('data-seek'));
  assert.ok(source.includes('linkifyCommentTimestamps(template)'));
  const css = fs.readFileSync(path.join(__dirname, '..', 'view', 'css', 'comments.css'), 'utf8');
  assert.ok(css.includes('a.commentTimestamp'));
});
