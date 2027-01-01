const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Mobile filter labels, close button and tabs declare a 44px minimum height", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/navbar.css"), 'utf8');
    assert.ok(source.includes("@media (max-width: 767px) {\n    .searchFilterPanel .form-check-label,\n    .searchFilterClose,\n    .filterTabs > li > a { min-height: 44px; }"));
});

test("Filter footer button rule declares full width and a 44px minimum height without a fixed height", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/navbar.css"), 'utf8');
    assert.ok(source.includes(".searchFilterFooter .btn { flex: 1 1 auto; width: 100%; min-height: 44px; min-width: 0; }"));
});

test("The 767px media query contains both the filter touch target and full-width footer button rules", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/navbar.css"), 'utf8');
    assert.ok(source.includes("@media (max-width: 767px) {\n    .searchFilterPanel .form-check-label,\n    .searchFilterClose,\n    .filterTabs > li > a { min-height: 44px; }\n    .searchFilterFooter .btn { flex: 1 1 auto; width: 100%; min-height: 44px; min-width: 0; }\n}"));
});
