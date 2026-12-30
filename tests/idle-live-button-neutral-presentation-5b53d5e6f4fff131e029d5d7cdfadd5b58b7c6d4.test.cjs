const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Disabled offline placeholder uses default button styling and muted translated text", () => {
    const source = readFileSync(resolve(__dirname, '..', "plugin/Live/myLiveControls.php"), 'utf8');
    assert.ok(source.includes("<button class=\"btn btn-default <?php echo $hideClass; ?> \" disabled data-toggle=\"tooltip\" title=\"<?php echo __(\"Start a live stream to use the controls\"); ?>\">\n                <div class=\"currentUrlTextTopContainer text-muted\">\n                    <?php echo __(\"You are not live right now\"); ?>"));
});
