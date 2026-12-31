const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Trending card CSS declares rounded corners", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/trendingFilters.css"), 'utf8').replace(/\r\n/g, '\n');
    assert.ok(source.includes(".results .searchResult {\n    border-radius: 8px;\n}"));
});

test("Trending card hover tint is scoped to hover-capable devices", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/trendingFilters.css"), 'utf8').replace(/\r\n/g, '\n');
    assert.ok(source.includes("@media (hover: hover) {\n    .results .searchResult:hover {\n        background-color: color-mix(in srgb, currentColor 6%, transparent);\n    }\n}"));
});

test("Trending card focus-within CSS declares the matching subtle tint", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/trendingFilters.css"), 'utf8').replace(/\r\n/g, '\n');
    assert.ok(source.includes(".results .searchResult:focus-within {\n    background-color: color-mix(in srgb, currentColor 6%, transparent);\n}"));
});

test("Trending gallery links share the existing visible focus outline rule", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/trendingFilters.css"), 'utf8').replace(/\r\n/g, '\n');
    assert.ok(source.includes(".results .searchResult a.galleryLink:focus-visible,\n.trending-filters .form-control:focus-visible,\n.trending-empty .btn:focus-visible {\n    outline: 2px solid currentColor;\n    outline-offset: 2px;\n}"));
});
