const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Mobile watch actions declare a nonwrapping row with horizontal overflow and hidden scrollbars", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes("@media (max-width: 767px) {\n    .videoDetailsPanel { --video-details-gap: 14px; }\n    .videoDetailsCreator { flex-basis: 100%; }\n    .videoDetailsAdminActions { justify-content: flex-start; }\n    .videoDetailsActionButtons {\n        flex-wrap: nowrap;\n        overflow-x: auto;\n        scrollbar-width: none;\n    }"));
});

test("Watch action row includes a WebKit scrollbar hiding rule", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes(".videoDetailsActionButtons::-webkit-scrollbar { display: none; }"));
});

test("Mobile action buttons retain their padding and disable flex shrinking", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes(".videoDetailsActionButtons > .btn { padding: 8px 12px; flex-shrink: 0; }"));
});

test("Mobile action buttons declare an inset keyboard focus outline", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes(".videoDetailsActionButtons > .btn:focus-visible { outline-offset: -3px; }"));
});
