const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Phone CSS sets the About toggle to a 44px minimum height with wider padding and 14px text", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/channelBody.php"), 'utf8');
    assert.ok(source.includes("@media (max-width: 767px) {\n                            #aboutAreaShowMoreBtn {\n                                min-height: 44px;\n                                padding: 8px 16px;\n                                font-size: 14px;\n                            }\n                        }"));
});
