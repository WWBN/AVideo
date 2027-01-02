const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'help.php'), 'utf8');

function copyScript() {
    const start = source.indexOf('<script>', source.indexOf('</div><!--/.container-->'));
    const end = source.indexOf('</script>', start);
    assert.ok(start >= 0 && end > start, 'Help includes a copy handler');
    return source.slice(start + '<script>'.length, end);
}

function setup({ clipboard = true, helper, fallback = true } = {}) {
    const calls = [];
    const field = {
        value: 'AVideo Version: 30.0\nPHP: 8.2.1\nSite URL: https://example.test/a&b/',
        focus() { calls.push('focus'); },
        select() { calls.push('select'); }
    };
    const status = { textContent: '', dataset: { success: 'Copied', failure: 'Copy manually' } };
    const button = {
        addEventListener(event, listener) {
            assert.equal(event, 'click');
            this.click = listener;
        },
        focus() { calls.push('button'); }
    };
    const elements = { serverInfoCopy: button, serverInfoText: field, serverInfoCopied: status };
    vm.runInNewContext(copyScript(), {
        document: {
            getElementById(id) { return elements[id]; },
            execCommand(command) {
                calls.push(command);
                if (fallback instanceof Error) throw fallback;
                return fallback;
            }
        },
        navigator: clipboard ? { clipboard: { writeText() {} } } : {},
        copyToClipboard: helper,
        $(selector) {
            assert.equal(selector, '#serverInfoText');
            return { val: () => field.value };
        }
    });
    return { button, field, status, calls };
}

test('server diagnostics and copy handler are inside admin sections', () => {
    const admin = source.indexOf('if (User::isAdmin()) {');
    const end = source.indexOf('<?php } ?>', admin);
    assert.ok(admin >= 0 && end > admin);
    const panel = source.slice(admin, end);
    for (const item of ['getVersion()', 'PHP_VERSION', 'SERVER_SOFTWARE', 'server_info', 'disk_free_space(', 'disk_total_space(', 'is_writable(getVideosDir())', 'parse_url(', 'id="serverInfoText"', 'id="serverInfoCopy"', 'aria-live="polite"', 'htmlspecialchars($serverInfoText']) {
        assert.ok(panel.includes(item), item);
    }
    assert.ok(!panel.includes('getDiskUsage'), 'must not size the whole videos folder on every view');
    assert.ok(panel.includes('readonly rows="7"'));
    assert.ok(!panel.includes('isWritable('));
    for (const part of ['user', 'pass', 'query', 'fragment']) {
        assert.ok(!panel.includes(`$serverInfoParts['${part}']`));
    }
    const script = source.indexOf('<script>', end);
    assert.ok(source.lastIndexOf('if (User::isAdmin()) {', script) > end);
});

test('diagnostic filter preserves ordinary site names and rejects sensitive assignments', () => {
    const prefix = "preg_match('/";
    const start = source.indexOf(prefix, source.indexOf('foreach ($serverInfoValues'));
    const end = source.indexOf("/i', (string) $serverInfoValue", start);
    assert.ok(start >= 0 && end > start);
    const filter = new RegExp(source.slice(start + prefix.length, end), 'i');
    for (const value of ['https://secretaria.example.org/', 'https://example.org/passwordless/', 'Apache/2.4', '8.2.1']) {
        assert.equal(filter.test(value), false, value);
    }
    for (const value of ['user@example.org', 'user%40example.org', 'password=example', 'Secret: example', 'API_KEY = example', 'salt: example', 'first\nsecond']) {
        assert.equal(filter.test(value), true, value);
    }
});

test('the shared helper receives the complete plain text and success waits for it', async () => {
    let received;
    let finish;
    const page = setup({ helper: text => {
        received = text;
        return new Promise(resolve => { finish = resolve; });
    } });
    const pending = page.button.click();
    assert.equal(received, page.field.value);
    assert.equal(page.status.textContent, '');
    finish(true);
    await pending;
    assert.equal(page.status.textContent, 'Copied');
    assert.deepEqual(page.calls, []);
});

test('missing clipboard, missing helper and rejected copies select the entire field', async () => {
    for (const options of [
        { clipboard: false, helper: () => true },
        {},
        { helper: async () => { throw new Error('blocked'); } },
        { helper: () => false }
    ]) {
        const page = setup(options);
        await page.button.click();
        assert.deepEqual(page.calls, ['focus', 'select', 'copy', 'button']);
        assert.equal(page.status.textContent, 'Copied');
    }
});

test('failed fallback leaves the text selected and provides manual instructions', async () => {
    for (const fallback of [false, new Error('blocked')]) {
        const page = setup({ fallback });
        await page.button.click();
        assert.deepEqual(page.calls, ['focus', 'select', 'copy']);
        assert.equal(page.status.textContent, 'Copy manually');
    }
});
