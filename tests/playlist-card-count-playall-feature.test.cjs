const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'channelPlaylistItems.php'), 'utf8');

function section(start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, 'Expected template section ' + start);
    return source.slice(from, to);
}

function inOrder(source, parts) {
    let cursor = -1;
    for (const part of parts) {
        const next = source.indexOf(part, cursor + 1);
        assert.ok(next > cursor, part);
        cursor = next;
    }
}

test('the visibility query covers the membership and the preview limit follows counting', () => {
    const data = section('$videosArrayId = PlayList::getVideosIdFromPlaylist', '<!-- channelPlaylistItems -->');
    inOrder(data, [
        "$_REQUEST['rowCount'] = count($videosArrayId);",
        'Video::getAllVideos(Video::SORT_TYPE_VIEWABLE, false, $isMyChannel, $videosArrayId, false, $isMyChannel)',
        '$plVideoCount = 0;',
        "array_column($videosP, null, 'id')",
        'foreach ($videosArrayId as $plIndex => $plVideoId)',
        '$plVideo = $videosById[$plVideoId] ?? null;',
        "if (empty($plVideo['created']))",
        'continue;',
        '$plVideoCount++;',
        'if ($plVideoCount > 6)',
        'continue;',
        '$videosP[$plIndex] = $plVideo;',
        'PlayLists::getURL(',
        'unset($videosById, $plVideo);'
    ]);
    assert.ok(!data.includes('$plVideoCount = count($videosP)'));
    assert.ok(!data.includes('unset($playlists[$key])'));
});

test('the first listed episode and Play All share the plugin URL and clean title', () => {
    const data = section("$plPlayAllLink = '';", '<!-- channelPlaylistItems -->');
    inOrder(data, [
        'if (!empty($program))',
        "$cleanTitle = $plVideo['clean_title'] ?? '';",
        "PlayLists::getURL($playlist['id'], $plIndex, $channelName, $playlist['name'], $cleanTitle)",
        "!empty($episodeURL) && $cleanTitle !== '' && !str_contains(rawurldecode($episodeURL), $cleanTitle)",
        "addQueryStringParameter($episodeURL, 'clean_title', $cleanTitle)",
        '$plEpisodeLinks[$plIndex] = $episodeURL;',
        'if (count($videosP) === 1)',
        '$plPlayAllLink = $plEpisodeLinks[$plIndex];'
    ]);
    assert.ok(source.includes('foreach ($videosP as $plIndex => $value)'));
    assert.ok(source.includes('$episodeLink = $plEpisodeLinks[$plIndex] ?? Video::getLink('));
    assert.ok(source.includes("htmlspecialchars($episodeLink, ENT_QUOTES, 'UTF-8')"));
    assert.equal(source.split('PlayLists::getURL(').length - 1, 1);
});

test('the heading keeps its name, duration, translations and accessible controls', () => {
    const heading = section('class="panel-heading clearfix"', 'class="panel-body"');
    for (const part of ['viewProgram/', 'seconds2human(', 'badge plVideoCount', 'echo $plVideoCount;', 'if (!empty($plPlayAllLink))', "htmlspecialchars($plPlayAllLink, ENT_QUOTES, 'UTF-8')", "__('Play All')", 'fas fa-film" aria-hidden="true"', 'fas fa-play" aria-hidden="true"']) {
        assert.ok(heading.includes(part), part);
    }
    assert.equal(heading.split('plPlayAll hrefLink').length - 1, 1);
    assert.ok(source.includes("__('Videos')"));
    const css = section('<style>', '</style>');
    assert.ok(css.includes('flex-wrap: wrap'));
    assert.ok(css.includes('.plPlayAll:focus'));
    assert.ok(css.includes('min-height: 30px'));
    assert.ok(css.includes('flex-basis: 100%'));
    assert.ok(css.includes('.plHeadingInfo ~ a.playAll { display: none; }'));
    assert.ok(!css.includes('overflow-x: hidden'));
});

function removalFixture(positions, total = positions.length, withPlay = true) {
    const script = section('function updateChannelPlaylistAfterRemoval(tile)', '$(function() {');
    const loads = [];
    const context = vm.createContext({
        URL,
        webSiteRootURL: 'https://example.test/site/',
        channelName: 'Channel Name',
        $: selector => ({load(url) { loads.push([selector, url]); }})
    });
    vm.runInContext(script, context);
    const links = positions.map(n => ({href: 'https://example.test/site/program/12/' + n + '/episode-' + n + '?clean_title=episode-' + n + '&a=1&b=2'}));
    const count = {textContent: String(total)};
    const play = withPlay ? {href: links[0].href, remove() { this.removed = true; }} : null;
    const panel = {
        getAttribute(name) { assert.equal(name, 'playListId'); return '12'; },
        querySelectorAll() { return links; },
        querySelector(selector) { return selector === '.plCountValue' ? count : play; }
    };
    function remove(index) {
        const link = links[index];
        context.updateChannelPlaylistAfterRemoval({
            closest() { return panel; },
            querySelector(selector) { return selector === ':scope > a.galleryLink' ? link : {}; },
            remove() { links.splice(index, 1); }
        });
    }
    return {links, count, play, remove, loads};
}

test('removal decrements the full total and preserves titles and URL parameters', () => {
    const card = removalFixture([0, 1, 2, 3, 4, 5], 15);
    card.remove(2);
    assert.equal(Number(card.count.textContent), 14);
    assert.equal(card.links.length, 5);
    assert.equal(card.play.href, card.links[0].href);
    assert.equal(card.links[2].href, 'https://example.test/site/program/12/2/episode-3?clean_title=episode-3&a=1&b=2');
    card.remove(0);
    assert.equal(Number(card.count.textContent), 13);
    assert.equal(card.play.href, 'https://example.test/site/program/12/0/episode-1?clean_title=episode-1&a=1&b=2');
    assert.equal(card.loads.length, 0);
});

test('removing the last visible episode leaves zero and no playback or reload', () => {
    const card = removalFixture([0, 2, 8]);
    card.remove(0);
    assert.equal(Number(card.count.textContent), 2);
    assert.equal(card.play.href, card.links[0].href);
    card.remove(1);
    card.remove(0);
    assert.equal(Number(card.count.textContent), 0);
    assert.equal(card.play.removed, true);
    assert.equal(card.loads.length, 0);
});

test('exhausting a preview with remaining videos refreshes once with or without the plugin', () => {
    for (const withPlay of [true, false]) {
        const card = removalFixture([0, 1, 2, 3, 4, 5], 9, withPlay);
        for (let i = 0; i < 5; i++) card.remove(0);
        assert.equal(card.loads.length, 0);
        card.remove(0);
        assert.equal(Number(card.count.textContent), 3);
        assert.equal(card.links.length, 0);
        if (withPlay) assert.equal(card.play.removed, true);
        assert.deepEqual(card.loads, [['#channelPlaylists', 'https://example.test/site/view/channelPlaylist.php?channelName=Channel%20Name']]);
    }
});

test('unavailable positions and fallback links are preserved', () => {
    const card = removalFixture([0, 2, 3]);
    card.remove(0);
    assert.equal(Number(card.count.textContent), 2);
    assert.equal(card.play.href, 'https://example.test/site/program/12/1/episode-2?clean_title=episode-2&a=1&b=2');
    const fallback = removalFixture([0, 1], 2, false);
    fallback.links[1].href = 'https://example.test/video/2/second';
    fallback.remove(0);
    assert.equal(Number(fallback.count.textContent), 1);
    assert.equal(fallback.links[0].href, 'https://example.test/video/2/second');
    fallback.remove(0);
    assert.equal(Number(fallback.count.textContent), 0);
    assert.equal(fallback.loads.length, 0);
});
