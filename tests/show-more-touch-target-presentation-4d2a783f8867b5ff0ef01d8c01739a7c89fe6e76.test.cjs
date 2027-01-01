const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Phone CSS specifies a 44px minimum height, 14px horizontal padding and inline-flex centering for the description toggle", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes("@media (max-width: 767px) {\n    .videoDetailsPanel { --video-details-gap: 14px; }\n    .videoDetailsMetadata .descriptionAreaShowMoreBtn { min-height: 44px; padding-inline: 14px; display: inline-flex; align-items: center; justify-content: center; }"));
});
