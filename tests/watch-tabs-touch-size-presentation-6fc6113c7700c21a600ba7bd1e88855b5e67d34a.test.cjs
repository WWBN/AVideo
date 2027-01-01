const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Phone tab links have a 44px minimum touch height", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes(".videoDetailsMenus .nav-tabs > li > a { min-height: 44px; display: flex; align-items: center; }"));
});

test("Phone tab gap is increased to 8px", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes(".videoDetailsMenus .nav-tabs { gap: 8px; }"));
});

test("Phone tab links keep a gap between icon and label", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes(".videoDetailsMenus .nav-tabs > li > a { gap: 6px; }"));
});
