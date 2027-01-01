const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Navbar search input declares all four mobile typing attributes disabled", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/include/navbarSearch.php"), 'utf8');
    assert.ok(source.includes("id=\"searchFormInput\"\n                       autocapitalize=\"off\" autocorrect=\"off\" spellcheck=\"false\" autocomplete=\"off\""));
});
