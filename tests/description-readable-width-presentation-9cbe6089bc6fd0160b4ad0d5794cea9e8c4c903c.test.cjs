const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Video description content declares a maximum width of 75ch", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes(".videoDetailsMetadata .descriptionAreaContent { max-width: 75ch; }"));
});
