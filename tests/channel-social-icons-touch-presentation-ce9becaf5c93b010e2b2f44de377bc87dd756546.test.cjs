const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Channel social link styles declare centered content and 44px minimum dimensions", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/channelBody.php"), 'utf8');
    assert.ok(source.includes(".channel-layout .channel-identity .social-network li a {\n                    display: inline-flex;\n                    align-items: center;\n                    justify-content: center;\n                    min-width: 44px;\n                    min-height: 44px;"));
});

test("Channel social list styles declare wrapping and 8px spacing", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/channelBody.php"), 'utf8');
    assert.ok(source.includes(".channel-layout .channel-identity .social-network {\n                    display: flex;\n                    flex-wrap: wrap;\n                    gap: 8px;"));
});

test("Channel social links declare an offset keyboard focus outline", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/channelBody.php"), 'utf8');
    assert.ok(source.includes(".channel-layout .channel-identity .social-network li a:focus-visible {\n                    outline: 2px solid currentColor;\n                    outline-offset: 2px;"));
});
