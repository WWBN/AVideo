<?php

namespace Tests\Security\VideoQueryFilterPlaylistVisibilityFixtures;

/**
 * GHSA-vrv9-9rjf-87v3: Video::getVideoQueryFilter() narrowed every catalog listing (videosAndroid.json.php, feed/,
 * trending, Gallery, API APIName=video) to the members of $_GET['playlist_id'] without checking that the caller may
 * see that playlist. This runs the production getVideoQueryFilter(), PlayList::canSee() and the API list cache key
 * (VideosListCacheHandler::getCacheSufix()) against in-memory playlists.
 */
class PlaylistQueryState
{
    public static $userId = 0;
    public static $isAdmin = false;
    public static $apiSecret = false;
    public static $ageEnabled = false;
    public static $videoReadFailed = false;
    public static $memberReads = [];
    // Like the database (prepared statements return native ints): id => [status, owner].
    public static $playlists = [
        10 => ['status' => 'private', 'users_id' => 2],
        11 => ['status' => 'public', 'users_id' => 2],
        12 => ['status' => 'unlisted', 'users_id' => 2],
        13 => ['status' => 'favorite', 'users_id' => 2],
        14 => ['status' => 'watch_later', 'users_id' => 2],
        15 => ['status' => 'private', 'users_id' => 2],
    ];
    public static $members = [10 => [101, 102], 11 => [111], 12 => [121], 13 => [131], 14 => [141], 15 => []];
}

class PlayListDependencies
{
    private $row;
    public function __construct($id = '')
    {
        // ObjectYPT::getFromDb() loads intval($id).
        $this->row = PlaylistQueryState::$playlists[intval($id)] ?? null;
    }
    public function getStatus() { return $this->row['status'] ?? null; }
    public function getUsers_id() { return $this->row['users_id'] ?? null; }
    // The production query binds the value as an integer ('i'), so a page name such as 'favorite' finds nothing.
    public static function getVideosIdFromPlaylist($playlists_id)
    {
        PlaylistQueryState::$memberReads[] = $playlists_id;
        return PlaylistQueryState::$members[(int) $playlists_id] ?? [];
    }
}

class User
{
    public static function getId() { return PlaylistQueryState::$userId; }
    public static function isAdmin() { return PlaylistQueryState::$isAdmin; }
    public static function isLogged() { return self::getId() > 0; }
}

class API
{
    public static function isAPISecretValid() { return PlaylistQueryState::$apiSecret; }
}

class AVideoPlugin
{
    public static function getObjectData($name) { return null; }
}

class ApiObject
{
    public function __construct($message, $error, public $response) {}
}

class AgeVerification
{
    public static function isEnabled() { return PlaylistQueryState::$ageEnabled; }
    public static function getCacheKeySuffix() { return "_age"; }
}

class CacheHandler
{
}

function getRequestUniqueString() { return 'fixture-request'; }
function isToHidePrivateVideos() { return false; }

function feedRowKey()
{
    $source = file_get_contents(dirname(__DIR__, 2) . '/feed/index.php');
    $start = strpos($source, '$cacheName = "feedCache"');
    $end = strpos($source, '$rows = ObjectYPT::getCache', $start);
    return eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start) . ' return $cacheName;');
}

$playlistQueryExtract = function ($file, $signature) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException('Production method not found: ' . $signature);
    }
    $depth = 0;
    for ($index = strpos($source, '{', $start); $index < strlen($source); $index++) {
        if ($source[$index] === '{') {
            $depth++;
        } elseif ($source[$index] === '}' && --$depth === 0) {
            break;
        }
    }
    // The fixtures above stand in for the classes these files load.
    return preg_replace('/^\s*require_once[^;]*;/m', '', substr($source, $start, $index - $start + 1));
};
eval('namespace ' . __NAMESPACE__ . '; class PlayList extends PlayListDependencies { '
    . $playlistQueryExtract('objects/playlist.php', 'public static function canSee($playlist_id, $users_id)') . ' }');
eval('namespace ' . __NAMESPACE__ . '; class ViewsCountApi extends API {
    private function checkRateLimit($name, $limit, $seconds) {}
    private function startResponseObject($parameters) { return new \\stdClass(); }
    ' . $playlistQueryExtract('plugin/API/API.php', 'public function get_api_videosViewsCount($parameters)') . ' }');
eval('namespace ' . __NAMESPACE__ . '; class Video {
    public static function getFeedFilterCacheKey() { return "filters"; }
    public static function getUserGroupsCanSeeSQL() { return ""; }
    public static function getVideo($id)
    {
        if (PlaylistQueryState::$videoReadFailed) {
            return false;
        }
        // Model the empty fetch for a filtered-out row and a matching member for the owner.
        return self::getVideoQueryFilter() === " AND 1=0 " ? null : ["id" => $id, "views_count" => 7];
    } '
    . $playlistQueryExtract('objects/video.php', 'public static function getVideoQueryFilter()') . ' }');
eval('namespace ' . __NAMESPACE__ . '; ' . $playlistQueryExtract('objects/functions.php', 'function getVideoListVisibilityCacheKey()'));
eval('namespace ' . __NAMESPACE__ . '\WithoutApi; use ' . __NAMESPACE__ . '\User; use ' . __NAMESPACE__ . '\PlayList; class Video { '
    . $playlistQueryExtract('objects/video.php', 'public static function getVideoQueryFilter()') . ' }');
eval('namespace ' . __NAMESPACE__ . '; class PageCache { '
    . $playlistQueryExtract('plugin/Cache/Cache.php', 'private function shouldSkipPageCacheForCurrentRequest()')
    . ' public function skips() { return $this->shouldSkipPageCacheForCurrentRequest(); } }');
eval('namespace ' . __NAMESPACE__ . '; class VideosListCacheHandler extends CacheHandler { '
    . $playlistQueryExtract('objects/Object.php', 'private function getCacheSufix()')
    . ' public function suffixForTest() { return $this->getCacheSufix(); } }');

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\VideoQueryFilterPlaylistVisibilityFixtures\ViewsCountApi;
use Tests\Security\VideoQueryFilterPlaylistVisibilityFixtures\WithoutApi\Video as VideoWithoutApi;
use Tests\Security\VideoQueryFilterPlaylistVisibilityFixtures\PlaylistQueryState;
use Tests\Security\VideoQueryFilterPlaylistVisibilityFixtures\Video;
use Tests\Security\VideoQueryFilterPlaylistVisibilityFixtures\VideosListCacheHandler;
use Tests\Security\VideoQueryFilterPlaylistVisibilityFixtures\PageCache;
use function Tests\Security\VideoQueryFilterPlaylistVisibilityFixtures\feedRowKey;
use function Tests\Security\VideoQueryFilterPlaylistVisibilityFixtures\getVideoListVisibilityCacheKey;

class VideoQueryFilterPlaylistVisibilityTest extends TestCase
{
    private $savedGet;
    private $savedRequest;

    protected function setUp(): void
    {
        $this->savedGet = $_GET;
        $this->savedRequest = $_REQUEST;
        $_GET = [];
        $_REQUEST = [];
        $GLOBALS['playListCanSee'] = [];
        PlaylistQueryState::$userId = 0;
        PlaylistQueryState::$isAdmin = false;
        PlaylistQueryState::$apiSecret = false;
        PlaylistQueryState::$videoReadFailed = false;
        PlaylistQueryState::$memberReads = [];
    }

    protected function tearDown(): void
    {
        $_GET = $this->savedGet;
        $_REQUEST = $this->savedRequest;
        $GLOBALS['playListCanSee'] = [];
    }

    private function filterFor($playlistId, $usersId = 0)
    {
        $GLOBALS['playListCanSee'] = [];
        PlaylistQueryState::$userId = $usersId;
        $_GET['playlist_id'] = $playlistId;
        return Video::getVideoQueryFilter();
    }

    public function refusedPlaylists()
    {
        return [
            'private, anonymous' => [10, 0],
            'private, another user' => [10, 3],
            'favorite, another user' => [13, 3],
            'watch_later, anonymous' => [14, 0],
            'watch_later, another user' => [14, 3],
            'empty private, another user' => [15, 3],
            'missing playlist, anonymous' => [99, 0],
            // security.php keeps a "1,2" list as text; it resolves to playlist 10 for both the members and the check.
            'id list text, anonymous' => ['10,11', 0],
            'array is not a single playlist' => [[10], 3],
            'empty private, id list text' => ['15,11', 3],
        ];
    }

    /**
     * @dataProvider refusedPlaylists
     */
    public function testPlaylistTheCallerMayNotSeeListsNothing($playlistId, $usersId)
    {
        $sql = $this->filterFor($playlistId, $usersId);
        $this->assertSame([], PlaylistQueryState::$memberReads, 'Check visibility before loading members.');
        $this->assertSame(' AND 1=0 ', $sql, 'A refused playlist must not narrow to its members nor fall back to the whole catalog.');
        $this->assertStringNotContainsString('v.id IN', $sql);
    }

    public function testOwnerListsOwnPrivateFavoriteAndWatchLaterMembers()
    {
        $this->assertSame(' AND v.id IN (101,102) ', $this->filterFor(10, 2));
        $this->assertSame(' AND v.id IN (131) ', $this->filterFor(13, 2));
        $this->assertSame(' AND v.id IN (141) ', $this->filterFor(14, 2));
        $this->assertSame([10, 13, 14], PlaylistQueryState::$memberReads);
    }

    public function testOwnerEmptyPlaylistKeepsThePreviousNoFilterResult()
    {
        $this->assertSame('', $this->filterFor(15, 2));
    }

    public function testPublicAndUnlistedPlaylistsStayListedForEveryone()
    {
        $this->assertSame(' AND v.id IN (111) ', $this->filterFor(11, 0));
        $this->assertSame(' AND v.id IN (111) ', $this->filterFor(11, 3));
        $this->assertSame(' AND v.id IN (121) ', $this->filterFor(12, 0));
    }

    public function testAdminAndApiSecretStillListPrivateMembers()
    {
        PlaylistQueryState::$isAdmin = true;
        $this->assertSame(' AND v.id IN (101,102) ', $this->filterFor(10, 1));

        PlaylistQueryState::$isAdmin = false;
        PlaylistQueryState::$apiSecret = true;
        $this->assertSame(' AND v.id IN (101,102) ', $this->filterFor(10, 0));
    }

    public function testWithoutApiClassTheOwnerAndPublicChecksStillRun()
    {
        $_GET['playlist_id'] = 10;
        $this->assertSame(' AND 1=0 ', VideoWithoutApi::getVideoQueryFilter());
        PlaylistQueryState::$userId = 2;
        $this->assertSame(' AND v.id IN (101,102) ', VideoWithoutApi::getVideoQueryFilter());
        PlaylistQueryState::$userId = 0;
        $_GET['playlist_id'] = 11;
        $this->assertSame(' AND v.id IN (111) ', VideoWithoutApi::getVideoQueryFilter());
    }

    public function testPageNamesSetByTheSiteKeepTheirPreviousResult()
    {
        // view/modeYoutube.php and view/index_firstPage.php put these names in $_GET['playlist_id'] after bootstrap.
        $this->assertSame('', $this->filterFor('favorite', 2));
        $this->assertSame('', $this->filterFor('watch-later', 0));
    }

    public function testNoPlaylistAddsNoFilter()
    {
        $this->assertSame('', Video::getVideoQueryFilter());
    }

    public function testViewsCountByIdCountsOnlyRowsReturnedByThePlaylistFilter()
    {
        $_GET = $_REQUEST = ['playlist_id' => 10, 'videos_id' => 101];
        $api = new ViewsCountApi();
        $refused = $api->get_api_videosViewsCount($_GET)->response;
        $this->assertSame(0, $refused->totalRows);
        $this->assertSame(0, $refused->viewsCount);

        PlaylistQueryState::$userId = 2;
        $owner = $api->get_api_videosViewsCount($_GET)->response;
        $this->assertSame(1, $owner->totalRows);
        $this->assertSame(7, $owner->viewsCount);
    }

    public function testViewsCountByIdDoesNotCountAFailedVideoRead()
    {
        $_GET = $_REQUEST = ['videos_id' => 101];
        PlaylistQueryState::$videoReadFailed = true;
        $response = (new ViewsCountApi())->get_api_videosViewsCount($_GET)->response;
        $this->assertSame(0, $response->totalRows);
        $this->assertSame(0, $response->viewsCount);
    }

    public function testApiListCacheKeyVariesByPlaylist()
    {
        $cache = new VideosListCacheHandler();
        $_REQUEST = ['APIName' => 'video'];
        $catalog = $cache->suffixForTest();
        $_REQUEST['playlist_id'] = 10;
        $private = $cache->suffixForTest();
        $_REQUEST['playlist_id'] = 11;
        $public = $cache->suffixForTest();

        $this->assertNotSame($catalog, $private, 'A playlist listing must not be cached under the plain catalog key.');
        $this->assertNotSame($private, $public, 'Two playlists must not share one cached listing.');
        $_REQUEST = ['APIName' => 'video'];
        $this->assertSame($catalog, $cache->suffixForTest());
    }

    public function testListingKeysFollowTheGetFilterEvenWhenRequestDiffers()
    {
        $_REQUEST = ['playlist_id' => 11];
        $cache = new VideosListCacheHandler();
        $_GET['playlist_id'] = 11;
        $catalog = getVideoListVisibilityCacheKey();
        $api = $cache->suffixForTest();
        $feed = feedRowKey();
        $_GET['playlist_id'] = 10;
        $this->assertNotSame($catalog, getVideoListVisibilityCacheKey());
        $this->assertNotSame($api, $cache->suffixForTest());
        $this->assertNotSame($feed, feedRowKey());
    }

    public function testPrivacyChangeInvalidatesCatalogAndApiRows()
    {
        $_GET = $_REQUEST = ['playlist_id' => 11];
        $cache = new VideosListCacheHandler();
        $catalog = getVideoListVisibilityCacheKey();
        $api = $cache->suffixForTest();
        try {
            PlaylistQueryState::$playlists[11]['status'] = 'private';
            $GLOBALS['playListCanSee'] = []; // Next request, same viewer and URL.
            $this->assertNotSame($catalog, getVideoListVisibilityCacheKey());
            $this->assertNotSame($api, $cache->suffixForTest());
        } finally {
            PlaylistQueryState::$playlists[11]['status'] = 'public';
        }
    }

    public function testFeedRowsFollowCurrentAccessForTheSameViewer()
    {
        $_GET = $_REQUEST = ['playlist_id' => 10];
        $refused = feedRowKey();
        PlaylistQueryState::$apiSecret = true;
        $this->assertNotSame($refused, feedRowKey());
        PlaylistQueryState::$apiSecret = false;
        $this->assertSame($refused, feedRowKey());
    }

    public function testPageCacheLetsPlaylistRequestsReachTheCurrentFilter()
    {
        $cache = new PageCache();
        $this->assertFalse($cache->skips());
        $_GET['playlist_id'] = 11;
        $this->assertTrue($cache->skips());
    }

    public function testFeedRowCacheIsPerUserForAPlaylist()
    {
        $_GET = $_REQUEST = ['playlist_id' => 10];
        try {
            foreach ([false, true] as $enabled) {
                PlaylistQueryState::$ageEnabled = $enabled;
                PlaylistQueryState::$userId = 3;
                $other = feedRowKey();
                PlaylistQueryState::$userId = 4;
                $this->assertNotSame($other, feedRowKey());
                PlaylistQueryState::$userId = 2;
                $owner = feedRowKey();
                $this->assertNotSame($other, $owner);
                $this->assertSame($owner, feedRowKey());
            }
        } finally {
            PlaylistQueryState::$ageEnabled = false;
        }
    }
}
