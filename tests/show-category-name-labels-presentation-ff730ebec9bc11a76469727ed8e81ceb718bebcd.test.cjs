const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Category link includes the name after its icon and retains the full category tooltip", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/videosListItem.html"), 'utf8');
    assert.ok(source.includes("<a class=\"label label-default\" href=\"{categoryLink}\" data-toggle=\"tooltip\" title=\"{category}\" >\n                    <span class=\"{categoryIcon}\"></span>\n                    <span class=\"categoryName\">{category}</span>\n                </a>"));
});

test("Related video category names have shrinkable single-line ellipsis styles", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/videosList.css"), 'utf8');
    assert.ok(source.includes("#videosListItems .details .label > .categoryName {\n    min-width: 0;\n    overflow: hidden;\n    text-overflow: ellipsis;\n    white-space: nowrap;\n}"));
});
