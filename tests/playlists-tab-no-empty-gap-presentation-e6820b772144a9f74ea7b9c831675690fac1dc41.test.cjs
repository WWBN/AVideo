const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Playlists tab uses a small 200px min-height class rule", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/channelBody.php"), 'utf8');
    assert.ok(source.includes("<style>.channelPlayListsTab { min-height: 200px; }</style>"));
});

test("Playlists tab pane has the class and no inline 800px style", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/channelBody.php"), 'utf8');
    assert.ok(source.includes("class=\"tab-pane channelPlayListsTab <?php echo tabContentClass('channelPlayLists'); ?>\" id=\"channelPlayLists\">"));
});
