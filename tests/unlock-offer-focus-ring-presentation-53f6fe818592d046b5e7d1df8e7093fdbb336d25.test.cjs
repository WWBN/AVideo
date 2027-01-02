const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Unlock buttons and links share a focus-visible rule with a 3px accent outline, 2px offset and full opacity", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/playbackAccessUnlock.css"), 'utf8');
    assert.ok(source.includes(".avideoUnlock-btn:focus-visible,\n.avideoUnlock-link:focus-visible {\n    outline: 3px solid var(--avideo-unlock-accent);\n    outline-offset: 2px;\n    opacity: 1;\n}"));
});
