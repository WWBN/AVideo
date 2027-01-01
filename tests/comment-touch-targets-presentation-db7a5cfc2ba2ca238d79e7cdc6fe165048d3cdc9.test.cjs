const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Mobile comment action buttons declare a 44px minimum height and 12px horizontal padding", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/comments.css"), 'utf8');
    assert.ok(source.includes("@media (max-width: 767px) {\n    .commentsList .commentsButtonsGroup > .btn { min-height: 44px; padding: 6px 12px; }"));
});

test("Comment timestamp links declare a 44px minimum height and matching line height with horizontal padding", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/comments.css"), 'utf8');
    assert.ok(source.includes(".commentsList .commentText a.commentTimestamp { display: inline-block; min-height: 44px; line-height: 44px; padding: 0 6px; }"));
});

test("Both 44px comment touch target rules are declared inside the same 767px media query", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/comments.css"), 'utf8');
    assert.ok(source.includes("@media (max-width: 767px) {\n    .commentsList .commentsButtonsGroup > .btn { min-height: 44px; padding: 6px 12px; }\n    .commentsList .commentText a.commentTimestamp { display: inline-block; min-height: 44px; line-height: 44px; padding: 0 6px; }\n}"));
});
