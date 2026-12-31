const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Reduced-motion block for indicators and scrolling exists", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/main.css"), 'utf8');
    assert.ok(source.includes("/* Stop blinking and glowing indicators and smooth scrolling for people who prefer reduced motion. */"));
});

test("Smooth scrolling is disabled under reduced motion", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/main.css"), 'utf8');
    assert.ok(source.includes("html {\n        scroll-behavior: auto;\n    }"));
});

test("Socket and loading animations are disabled under reduced motion", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/main.css"), 'utf8');
    assert.ok(source.includes(".socket_loading_icon,\n    .loading-background::after {\n        animation: none;"));
});
