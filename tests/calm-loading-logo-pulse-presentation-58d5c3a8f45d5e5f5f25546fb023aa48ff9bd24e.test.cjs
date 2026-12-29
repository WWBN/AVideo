const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Loading logo CSS retains the default pulse and declares a reduced-motion override", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/index_loading.html"), 'utf8');
    assert.ok(source.includes("img{\n                animation: pulse 2s infinite;\n            }\n            @media (prefers-reduced-motion: reduce) {\n                img {\n                    animation: none;\n                }\n            }"));
});
