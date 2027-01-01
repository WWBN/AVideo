const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'channelBody.php'), 'utf8');
const start = source.indexOf('id="channelHome"');
const end = source.indexOf('id="channelVideos"', start);
const home = source.slice(start, end);

test('playlist rows follow the existing Home uploads and stay outside Videos', () => {
    assert.ok(start > 0 && end > start);
    const uploads = home.indexOf('plugin/YouPHPFlix2/view/modeFlixBody.php');
    const row = home.indexOf('<section class="channelHomePlaylistRow"');
    assert.ok(uploads > 0 && row > uploads);
    assert.equal(source.slice(end).includes('channelHomePlaylistRow'), false);
    assert.ok(source.slice(end).includes('createGallerySection($uploadedVideos, false)'));
});

test('public playlists use the channel visibility rules before rendering', () => {
    for (const guard of ["class_exists('PlayList')", "AVideoPlugin::isEnabledByName('PlayLists')", "function_exists('createGallerySection')", "AVideoPlugin::loadPluginIfEnabled('PlayLists')"]) {
        assert.ok(home.includes(guard), guard);
    }
    assert.ok(home.includes('PlayList::getAllFromUser($user_id, true, false, 0, 0, false)'));
    assert.ok(home.includes("($homePlaylist['status'] ?? '') !== 'public'"));
    assert.ok(home.includes("empty($homePlaylist['videos'])"));
    const lookup = home.indexOf('Video::getAllVideos(Video::SORT_TYPE_VIEWABLE, false, $isMyChannel, $homeVideoIds, false, $isMyChannel)');
    const skip = home.indexOf('if (empty($homeVideos))', lookup);
    const heading = home.indexOf('<h3 id="chpl-');
    assert.ok(lookup > 0 && skip > lookup && heading > skip);
    assert.ok(home.includes('[$_GET, $_POST, $_REQUEST] = $homePlaylistRequest;'));
});

test('gallery limits, linked headings and responsive columns are preserved', () => {
    assert.ok(home.includes('array_slice(PlayList::sortVideos($homeVideos, $homeVideoIds), 0, 6)'));
    assert.ok(home.includes('createGallerySection($homeSlice, false, true, 6, 4, 3, 2, false)'));
    assert.ok(home.includes('if (++$homePlaylistCount === 3)'));
    assert.ok(home.includes('aria-labelledby="chpl-<?php echo $homePlaylistId; ?>"'));
    assert.ok(home.includes('htmlspecialchars(PlayLists::getLink($homePlaylistId)'));
    assert.ok(home.includes("htmlspecialchars($homePlaylist['name']"));
    assert.equal(home.split('href="<?php echo $homePlaylistURL; ?>"').length - 1, 2);
    assert.ok(home.includes("__('Playlist')"));
    assert.ok(home.includes('flex-wrap: wrap'));
    assert.ok(home.includes('a:focus-visible'));
});

test('the secondary link combines its translated label with its own playlist heading', () => {
    const id = '<?php echo $homePlaylistId; ?>';
    assert.ok(home.includes(`aria-labelledby="chpl-link-${id} chpl-${id}"`));
    assert.ok(home.includes(`<span id="chpl-link-${id}"><?php echo htmlspecialchars(__('Playlist'), ENT_QUOTES, 'UTF-8'); ?></span>`));
    assert.ok(home.includes(`<h3 id="chpl-${id}">`));
});
