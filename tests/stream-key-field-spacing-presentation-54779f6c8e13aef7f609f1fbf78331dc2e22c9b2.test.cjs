const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Server URL group specifies bottom spacing and a theme-aware divider", () => {
    const source = readFileSync(resolve(__dirname, '..', "plugin/Live/tabs/tabStreamSettings.software.php"), 'utf8');
    assert.ok(source.includes("<div class=\"form-group clearfix\" id=\"ServerURL\" style=\"padding-bottom: 15px; margin-bottom: 20px; border-bottom: 1px solid currentColor; border-bottom-color: color-mix(in srgb, currentColor 25%, transparent);\">\n            <label for=\"server\">"));
});

test("Stream key group specifies matching spacing and divider with its warning label", () => {
    const source = readFileSync(resolve(__dirname, '..', "plugin/Live/tabs/tabStreamSettings.software.php"), 'utf8');
    assert.ok(source.includes("<div class=\"form-group clearfix\" id=\"ServerName\" style=\"padding-bottom: 15px; margin-bottom: 20px; border-bottom: 1px solid currentColor; border-bottom-color: color-mix(in srgb, currentColor 25%, transparent);\">\n            <label for=\"streamkey\" class=\"text-warning\">"));
});
