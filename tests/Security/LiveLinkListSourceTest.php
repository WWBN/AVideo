<?php

namespace Tests\LiveLinkListSource;

use PHPUnit\Framework\TestCase;

/**
 * getLiveVideosObject() put a LiveLink's stored source URL in videos.m3u8 of every live row it built, while the list
 * (LiveLinks::getLiveApplicationArray()) only filters unlisted and "Logged Users Only" links, not user groups. The rows
 * reach plugin/API (APIName=video&catName=...), the Gallery category live rows and view/channelBody.php. Runs the real
 * getLiveVideosObject() from objects/functions.php against stubs; same viewer rules as LiveLinkOpenGraphSourceTest.
 */
class Fixture
{
    public static $usersId = 0;
    public static $isAdmin = false;
    public static $types = [];
    public static $groupMembers = [];
    public static $snapshot;
    public static $pluginEnabled = true;
    public static $bearerToken = '';
    public static $applications = [];
    public static $missingLinks = [];
}
class VideosListCacheHandler
{
    public function getCacheWithAutoSuffix($lifetime) { return json_decode(json_encode(Fixture::$snapshot)); }
}
class AVideoPlugin
{
    public static function loadPluginIfEnabled($name) { return Fixture::$pluginEnabled ? new LiveLinks() : false; }
    public static function getDataObject($name) { return (object) ['APISecret' => 'fixture-api-secret']; }
}
class ApiObject
{
    public $response;
    public function __construct($message, $error, $response) { $this->response = $response; }
}
class LiveLinksTable
{
    const TYPE_PUBLIC = 'public';
    const TYPE_UNLISTED = 'unlisted';
    const TYPE_LOGGED_ONLY = 'logged_only';
    const STATUS_ACTIVE = 'a';
    private $id;
    public function __construct($id) { $this->id = $id; }
    public function getStatus() { return self::STATUS_ACTIVE; }
    public function getId() { return in_array($this->id, Fixture::$missingLinks, true) ? null : $this->id; }
    public function getLink()
    {
        // Like the real getter on an unloaded/deleted ObjectYPT row: PHP 8.2 deprecates the null argument.
        return str_replace('&amp;', '&', $this->getId() ? LiveLinkListSourceTest::sourceURL($this->id) : null);
    }
    public function getDescription() { return "Description {$this->id}"; }
    public function getType() { return Fixture::$types[$this->id] ?? self::TYPE_PUBLIC; }
    public function getUsers_id() { return 3; }
    public static function getUserGorupsIds($id) { return isset(Fixture::$groupMembers[$id]) ? [11] : []; }
    public static function userGroupsMatch($id, $users_id) { return in_array($users_id, Fixture::$groupMembers[$id], true); }
}
class Live
{
    public static function getM3U8File($key) { return "https://live.example.test/hls/{$key}/index.m3u8"; }
}
class LiveTransmition
{
    public static function getFromKey($key) { return ['description' => "Live key {$key}"]; }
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
    private $id;
    public function __construct($id) { $this->id = $id; }
    public static function getId() { return Fixture::$usersId; }
    public static function isLogged() { return !empty(Fixture::$usersId); }
    public static function isAdmin() { return Fixture::$isAdmin; }
    public function getUser() { return "user{$this->id}"; }
    public function getName() { return "Name {$this->id}"; }
    public function getEmail() { return ''; }
    public function getIsAdmin() { return 0; }
    public function getPhotoURL() { return "https://site.example.test/photo{$this->id}.png"; }
    public function getCanStream() { return 1; }
    public function getCanUpload() { return 1; }
    public function getChannelName() { return "channel{$this->id}"; }
    public function getEmailVerified() { return 1; }
    public function getNameIdentificationBd() { return "Name {$this->id}"; }
    public function getChannelLink() { return "https://site.example.test/channel/channel{$this->id}"; }
    public function getPhoto() { return "photo{$this->id}.png"; }
}
class Category
{
    public function __construct($id) {}
    public function getIconClass() { return 'fas fa-folder'; }
    public function getName() { return 'Category'; }
    public function getClean_name() { return 'category'; }
    public function getDescription() { return ''; }
}
function cleanURLName($name) { return strtolower(str_replace(' ', '-', $name)); }
function addQueryStringParameter($url, $name, $value) { return $url . (strpos($url, '?') === false ? '?' : '&') . "{$name}={$value}"; }
function getStatsNotifications() { return ['applications' => Fixture::$applications]; }
function getBearerToken() { return Fixture::$bearerToken; }

class LiveLinkListSourceTest extends TestCase
{
    private static $loaded = false;
    private $originalRequest;
    private $originalGlobal;

    public static function sourceURL($id)
    {
        return "https://media.example.test/{$id}/index.m3u8";
    }

    protected function setUp(): void
    {
        $this->originalRequest = $_REQUEST;
        $this->originalGlobal = $GLOBALS['global'] ?? null;
        $_REQUEST = [];
        Fixture::$usersId = 0;
        Fixture::$isAdmin = false;
        Fixture::$types = [];
        Fixture::$groupMembers = [];
        Fixture::$snapshot = null;
        Fixture::$pluginEnabled = true;
        Fixture::$bearerToken = '';
        Fixture::$applications = [];
        Fixture::$missingLinks = [];
        if (!self::$loaded) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/objects/functions.php');
            $this->assertNotFalse($source);
            $start = strpos($source, 'function getLiveVideosObject($application)');
            $this->assertNotFalse($start, 'getLiveVideosObject() not found');
            $depth = 0;
            for ($index = strpos($source, '{', $start); $index < strlen($source); $index++) {
                if ($source[$index] === '{') {
                    $depth++;
                } elseif ($source[$index] === '}' && --$depth === 0) {
                    break;
                }
            }
            $function = substr($source, $start, $index - $start + 1);
            $this->assertStringEndsWith("return \$video;\n}", str_replace("\r\n", "\n", $function));
            eval('namespace ' . __NAMESPACE__ . '; ' . $function);
            // Exercise core callers where the API plugin class has not been loaded.
            eval('namespace ' . __NAMESPACE__ . '\\WithoutApi;
                use Tests\\LiveLinkListSource\\{LiveLinksTable, LiveLinks, Live, LiveTransmition, User, Category};
                use function Tests\\LiveLinkListSource\\{cleanURLName, addQueryStringParameter};
                ' . $function);
            $extract = function ($source, $signature) {
                $start = strpos($source, $signature);
                $this->assertNotFalse($start);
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
            eval('namespace ' . __NAMESPACE__ . '; '
                . $extract($source, 'function getLiveVideosFromCategory($categories_id)')
                . $extract($source, 'function getLiveVideosFromUsers_id($users_id)'));
            $liveLinksSource = file_get_contents(dirname(__DIR__, 2) . '/plugin/LiveLinks/LiveLinks.php');
            eval('namespace ' . __NAMESPACE__ . '; class LiveLinks { '
                . $extract($liveLinksSource, 'static function userCanWatch($users_id, $livelinks_id)') . '}');
            $apiSource = file_get_contents(dirname(__DIR__, 2) . '/plugin/API/API.php');
            $menuSecuritySource = file_get_contents(dirname(__DIR__, 2) . '/objects/functionsSecurity.php');
            eval('namespace ' . __NAMESPACE__ . '; '
                . $extract($menuSecuritySource, 'function removeRestrictedVideoMenuURLs($externalOptions, $videos_id)')
                . $extract($menuSecuritySource, 'function removeRestrictedVideoMenuURLsFromResponse($data)'));
            $methods = $extract($apiSource, 'public function get_api_video($parameters)');
            // Load the production sanitizer when present, so this regression also runs against the pre-fix code.
            if (strpos($apiSource, 'private static function filterLiveLinkSources(&$obj)') !== false) {
                $methods .= $extract($apiSource, 'private static function filterLiveLinkSources(&$obj)');
            }
            eval('namespace ' . __NAMESPACE__ . '; class API {
                private static function filterSeriePlaylistVisibility(&$obj) {}
                private static function filterMandatoryPlaybackSources(&$obj) {}
                ' . $extract($apiSource, 'public static function isAPISecretValid()') . $methods . '}');
            self::$loaded = true;
        }
    }

    protected function tearDown(): void
    {
        $_REQUEST = $this->originalRequest;
        $GLOBALS['global'] = $this->originalGlobal;
    }

    private function liveLinkRow($id)
    {
        $row = getLiveVideosObject([
            'liveLinks_id' => $id,
            'users_id' => 3,
            'categories_id' => 2,
            'title' => "Live {$id}",
            'poster' => "https://site.example.test/poster{$id}.jpg",
            'imgGif' => "https://site.example.test/poster{$id}.webp",
            'href' => "https://site.example.test/liveLink/{$id}/Live",
            'link' => "https://site.example.test/liveLink/{$id}/Live",
            'className' => "liveLink_{$id}",
            'callback' => '',
            'html' => '<div>card</div>',
        ]);
        // listing fields stay the same whatever the viewer
        $this->assertSame("Live {$id}", $row['title']);
        $this->assertSame("Description {$id}", $row['description']);
        $this->assertSame("https://site.example.test/poster{$id}.jpg", $row['poster']);
        $this->assertSame("https://site.example.test/liveLink/{$id}/Live", $row['href']);
        $this->assertSame("https://site.example.test/liveLink/{$id}/Live", $row['link']);
        $this->assertSame('channel3', $row['channelName']);
        $this->assertSame(['url', 'url_noCDN', 'type', 'format', 'resolution'], array_keys($row['videos']['m3u8']));
        $this->assertArrayNotHasKey('html', $row['stats']);
        return $row;
    }

    private function assertHasSource($id, $row)
    {
        $this->assertSame(self::sourceURL($id), $row['videos']['m3u8']['url']);
        $this->assertSame(self::sourceURL($id), $row['videos']['m3u8']['url_noCDN']);
    }

    private function assertNoSource($row)
    {
        $this->assertSame('', $row['videos']['m3u8']['url']);
        $this->assertSame('', $row['videos']['m3u8']['url_noCDN']);
        $this->assertStringNotContainsString('media.example.test', json_encode($row));
    }

    public function testGroupRestrictedLinkHidesSourceFromVisitors()
    {
        Fixture::$groupMembers[4] = [8];
        $this->assertNoSource($this->liveLinkRow(4));
    }

    public function testGroupRestrictedLinkHidesSourceFromLoggedNonMembers()
    {
        Fixture::$usersId = 7;
        Fixture::$groupMembers[4] = [8];
        $this->assertNoSource($this->liveLinkRow(4));
    }

    public function testFreshRestrictedSourcesFollowApiSecretValidation()
    {
        Fixture::$groupMembers[4] = [8];
        Fixture::$types[5] = LiveLinksTable::TYPE_LOGGED_ONLY;
        foreach (['', 'wrong-api-secret', 'fixture-api-secret'] as $secret) {
            $_REQUEST = ['APISecret' => $secret];
            foreach ([0, 7] as $usersId) {
                Fixture::$usersId = $usersId;
                $row = $this->liveLinkRow(4);
                if ($secret === 'fixture-api-secret') {
                    $this->assertHasSource(4, $row);
                } else {
                    $this->assertNoSource($row);
                }
            }
            Fixture::$usersId = 0;
            $row = $this->liveLinkRow(5);
            if ($secret === 'fixture-api-secret') {
                $this->assertHasSource(5, $row);
            } else {
                $this->assertNoSource($row);
            }
        }
    }

    public function testValidBearerSecretKeepsFreshAndCachedRestrictedSources()
    {
        Fixture::$groupMembers[4] = [8];
        Fixture::$types[5] = LiveLinksTable::TYPE_LOGGED_ONLY;
        Fixture::$bearerToken = 'fixture-api-secret';
        $rows = [$this->liveLinkRow(4), $this->liveLinkRow(5)];
        $this->assertHasSource(4, $rows[0]);
        $this->assertHasSource(5, $rows[1]);
        Fixture::$snapshot = (object) ['rows' => $rows];
        // Make the cache-hit request validate the Bearer credential again.
        $_REQUEST = [];
        $cached = json_decode(json_encode((new API())->get_api_video([])->response->rows), true);
        $this->assertSame($rows, $cached);
    }

    public function testCoreCallerWithoutApiClassStillHidesRestrictedSources()
    {
        Fixture::$groupMembers[4] = [8];
        Fixture::$types[5] = LiveLinksTable::TYPE_LOGGED_ONLY;
        $_REQUEST['APISecret'] = 'fixture-api-secret';
        foreach ([4, 5] as $id) {
            $application = $this->liveLinkRow($id)['stats'];
            $this->assertNoSource(WithoutApi\getLiveVideosObject($application));
        }
    }

    public function testValidApiSecretSkipsCachedSourceRebuilding()
    {
        $row = $this->liveLinkRow(4);
        $row['videos']['m3u8']['url_noCDN'] = 'https://origin.example.test/4/index.m3u8';
        Fixture::$snapshot = (object) ['rows' => [$row]];
        Fixture::$groupMembers[4] = [8];
        Fixture::$pluginEnabled = false;
        $_REQUEST['APISecret'] = 'fixture-api-secret';
        $cached = json_decode(json_encode((new API())->get_api_video([])->response->rows[0]), true);
        $this->assertSame($row, $cached);
    }

    public function testGroupRestrictedLinkKeepsSourceForMembers()
    {
        Fixture::$usersId = 8;
        Fixture::$groupMembers[4] = [8];
        $this->assertHasSource(4, $this->liveLinkRow(4));
    }

    public function testGroupRestrictedLinkKeepsSourceForOwnerAndAdmin()
    {
        Fixture::$groupMembers[4] = [8];
        Fixture::$usersId = 3;
        $this->assertHasSource(4, $this->liveLinkRow(4));
        Fixture::$usersId = 1;
        Fixture::$isAdmin = true;
        $this->assertHasSource(4, $this->liveLinkRow(4));
    }

    public function testLoggedOnlyLinkHidesSourceFromVisitors()
    {
        Fixture::$types[5] = LiveLinksTable::TYPE_LOGGED_ONLY;
        $this->assertNoSource($this->liveLinkRow(5));
    }

    public function testLoggedOnlyLinkKeepsSourceForLoggedUsers()
    {
        Fixture::$usersId = 7;
        Fixture::$types[5] = LiveLinksTable::TYPE_LOGGED_ONLY;
        $this->assertHasSource(5, $this->liveLinkRow(5));
    }

    public function testPublicLinkKeepsSourceForVisitors()
    {
        $this->assertHasSource(6, $this->liveLinkRow(6));
    }

    public function testApiCacheRechecksLiveLinkRestrictions()
    {
        // An old snapshot, or a snapshot made before the owner restricted the link.
        Fixture::$snapshot = (object) ['rows' => [$this->liveLinkRow(4)]];
        Fixture::$groupMembers[4] = [8];
        foreach (['', 'wrong-api-secret', 'fixture-api-secret'] as $secret) {
            $_REQUEST = ['APISecret' => $secret];
            foreach ([0, 7] as $usersId) {
                Fixture::$usersId = $usersId;
                $row = (new API())->get_api_video([])->response->rows[0];
                $row = json_decode(json_encode($row), true);
                if ($secret === 'fixture-api-secret') {
                    $this->assertHasSource(4, $row);
                } else {
                    $this->assertNoSource($row);
                }
            }
        }
    }

    public function testCachedPublicAndRegularLiveSourcesArePreserved()
    {
        $publicRow = $this->liveLinkRow(6);
        $regularRow = ['stats' => ['key' => 'regular'], 'videos' => ['m3u8' => ['url' => 'regular-source']]];
        Fixture::$snapshot = (object) ['rows' => [$publicRow, $regularRow]];
        $rows = json_decode(json_encode((new API())->get_api_video([])->response->rows), true);
        $this->assertSame([$publicRow, $regularRow], $rows);
    }

    public function testCachedPlaylistResponseRechecksLoggedOnlyLinks()
    {
        Fixture::$snapshot = (object) ['videos' => [$this->liveLinkRow(5)]];
        Fixture::$types[5] = LiveLinksTable::TYPE_LOGGED_ONLY;
        $_REQUEST['APISecret'] = 'fixture-api-secret';
        $row = (new API())->get_api_video([])->response->videos[0];
        $this->assertHasSource(5, json_decode(json_encode($row), true));
        foreach (['', 'wrong-api-secret'] as $secret) {
            $_REQUEST = ['APISecret' => $secret];
            $row = (new API())->get_api_video([])->response->videos[0];
            $this->assertNoSource(json_decode(json_encode($row), true));
        }
        Fixture::$usersId = 7;
        $row = (new API())->get_api_video([])->response->videos[0];
        $this->assertHasSource(5, json_decode(json_encode($row), true));
    }

    public function testCachedLiveLinkFailsClosedWhenPluginIsDisabled()
    {
        Fixture::$snapshot = (object) ['rows' => [$this->liveLinkRow(6)]];
        Fixture::$pluginEnabled = false;
        $row = (new API())->get_api_video([])->response->rows[0];
        $this->assertNoSource(json_decode(json_encode($row), true));
    }

    public function testCachedDeletedLiveLinkDoesNotReadAnUnloadedSource()
    {
        Fixture::$snapshot = (object) ['rows' => [$this->liveLinkRow(6)]];
        Fixture::$missingLinks = [6];
        set_error_handler(static function ($severity, $message, $file, $line) {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        }, E_DEPRECATED);
        try {
            $row = (new API())->get_api_video([])->response->rows[0];
            $this->assertNoSource(json_decode(json_encode($row), true));
        } finally {
            restore_error_handler();
        }
    }

    public function testCachedRestrictedSourceRemainsAvailableToMembersOwnersAndAdmins()
    {
        Fixture::$snapshot = (object) ['rows' => [$this->liveLinkRow(4)]];
        Fixture::$groupMembers[4] = [8];
        foreach ([8, 3, 1] as $usersId) {
            Fixture::$usersId = $usersId;
            Fixture::$isAdmin = $usersId === 1;
            $row = (new API())->get_api_video([])->response->rows[0];
            $this->assertHasSource(4, json_decode(json_encode($row), true));
        }
        Fixture::$isAdmin = false;
        Fixture::$usersId = 7;
        $row = (new API())->get_api_video([])->response->rows[0];
        $this->assertNoSource(json_decode(json_encode($row), true));
    }

    public function testCategoryAndChannelCallersKeepPublicRowsAndHideRestrictedSources()
    {
        Fixture::$applications = [$this->liveLinkRow(6)['stats'], $this->liveLinkRow(4)['stats']];
        Fixture::$groupMembers[4] = [8];
        foreach ([getLiveVideosFromCategory(2), getLiveVideosFromUsers_id(3)] as $rows) {
            $this->assertCount(2, $rows);
            $this->assertHasSource(6, $rows[0]);
            $this->assertNoSource($rows[1]);
        }
        $this->assertSame([], getLiveVideosFromCategory(9));
        $this->assertSame([], getLiveVideosFromUsers_id(9));
    }

    public function testRegularLiveRowIsUnchanged()
    {
        Fixture::$groupMembers[4] = [8];
        $row = getLiveVideosObject([
            'key' => 'abc123',
            'users_id' => 5,
            'categories_id' => 2,
            'title' => 'Regular live',
            'href' => 'https://site.example.test/live/1/abc123',
            'link' => 'https://site.example.test/live/1/abc123',
        ]);
        $this->assertSame('https://live.example.test/hls/abc123/index.m3u8', $row['videos']['m3u8']['url']);
        $this->assertSame('Live key abc123', $row['description']);
    }
}
