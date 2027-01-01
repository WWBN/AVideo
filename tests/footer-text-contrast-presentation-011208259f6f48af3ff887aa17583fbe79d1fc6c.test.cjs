const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Footer text color is darkened to 595959 for contrast", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/main.css"), 'utf8');
    assert.ok(source.includes("footer {\n    color: #595959;"));
});

test("Footer outline buttons use darker text and border color", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/main.css"), 'utf8');
    assert.ok(source.includes("footer .btn-outline {\n    color: #595959;\n    border: solid 1px #595959;"));
});
