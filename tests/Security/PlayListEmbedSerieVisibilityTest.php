<?php

namespace Tests\Security\PlayListEmbedSerieVisibilityFixtures;

class EmbedState
{
    public static $userId = 0;
    public static $isAdmin = false;
    // playlists_id => [status, owner]
    public static $playlists = [];
    // playlists_id => member rows
    public static $members = [];
    // videos_id => true when the caller is outside the video's user groups
    public static $groupDenied = [];
    public static $startIndex = 0;
    public static $playlistReads = [];
    public static $collections = false;
}

class PlayListDependencies
{
    private $id;
    public function __construct($id) { $this->id = $id; }
    public function getStatus() { return EmbedState::$playlists[$this->id][0] ?? ''; }
    public function getUsers_id() { return EmbedState::$playlists[$this->id][1] ?? 0; }
    public static function getVideosFromPlaylist($playlists_id)
    {
        EmbedState::$playlistReads[] = $playlists_id;
        return EmbedState::$members[$playlists_id] ?? [];
    }
}

class Video
{
    public static $videoTypeSerie = 'serie';
    public static $videoTypeVideo = 'video';
    public static $videoTypeAudio = 'audio';
    public static function userGroupAndVideoGroupMatch($users_id, $videos_id) { return empty(EmbedState::$groupDenied[$videos_id]); }
    public static function getImageFromFilename($filename, $type = 'video') { return (object) ['thumbsJpg' => "{$filename}.jpg", 'poster' => "{$filename}.jpg"]; }
    public static function getLastVideoTimePosition($videos_id) { return 0; }
}

class User
{
    public static function getId() { return EmbedState::$userId; }
    public static function isAdmin() { return EmbedState::$isAdmin; }
    public static function isLogged() { return !empty(EmbedState::$userId); }
}

class playListSource
{
    public $src;
    public $videos_id;
    public function __construct($src, $videos_id) { $this->src = $src; $this->videos_id = $videos_id; }
}

class PlayListElement
{
    public $name;
    public $videos_id;
    public $className;
    public function __construct($name, $description, $duration, $playListSource, $playListThumbnail, $poster, $videoStartSeconds, $created, $likes, $views, $videos_id, $className = '', $tracks = array())
    {
        $this->name = $name;
        $this->videos_id = $videos_id;
        $this->className = trim($className);
    }
}

function TimeLogStart($name) {}
function TimeLogEnd($name, $line, $limit = 0) {}
function getVideosURL($filename) { return [['type' => 'video', 'url' => "media/{$filename}.mp4"]]; }
function _json_decode($json) { return json_decode((string) $json); }
function parseDurationToSeconds($duration) { return 0; }

$embedSerieExtract = function ($file, $signature) {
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
eval('namespace ' . __NAMESPACE__ . '; class PlayList extends PlayListDependencies { '
    . $embedSerieExtract('objects/playlist.php', 'public static function canSee($playlist_id, $users_id)')
    . $embedSerieExtract('objects/playlist.php', 'public static function showPlayListSelector($playListArray)') . ' }');
foreach (['function setPlayListIndex($index)', 'function getPlayListIndex()'] as $embedSerieHelper) {
    eval('namespace ' . __NAMESPACE__ . '; ' . $embedSerieExtract('objects/functions.php', $embedSerieHelper));
}
$embedSerieSource = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayLists/embed.php');
$embedSerieStart = strpos($embedSerieSource, '$playlist_index = intval(');
$embedSerieEnd = strpos($embedSerieSource, '$playListData_videos_id = getPlayListDataVideosId();');
if (strpos($embedSerieSource, 'setVideos_id($playListData_videos_id[$pl_index]);') === false
    || strpos($embedSerieSource, '$pl_index = getPlayListIndex();') !== false) {
    throw new \RuntimeException('embed.php no longer starts the player from the $pl_index computed after the loop');
}
if ($embedSerieStart === false || $embedSerieEnd === false) {
    throw new \RuntimeException('Production player preparation not found');
}
// Run the real initialization and loop, including the request/global index interaction.
eval('namespace ' . __NAMESPACE__ . '; use stdClass; function buildEmbedPlayList($playList) {
    $timelogname = "fixture";
    $subtitleTracks = array();
    EmbedState::$members[5] = $playList;
    ' . substr($embedSerieSource, $embedSerieStart, $embedSerieEnd - $embedSerieStart) . '
    EmbedState::$startIndex = $pl_index;
    EmbedState::$collections = $collectionsList;
    return $playListData;
}');
unset($embedSerieExtract, $embedSerieHelper, $embedSerieSource, $embedSerieStart, $embedSerieEnd);

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\PlayListEmbedSerieVisibilityFixtures\EmbedState;
use function Tests\Security\PlayListEmbedSerieVisibilityFixtures\buildEmbedPlayList;

/**
 * GHSA-h62x-jcr4-fp7f: plugin/PlayLists/embed.php checked only the playlist in the URL. A serie video in it was expanded
 * into its own playlist's videos without checking that playlist, so another user's private playlist could be listed
 * through a public playlist that contains its serie video.
 */
class PlayListEmbedSerieVisibilityTest extends TestCase
{
    private $previousCanSee;
    private $previousRequest;
    private $previousGet;
    private $previousIndex;

    protected function setUp(): void
    {
        $this->previousCanSee = $GLOBALS['playListCanSee'] ?? null;
        $this->previousRequest = $_REQUEST;
        $this->previousGet = $_GET;
        $this->previousIndex = $GLOBALS['__playlistIndex'] ?? null;
        $_REQUEST = [];
        $_GET = ['playlists_id' => 5];
        $GLOBALS['playListCanSee'] = [];
        EmbedState::$userId = 3;
        EmbedState::$isAdmin = false;
        EmbedState::$groupDenied = [];
        EmbedState::$playlistReads = [];
        EmbedState::$playlists = [
            5 => ['public', 3],   // the playlist in the URL, owned by user 3
            1 => ['public', 2],   // user 2's public serie playlist
            2 => ['private', 2],  // user 2's private serie playlist
        ];
        EmbedState::$members = [
            1 => [self::row(4, 'public member'), self::row(1, 'group member')],
            2 => [self::row(2, 'private member'), self::row(4, 'public member')],
        ];
    }

    protected function tearDown(): void
    {
        $GLOBALS['playListCanSee'] = $this->previousCanSee;
        $_REQUEST = $this->previousRequest;
        $_GET = $this->previousGet;
        $GLOBALS['__playlistIndex'] = $this->previousIndex;
    }

    private static function row($videos_id, $title, $type = 'video', $serie = null)
    {
        return ['videos_id' => $videos_id, 'title' => $title, 'description' => '', 'duration' => '', 'filename' => "file{$videos_id}",
            'type' => $type, 'serie_playlists_id' => $serie, 'externalOptions' => '', 'cre' => '2026-12-01 00:00:00'];
    }

    private function urlPlaylist()
    {
        return [
            self::row(10, 'own video'),
            self::row(6, 'serie of public playlist', 'serie', 1),
            self::row(7, 'serie of private playlist', 'serie', 2),
        ];
    }

    private function listed($playList)
    {
        return array_map(function ($element) {
            return [$element->videos_id, $element->className];
        }, buildEmbedPlayList($playList));
    }

    public function testPrivateSeriePlaylistOfAnotherUserIsNotExpanded()
    {
        foreach ([3, 0] as $userId) {
            EmbedState::$userId = $userId;
            $GLOBALS['playListCanSee'] = [];
            $listed = $this->listed($this->urlPlaylist());
            $this->assertNotContains([2, 'embedPlayList subPlaylistCollection-2'], $listed, "users_id={$userId}");
            $this->assertNotContains([4, 'embedPlayList subPlaylistCollection-2'], $listed, "users_id={$userId}");
            $this->assertContains([10, 'embedPlayList'], $listed);
            $this->assertContains([4, 'embedPlayList subPlaylistCollection-1'], $listed);
            $this->assertNotContains(2, EmbedState::$playlistReads);
        }
    }

    public function testOwnerAndAdminStillSeeThePrivateSeriePlaylist()
    {
        EmbedState::$userId = 2;
        $this->assertContains([2, 'embedPlayList subPlaylistCollection-2'], $this->listed($this->urlPlaylist()));

        EmbedState::$userId = 1;
        EmbedState::$isAdmin = true;
        $GLOBALS['playListCanSee'] = [];
        $this->assertContains([2, 'embedPlayList subPlaylistCollection-2'], $this->listed($this->urlPlaylist()));
    }

    public function testUnlistedSeriePlaylistIsStillExpanded()
    {
        EmbedState::$playlists[2] = ['unlisted', 2];
        $this->assertContains([2, 'embedPlayList subPlaylistCollection-2'], $this->listed($this->urlPlaylist()));
    }

    public function testSerieVideosOutsideTheCallersGroupsAreSkippedLikeTopLevelVideos()
    {
        EmbedState::$groupDenied = [1 => true];
        $listed = $this->listed(array_merge($this->urlPlaylist(), [self::row(1, 'group member')]));
        $this->assertNotContains([1, 'embedPlayList subPlaylistCollection-1'], $listed);
        $this->assertNotContains([1, 'embedPlayList'], $listed);
        $this->assertContains([4, 'embedPlayList subPlaylistCollection-1'], $listed);

        EmbedState::$isAdmin = true;
        $this->assertContains([1, 'embedPlayList subPlaylistCollection-1'], $this->listed($this->urlPlaylist()));
    }

    public function testSelectedVideoAfterHiddenSerieStartsAtMappedZeroIndex()
    {
        $_REQUEST['playlist_index'] = 1;
        $listed = $this->listed([
            self::row(7, 'private serie', 'serie', 2),
            self::row(10, 'selected video'),
            self::row(11, 'next video'),
        ]);
        $this->assertSame(0, EmbedState::$startIndex);
        $this->assertSame(10, $listed[EmbedState::$startIndex][0]);
    }

    public function testSelectedSerieAfterHiddenSerieStartsAtItsFirstMember()
    {
        $_REQUEST['playlist_index'] = 1;
        $listed = $this->listed([
            self::row(7, 'private serie', 'serie', 2),
            self::row(6, 'selected public serie', 'serie', 1),
        ]);
        $this->assertSame(0, EmbedState::$startIndex);
        $this->assertSame(4, $listed[EmbedState::$startIndex][0]);
    }

    public function testSelectedVideoAfterSerieWithOnlyGroupDeniedMembersStartsAtZero()
    {
        EmbedState::$groupDenied = [1 => true, 4 => true];
        $_REQUEST['playlist_index'] = 1;
        $listed = $this->listed([
            self::row(6, 'public serie', 'serie', 1),
            self::row(10, 'selected video'),
        ]);
        $this->assertSame(0, EmbedState::$startIndex);
        $this->assertSame(10, $listed[EmbedState::$startIndex][0]);
    }

    public function testHiddenSelectedLastSerieKeepsAnAvailableStartItem()
    {
        $_REQUEST['playlist_index'] = 1;
        $listed = $this->listed([
            self::row(10, 'available video'),
            self::row(7, 'private serie', 'serie', 2),
        ]);
        $this->assertSame(0, EmbedState::$startIndex);
        $this->assertSame(10, $listed[EmbedState::$startIndex][0]);
    }

    public function testVisibleSelectionAfterExpandedSerieKeepsItsMappedNonzeroIndex()
    {
        $_REQUEST['playlist_index'] = 1;
        $listed = $this->listed([
            self::row(6, 'public serie', 'serie', 1),
            self::row(10, 'selected video'),
        ]);
        $this->assertSame(2, EmbedState::$startIndex);
        $this->assertSame(10, $listed[EmbedState::$startIndex][0]);
    }

    public function testPublicAndUnlistedSeriesExpandForGuestsAndLoggedInViewers()
    {
        EmbedState::$playlists[2] = ['unlisted', 2];
        foreach ([0, 3] as $userId) {
            EmbedState::$userId = $userId;
            $listed = $this->listed($this->urlPlaylist());
            $this->assertContains([4, 'embedPlayList subPlaylistCollection-1'], $listed);
            $this->assertContains([2, 'embedPlayList subPlaylistCollection-2'], $listed);
        }
    }

    public function testPrivatePlaylistOwnerIsAcceptedForDatabaseIdRepresentations()
    {
        foreach ([2, '2'] as $ownerId) {
            EmbedState::$userId = $ownerId;
            EmbedState::$playlists[2] = ['private', $ownerId];
            $GLOBALS['playListCanSee'] = [];
            $this->assertContains([2, 'embedPlayList subPlaylistCollection-2'], $this->listed($this->urlPlaylist()));
        }
    }

    public function testVisibilityCacheSeparatesViewersAndRechecksMemberGroups()
    {
        EmbedState::$userId = 2;
        $this->assertContains([2, 'embedPlayList subPlaylistCollection-2'], $this->listed($this->urlPlaylist()));
        EmbedState::$userId = 3;
        $this->assertNotContains([2, 'embedPlayList subPlaylistCollection-2'], $this->listed($this->urlPlaylist()));
        EmbedState::$groupDenied = [4 => true];
        $this->assertNotContains([4, 'embedPlayList subPlaylistCollection-1'], $this->listed($this->urlPlaylist()));
    }

    public function testAllHiddenMembersLeaveTheListEmptyForTheExistingFallback()
    {
        $this->assertSame([], $this->listed([self::row(7, 'private serie', 'serie', 2)]));
        EmbedState::$groupDenied = [1 => true, 4 => true];
        $this->assertSame([], $this->listed([self::row(6, 'public serie', 'serie', 1)]));
    }

    public function testRequestIndexStaysThePlaylistRowForLaterConsumers()
    {
        // getOpenGraphVideo() builds PlayLists::getLink() from $_REQUEST['playlist_index'] after this loop.
        $_REQUEST['playlist_index'] = 2;
        $listed = $this->listed([
            self::row(6, 'public serie', 'serie', 1),
            self::row(10, 'video'),
            self::row(11, 'selected video'),
        ]);
        $this->assertSame(3, EmbedState::$startIndex);
        $this->assertSame(11, $listed[EmbedState::$startIndex][0]);
        $this->assertSame(2, $_REQUEST['playlist_index']);

        $_REQUEST = [];
        $GLOBALS['__playlistIndex'] = null;
        $this->listed([self::row(7, 'private serie', 'serie', 2), self::row(10, 'video')]);
        $this->assertSame(0, EmbedState::$startIndex);
        $this->assertArrayNotHasKey('playlist_index', $_REQUEST);
    }

    public function testEmptyListKeepsTheRequestedRowForThePlayListPlayerFallback()
    {
        // PlayListPlayer reads getPlayListIndex() as a playlist row when nothing can be listed.
        $_REQUEST['playlist_index'] = 1;
        $this->assertSame([], $this->listed([
            self::row(7, 'private serie', 'serie', 2),
            self::row(8, 'another private serie', 'serie', 2),
        ]));
        $this->assertSame(1, \Tests\Security\PlayListEmbedSerieVisibilityFixtures\getPlayListIndex());
        $this->assertSame(1, $_REQUEST['playlist_index']);
    }

    public function testCollectionSelectorKeepsTheExistingSerieIdsAndTitles()
    {
        $playList = $this->urlPlaylist();
        $this->listed($playList);
        $this->assertSame([$playList[1], $playList[2]], EmbedState::$collections);
        $this->listed([$playList[1]]);
        $this->assertFalse(EmbedState::$collections);
    }
}
