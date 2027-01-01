const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Phone action buttons have a 44px min height and centered inline-flex content", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes("flex-shrink: 0; min-height: 44px; display: inline-flex; align-items: center;"));
});
