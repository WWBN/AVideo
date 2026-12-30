const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Reset Key anchor uses the warning class and retains its original link, translated tooltip and label", () => {
    const source = readFileSync(resolve(__dirname, '..', "plugin/Live/tabs/tabStreamSettings.software.php"), 'utf8');
    const anchor = source.match(/<a class="btn btn-warning liveResetKeyLink"[^\n]*<\/a>/);
    assert.ok(anchor, 'Reset Key anchor must use the warning class');
    assert.ok(anchor[0].includes("plugin/Live/?resetKey=1\" data-toggle=\"tooltip\""));
    assert.ok(anchor[0].includes("__('This also reset the Chat and views counter')"));
    assert.ok(anchor[0].includes("<i class=\"fa fa-refresh\"></i>"));
    assert.ok(anchor[0].includes("__('Reset Key')"));
});
