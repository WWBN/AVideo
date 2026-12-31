const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Watch-page tabs, creator links and metadata links share the existing button focus outline rule", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes(".videoDetailsMenus .nav-tabs > li > a:focus-visible,\n.videoDetailsCreator a:focus-visible,\n.videoDetailsMetadata a:focus-visible,\n.videoDetailsPanel .btn:focus-visible { outline: 2px solid currentColor; outline-offset: 3px; }"));
});
