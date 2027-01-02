const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Media types table uses Bootstrap responsive wrapping and striped rows", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/help.php"), 'utf8');
    assert.ok(source.includes("<div class=\"table-responsive\">\n                <table class='table table-striped'>\n                <thead>\n                    <tr>\n                        <th><?php echo __('Mediatype'); ?></th>"));
});

test("Responsive wrapper closes before the Edit videos section", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/help.php"), 'utf8');
    assert.ok(source.includes("</tbody>\n                </table>\n            </div>\n            <hr />\n            <h3><?php echo __('Edit videos'); ?></h3>"));
});
