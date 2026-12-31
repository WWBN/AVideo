const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Selected comment like rule defines blue foreground and matching background tint", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/comments.css"), 'utf8');
    assert.ok(source.includes(".commentsList .commentCard.myVote1 > .media-body > .commentsButtonsGroup > .commentLikeBtn { color: color-mix(in srgb, currentColor 40%, #1685ff); background-color: color-mix(in srgb, currentColor 15%, transparent); }"));
});

test("Selected comment dislike rule defines red foreground and matching background tint", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/comments.css"), 'utf8');
    assert.ok(source.includes(".commentsList .commentCard.myVote-1 > .media-body > .commentsButtonsGroup > .commentDislikeBtn { color: color-mix(in srgb, currentColor 40%, #f04444); background-color: color-mix(in srgb, currentColor 15%, transparent); }"));
});

test("Selected like and dislike rules define an inset selection ring", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/comments.css"), 'utf8');
    assert.ok(source.includes(".commentsList .commentCard.myVote1 > .media-body > .commentsButtonsGroup > .commentLikeBtn,\n.commentsList .commentCard.myVote-1 > .media-body > .commentsButtonsGroup > .commentDislikeBtn { box-shadow: inset 0 0 0 2px currentColor; }"));
});

test("Forced-colors rules specify dashed borders for both selected vote controls", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/comments.css"), 'utf8');
    assert.ok(source.includes("@media (forced-colors: active) {\n    .commentsList .commentCard.myVote1 > .media-body > .commentsButtonsGroup > .commentLikeBtn,\n    .commentsList .commentCard.myVote-1 > .media-body > .commentsButtonsGroup > .commentDislikeBtn { border-style: dashed; }\n}"));
});
