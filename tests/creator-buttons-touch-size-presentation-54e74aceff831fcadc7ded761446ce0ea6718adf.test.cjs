const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Mobile CSS declares a 44px minimum height and centered inline-flex alignment for both creator controls", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes("@media (max-width: 767px) {\n    .videoDetailsPanel { --video-details-gap: 14px; }\n    .videoDetailsCreator .notificationButton .btn,\n    .videoDetailsCreator .videoCreator > div > .btn-link { min-height: 44px; display: inline-flex; align-items: center; }"));
});
