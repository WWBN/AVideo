const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'channelBody.php'), 'utf8');

function between(start, end, text = source) {
    const first = text.indexOf(start);
    assert.ok(first >= 0, `Missing ${start}`);
    const last = text.indexOf(end, first + start.length);
    assert.ok(last > first, `Missing ${end}`);
    return text.slice(first, last);
}

test('channel form submits a fresh Videos query and preserves special characters', () => {
    const pane = between('id="channelVideos"', 'createGallerySection($uploadedVideos');
    const form = between('<form class="channel-video-search"', '</form>', pane);
    assert.ok(form.includes('method="get"'));
    assert.ok(form.includes("htmlspecialchars($channelURL, ENT_QUOTES, 'UTF-8')"));
    assert.ok(form.includes('for="channelVideoSearch"'));
    assert.ok(form.includes('id="channelVideoSearch"'));
    assert.ok(form.includes('type="submit"'));
    assert.ok(form.includes('aria-label='));
    assert.ok(form.includes("htmlspecialchars($channelSearch, ENT_QUOTES, 'UTF-8')"));
    const controls = form.split('<input ').slice(1).map(input => {
        const attribute = name => between(name + '="', '"', input).slice(name.length + 2);
        return {name: attribute('name'), type: attribute('type'), value: attribute('value')};
    });
    assert.deepEqual(controls.map(c => c.type), ['hidden', 'search']);
    for (const phrase of ['0', '', 'A & B + "café"', 'lab#1']) {
        const query = new URLSearchParams(controls.map(c => [c.name, c.type === 'search' ? phrase : c.value]));
        const target = new URL('https://example.invalid/channel/creator?' + query);
        assert.equal(target.searchParams.get('tab'), 'channelVideos');
        assert.equal(target.searchParams.get('search'), phrase);
        assert.equal(target.searchParams.has('current'), false);
        assert.equal(target.hash, '');
    }
});

test('the count and gallery use the same cleaned search and owner visibility rules', () => {
    assert.ok(source.includes('getSearchVar()'));
    assert.ok(source.includes("mb_substr(trim(strip_tags((string) $channelSearch)), 0, 100, 'UTF-8')"));
    const query = between('$channelHasVideos = false;', '$totalPages = ceil($uploadedTotalVideos / $rowCount)');
    const filter = query.indexOf("$_POST['searchPhrase'] = $channelSearch");
    const total = query.indexOf('Video::getTotalVideos($status, $user_id, !isToHidePrivateVideos(), $showUnlisted, true, false, $type)');
    const list = query.indexOf('Video::getAllVideos($status, $user_id, !isToHidePrivateVideos(), [], false, $showUnlisted, true, false, null, $type)');
    const reset = query.indexOf("unset($_GET['search']");
    assert.ok(filter >= 0 && filter < total && total < list && list < reset);
    assert.ok(query.slice(0, filter).includes("unset($_GET['channelName'], $_REQUEST['channelName'])"));
    assert.ok(query.slice(reset).includes('Video::getTotalVideos($status, $user_id,'));
    assert.ok(source.includes('$advancedCustomUser->showChannelVideosTab && $ownerCanUplaodVideos && $channelHasVideos'));
    assert.ok(source.includes("$channelSearch !== '' && empty($uploadedVideos)"));
    assert.ok(source.includes("__('No results found!')"));
});

test('pagination keeps the encoded filter while clear removes it', () => {
    const pagination = between('echo getPagination(', "'channelVideos'\n");
    assert.ok(pagination.includes("'?current=_pageNum_&tab=channelVideos'"));
    assert.ok(pagination.includes("$channelSearch !== '' ? '&search=' . urlencode($channelSearch) : ''"));
    const form = between('<form class="channel-video-search"', '</form>');
    assert.ok(form.includes("if ($channelSearch !== '')"));
    assert.ok(form.includes("$channelURL . '?tab=channelVideos'"));
});
