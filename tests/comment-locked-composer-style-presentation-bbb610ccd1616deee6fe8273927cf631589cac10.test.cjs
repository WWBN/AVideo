const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Disabled comment composer declares compact sizing, dashed border and full-opacity theme text", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/comments.css"), 'utf8');
    assert.ok(source.includes(".commentComposer textarea.form-control[disabled] { min-height: 56px; resize: none; cursor: not-allowed; border: 1px dashed currentColor; background-color: transparent; color: inherit; -webkit-text-fill-color: currentColor; opacity: 1; }"));
});

test("Disabled comment placeholder declares inherited text color and full opacity", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/comments.css"), 'utf8');
    assert.ok(source.includes(".commentComposer textarea.form-control[disabled]::placeholder { color: inherit; opacity: 1; }"));
});
