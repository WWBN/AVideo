const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Log container declares whitespace preservation and wrapping for long tokens", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/logs.php"), 'utf8');
    assert.ok(source.includes("pre.logCode{\n                padding-left: 47px;\n                white-space: pre-wrap;\n                overflow-wrap: anywhere;"));
});

test("Individual log lines declare pre-wrap and anywhere wrapping", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/logs.php"), 'utf8');
    assert.ok(source.includes(".logLine{\n                margin: 0;\n                white-space: pre-wrap;\n                overflow-wrap: anywhere;"));
});

test("Error and warning link groups declare a wrapping flex layout", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/logs.php"), 'utf8');
    assert.ok(source.includes(".terminal-card .btn-group{\n                display: flex;\n                flex-wrap: wrap;"));
});
