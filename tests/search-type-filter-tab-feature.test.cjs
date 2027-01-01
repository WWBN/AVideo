const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function read(file) {
    return fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
}

test('only supported types survive submission without losing other filters', () => {
    const navbar = read('view/include/navbarSearch.php');
    const start = navbar.indexOf('function normalizeSearchType(');
    const end = navbar.indexOf('function searchFilterIsDirty()', start);
    assert.ok(start >= 0 && end > start);
    const context = {};
    vm.runInNewContext(navbar.slice(start, end), context);
    for (const value of ['video', 'audio', 'all', '', 'bogus', null, undefined, ['audio']]) {
        const expected = value === 'video' || value === 'audio' ? value : 'all';
        assert.equal(context.normalizeSearchType(value), expected);
        const data = new Map([['search', 'lab'], ['catName', 'science'], ['created', '5']]);
        if (value !== undefined) data.set('searchType', value);
        context.applySearchType(data);
        assert.equal(data.has('searchType'), expected !== 'all');
        if (expected !== 'all') assert.equal(data.get('searchType'), expected);
        assert.equal(data.get('search'), 'lab');
        assert.equal(data.get('catName'), 'science');
        assert.equal(data.get('created'), '5');
    }
});

test('the shared Gallery renderer filters direct category and fallback rows before sizing cards', () => {
    const source = read('plugin/Gallery/functions.php');
    const start = source.indexOf('function createGallerySection(');
    const end = source.indexOf('$videoCount = count($videos);', start);
    assert.ok(start >= 0 && end > start);
    const renderer = source.slice(start, end);
    assert.ok(renderer.includes('gallerySearchType()'));
    assert.ok(renderer.includes('array_filter($videos'));
    assert.ok(renderer.includes("$row['type']"));
    assert.ok(renderer.includes("'linkAudio'"));
    const helper = source.slice(source.indexOf('function gallerySearchType()'), source.indexOf('function createGallery('));
    assert.ok(helper.includes("filter_input(INPUT_GET, 'search')"));
    assert.ok(helper.includes("in_array($type, ['video', 'audio'], true)"));
    const gallery = source.slice(source.indexOf('function createGallery('), source.indexOf('function getShowOnlyURL('));
    assert.ok(gallery.includes("addQueryStringParameter($url, 'searchType', $searchType)"));
    for (const method of ['getTotalVideos', 'getAllVideos']) {
        assert.ok(gallery.includes('Video::' + method + '($videoStatus, false, $ignoreGroup, ...$typeFilter)'));
    }
});

test('the Type tab and active filter bar share a renderer', () => {
    assert.ok(read('view/include/navbarSearchDropdown.php').includes('Layout::getSearchTypeHTML()'));
    assert.ok(read('plugin/Layout/searchOptions.php').includes("'id' => 'typeBelowNavbar-dropdown'"));
});
