const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = (p) => fs.readFileSync(path.join(__dirname, '..', p), 'utf8');

test('report guards diagnostics and uses read-only checks', () => {
  const php = read('view/siteHealth.php');
  const guard = php.indexOf('if (!User::isAdmin())');
  assert.ok(guard >= 0 && guard < php.indexOf("$add('php_version'"));
  assert.ok(php.includes('forbiddenPage('));
  for (const id of ['health-critical', 'health-recommended', 'health-passed', 'cache_writable', 'siteHealthCopy']) {
    assert.ok(php.includes(id), id);
  }
  for (const fn of ['shell_exec', 'exec(', 'system(', 'passthru', 'popen', 'file_put_contents(', '_isWritable(', 'chmod(']) {
    assert.ok(!php.includes(fn), fn);
  }
  assert.ok(php.includes('parse_url($root)'));
  assert.ok(php.includes('$pending === false'));
});

test('both storage checks require a writable directory with Unix search access', () => {
  const php = read('view/siteHealth.php');
  const start = php.indexOf('$canWriteDirectory = function');
  const end = php.indexOf('};', start);
  assert.ok(start >= 0 && end > start);
  const predicate = php.slice(start, end);
  assert.match(predicate, /is_dir\(\$dir\)\s*&&\s*@?is_writable\(\$dir\)/);
  assert.match(predicate, /&&\s*\(PHP_OS_FAMILY === 'Windows' \|\| @?is_executable\(\$dir\)\)/);
  assert.ok(php.includes("$add('videos_writable', __('Videos folder'), $canWriteDirectory($videosDir), 'critical'"));
  assert.ok(php.includes("$add('cache_writable', __('Cache folder'), $canWriteDirectory($cacheDir), 'critical'"));
});

test('check names are neutral and Fix links include the check name', () => {
  const php = read('view/siteHealth.php');
  assert.ok(php.includes("$add('ffmpeg', __('FFmpeg'),"));
  assert.ok(php.includes("$add('https', __('HTTPS'),"));
  assert.ok(php.includes(`aria-label="<?php echo $h(__('Fix') . ' ' . $item['label']); ?>"`));
});

test('profile and update notice link to Site Health', () => {
  for (const file of ['navbarRightProfile.php', 'updateCheck.php']) {
    const php = read('view/include/' + file);
    assert.ok(php.includes('view/siteHealth.php'));
    assert.ok(php.includes("htmlspecialchars(__('Site Health')"));
  }
});

function setup(clipboard, fallback) {
  let handler;
  let focused;
  let selected = false;
  const field = {
    value: 'PHP: 8.2\ncache_writable: critical', hidden: true,
    focus() { focused = this; },
    select() { selected = !this.hidden && focused === this; },
  };
  const button = {
    addEventListener(event, fn) { if (event === 'click') handler = fn; },
    focus() { focused = this; },
  };
  const status = { textContent: '', dataset: { success: 'Copied', failure: 'Copy manually' } };
  const elements = { siteHealthText: field, siteHealthCopy: button, siteHealthCopied: status };
  const document = {
    readyState: 'complete', getElementById: (id) => elements[id],
    execCommand(command) { return fallback(command, selected); },
  };
  vm.runInNewContext(read('view/js/siteHealth.js'), { document, navigator: { clipboard } });
  assert.equal(typeof handler, 'function');
  return { field, button, status, click: handler, focused: () => focused, selected: () => selected };
}

test('clipboard receives the complete report', async () => {
  let written;
  let fallbackCalled = false;
  const ui = setup({ writeText: async text => { written = text; } }, () => { fallbackCalled = true; });
  await ui.click();
  assert.equal(written, ui.field.value);
  assert.equal(fallbackCalled, false);
  assert.equal(ui.status.textContent, 'Copied');
  assert.equal(ui.field.hidden, true);
});

test('legacy copying selects the visible report and restores button focus', async () => {
  const ui = setup(undefined, (command, selected) => command === 'copy' && selected);
  await ui.click();
  assert.equal(ui.status.textContent, 'Copied');
  assert.equal(ui.focused(), ui.button);
  assert.equal(ui.field.hidden, true);
});

test('denied copying leaves diagnostics visible and selected until a successful retry', async () => {
  let allowed = false;
  const ui = setup({ writeText: async () => { throw new Error('denied'); } }, () => allowed);
  await ui.click();
  assert.equal(ui.status.textContent, 'Copy manually');
  assert.equal(ui.field.hidden, false);
  assert.equal(ui.focused(), ui.field);
  assert.equal(ui.selected(), true);
  allowed = true;
  await ui.click();
  assert.equal(ui.status.textContent, 'Copied');
  assert.equal(ui.field.hidden, true);
  assert.equal(ui.focused(), ui.button);
});
