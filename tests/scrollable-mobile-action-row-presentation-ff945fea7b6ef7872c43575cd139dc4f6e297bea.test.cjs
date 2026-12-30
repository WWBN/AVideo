const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Mobile watch actions declare a nonwrapping row with horizontal overflow and hidden scrollbars", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    const mobile = source.match(/^@media \(max-width: 767px\) \{([\s\S]*?)^\}/m);
    assert.ok(mobile, "Missing phone styles");
    assert.ok(mobile[1].includes(".videoDetailsPanel { --video-details-gap: 14px; }"));
    assert.ok(mobile[1].includes(".videoDetailsCreator { flex-basis: 100%; }"));
    assert.ok(mobile[1].includes(".videoDetailsAdminActions { justify-content: flex-start; }"));

    // The same rule also contains the edge fade that hints at more actions.
    const row = mobile[1].match(/^[ \t]*\.videoDetailsActionButtons\s*\{([^{}]*)\}/m);
    assert.ok(row, "Missing mobile action row");
    assert.match(row[1], /^\s*flex-wrap:\s*nowrap;/m);
    assert.match(row[1], /^\s*overflow-x:\s*auto;/m);
    assert.match(row[1], /^\s*scrollbar-width:\s*none;/m);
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
