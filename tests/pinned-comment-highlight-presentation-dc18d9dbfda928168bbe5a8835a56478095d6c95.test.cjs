const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Pinned card CSS declares an accent border and matching tint while excluding nested replies", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/comments.css"), 'utf8');
    assert.ok(source.includes(".commentsList .commentCard.isPinned:not(:where(.repliesArea *)) { border-left: 4px solid var(--link-color, LinkText); background-color: color-mix(in srgb, var(--link-color, LinkText) 8%, transparent); }"));
});

test("Reduced-motion CSS declares a more specific static highlight for pinned top-level comments", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/comments.css"), 'utf8');
    assert.ok(source.includes("@media (prefers-reduced-motion: reduce) {\n    .commentsList .commentCard.commentHighlight,\n    .commentsList .commentCard.commentHighlight.isPinned:not(:where(.repliesArea *)) { animation: none; background-color: color-mix(in srgb, currentColor 18%, transparent); }\n}"));
});
