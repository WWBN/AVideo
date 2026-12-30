const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Mobile action row declares matching 24px right padding and right-edge gradient masks", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes(".videoDetailsActionButtons {\n        flex-wrap: nowrap;\n        overflow-x: auto;\n        scrollbar-width: none;\n        padding-right: 24px;\n        -webkit-mask-image: linear-gradient(to right, black calc(100% - 24px), transparent 100%);\n        mask-image: linear-gradient(to right, black calc(100% - 24px), transparent 100%);"));
});

test("Action row declares 24px right padding inside the 767px phone media query", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes("@media (max-width: 767px) {\n    .videoDetailsPanel { --video-details-gap: 14px; }\n    .videoDetailsCreator { flex-basis: 100%; }\n    .videoDetailsAdminActions { justify-content: flex-start; }\n    .videoDetailsActionButtons {\n        flex-wrap: nowrap;\n        overflow-x: auto;\n        scrollbar-width: none;\n        padding-right: 24px;"));
});

test("Matching 24px right padding precedes prefixed and standard right-edge gradient masks", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes("padding-right: 24px;\n        -webkit-mask-image: linear-gradient(to right, black calc(100% - 24px), transparent 100%);\n        mask-image: linear-gradient(to right, black calc(100% - 24px), transparent 100%);"));
});

test("Action row declares both mask resets for descendants matching focus-visible", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes(".videoDetailsActionButtons:has(:focus-visible) {\n        -webkit-mask-image: none;\n        mask-image: none;\n    }"));
});

test("Action row declares both mask resets on focus within when the relational focus selector is unsupported", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videoDetails.css"), 'utf8');
    assert.ok(source.includes("@supports not selector(:has(:focus-visible)) {\n        .videoDetailsActionButtons:focus-within {\n            -webkit-mask-image: none;\n            mask-image: none;\n        }\n    }"));
});
