const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Phone CSS declares a single flex row with horizontal touch scrolling for channel tabs", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/channelBody.php"), 'utf8');
    assert.ok(source.includes("@media (max-width: 767px) {\n                                .channel-layout .tabbable-line > ul.nav.nav-tabs {\n                                    display: flex;\n                                    flex-wrap: nowrap;\n                                    overflow-x: auto;\n                                    -webkit-overflow-scrolling: touch;\n                                }"));
});

test("Channel tab item CSS disables text wrapping and flex shrinking", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/channelBody.php"), 'utf8');
    assert.ok(source.includes(".channel-layout .tabbable-line > ul.nav.nav-tabs > li.nav-item {\n                                    white-space: nowrap;\n                                    flex-shrink: 0;\n                                }"));
});
