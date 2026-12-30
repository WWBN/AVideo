const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Reset Key anchor uses the warning class and retains its original link, translated tooltip and label", () => {
    const source = readFileSync(resolve(__dirname, '..', "plugin/Live/tabs/tabStreamSettings.software.php"), 'utf8');
    assert.ok(source.includes("<a class=\"btn btn-warning\" href=\"<?php echo $global['webSiteRootURL']; ?>plugin/Live/?resetKey=1\" data-toggle=\"tooltip\" title=\"<?php echo __(\"This also reset the Chat and views counter\"); ?>\"><i class=\"fa fa-refresh\"></i> <?php echo __(\"Reset Key\"); ?></a>"));
});
