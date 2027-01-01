const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Playlist video Remove uses a native button with a 44px minimum height and both existing identifiers", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/channelPlaylistItems.php"), 'utf8');
    assert.ok(source.includes("<button type=\"button\" style=\"min-height: 44px; padding: 0; border: 0; cursor: pointer;\" class=\"btn-link text-primary removeVideo\" playlist_id=\"<?php echo $playlist['id']; ?>\" video_id=\"<?php echo $value['id']; ?>\">"));
});

test("Remove button retains its translated label and marks the trash icon as decorative", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/channelPlaylistItems.php"), 'utf8');
    assert.ok(source.includes("<i class=\"fa fa-trash\" aria-hidden=\"true\"></i> <?php echo __(\"Remove\"); ?>\n                                        </button>"));
});
