<?php

namespace Tests\TopMenuVideoMenuURLs;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-cq2w-3fv6-gf9g: TopMenu keeps each video's "Action Per Video" URLs in videos.externalOptions as
 * menu_url_<menu item id>. Video::getAllVideos()/getVideo()/getRelatedMovies() and PlayList::getVideosFromPlaylist()
 * returned every key to every caller, including the URLs of menus meant only for logged users (type 5) or for
 * viewers who can watch the video (type 6).
 *
 * The test runs the real removeRestrictedVideoMenuURLs() (objects/functionsSecurity.php), _json_decode()
 * (objects/functionsPHP.php) and the real TopMenu class (plugin/TopMenu/TopMenu.php). Menu, MenuItem, User, Video,
 * AVideoPlugin and canWatchVideoIncludingPassword() are stubs. API dispatch/cache reads and playlist aggregates
 * also execute their production methods with in-memory dependencies; the row-source wiring check is source-only.
 */
class Fixture
{
    public static $logged = false;
    public static $canWatch = true;
    public static $canWatchWithoutAds = true;
    public static $canViewStatus = true;
    public static $canEdit = false;
    public static $apiSecret = false;
    public static $pluginEnabled = true;
    public static $calls = [];
    public static $missingTables = false;
    public static $snapshot;
    public static $playlistCache = [];
    public static $playlistUserCache = [];
    public static $playlistMembershipCache = [];
    public static $disabledMenuTypes = [];
    public static $inactiveMenuItemIds = [];
}

class PluginAbstract
{
}

class Menu
{
    public static $typeActionMenu = 3;
    public static $typeActionMenuCustomURL = 4;
    public static $typeActionMenuCustomURLForLoggedUsers = 5;
    public static $typeActionMenuCustomURLForUsersThatCanWatchVideo = 6;
    public static $typeActionMenuCustomURLForUsersThatCanNotWatchVideo = 7;

    /** Active menus only, like the real query (menu 80 is inactive and never listed). */
    public static function getAllActive($type = false)
    {
        Fixture::$calls[] = 'Menu::getAllActive';
        if (Fixture::$missingTables) {
            throw new \RuntimeException('Menu table unavailable');
        }
        return in_array($type, [4, 5, 6, 7], true) && !in_array($type, Fixture::$disabledMenuTypes, true)
            ? [['id' => $type * 10, 'type' => $type]] : [];
    }
}

class MenuItem
{
    /** Menu N has the active item N+1 and the inactive item N+2. */
    public static function getAllFromMenu($menu_id, $activeOnly = false, $sort = true)
    {
        $items = [['id' => $menu_id + 1, 'status' => 'active']];
        if ($activeOnly && in_array($menu_id + 1, Fixture::$inactiveMenuItemIds, true)) {
            return [];
        }
        if (!$activeOnly) {
            $items[] = ['id' => $menu_id + 2, 'status' => 'inactive'];
        }
        return $items;
    }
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

class User
{
    public static function isLogged() { return Fixture::$logged; }
    public static function getId() { return Fixture::$logged ? 2 : 0; }
    public static function canWatchVideo($videos_id) { return Fixture::$canWatchWithoutAds; }
}

class Video
{
    public static function canEdit($videos_id, $users_id = 0)
    {
        Fixture::$calls[] = 'Video::canEdit';
        return Fixture::$canEdit;
    }

    public static function canViewStatus($videos_id) { return Fixture::$canViewStatus; }
}

class APIDependencies
{
    public static function isAPISecretValid() { return Fixture::$apiSecret; }
    protected static function filterSeriePlaylistVisibility(&$obj) {}
    protected static function filterLiveLinkSources(&$obj) {}
    protected static function filterMandatoryPlaybackSources(&$obj) {}
    public function get_api_firstPage($parameters) { return Fixture::$snapshot; }
}

class VideosListCacheHandler
{
    public function getCacheWithAutoSuffix($lifetime) { return Fixture::$snapshot; }
}

class ObjectYPT
{
    public static function getTableName() { return 'playlists'; }
    public static function getSqlFromPost($prefix = '') { return ''; }
    public static function getVideosIdFromPlaylist($id) { return [7]; }
}

class PlayListUserCacheHandler
{
    private $membership = false;
    public function __construct($id) {}
    public function getCache($suffix, $lifetime)
    {
        $this->membership = strpos($suffix, 'getAllFromUserVideo_') === 0;
        return $this->membership ? Fixture::$playlistMembershipCache : Fixture::$playlistUserCache;
    }
    public function setCache($rows)
    {
        if ($this->membership) {
            Fixture::$playlistMembershipCache = $rows;
        } else {
            Fixture::$playlistUserCache = $rows;
        }
    }
}

class PlayListCacheHandler
{
    public function __construct($id) {}
    public function getCache($suffix, $lifetime) { return Fixture::$playlistCache; }
}

class sqlDAL
{
    public static function readSql($sql, $formats, $values, $refresh = false) { return true; }
    public static function fetchAllAssoc($res) { return [['id' => 20, 'name' => 'Public playlist', 'status' => 'public']]; }
    public static function close($res) {}
}

class VideoStatistic
{
    public static function getStatisticTotalViewsAndSecondsWatchingFromUser($id, $from, $to) { return Fixture::$snapshot; }
}

class ApiObject
{
    public $response;
    public function __construct($msg = '', $error = false, $response = null) { $this->response = $response; }
}

class AVideoPlugin
{
    public static function loadPluginIfEnabled($name)
    {
        return ($name === 'TopMenu' && Fixture::$pluginEnabled) ? new \stdClass() : false;
    }
}

function canWatchVideoIncludingPassword($videos_id) { return Fixture::$canWatch; }
function _error_log($message) { Fixture::$calls[] = 'logged error'; }
function TimeLogStart($name) {}
function TimeLogEnd($name, $line, $limit = 0) {}
function _session_write_close() {}
function cleanSearchVar() {}
function reloadSearchVar() {}
function __($text) { return $text; }
function getRowCount() { return 10; }

class TopMenuVideoMenuURLsTest extends TestCase
{
    const VIDEOS_ID = 7;

    private static function root()
    {
        return dirname(__DIR__, 2);
    }

    private static function extractFunction($file, $name)
    {
        $source = file_get_contents($file);
        $start = strpos($source, "function {$name}(");
        if ($start === false) {
            throw new \RuntimeException("Function {$name} not found in {$file}");
        }
        $open = strpos($source, '{', $start);
        $depth = 0;
        $length = strlen($source);
        for ($i = $open; $i < $length; $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}' && --$depth === 0) {
                return substr($source, $start, $i - $start + 1);
            }
        }
        return '';
    }

    public static function setUpBeforeClass(): void
    {
        if (function_exists(__NAMESPACE__ . '\\removeRestrictedVideoMenuURLs')) {
            return;
        }
        eval('namespace ' . __NAMESPACE__ . '; ' . self::extractFunction(self::root() . '/objects/functionsPHP.php', '_json_decode'));
        eval('namespace ' . __NAMESPACE__ . '; ' . self::extractFunction(self::root() . '/objects/functionsSecurity.php', 'removeRestrictedVideoMenuURLs'));
        $responseFilter = file_get_contents(self::root() . '/objects/functionsSecurity.php');
        if (strpos($responseFilter, 'function removeRestrictedVideoMenuURLsFromResponse(') !== false) {
            eval('namespace ' . __NAMESPACE__ . '; ' . self::extractFunction(self::root() . '/objects/functionsSecurity.php', 'removeRestrictedVideoMenuURLsFromResponse'));
            eval('namespace ' . __NAMESPACE__ . '; ' . self::extractFunction(self::root() . '/objects/functionsSecurity.php', 'filterCachedVideoListResponse'));
        }
        eval('namespace ' . __NAMESPACE__ . '; class API extends APIDependencies { '
            . self::extractFunction(self::root() . '/plugin/API/API.php', 'get')
            . self::extractFunction(self::root() . '/plugin/API/API.php', 'get_api_video') . ' }');
        eval('namespace ' . __NAMESPACE__ . '; ' . self::extractFunction(self::root() . '/objects/functions.php', 'object_to_array'));
        eval('namespace ' . __NAMESPACE__ . '; class PlayList extends ObjectYPT { static '
            . self::extractFunction(self::root() . '/objects/playlist.php', 'getAllFromUser') . ' static '
            . self::extractFunction(self::root() . '/objects/playlist.php', 'getAllFromUserVideo') . ' static '
            . self::extractFunction(self::root() . '/objects/playlist.php', 'getVideosFromPlaylist') . ' }');
        $source = file_get_contents(self::root() . '/plugin/TopMenu/TopMenu.php');
        $source = preg_replace('/^<\?php/', '', $source);
        $source = preg_replace('/^\s*require_once[^;]*;\s*$/m', '', $source);
        eval('namespace ' . __NAMESPACE__ . '; ' . $source);
    }

    protected function setUp(): void
    {
        Fixture::$logged = false;
        Fixture::$canWatch = true;
        Fixture::$canWatchWithoutAds = true;
        Fixture::$canViewStatus = true;
        Fixture::$canEdit = false;
        Fixture::$apiSecret = false;
        Fixture::$pluginEnabled = true;
        Fixture::$calls = [];
        Fixture::$missingTables = false;
        Fixture::$snapshot = null;
        Fixture::$playlistCache = [];
        Fixture::$playlistUserCache = [];
        Fixture::$playlistMembershipCache = [];
        Fixture::$disabledMenuTypes = [];
        Fixture::$inactiveMenuItemIds = [];
        // Also isolate negative-control runs against the previous implementation.
        unset($GLOBALS['_removeRestrictedVideoMenuURLsAllowedIds']);
        if (property_exists(TopMenu::class, 'activeVideoMenuItemIds')) {
            $cache = new \ReflectionProperty(TopMenu::class, 'activeVideoMenuItemIds');
            $cache->setAccessible(true);
            $cache->setValue(null, []);
        }
    }

    /** menu_url_41/51/61/71: active items of the type 4/5/6/7 menus; 42: inactive item; 81: item of an inactive menu. */
    private static function storedOptions()
    {
        return [
            'videoStartSeconds' => '00:00:10',
            'privacyInfo' => ['hasPassword' => false],
            'VideoTags' => ['a', 'b'],
            'encoderLog' => 'log text with menu_url_ inside a value',
            'menu_url_41' => 'https://example.invalid/everyone',
            'menu_url_51' => 'https://example.invalid/logged',
            'menu_url_61' => 'https://example.invalid/can-watch',
            'menu_url_71' => 'https://example.invalid/can-not-watch',
            'menu_url_42' => 'https://example.invalid/inactive-item',
            'menu_url_81' => 'https://example.invalid/inactive-menu',
            'menu_url_99' => 'https://example.invalid/unknown-item',
            'menu_url_x' => 'https://example.invalid/not-an-id',
        ];
    }

    private static function otherKeys()
    {
        return ['videoStartSeconds', 'privacyInfo', 'VideoTags', 'encoderLog'];
    }

    private function filterArray()
    {
        return removeRestrictedVideoMenuURLs(self::storedOptions(), self::VIDEOS_ID);
    }

    private function assertMenuKeys(array $expected, array $filtered)
    {
        $menuKeys = array_values(array_filter(array_keys($filtered), static function ($key) {
            return strpos($key, 'menu_url_') === 0;
        }));
        sort($menuKeys);
        sort($expected);
        $this->assertSame($expected, $menuKeys);
        $stored = self::storedOptions();
        foreach (self::otherKeys() as $key) {
            $this->assertSame($stored[$key], $filtered[$key], "{$key} must stay as stored");
        }
        foreach ($expected as $key) {
            $this->assertSame($stored[$key], $filtered[$key]);
        }
    }

    public function testAnonymousViewerGetsOnlyTheLinksShownToEveryone()
    {
        $this->assertMenuKeys(['menu_url_41', 'menu_url_71'], $this->filterArray());
    }

    public function testLoggedViewerWhoCanWatchGetsTheLoggedAndCanWatchLinks()
    {
        Fixture::$logged = true;
        $this->assertMenuKeys(['menu_url_41', 'menu_url_51', 'menu_url_61', 'menu_url_71'], $this->filterArray());
    }

    public function testLoggedViewerWhoCannotWatchKeepsTheLoggedLinkOnly()
    {
        Fixture::$logged = true;
        Fixture::$canWatch = false; // user group or video password
        $this->assertMenuKeys(['menu_url_41', 'menu_url_51', 'menu_url_71'], $this->filterArray());
    }

    public function testLoggedViewerWhoMayOnlyWatchWithAdsLosesTheCanWatchLink()
    {
        // allowFreePlayWithAds: canWatchVideoWithAds() is true, but the renderers check User::canWatchVideo()
        Fixture::$logged = true;
        Fixture::$canWatchWithoutAds = false;
        $this->assertMenuKeys(['menu_url_41', 'menu_url_51', 'menu_url_71'], $this->filterArray());
    }

    public function testLoggedViewerWhoMayNotSeeTheStatusLosesTheCanWatchLink()
    {
        Fixture::$logged = true;
        Fixture::$canViewStatus = false; // draft, scheduled, inactive...
        $this->assertMenuKeys(['menu_url_41', 'menu_url_51', 'menu_url_71'], $this->filterArray());
    }

    public function testEditorOfTheVideoKeepsEveryStoredURL()
    {
        Fixture::$logged = true;
        Fixture::$canWatch = false;
        Fixture::$canEdit = true;
        $this->assertSame(self::storedOptions(), $this->filterArray());
    }

    public static function authorizationChanges()
    {
        $watchable = ['menu_url_41', 'menu_url_51', 'menu_url_61', 'menu_url_71'];
        $restricted = ['menu_url_41', 'menu_url_51', 'menu_url_71'];
        $all = array_values(array_filter(array_keys(self::storedOptions()), static function ($key) {
            return strpos($key, 'menu_url_') === 0;
        }));
        return [
            'password or group access removed' => ['canWatch', true, false, $watchable, $restricted],
            'password accepted during request' => ['canWatch', false, true, $restricted, $watchable],
            'status changed' => ['canViewStatus', true, false, $watchable, $restricted],
            'ownership removed' => ['canEdit', true, false, $all, $watchable],
            'ownership granted' => ['canEdit', false, true, $watchable, $all],
            'plugin disabled' => ['pluginEnabled', true, false, $watchable, []],
        ];
    }

    /** @dataProvider authorizationChanges */
    public function testLoggedViewerDecisionReflectsCurrentAuthorization($field, $before, $after, $beforeKeys, $afterKeys)
    {
        Fixture::$logged = true;
        Fixture::$$field = $before;
        $this->assertMenuKeys($beforeKeys, $this->filterArray());
        Fixture::$$field = $after;
        $this->assertMenuKeys($afterKeys, $this->filterArray());
    }

    public function testMenuChangesAreReadAfterTheMenuModelsInvalidateTheirCaches()
    {
        $this->assertMenuKeys(['menu_url_41', 'menu_url_71'], $this->filterArray());
        Fixture::$disabledMenuTypes = [4, 7];
        $this->assertMenuKeys([], $this->filterArray());
        Fixture::$disabledMenuTypes = [];
        $this->assertMenuKeys(['menu_url_41', 'menu_url_71'], $this->filterArray());
    }

    public function testMenuItemChangesAreReadAfterTheItemModelInvalidatesItsCache()
    {
        $this->assertMenuKeys(['menu_url_41', 'menu_url_71'], $this->filterArray());
        Fixture::$inactiveMenuItemIds = [41, 71];
        $this->assertMenuKeys([], $this->filterArray());
    }

    public function testValidAPISecretKeepsEveryStoredURL()
    {
        Fixture::$apiSecret = true;
        $this->assertSame(self::storedOptions(), $this->filterArray());
    }

    public function testDisabledPluginRemovesEveryMenuURL()
    {
        Fixture::$logged = true;
        Fixture::$pluginEnabled = false;
        $this->assertMenuKeys([], $this->filterArray());
    }

    public function testObjectFormIsReturnedAsANewObject()
    {
        $object = json_decode(json_encode(self::storedOptions()));
        $filtered = removeRestrictedVideoMenuURLs($object, self::VIDEOS_ID);
        $this->assertInstanceOf(\stdClass::class, $filtered);
        $this->assertNotSame($object, $filtered);
        $this->assertTrue(isset($object->menu_url_51), 'the given object (possibly shared with a cache) is not changed');
        $this->assertMenuKeys(['menu_url_41', 'menu_url_71'], json_decode(json_encode($filtered), true));
        $this->assertInstanceOf(\stdClass::class, $filtered->privacyInfo);
    }

    public function testJSONStringFormStaysAString()
    {
        $json = json_encode(self::storedOptions());
        $filtered = removeRestrictedVideoMenuURLs($json, self::VIDEOS_ID);
        $this->assertIsString($filtered);
        $this->assertMenuKeys(['menu_url_41', 'menu_url_71'], json_decode($filtered, true));

        Fixture::$canEdit = true;
        $this->assertSame($json, removeRestrictedVideoMenuURLs($json, self::VIDEOS_ID), 'unchanged string when nothing is removed');
    }

    public function testRowsWithoutMenuURLsNeedNoLookup()
    {
        $options = ['videoStartSeconds' => '00:00:00', 'videoSkipIntroSecond' => '00:00:00'];
        $object = (object) $options;
        $json = json_encode($options);
        $this->assertSame($options, removeRestrictedVideoMenuURLs($options, self::VIDEOS_ID));
        $this->assertSame($object, removeRestrictedVideoMenuURLs($object, self::VIDEOS_ID));
        $this->assertSame($json, removeRestrictedVideoMenuURLs($json, self::VIDEOS_ID));
        $this->assertSame('', removeRestrictedVideoMenuURLs('', self::VIDEOS_ID));
        $this->assertNull(removeRestrictedVideoMenuURLs(null, self::VIDEOS_ID));
        $this->assertSame([], Fixture::$calls);
    }

    public function testEscapedJSONPropertyNamesAreFiltered()
    {
        $json = '{"menu\\u005furl_51":"https://example.invalid/logged","videoStartSeconds":10}';
        $this->assertSame(['videoStartSeconds' => 10], json_decode(removeRestrictedVideoMenuURLs($json, self::VIDEOS_ID), true));
    }

    public function testOnlyTheExactStoredItemKeyIsAllowed()
    {
        $options = self::storedOptions();
        $options['menu_url_041'] = 'https://example.invalid/noncanonical-item';
        $filtered = removeRestrictedVideoMenuURLs($options, self::VIDEOS_ID);
        $this->assertArrayNotHasKey('menu_url_041', $filtered);
        $this->assertMenuKeys(['menu_url_41', 'menu_url_71'], $filtered);
        Fixture::$canEdit = true;
        $this->assertSame($options, removeRestrictedVideoMenuURLs($options, self::VIDEOS_ID));
    }

    public function testMissingMenuTablesDoNotInterruptVideoRows()
    {
        Fixture::$missingTables = true;
        $this->assertMenuKeys([], $this->filterArray());
        $this->assertContains('logged error', Fixture::$calls);
    }

    public function testCatalogCacheHitRechecksNestedRowsWithoutMutatingTheSnapshot()
    {
        Fixture::$logged = true;
        Fixture::$canWatch = false;
        $row = (object) ['id' => self::VIDEOS_ID, 'filename' => 'fixture', 'externalOptions' => (object) self::storedOptions()];
        Fixture::$snapshot = (object) ['rows' => [$row], 'videos' => [clone $row]];
        Fixture::$snapshot->rows[0]->relatedVideos = [clone $row];
        Fixture::$snapshot->rows[0]->playlist = [clone $row];
        $original = json_encode(Fixture::$snapshot);
        $response = (new API())->get_api_video([])->response;
        foreach ([$response->rows[0], $response->videos[0], $response->rows[0]->relatedVideos[0], $response->rows[0]->playlist[0]] as $filtered) {
            $this->assertMenuKeys(['menu_url_41', 'menu_url_51', 'menu_url_71'], (array) $filtered->externalOptions);
        }
        $this->assertSame($original, json_encode(Fixture::$snapshot));
    }

    public static function homepageMethodNames()
    {
        return [
            ['firstPage', 'Gallery'],
            ['FIRSTPAGE', 'Gallery'],
            ['FirstPage', 'YouPHPFlix2'],
            ['firstPage', 'gallery'],
            ['FIRSTPAGE', 'youphpflix2'],
        ];
    }

    /** @dataProvider homepageMethodNames */
    public function testHomepageCacheHitRechecksEverySectionAfterPluginIsDisabled($apiName, $apiPlugin)
    {
        Fixture::$pluginEnabled = false;
        $row = ['id' => self::VIDEOS_ID, 'filename' => 'fixture', 'externalOptions' => self::storedOptions(), 'title' => 'Title'];
        Fixture::$snapshot = (object) ['response' => (object) ['sections' => [(object) [
            'endpointResponse' => (object) ['rows' => [$row], 'totalRows' => 1],
        ]]]];
        $original = json_encode(Fixture::$snapshot);
        $response = (new API())->get(['APIName' => $apiName, 'APIPlugin' => $apiPlugin])->response;
        $filtered = $response->sections[0]->endpointResponse->rows[0];
        $this->assertMenuKeys([], $filtered['externalOptions']);
        $this->assertSame('Title', $filtered['title']);
        $this->assertSame(1, $response->sections[0]->endpointResponse->totalRows);
        $this->assertSame($original, json_encode(Fixture::$snapshot));
    }

    public function testNonStringMethodNameStillReturnsTheEmptyApiObject()
    {
        // A JSON body or APIName[]= keeps an array here; it never reaches firstPage and must not end in a TypeError.
        $object = @(new API())->get(['APIName' => ['firstPage'], 'APIPlugin' => '']);
        $this->assertInstanceOf(ApiObject::class, $object);
        $this->assertNull($object->response);
    }

    public function testNonStringPluginNameDoesNotEndInATypeError()
    {
        // APIPlugin[]= keeps an array; it is not Gallery/YouPHPFlix2, so the homepage filter is skipped.
        Fixture::$snapshot = (object) ['response' => (object) ['sections' => []]];
        $object = (new API())->get(['APIName' => 'firstPage', 'APIPlugin' => ['Gallery']]);
        $this->assertSame(Fixture::$snapshot, $object);
    }

    public function testUserPlaylistCacheKeepsRawURLsForTheNextViewer()
    {
        Fixture::$playlistCache = [['id' => self::VIDEOS_ID, 'videos_id' => self::VIDEOS_ID, 'filename' => 'fixture', 'externalOptions' => self::storedOptions()]];
        $guest = PlayList::getAllFromUser(0);
        $this->assertMenuKeys(['menu_url_41', 'menu_url_71'], $guest[0]['videos'][0]['externalOptions']);
        $this->assertSame(self::storedOptions(), Fixture::$playlistUserCache[0]['videos'][0]['externalOptions']);
        Fixture::$logged = true;
        Fixture::$canEdit = true;
        $editor = PlayList::getAllFromUser(0);
        $this->assertSame(self::storedOptions(), $editor[0]['videos'][0]['externalOptions']);
        Fixture::$canEdit = false;
        Fixture::$pluginEnabled = false;
        $disabled = PlayList::getAllFromUser(0);
        $this->assertMenuKeys([], $disabled[0]['videos'][0]['externalOptions']);
        $this->assertSame(self::storedOptions(), Fixture::$playlistUserCache[0]['videos'][0]['externalOptions']);
    }

    public function testPlaylistMembershipCacheKeepsRawURLsAndRechecksItsOutput()
    {
        Fixture::$playlistCache = [['id' => self::VIDEOS_ID, 'videos_id' => self::VIDEOS_ID, 'filename' => 'fixture', 'externalOptions' => self::storedOptions()]];
        $guest = PlayList::getAllFromUserVideo(0, self::VIDEOS_ID);
        $this->assertMenuKeys(['menu_url_41', 'menu_url_71'], $guest[0]['videos'][0]['externalOptions']);
        $this->assertTrue($guest[0]['isOnPlaylist']);
        $this->assertSame(self::storedOptions(), Fixture::$playlistMembershipCache[0]['videos'][0]['externalOptions']);
        Fixture::$pluginEnabled = false;
        $disabled = PlayList::getAllFromUserVideo(0, self::VIDEOS_ID);
        $this->assertMenuKeys([], $disabled[0]['videos'][0]['externalOptions']);
    }

    public function testChartViewerWithoutVideoEditPermissionGetsFilteredReportRows()
    {
        Fixture::$logged = true;
        Fixture::$canWatch = false;
        Fixture::$snapshot = [['videos_id' => self::VIDEOS_ID, 'filename' => 'fixture', 'externalOptions' => self::storedOptions(), 'total_views' => 23]];
        $source = file_get_contents(self::root() . '/view/reportMyVideos.json.php');
        $start = strpos($source, 'try {') + strlen('try {');
        $body = substr($source, $start, strpos($source, '} catch', $start) - $start);
        $obj = new \stdClass();
        $users_id = 8;
        $from = $to = '';
        eval('namespace ' . __NAMESPACE__ . '; ' . $body);
        $this->assertMenuKeys(['menu_url_41', 'menu_url_51', 'menu_url_71'], $obj->data[0]['externalOptions']);
        $this->assertSame(23, $obj->data[0]['total_views']);
        $this->assertSame(self::storedOptions(), Fixture::$snapshot[0]['externalOptions']);
    }

    public function testChartCSVExportFiltersMenuColumnsBeforeBuildingItsRows()
    {
        Fixture::$logged = true;
        Fixture::$canWatch = false;
        Fixture::$snapshot = [['videos_id' => self::VIDEOS_ID, 'filename' => 'fixture',
            'externalOptions' => json_encode(self::storedOptions()), 'title' => 'Title', 'type' => 'video',
            'total_views' => 23, 'seconds_watching_video' => 120]];
        $source = file_get_contents(self::root() . '/view/videoViewsAnWatchingTime.csv.php');
        $start = strpos($source, 'try {') + strlen('try {');
        $body = substr($source, $start, strpos($source, '} catch', $start) - $start);
        $start = strpos($source, '// Collect all unique externalOptions');
        $body .= substr($source, $start, strpos($source, '$filename =', $start) - $start);
        $obj = new \stdClass();
        $users_id = 8;
        $from = $to = '';
        eval('namespace ' . __NAMESPACE__ . '; ' . $body);
        $this->assertContains('menu_url_51', $allExternalOptionsKeys);
        $this->assertNotContains('menu_url_61', $allExternalOptionsKeys);
        $this->assertNotContains('menu_url_99', $allExternalOptionsKeys);
        $this->assertCount(1, $rows);
        $this->assertSame([self::VIDEOS_ID, 'Title', 'video', 23, 120], array_slice($rows[0], 0, 5));
        $this->assertContains('videoStartSeconds', $allExternalOptionsKeys);
        $this->assertSame(json_encode(self::storedOptions()), Fixture::$snapshot[0]['externalOptions']);
    }

    /** The rows returned by these methods pass through the filter after their shared caches. */
    public function testRowSourcesApplyTheFilterPerRequest()
    {
        $video = file_get_contents(self::root() . '/objects/video.php');
        $this->assertSame(1, preg_match('/\$video = self::getInfo\(\$video\);\s*\/\/[^\n]*\n\s*\$video\[\'externalOptions\'\] = removeRestrictedVideoMenuURLs\(\$video\[\'externalOptions\'\], \$video\[\'id\'\]\);/', $video), 'Video::getVideo()');
        $this->assertSame(1, preg_match('/privacyInfo = self::updatePrivacyInfo\(\$row\[\'id\'\]\);\s*\}\s*\/\/[^\n]*\n\s*\$row\[\'externalOptions\'\] = removeRestrictedVideoMenuURLs\(\$row\[\'externalOptions\'\], \$row\[\'id\'\]\);/', $video), 'Video::getAllVideos()');
        $start = strpos($video, 'public static function getRelatedMovies(');
        $related = substr($video, $start, strpos($video, 'public static function getAllVideos(') - $start);
        $this->assertSame(2, substr_count($related, "\$row['externalOptions'] = removeRestrictedVideoMenuURLs(\$row['externalOptions'], \$row['id']);"), 'Video::getRelatedMovies()');

        $playlist = file_get_contents(self::root() . '/objects/playlist.php');
        $this->assertSame(1, preg_match('/removeRestrictedVideoMenuURLs\(\$row\[\'externalOptions\'\][^\n]*\n\s*\}\s*\}\s*return \$rows;\s*\}\s*public static function getRandomImageFromPlayList/', $playlist), 'PlayList::getVideosFromPlaylist()');

        $this->assertStringContainsString("'videoMenuURLFormatVersion' => 1", file_get_contents(self::root() . '/objects/Object.php'));
    }
}

