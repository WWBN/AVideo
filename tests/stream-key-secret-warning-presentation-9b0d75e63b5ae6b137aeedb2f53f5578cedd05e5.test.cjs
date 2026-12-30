const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Stream key label retains its translation and key icon alongside an aria-hidden lock and warning class", () => {
    const source = readFileSync(resolve(__dirname, '..', "plugin/Live/tabs/tabStreamSettings.software.php"), 'utf8');
    assert.ok(source.includes("<div class=\"form-group\" id=\"ServerName\">\n            <label for=\"streamkey\" class=\"text-warning\"><i class=\"fa fa-key\"></i> <i class=\"fa fa-lock\" aria-hidden=\"true\"></i> <?php echo __(\"Stream name/key\"); ?>: </label>"));
});
