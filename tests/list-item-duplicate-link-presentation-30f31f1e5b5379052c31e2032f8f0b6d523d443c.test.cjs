const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Thumbnail link has negative tabindex and aria-hidden while retaining its video URL", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/videosListItem.html"), 'utf8');
    assert.ok(source.includes("<div class=\"galleryVideo\">\n            <a tabindex=\"-1\" aria-hidden=\"true\" href=\"{link}\" title=\"{title}\">\n                {thumbsImage}\n            </a>"));
});

test("Only the thumbnail carries negative tabindex and aria-hidden while the native title link retains the same video URL", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/videosListItem.html"), 'utf8');
    assert.ok(source.includes("<a tabindex=\"-1\" aria-hidden=\"true\" href=\"{link}\" title=\"{title}\">\n                {thumbsImage}\n            </a>\n            {loggedUserHTML}\n        </div>\n    </div>\n    <div class=\"col-lg-7 col-sm-7 col-xs-7 videosDetails\">\n        <a href=\"{link}\" title=\"{title}\" >\n            <div class=\"text-uppercase row\"><strong class=\"title\">{title}</strong></div>\n        </a>"));
});
