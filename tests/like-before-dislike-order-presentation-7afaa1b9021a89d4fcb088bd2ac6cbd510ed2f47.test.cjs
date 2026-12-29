const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Video action row CSS assigns Like a lower flex order than Dislike", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes(".videoDetailsActionButtons > #likeBtn { order: -2; }\n.videoDetailsActionButtons > #dislikeBtn { order: -1; }"));
});
