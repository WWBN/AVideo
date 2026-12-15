<?php

namespace Tests\Security\PlaylistMemberStatusFixtures;

class PlaylistMemberState
{
    public static $userId = 0;
    public static $admin = false;
    public static $canModerate = false;
    public static $statuses = [];
    public static $rows = [];
    public static $series = false;
}

class VideoDependencies
{
    private $id;
    public function __construct($title, $filename, $id) { $this->id = $id; }
    public function getStatus() { return PlaylistMemberState::$statuses[$this->id] ?? null; }
    public static function getVideoLight($videos_id, $refreshCache = false) { return ['users_id' => 12, 'users_id_company' => 0]; }
    public static function getImageFromFilename($filename, $type = '') { return (object) ['poster' => "videos/{$filename}/{$filename}.jpg", 'thumbsJpg' => "videos/{$filename}/{$filename}_thumbsV2.jpg"]; }
    public static function getVideoFromSeriePlayListsId($playlists_id) { return PlaylistMemberState::$series; }
    public static function getPoster($videos_id) { return "poster-of-{$videos_id}.jpg"; }
    public static function getCleanDuration($duration) { return '0:10'; }
}

class User
{
    public function __construct($id) {}
    public function getIsAdmin() { return PlaylistMemberState::$admin; }
    public static function getId() { return PlaylistMemberState::$userId; }
    public static function isAdmin() { return PlaylistMemberState::$admin; }
    public static function getNameIdentificationById($id) { return 'Playlist owner'; }
}

class Permissions
{
    public static function canAdminVideos() { return false; }
    public static function canModerateVideos() { return PlaylistMemberState::$canModerate; }
}

class API
{
    public static function isAPISecretValid() { return false; }
}

class PlaybackAccess
{
    public static function isAllowed($id) { return true; }
}

/** Age verification off: nothing is hidden or gated. */
class AgeVerification
{
    const API_PARAMETER_IGNORE = 'ignoreAgeVerification';
    public static function getVideosSQLFilter($alias = 'v.') { return ''; }
    public static function getCategoriesSQLFilter($alias = 'c.') { return ''; }
    public static function getCacheKeySuffix() { return ''; }
    public static function isVerified() { return true; }
    public static function videoRequiresVerification($videos_id) { return false; }
    public static function requireForVideo($videos_id) {}
    public static function requireForCategory($categories_id) {}
    public static function resetCache() {}
    public static function setIncludeRestrictedInListings($include) {}
    public static function isEnabled() { return false; }
    public static function getVideoRowInfo($row) { return []; }
    public static function filterVideoRows(array $rows) { return $rows; }
    public static function getAPIInfo() { return ['enabled' => false]; }
}

class AVideoPlugin
{
    public static function getObjectData($name) { return new \stdClass(); }
    public static function getDataObject($name) { return new \stdClass(); }
    public static function loadPluginIfEnabled($name) { return false; }
}

class PlayList
{
    public function __construct($id) {}
    public static function getVideosFromPlaylist($playlists_id, $a = false, $b = false) { return PlaylistMemberState::$rows; }
    public function getUsers_id() { return 12; }
    public function getName() { return 'Public playlist'; }
}

class PlayLists
{
    public static function scheduleLiveButton($playlist_id) { return ''; }
    public static function getURL($playlist_id, $count, $channelName, $name, $cleanTitle) { return "playlist/{$playlist_id}/{$count}"; }
    public static function getTrailerIfIsSerie($playlists_id) { return ''; }
}

class ImagesPlaceHolders
{
    public static $RETURN_URL = 1;
    public static function getAudioLandscape($type) { return 'audio.jpg'; }
}

function class_exists($name) { return \class_exists(__NAMESPACE__ . '\\' . $name); }
function getSearchVar() { return ''; }
function TimeLogStart($name) { return $name; }
function TimeLogEnd($name, $line, $limit = 0) {}
function getResolutionFromFilename($src, $withP) { return '720'; }
function mime_content_type_per_filename($src) { return 'video/mp4'; }
function getVideosURL($filename) { return ['mp4' => ['url' => "videos/{$filename}/{$filename}.mp4", 'type' => 'video']]; }
function _json_decode($value) { return json_decode((string) $value); }
function parseDurationToSeconds($value) { return 10; }
function getRowCount() { return 10; }
function object_to_array($value) { return (array) $value; }
function __($text) { return $text; }
function isValidURL($url) { return false; }

function videoNotFound($message) { throw new \RuntimeException('Video not available'); }

$playlistMemberExtract = function ($file, $signature) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException('Production code not found: ' . $signature);
    }
    $depth = 0;
    for ($index = strpos($source, '{', $start); $index < strlen($source); $index++) {
        if ($source[$index] === '{') {
            $depth++;
        } elseif ($source[$index] === '}' && --$depth === 0) {
            break;
        }
    }
    return substr($source, $start, $index - $start + 1);
};
// Production Video::canViewStatus() and the rules it depends on.
eval('namespace ' . __NAMESPACE__ . '; class Video extends VideoDependencies {
    const STATUS_ACTIVE = "a", STATUS_ACTIVE_AND_ENCODING = "k", STATUS_FANS_ONLY = "f",
        STATUS_UNLISTED = "u", STATUS_UNLISTED_BUT_SEARCHABLE = "s", STATUS_SCHEDULED_RELEASE_DATE = "h";
    public static $videoTypeEmbed = "embed", $videoTypeVideo = "video", $videoTypeAudio = "audio", $videoTypeSerie = "serie";
    ' . $playlistMemberExtract('objects/video.php', 'public static function getViewableStatus(') . '
    ' . $playlistMemberExtract('objects/video.php', 'public static function canViewStatus(') . '
    ' . $playlistMemberExtract('objects/video.php', 'public static function canEdit(') . '
    ' . $playlistMemberExtract('objects/video.php', 'public static function isOwner(') . '
}');
// Production PlayListElement and playListSource classes.
eval('namespace ' . __NAMESPACE__ . '; ' . $playlistMemberExtract('plugin/PlayLists/PlayListElement.php', 'class PlayListElement'));
eval('namespace ' . __NAMESPACE__ . '; ' . $playlistMemberExtract('plugin/PlayLists/PlayListElement.php', 'class playListSource'));
// Production PlayListPlayer::getPlayListData(), JSON-encoded into plugin/PlayLists/player.php (var playerPlaylist).
eval('namespace ' . __NAMESPACE__ . '; use stdClass; class PlayListPlayerFixture {
    public $videos = [];
    public $index = 0;
    private $playlists_id = 7;
    public function getIndex() { return $this->index; }
    ' . $playlistMemberExtract('plugin/PlayLists/PlayLists.php', 'public function getPlayListData()') . '
    ' . $playlistMemberExtract('plugin/PlayLists/PlayLists.php', 'public function getNextVideo()') . '
}');
// Production PlayListPlayer constructor and start position, with the playlist rows from the stub above.
eval('namespace ' . __NAMESPACE__ . '; use stdClass; class PlayListPlayerStartFixture {
    private $name, $videos, $isAdmin, $index, $users_id, $playlists_id, $tags_id, $ObjectData;
    private function _getName() { return ""; }
    private function _getVideos() { return PlaylistMemberState::$rows; }
    public function checkPlayMode() {}
    ' . $playlistMemberExtract('plugin/PlayLists/PlayLists.php', 'public function __construct($playlists_id, $tags_id') . '
    ' . $playlistMemberExtract('plugin/PlayLists/PlayLists.php', 'private function startOnFirstViewableMember()') . '
    ' . $playlistMemberExtract('plugin/PlayLists/PlayLists.php', 'public function getIndex()') . '
    ' . $playlistMemberExtract('plugin/PlayLists/PlayLists.php', 'public function getCurrentVideo()') . '
    ' . $playlistMemberExtract('plugin/PlayLists/PlayLists.php', 'public function getNextVideo()') . '
    ' . $playlistMemberExtract('plugin/PlayLists/PlayLists.php', 'public function getPlayListData()') . '
}');
foreach (['function setPlayListIndex(', 'function getPlayListIndex()', 'function getPlayListData()', 'function getPlayListCurrentVideosId('] as $playlistMemberHelper) {
    eval('namespace ' . __NAMESPACE__ . '; ' . $playlistMemberExtract('objects/functions.php', $playlistMemberHelper));
}
unset($playlistMemberHelper);
unset($playlistMemberExtract);

function renderPlaylistSidebar($playlist_id, $playlist_index)
{
    global $global;
    $advancedCustom = new \stdClass();
    $source = file_get_contents(dirname(__DIR__, 2) . '/view/include/playlist.php');
    $require = "require_once \$global['systemRootPath'] . 'objects/playlist.php';";
    if (strpos($source, $require) === false) {
        throw new \RuntimeException('Sidebar require line not found');
    }
    // The PlayList class is the stub above; never load the real file.
    $source = str_replace($require, '', $source);
    ob_start();
    eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
    return ob_get_clean();
}

function renderCollectionSelector($collectionsList)
{
    $advancedCustom = new \stdClass();
    ob_start();
    eval('namespace ' . __NAMESPACE__ . '; ?>' . file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayLists/playListHolder.html.php'));
    return ob_get_clean();
}

function prepareSelectedMember($file, $video)
{
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    $start = strpos($source, '$video = $plp->getCurrentVideo();');
    if ($file === 'view/modeYoutube.php') {
        $start = strpos($source, '$video = $plp->getCurrentVideo();', $start + 1);
    }
    $end = strpos($source, $file === 'view/modeYoutube.php' ? '$videos_id = $_getVideos_id' : '$playlist_index = $plp->getIndex();', $start);
    if ($start === false || $end === false) {
        throw new \LogicException('Selected member preparation not found');
    }
    $plp = new class($video) {
        private $video;
        public function __construct($video) { $this->video = $video; }
        public function getCurrentVideo() { return $this->video; }
    };
    // Execute the real page's status check, stopping before unrelated page construction.
    $body = substr($source, $start, $end - $start);
    if ($file === 'view/modeYoutube.php') {
        $body .= '}';
    }
    eval('namespace ' . __NAMESPACE__ . '; ' . $body);
    return $video;
}

function prepareNextMember($autoPlayVideo)
{
    $source = file_get_contents(dirname(__DIR__, 2) . '/view/modeYoutube.php');
    $start = strpos($source, "if (!empty(\$autoPlayVideo) && !empty(\$autoPlayVideo['filename'])");
    $end = strpos($source, 'TimeLogEnd(', $start);
    if ($start === false || $end === false) {
        throw new \LogicException('Autoplay preparation not found');
    }
    eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start));
    return [$autoPlaySources, $autoPlayURL, $autoPlayPoster, $autoPlayThumbsSprit];
}

function prepareGalleryMembers($playList)
{
    $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayLists/playerEmbed.php');
    $start = strpos($source, '$videos = array();');
    $end = strpos($source, '$_page = new Page(', $start);
    if ($start === false || $end === false) {
        throw new \LogicException('Gallery preparation not found');
    }
    eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start));
    return $videos;
}

function getVideosURL_V2($filename) { return ['jpg' => ['url' => "{$filename}.jpg"], 'jpg_thumbsSprit' => ['url' => "{$filename}_sprite.jpg"]]; }
function getSources($filename, $returnArray) { return ["{$filename}.mp4"]; }

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\PlaylistMemberStatusFixtures\PlaylistMemberState;
use Tests\Security\PlaylistMemberStatusFixtures\PlayListPlayerFixture;
use Tests\Security\PlaylistMemberStatusFixtures\PlayListPlayerStartFixture;
use function Tests\Security\PlaylistMemberStatusFixtures\renderPlaylistSidebar;
use function Tests\Security\PlaylistMemberStatusFixtures\renderCollectionSelector;
use function Tests\Security\PlaylistMemberStatusFixtures\prepareSelectedMember;
use function Tests\Security\PlaylistMemberStatusFixtures\prepareNextMember;
use function Tests\Security\PlaylistMemberStatusFixtures\prepareGalleryMembers;
use function Tests\Security\PlaylistMemberStatusFixtures\getPlayListCurrentVideosId;
use function Tests\Security\PlaylistMemberStatusFixtures\getPlayListIndex;

/**
 * GHSA-w4f6-wc25-wvjx: PlayList::getVideosFromPlaylist() only excludes inactive members, so the watch-page playlist
 * sidebar (view/include/playlist.php) and the playlist player page data (plugin/PlayLists/player.php) described draft,
 * scheduled and unpublished members of a public playlist (title, description, poster with the media filename).
 * Rendered pages must not describe a video whose status the viewer cannot see (maintainer decision 2026-12-06);
 * the playlist JSON/API responses are not part of this change.
 */
class PlaylistMemberStatusTest extends TestCase
{
    protected function setUp(): void
    {
        PlaylistMemberState::$userId = 0;
        PlaylistMemberState::$admin = false;
        PlaylistMemberState::$canModerate = false;
        PlaylistMemberState::$series = false;
        // 101 public, 102 hidden member, 103 public, 104 unlisted
        PlaylistMemberState::$statuses = [101 => 'a', 102 => 'c', 103 => 'a', 104 => 'u'];
        PlaylistMemberState::$rows = [$this->row(101), $this->row(102), $this->row(103), $this->row(104)];
    }

    private function row($id)
    {
        return ['id' => $id, 'videos_id' => $id, 'type' => 'video', 'filename' => "file_{$id}", 'title' => "Title {$id}",
            'description' => "Description {$id}", 'duration' => '0:10', 'externalOptions' => '{}', 'created' => '2026-01-01 00:00:00',
            'likes' => 3, 'views_count' => 9, 'channelName' => 'owner', 'clean_title' => "title-{$id}",
            'images' => ['poster' => "videos/file_{$id}/file_{$id}.jpg"], 'progress' => ['percent' => 0]];
    }

    private function playerData()
    {
        unset($GLOBALS['playListData'], $GLOBALS['messagesFromPlayList']);
        $player = new PlayListPlayerFixture();
        $player->videos = PlaylistMemberState::$rows;
        return json_decode(json_encode($player->getPlayListData()), true);
    }

    public function hiddenStatusProvider()
    {
        return ['draft' => ['c'], 'scheduled' => ['h'], 'unpublished' => ['p'], 'inactive' => ['i'], 'encoding' => ['e']];
    }

    /** @dataProvider hiddenStatusProvider */
    public function testAnonymousPlayerDataDoesNotDescribeHiddenMembers($status)
    {
        PlaylistMemberState::$statuses[102] = $status;
        $data = $this->playerData();
        // Positions are kept, so player.playlist.currentItem(playlist_index) still selects the right member.
        $this->assertSame([101, 102, 103, 104], array_column($data, 'videos_id'));
        $hidden = $data[1];
        $this->assertSame('', $hidden['name']);
        $this->assertSame('', $hidden['description']);
        $this->assertSame('', $hidden['poster']);
        $this->assertSame([], $hidden['thumbnail']);
        $this->assertSame([], $hidden['tracks']);
        $this->assertSame(0, $hidden['duration']);
        $this->assertSame(0, $hidden['created']);
        $this->assertSame(0, $hidden['likes']);
        $this->assertSame(0, $hidden['views']);
        $this->assertSame('', $hidden['sources'][0]['src']);
        $this->assertStringNotContainsString('file_102', json_encode($data));
        $this->assertStringNotContainsString('Title 102', json_encode($data));
    }

    public function testPlayerDataOfPublicAndUnlistedMembersIsUnchanged()
    {
        $data = $this->playerData();
        foreach ([0 => 101, 2 => 103, 3 => 104] as $index => $id) {
            $this->assertSame("Title {$id}", $data[$index]['name']);
            $this->assertSame("Description {$id}", $data[$index]['description']);
            $this->assertSame("videos/file_{$id}/file_{$id}.jpg", $data[$index]['poster']);
            $this->assertSame("videos/file_{$id}/file_{$id}_thumbsV2.jpg", $data[$index]['thumbnail'][0]['src']);
            $this->assertSame("videos/file_{$id}/file_{$id}.mp4", $data[$index]['sources'][0]['src']);
            $this->assertSame(10, $data[$index]['duration']);
            $this->assertSame(3, $data[$index]['likes']);
            $this->assertSame(9, $data[$index]['views']);
        }
    }

    public function testNonemptySubtitleTracksAreRedactedOnlyForHiddenMembers()
    {
        $tracks = [['src' => 'subtitles.vtt', 'label' => 'English', 'kind' => 'captions']];
        foreach ([101, 102, 104] as $id) {
            $element = new \Tests\Security\PlaylistMemberStatusFixtures\PlayListElement(
                'Title', 'Description', 10, [], [], 'poster.jpg', 0, '2026-01-01', 3, 9, $id, '', $tracks
            );
            $this->assertSame($id === 102 ? [] : $tracks, $element->tracks);
        }
    }

    public function staffProvider()
    {
        return ['owner' => [12, false, false], 'admin' => [1, true, false], 'moderator' => [5, false, true]];
    }

    /** @dataProvider staffProvider */
    public function testOwnerAndStaffStillGetTheHiddenMemberInThePlayer($userId, $admin, $moderator)
    {
        PlaylistMemberState::$userId = $userId;
        PlaylistMemberState::$admin = $admin;
        PlaylistMemberState::$canModerate = $moderator;
        $hidden = $this->playerData()[1];
        $this->assertSame('Title 102', $hidden['name']);
        $this->assertSame('Description 102', $hidden['description']);
        $this->assertSame('videos/file_102/file_102.jpg', $hidden['poster']);
        $this->assertSame('videos/file_102/file_102.mp4', $hidden['sources'][0]['src']);
    }

    public function testLoggedViewerWhoIsNotTheOwnerDoesNotGetTheHiddenMember()
    {
        PlaylistMemberState::$userId = 33;
        PlaylistMemberState::$statuses[102] = 'h';
        $this->assertSame('', $this->playerData()[1]['name']);
    }

    /** @dataProvider hiddenStatusProvider */
    public function testAnonymousSidebarDoesNotListHiddenMembers($status)
    {
        PlaylistMemberState::$statuses[102] = $status;
        $html = renderPlaylistSidebar(7, 0);
        $this->assertStringNotContainsString('Title 102', $html);
        $this->assertStringNotContainsString('file_102', $html);
        $this->assertStringNotContainsString('removeFromPlayList(102', $html);
        foreach ([101, 103, 104] as $id) {
            $this->assertStringContainsString("Title {$id}", $html);
            $this->assertStringContainsString("videos/file_{$id}/file_{$id}.jpg", $html);
        }
        // The remaining members keep their playlist position in the links.
        $this->assertStringContainsString('href="playlist/7/0"', $html);
        $this->assertStringNotContainsString('href="playlist/7/1"', $html);
        $this->assertStringContainsString('href="playlist/7/2"', $html);
        $this->assertStringContainsString('href="playlist/7/3"', $html);
    }

    /** @dataProvider staffProvider */
    public function testOwnerAndStaffSidebarIsUnchanged($userId, $admin, $moderator)
    {
        PlaylistMemberState::$userId = $userId;
        PlaylistMemberState::$admin = $admin;
        PlaylistMemberState::$canModerate = $moderator;
        $html = renderPlaylistSidebar(7, 1);
        foreach ([101, 102, 103, 104] as $index => $id) {
            $this->assertStringContainsString("Title {$id}", $html);
            $this->assertStringContainsString("href=\"playlist/7/{$index}\"", $html);
        }
        $this->assertStringContainsString('removeFromPlayList(102', $html);
    }

    public function testPlayerEmbedGalleryLeavesHiddenMembersOut()
    {
        $videos = prepareGalleryMembers(PlaylistMemberState::$rows);
        $this->assertSame([0, 2, 3], array_keys($videos));
        $this->assertSame([101, 103, 104], array_column($videos, 'id'));
        $this->assertStringNotContainsString('file_102', json_encode($videos));
        $this->assertStringNotContainsString('Title 102', json_encode($videos));
    }

    public function testCollectionSelectorDoesNotDescribeHiddenSeries()
    {
        $html = renderCollectionSelector([
            ['videos_id' => 102, 'serie_playlists_id' => 22, 'title' => 'Hidden series'],
            ['videos_id' => 104, 'serie_playlists_id' => 24, 'title' => 'Unlisted series'],
        ]);
        $this->assertStringNotContainsString('Hidden series', $html);
        $this->assertStringContainsString('Unlisted series', $html);
    }

    public function selectedPageProvider()
    {
        return ['watch page' => ['view/modeYoutube.php'], 'playlist player' => ['plugin/PlayLists/player.php']];
    }

    /** @dataProvider selectedPageProvider */
    public function testSelectedHiddenMemberStopsBeforePageRendering($file)
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Video not available');
        prepareSelectedMember($file, $this->row(102));
    }

    /** @dataProvider selectedPageProvider */
    public function testSelectedPublicMemberIsUnchanged($file)
    {
        $this->assertSame($this->row(101), prepareSelectedMember($file, $this->row(101)));
    }

    private function startPlayer($requestIndex)
    {
        $previousIndex = $GLOBALS['__playlistIndex'] ?? null;
        $previousRequest = $_REQUEST;
        $previousGlobal = $GLOBALS['global'] ?? null;
        try {
            $GLOBALS['__playlistIndex'] = null;
            $_REQUEST = isset($requestIndex) ? ['playlist_index' => $requestIndex] : [];
            $GLOBALS['global']['webSiteRootURL'] = 'https://example.test/';
            $player = new PlayListPlayerStartFixture(7, 0);
            $video = $player->getCurrentVideo();
            return [$player->getIndex(), $video['id'] ?? null, $video['url'] ?? null, getPlayListIndex()];
        } finally {
            $GLOBALS['__playlistIndex'] = $previousIndex;
            $_REQUEST = $previousRequest;
            $GLOBALS['global'] = $previousGlobal;
        }
    }

    public function testPlaylistWithoutPositionStartsOnTheFirstMemberTheVisitorCanSee()
    {
        PlaylistMemberState::$statuses = [101 => 'c', 102 => 'h', 103 => 'a', 104 => 'u'];
        // The selected row, the sidebar active item and the player currentItem all use this index.
        $this->assertSame([2, 103, 'https://example.test/playlist/7/2', 2], $this->startPlayer(null));
        // An explicit position on a hidden member is kept, so the pages still answer videoNotFound for it.
        $this->assertSame([1, 102, 'https://example.test/playlist/7/1', 1], $this->startPlayer(1));
    }

    public function testExplicitZeroPositionOnAHiddenMemberIsNotMoved()
    {
        PlaylistMemberState::$statuses[101] = 'c';
        foreach ([0, '0'] as $requestIndex) {
            $this->assertSame([0, 101, 'https://example.test/playlist/7/0', 0], $this->startPlayer($requestIndex));
        }
    }

    public function testMovedStartKeepsMemberPositionsAndRequestContainers()
    {
        $savedGlobals = [];
        foreach (['__playlistIndex', 'playListData', 'messagesFromPlayList', 'global'] as $key) {
            $savedGlobals[$key] = $GLOBALS[$key] ?? null;
        }
        $request = $_REQUEST;
        $get = $_GET;
        $cookies = $_COOKIE;
        try {
            PlaylistMemberState::$statuses = [101 => 'c', 102 => 'h', 103 => 'a', 104 => 'u'];
            $GLOBALS['__playlistIndex'] = null;
            unset($GLOBALS['playListData']);
            $GLOBALS['global']['webSiteRootURL'] = 'https://example.test/';
            $_REQUEST = $_GET = ['playlist_id' => 7];
            $_COOKIE = ['playlist_fixture' => 'unchanged'];
            $player = new PlayListPlayerStartFixture(7, 0);
            $data = $player->getPlayListData();
            $this->assertSame([101, 102, 103, 104], array_map(function ($member) { return $member->getVideos_id(); }, $data));
            $this->assertSame(2, $player->getIndex());
            $this->assertSame(2, getPlayListIndex());
            $this->assertSame(103, $player->getCurrentVideo()['id']);
            $this->assertSame(103, getPlayListCurrentVideosId(false));
            $this->assertSame(104, $player->getNextVideo()['id']);
            $this->assertSame(['playlist_id' => 7], $_REQUEST);
            $this->assertSame(['playlist_id' => 7], $_GET);
            $this->assertSame(['playlist_fixture' => 'unchanged'], $_COOKIE);
            $html = renderPlaylistSidebar(7, $player->getIndex());
            $this->assertMatchesRegularExpression('/<li class=" active"[^>]*>\s*<a href="playlist\/7\/2" title="Title 103"/', $html);
        } finally {
            foreach ($savedGlobals as $key => $value) {
                $GLOBALS[$key] = $value;
            }
            $_REQUEST = $request;
            $_GET = $get;
            $_COOKIE = $cookies;
        }
    }

    public function testInitialPlayerDetailsAndCountersFollowTheSelectedMember()
    {
        $this->assertSame([
            'views' => [103],
            'details' => ['https://example.test/view/modeYoutubeBottom.php?videos_id=103'],
            'seek' => [17],
        ], $this->runPlayerInitialization('2'));
    }

    public function testInitialPlayerDetailsAndCountersUseTheFirstMemberForIndexZero()
    {
        $this->assertSame([
            'views' => [101],
            'details' => ['https://example.test/view/modeYoutubeBottom.php?videos_id=101'],
            'seek' => [91],
        ], $this->runPlayerInitialization('0'));
    }

    public function testInitialPlayerDetailsFallBackToTheFirstItemForAPositionOutsideTheList()
    {
        // Video.js playlist currentItem() ignores such a position and plays item 0, as the page did before.
        foreach (['3', '99', '-1'] as $index) {
            $this->assertSame([
                'views' => [101],
                'details' => ['https://example.test/view/modeYoutubeBottom.php?videos_id=101'],
                'seek' => [91],
            ], $this->runPlayerInitialization($index), "position $index");
        }
    }

    private function runPlayerInitialization($index)
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayLists/player.php');
        $start = strpos($source, 'var playerPlaylist =');
        $end = strpos($source, '</script>', $start);
        $script = substr($source, $start, $end - $start);
        $script = preg_replace('/<\?php echo json_encode\(\$playListData\); \?>/', json_encode([
            ['videos_id' => 101, 'videoStartSeconds' => 91],
            ['videos_id' => 102, 'videoStartSeconds' => 32],
            ['videos_id' => 103, 'videoStartSeconds' => 17],
        ]), $script);
        $script = str_replace('<?php echo $playlist_index; ?>', $index, $script);
        $script = str_replace('<?php echo $global[\'webSiteRootURL\']; ?>', 'https://example.test/', $script);
        $script = str_replace('<?php echo PlayerSkins::getDataSetup(); ?>', '', $script);
        $this->assertStringNotContainsString('<?php', $script);
        // Run the real initialization code, including its document-ready callback. No browser, network or timers.
        $harness = <<<'JS'
const observed = {views: [], details: [], seek: []};
const document = {};
const handlers = {};
const playlist = Object.assign(function () {}, {
    autoadvance() {}, repeat() {}, currentItem(index) { this.index = index; },
    currentIndex() { return this.index; }
});
const player = {playlist, playlistUi() {}, on(event, fn) { handlers[event] = fn; },
    currentTime(value) { if (arguments.length) observed.seek.push(value); return 5; }};
function $(selector) { return {length: 0, ready(fn) { fn(); }, keyup() {}, click() {}, change() {}, bind() {},
    load(url) { observed.details.push(url); }}; }
function setTimeout() {}
function addView(id) { observed.views.push(id); }
const console = {log() {}};
JS;
        $script = $harness . "\n" . $script . "\nhandlers.play.call(player); process.stdout.write(JSON.stringify(observed));";
        $process = proc_open(['node'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        fwrite($pipes[0], $script);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process), $errors);
        return json_decode($output, true);
    }

    public function testPlaylistStartIsUnchangedWhenTheFirstMemberIsVisibleOrNoMemberIs()
    {
        $this->assertSame([0, 101, 'https://example.test/playlist/7/0', 0], $this->startPlayer(null));
        $this->assertSame([3, 104, 'https://example.test/playlist/7/3', 3], $this->startPlayer(3));
        PlaylistMemberState::$statuses = [101 => 'c', 102 => 'h', 103 => 'p', 104 => 'i'];
        // Nothing visible: row 0 stays selected and the pages refuse it as before.
        $this->assertSame([0, 101, 'https://example.test/playlist/7/0', 0], $this->startPlayer(null));
    }

    /** @dataProvider staffProvider */
    public function testOwnerAndStaffStillStartOnTheFirstMember($userId, $admin, $moderator)
    {
        PlaylistMemberState::$userId = $userId;
        PlaylistMemberState::$admin = $admin;
        PlaylistMemberState::$canModerate = $moderator;
        PlaylistMemberState::$statuses[101] = 'c';
        $this->assertSame([0, 101, 'https://example.test/playlist/7/0', 0], $this->startPlayer(null));
    }

    public function testHiddenNextMemberDoesNotExportImagesOrSources()
    {
        $next = $this->row(102) + ['url' => 'playlist/7/1'];
        $this->assertSame([[], '', '', ''], prepareNextMember($next));
    }

    public function testPublicNextMemberIsUnchanged()
    {
        $next = $this->row(103) + ['url' => 'playlist/7/2'];
        $this->assertSame([['file_103.mp4'], 'playlist/7/2', 'file_103.jpg', 'file_103_sprite.jpg'], prepareNextMember($next));
    }

    /** @dataProvider staffProvider */
    public function testOwnerAndStaffRetainDirectRenderingAndGalleryMembers($userId, $admin, $moderator)
    {
        PlaylistMemberState::$userId = $userId;
        PlaylistMemberState::$admin = $admin;
        PlaylistMemberState::$canModerate = $moderator;
        foreach (['view/modeYoutube.php', 'plugin/PlayLists/player.php'] as $file) {
            $this->assertSame($this->row(102), prepareSelectedMember($file, $this->row(102)));
        }
        $this->assertCount(4, prepareGalleryMembers(PlaylistMemberState::$rows));
        $html = renderCollectionSelector([['videos_id' => 102, 'serie_playlists_id' => 22, 'title' => 'Hidden series']]);
        $this->assertStringContainsString('Hidden series', $html);
        $next = $this->row(102) + ['url' => 'playlist/7/1'];
        $this->assertSame([['file_102.mp4'], 'playlist/7/1', 'file_102.jpg', 'file_102_sprite.jpg'], prepareNextMember($next));
    }

    public function testRedactionPreservesCurrentAndNextVideoPositions()
    {
        $previousData = $GLOBALS['playListData'] ?? null;
        $previousIndex = $GLOBALS['__playlistIndex'] ?? null;
        $previousGlobal = $GLOBALS['global'] ?? null;
        try {
            unset($GLOBALS['playListData']);
            $player = new PlayListPlayerFixture();
            $player->videos = PlaylistMemberState::$rows;
            $GLOBALS['playListData'] = $player->getPlayListData();
            $GLOBALS['global']['webSiteRootURL'] = 'https://example.test/';
            foreach ([101, 102, 103, 104] as $index => $id) {
                $GLOBALS['__playlistIndex'] = $index;
                $player->index = $index;
                $this->assertSame($id, getPlayListCurrentVideosId(false));
                $nextIndex = ($index + 1) % 4;
                $next = $player->getNextVideo();
                $this->assertSame([101, 102, 103, 104][$nextIndex], $next['videos_id']);
                $this->assertSame("https://example.test/playlist/7/{$nextIndex}", $next['url']);
            }
        } finally {
            $GLOBALS['playListData'] = $previousData;
            $GLOBALS['__playlistIndex'] = $previousIndex;
            $GLOBALS['global'] = $previousGlobal;
        }
    }

    public function testPlaylistJsonAndApiAreNotChanged()
    {
        $root = dirname(__DIR__, 2);
        // getVideosFromPlaylist() still keeps every non-inactive member for the JSON/API responses.
        $this->assertStringContainsString("WHERE playlists_id = ? AND v.status != 'i' ", file_get_contents($root . '/objects/playlist.php'));
        // PlayListElement is only built for the rendered player pages, never for a JSON/API response.
        $builders = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/plugin/PlayLists', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (substr($file->getFilename(), -4) === '.php' && strpos(file_get_contents($file->getPathname()), 'new PlayListElement(') !== false) {
                $builders[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }
        sort($builders);
        $this->assertSame(['plugin/PlayLists/PlayLists.php', 'plugin/PlayLists/embed.php'], $builders);
        $this->assertStringNotContainsString('new PlayListElement(', file_get_contents($root . '/plugin/API/API.php'));
        $this->assertStringNotContainsString('new PlayListElement(', file_get_contents($root . '/objects/playlistsVideos.json.php'));
    }
}
