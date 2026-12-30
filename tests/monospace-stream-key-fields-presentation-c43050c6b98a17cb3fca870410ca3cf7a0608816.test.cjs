const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("All three RTMP field selectors share the smaller monospace font and ellipsis declarations", () => {
    const source = readFileSync(resolve(__dirname, '..', "plugin/Live/tabs/tabStreamSettings.php"), 'utf8');
    assert.ok(source.includes("#server,\n    #streamkey,\n    #serverAndStreamkey {\n        font-family: monospace;\n        font-size: 0.95em;\n        text-overflow: ellipsis;\n    }"));
});
