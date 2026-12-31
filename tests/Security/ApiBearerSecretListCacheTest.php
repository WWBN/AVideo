<?php

namespace Tests\Security\ApiBearerSecretListCacheFixtures;

const FIXTURE_API_SECRET = 'fixture-api-secret';

class AgeVerification
{
    public static function isEnabled() { return false; }
    public static function getVideosSQLFilter($alias = 'v.') { return ''; }
}

class User
{
    public static $id = 0;
    public static $admin = false;
    public static function getId() { return self::$id; }
    public static function isLogged() { return self::$id > 0; }
    // The open session still has the old role. An explicit user ID reads the current account.
    public static function isAdmin($id = 0) { return $id && $id === self::$id && self::$admin; }
    public static function getUserName() { return 'viewer'; }
    public static function getUserPass() { return ''; }
}

class UserGroups
{
    public static $groups = [];
    public static function getUserGroups($id) { return self::$groups; }
}

class Video
{
    // With free playback with ads the SQL is the same for every group membership.
    public static function getUserGroupsCanSeeSQL() { return 'fixture-groups'; }
    public static function canEdit($videos_id) { return false; }
}

class TopMenu
{
    public static function getVideoMenuItemIdsViewerCanSee($videos_id) { return [41 => true]; }
}

class ApiObject
{
    public $message;
    public $error;
    public $response;
    public function __construct($message = '', $error = true, $response = [])
    {
        $this->message = $message;
        $this->error = $error;
        $this->response = $response;
    }
}

class AVideoPlugin
{
    public static function loadPluginIfEnabled($name) { return new \stdClass(); }
    public static function getObjectDataIfEnabled($name) { return new \stdClass(); }
    public static function getDataObject($name) { return (object) ['APISecret' => FIXTURE_API_SECRET]; }
    public static function getObjectData($name)
    {
        return (object) array_fill_keys(['Suggested', 'Channels', 'PlayList', 'Trending', 'DateAdded',
            'MostPopular', 'MostWatched', 'SortByName', 'Categories', 'maxVideos'], false);
    }
}

class ObjectYPT
{
    public static $snapshots = [];
    public static $writes = 0;
    public static $httpReads = 0;
    public static function getCacheGlobal($name, $lifetime = 60)
    {
        return isset(self::$snapshots[$name]) ? json_decode(json_encode(self::$snapshots[$name])) : null;
    }
    public static function setCacheGlobal($name, $value)
    {
        self::$snapshots[$name] = $value;
        self::$writes++;
    }
    public static function getCache($name, $lifetime = 60) { return self::getCacheGlobal($name, $lifetime); }
    public static function setCache($name, $value) { self::setCacheGlobal($name, $value); }
}

class CacheHandler
{
    public static $snapshots = [];
    protected $suffix;

    public function getCache($suffix, $lifetime = 60, $logInfo = false)
    {
        $this->suffix = $suffix;
        return self::$snapshots[$suffix] ?? null;
    }

    public function setCache($value)
    {
        self::$snapshots[$this->suffix] = $value;
    }
}

function getRequestUniqueString() { return 'fixture-request'; }
function isToHidePrivateVideos() { return false; }
function allowOrigin($allowAll = false) {}
function header($value, $replace = true) {}
function url_get_contents($url, ...$options)
{
    if ($url === 'php://input') {
        return '';
    }
    ObjectYPT::$httpReads++;
    return json_encode(['response' => ['rows' => [['id' => 7, 'sources' => []]], 'totalRows' => 1]]);
}
function _json_decode($value, $associative = false) { return json_decode((string) $value, $associative); }
function _json_encode($value) { return json_encode($value); }
function object_to_array($value) { return json_decode(json_encode($value), true); }
function getRowCount() { return 12; }

$apiBearerCacheExtract = function ($file, $signature, $endSignature = null) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException('Production code not found: ' . $signature);
    }
    if ($endSignature !== null) {
        $start += strlen($signature);
        $end = strpos($source, $endSignature, $start);
        if ($end === false) {
            throw new \RuntimeException('Production code not found: ' . $endSignature);
        }
        return substr($source, $start, $end - $start);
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
eval('namespace ' . __NAMESPACE__ . '; ' . $apiBearerCacheExtract('objects/functionsSecurity.php', 'function getBearerToken()'));
eval('namespace ' . __NAMESPACE__ . '; ' . $apiBearerCacheExtract('objects/functionsSecurity.php', 'function removeRestrictedVideoMenuURLs('));
foreach (['getVideoListVisibilityCacheKey(', 'addQueryStringParameter(', 'removeQueryStringParameter(',
    'fixURLQuery(', 'url_get_contents_with_cache('] as $apiBearerCacheFunction) {
    eval('namespace ' . __NAMESPACE__ . '; ' . $apiBearerCacheExtract('objects/functions.php', 'function ' . $apiBearerCacheFunction));
}
eval('namespace ' . __NAMESPACE__ . '; ' . $apiBearerCacheExtract('objects/Object.php', 'class VideosListCacheHandler extends CacheHandler'));
eval('namespace ' . __NAMESPACE__ . '; use stdClass; class API { '
    . $apiBearerCacheExtract('plugin/API/API.php', 'public static function isAPISecretValid()')
    . $apiBearerCacheExtract('plugin/API/API.php', 'private function startResponseObject($parameters)')
    . $apiBearerCacheExtract('plugin/API/API.php', 'public function get_api_plugin_parameters($parameters)') . ' }');
eval('namespace ' . __NAMESPACE__ . '; use stdClass; ' . $apiBearerCacheExtract('plugin/API/API.php', 'class SectionFirstPage'));
foreach (['Gallery', 'YouPHPFlix2'] as $apiBearerCachePlugin) {
    eval('namespace ' . __NAMESPACE__ . '; use stdClass; class ' . $apiBearerCachePlugin . ' {
        public static function getSectionsOrder() { return []; } '
        . $apiBearerCacheExtract('plugin/' . $apiBearerCachePlugin . '/' . $apiBearerCachePlugin . '.php', 'static function API_get_firstPage($parameters)') . ' }');
}
// What plugin/API/get.json.php runs after loading the configuration and before calling API::get().
eval('namespace ' . __NAMESPACE__ . '; function runGetJsonPrologue() { global $global;
    ' . $apiBearerCacheExtract('plugin/API/get.json.php', "require_once \$global['systemRootPath'] . 'plugin/API/API.php';", '$obj = $plugin->get($parameters);') . '
    return $parameters;
}');
eval('namespace ' . __NAMESPACE__ . '; function fetchMobileFirstPage($firstPage) {
    $objMM = new \stdClass();
    $objMM->firstPageEndpoint = $firstPage; '
    . $apiBearerCacheExtract('plugin/MobileYPT/getConfiguration.json.php', '$objMM->firstPageEndpoint = $firstPage;', '$objMM->firstPage = ')
    . 'return $objMM->firstPageEndpoint;
}');
unset($apiBearerCacheExtract, $apiBearerCacheFunction, $apiBearerCachePlugin);

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\ApiBearerSecretListCacheFixtures\API;
use Tests\Security\ApiBearerSecretListCacheFixtures\CacheHandler;
use Tests\Security\ApiBearerSecretListCacheFixtures\VideosListCacheHandler;
use Tests\Security\ApiBearerSecretListCacheFixtures\ObjectYPT;
use Tests\Security\ApiBearerSecretListCacheFixtures\SectionFirstPage;
use Tests\Security\ApiBearerSecretListCacheFixtures\User;
use Tests\Security\ApiBearerSecretListCacheFixtures\UserGroups;
use function Tests\Security\ApiBearerSecretListCacheFixtures\fetchMobileFirstPage;
use function Tests\Security\ApiBearerSecretListCacheFixtures\getVideoListVisibilityCacheKey;
use function Tests\Security\ApiBearerSecretListCacheFixtures\addQueryStringParameter;
use function Tests\Security\ApiBearerSecretListCacheFixtures\runGetJsonPrologue;
use function Tests\Security\ApiBearerSecretListCacheFixtures\removeRestrictedVideoMenuURLs;
use const Tests\Security\ApiBearerSecretListCacheFixtures\FIXTURE_API_SECRET;

/**
 * plugin/API/get.json.php with the APISecret sent only as "Authorization: Bearer": API::get_api_video() reads the list
 * cache before API::isAPISecretValid() copies the header into $_REQUEST['APISecret'], and setCache() reuses that read
 * key. The unfiltered API-secret listing (owner user columns, sources of videos the caller cannot watch) was stored
 * under the anonymous key, and a cache hit only re-applies the status/mandatory/LiveLink/series filters.
 */
class ApiBearerSecretListCacheTest extends TestCase
{
    private $savedRequest;
    private $savedGet;
    private $savedPost;
    private $savedServer;

    protected function setUp(): void
    {
        $this->savedRequest = $_REQUEST;
        $this->savedGet = $_GET;
        $this->savedPost = $_POST;
        $this->savedServer = $_SERVER;
        CacheHandler::$snapshots = [];
        ObjectYPT::$snapshots = [];
        ObjectYPT::$writes = ObjectYPT::$httpReads = 0;
    }

    protected function tearDown(): void
    {
        $_REQUEST = $this->savedRequest;
        $_GET = $this->savedGet;
        $_POST = $this->savedPost;
        $_SERVER = $this->savedServer;
        CacheHandler::$snapshots = [];
        ObjectYPT::$snapshots = [];
    }

    private function startRequest(array $query, $authorization = null)
    {
        $_GET = $query;
        $_POST = [];
        $_REQUEST = $query;
        unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
        if ($authorization !== null) {
            $_SERVER['HTTP_AUTHORIZATION'] = $authorization;
        }
        return runGetJsonPrologue();
    }

    /**
     * The order of API::get_api_video() for a list request: cache read, secret check, cache write with the read key.
     */
    private function listVideos(array $query, $authorization = null)
    {
        $this->startRequest($query, $authorization);
        $cache = new VideosListCacheHandler();
        $cached = $cache->getCacheWithAutoSuffix(3600);
        if (!empty($cached)) {
            return ['cached' => true, 'response' => $cached];
        }
        $response = API::isAPISecretValid()
            ? (object) ['rows' => [['id' => 7, 'email' => 'owner@example.invalid', 'sources' => ['restricted.mp4']]]]
            : (object) ['rows' => [['id' => 7, 'sources' => []]]];
        $cache->setCache($response);
        return ['cached' => false, 'response' => $response];
    }

    public function testListCacheIsReadBeforeTheSecretIsCheckedInGetApiVideo()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/API/API.php');
        $start = strpos($source, 'public function get_api_video($parameters)');
        $body = substr($source, $start, strpos($source, 'private static function filterLiveLinkSources', $start) - $start);
        $read = strpos($body, '$videosListCache->getCacheWithAutoSuffix(3600)');
        $this->assertNotFalse($read);
        $this->assertLessThan(strpos($body, 'self::isAPISecretValid()'), $read);
        $this->assertStringContainsString('$videosListCache->setCache($obj);', $body);
    }

    public function testBearerOnlySecretIsResolvedBeforeTheApiRuns()
    {
        $parameters = $this->startRequest(['APIName' => 'video'], 'Bearer ' . FIXTURE_API_SECRET);
        $this->assertSame(FIXTURE_API_SECRET, $_REQUEST['APISecret']);
        $this->assertArrayNotHasKey('APISecret', $parameters);
        $this->assertTrue(API::isAPISecretValid());
    }

    public function testAnonymousListingDoesNotReuseTheBearerSecretSnapshot()
    {
        $secret = $this->listVideos(['APIName' => 'video'], 'Bearer ' . FIXTURE_API_SECRET);
        $this->assertFalse($secret['cached']);
        $this->assertSame('owner@example.invalid', $secret['response']->rows[0]['email']);

        $anonymous = $this->listVideos(['APIName' => 'video']);
        $this->assertFalse($anonymous['cached'], 'The anonymous request got the API-secret snapshot');
        $this->assertStringNotContainsString('example.invalid', json_encode($anonymous['response']));
        $this->assertSame([], $anonymous['response']->rows[0]['sources']);
    }

    public function testEachCallerStillReusesItsOwnSnapshot()
    {
        $this->listVideos(['APIName' => 'video'], 'Bearer ' . FIXTURE_API_SECRET);
        $this->listVideos(['APIName' => 'video']);

        $secretAgain = $this->listVideos(['APIName' => 'video'], 'Bearer ' . FIXTURE_API_SECRET);
        $this->assertTrue($secretAgain['cached']);
        $this->assertSame('owner@example.invalid', $secretAgain['response']->rows[0]['email']);

        $anonymousAgain = $this->listVideos(['APIName' => 'video']);
        $this->assertTrue($anonymousAgain['cached']);
        $this->assertArrayNotHasKey('email', $anonymousAgain['response']->rows[0]);
    }

    public function testParameterAndBearerSecretShareTheSameSnapshot()
    {
        $this->listVideos(['APIName' => 'video', 'APISecret' => FIXTURE_API_SECRET]);
        $bearer = $this->listVideos(['APIName' => 'video'], 'Bearer ' . FIXTURE_API_SECRET);
        $this->assertTrue($bearer['cached']);
        $this->assertSame('owner@example.invalid', $bearer['response']->rows[0]['email']);
    }

    public function testAnExplicitSecretParameterWinsOverTheHeader()
    {
        $this->startRequest(['APIName' => 'video', 'APISecret' => 'other-value'], 'Bearer ' . FIXTURE_API_SECRET);
        $this->assertSame('other-value', $_REQUEST['APISecret']);
        $this->assertFalse(API::isAPISecretValid());
    }

    public static function malformedMenuURLSecrets()
    {
        return [
            'array parameter' => [[FIXTURE_API_SECRET]],
            'JSON object' => [(object) ['value' => FIXTURE_API_SECRET]],
        ];
    }

    /** @dataProvider malformedMenuURLSecrets */
    public function testMalformedSecretDoesNotInterruptVideoMenuURLFiltering($secret)
    {
        $this->startRequest(['APISecret' => $secret]);
        $options = ['menu_url_41' => 'public-link', 'menu_url_51' => 'logged-link', 'videoStartSeconds' => 12];
        $this->assertSame(['menu_url_41' => 'public-link', 'videoStartSeconds' => 12], removeRestrictedVideoMenuURLs($options, 7));
        $this->assertFalse(API::isAPISecretValid());
    }

    public function testVideoMenuURLFilteringKeepsValidParameterAndBearerSecrets()
    {
        $options = ['menu_url_51' => 'logged-link', 'videoStartSeconds' => 12];
        foreach ([['APISecret' => FIXTURE_API_SECRET], [], ['APISecret' => []]] as $query) {
            $this->startRequest($query, 'Bearer ' . FIXTURE_API_SECRET);
            $this->assertSame($options, removeRestrictedVideoMenuURLs($options, 7));
        }
    }

    public function testListCacheDoesNotServeSnapshotsWrittenBeforeTheFix()
    {
        $_REQUEST = ['APIName' => 'video'];
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/Object.php');
        $this->assertSame(1, preg_match('/\$cacheParameters = (array\(.*?\));/s', $source, $matches));
        $parameters = eval('return ' . $matches[1] . ';');
        // Exact anonymous catalog namespace before this fix.
        $legacyVars = ['users_id' => 0, 'requestUniqueString' => 'fixture-request',
            'listingVisibility' => getVideoListVisibilityCacheKey(), 'tagFormatVersion' => 2,
            'videoPasswordFormatVersion' => 1, 'liveUserFieldsFormatVersion' => 1, 'nextVideoFormatVersion' => 1];
        foreach ($parameters as $name) {
            $legacyVars[$name] = $_REQUEST[$name] ?? null;
        }
        CacheHandler::$snapshots[md5(json_encode($legacyVars))] = (object) ['rows' => [['email' => 'owner@example.invalid']]];
        $this->assertNull((new VideosListCacheHandler())->getCacheWithAutoSuffix(3600));
    }

    public function testInvalidBearerKeepsAnonymousFilteringAndReusesItsOwnCache()
    {
        $first = $this->listVideos(['APIName' => 'video'], 'Bearer invalid-secret');
        $this->assertFalse($first['cached']);
        $this->assertArrayNotHasKey('email', $first['response']->rows[0]);
        $this->assertSame([], $first['response']->rows[0]['sources']);
        $this->assertTrue($this->listVideos(['APIName' => 'video'], 'Bearer invalid-secret')['cached']);
    }

    public function testPluginParametersCacheRequiresAuthenticationEvenOnAHit()
    {
        $query = ['APIName' => 'plugin_parameters', 'plugin_name' => 'API'];
        $parameters = $this->startRequest($query, 'Bearer ' . FIXTURE_API_SECRET);
        $api = new API();
        $this->assertFalse($api->get_api_plugin_parameters($parameters)->error);
        $this->assertFalse($api->get_api_plugin_parameters($parameters)->error);
        $this->assertSame(1, ObjectYPT::$writes, 'Identical authorized calls should reuse the cache');
        foreach ([null, 'Bearer invalid-secret'] as $authorization) {
            $parameters = $this->startRequest($query, $authorization);
            $response = $api->get_api_plugin_parameters($parameters);
            $this->assertTrue($response->error, 'Unauthenticated caller received cached plugin secrets');
            $this->assertStringNotContainsString(FIXTURE_API_SECRET, json_encode($response));
        }
        $parameters = $this->startRequest($query + ['APISecret' => FIXTURE_API_SECRET]);
        $this->assertFalse($api->get_api_plugin_parameters($parameters)->error);
    }

    public static function commentCacheLayers()
    {
        foreach (['video', 'Gallery', 'YouPHPFlix2', 'section', 'mobile'] as $layer) {
            yield $layer => [$layer];
        }
    }

    /** @dataProvider commentCacheLayers */
    public function testGroupGrantRefreshesCommentListsEvenWhenListingSqlIsUnchanged($layer)
    {
        $previousGlobal = $GLOBALS['global'] ?? null;
        $GLOBALS['global']['webSiteRootURL'] = 'https://example.invalid/';
        User::$id = 3;
        $this->startRequest(['APIName' => 'video']);
        $read = function () use ($layer) {
            $endpoint = 'https://example.invalid/plugin/API/get.json.php?APIName=video';
            if ($layer === 'video') {
                $cache = new VideosListCacheHandler();
                if ($cache->getCacheWithAutoSuffix(3600) === null) {
                    $cache->setCache((object) ['rows' => [['id' => 7, 'filename' => 'movie', 'comments' => [], 'commentsTotal' => 3]]]);
                }
                return count(CacheHandler::$snapshots);
            }
            if ($layer === 'section') {
                new SectionFirstPage('Suggested', 'Suggested', $endpoint, 12);
            } elseif ($layer === 'mobile') {
                $url = 'https://example.invalid/plugin/API/get.json.php?APIName=firstPage&user=viewer';
                $this->assertSame($url, fetchMobileFirstPage($url));
            } else {
                $plugin = 'Tests\\Security\\ApiBearerSecretListCacheFixtures\\' . $layer;
                $plugin::API_get_firstPage(['APIName' => 'firstPage', 'APIPlugin' => $layer]);
            }
            return ObjectYPT::$writes;
        };
        try {
            $ordinaryKey = getVideoListVisibilityCacheKey();
            $this->assertSame(1, $read());
            $this->assertSame(1, $read(), 'An unchanged viewer should hit the existing cache.');
            UserGroups::$groups = [['id' => 9], ['id' => 4]];
            $this->assertSame(2, $read(), 'A newly admitted viewer needs a fresh copy with comments.');
            UserGroups::$groups = array_reverse(UserGroups::$groups);
            $this->assertSame(2, $read(), 'Group order alone must not invalidate the snapshot.');
            User::$admin = true;
            $this->assertFalse(User::isAdmin(), 'The grant did not replace the existing session.');
            $this->assertTrue(User::isAdmin(User::getId()));
            $this->assertSame(3, $read(), 'An admin grant must not reuse ordinary viewer comments.');
            $this->assertSame($ordinaryKey, getVideoListVisibilityCacheKey(), 'Unrelated listing keys should be unchanged.');
        } finally {
            User::$id = 0;
            User::$admin = false;
            UserGroups::$groups = [];
            $GLOBALS['global'] = $previousGlobal;
        }
    }

    public function testFirstPageDoesNotServeCopiesOfPreviouslyPoisonedLists()
    {
        $legacyVisibility = 'listing2_0_0_' . md5('fixture-groupsfixture-request');
        foreach (['Gallery', 'YouPHPFlix2'] as $name) {
            ObjectYPT::$snapshots = [];
            ObjectYPT::$writes = 0;
            $parameters = ['APIName' => 'firstPage', 'APIPlugin' => $name, 'rowCount' => 12];
            $prefix = $name === 'Gallery' ? 'Gallery_API_get_firstPage_'
                : 'YouPHPFlix2_API_get_firstPage_videoPassword_v1_nextVideo_v1_';
            $legacyKey = $prefix . md5(json_encode($parameters)) . '_' . $legacyVisibility;
            ObjectYPT::$snapshots[$legacyKey] = (object) ['response' => (object) ['sections' => [
                (object) ['endpointResponse' => (object) ['rows' => [
                    (object) ['id' => 7, 'email' => 'owner@example.invalid', 'sources' => ['restricted.mp4']]
                ]]]
            ]]];
            $plugin = 'Tests\\Security\\ApiBearerSecretListCacheFixtures\\' . $name;
            $response = $plugin::API_get_firstPage($parameters);
            $this->assertSame([], $response->response->sections, $name . ' served a legacy snapshot');
            $this->assertSame(1, ObjectYPT::$writes);
            $this->assertSame([], $plugin::API_get_firstPage($parameters)->response->sections);
            $this->assertSame(1, ObjectYPT::$writes, 'Fresh firstPage snapshots should still be cached');
        }
    }

    public function testSectionHttpCacheDoesNotResurrectAPreviouslyPoisonedList()
    {
        $endpoint = 'https://example.invalid/plugin/API/get.json.php?APIName=video';
        $legacyUrl = $endpoint;
        foreach (['current' => 1, 'videoType' => 'audio_and_video_and_serie', 'noRelated' => 1,
            'rowCount' => 12, '_listingContext' => 'listing2_0_0_' . md5('fixture-groupsfixture-request')
                . '_videoPassword_v1_nextVideo_v1'] as $key => $value) {
            $legacyUrl = addQueryStringParameter($legacyUrl, $key, $value);
        }
        ObjectYPT::$snapshots[str_replace('/', '-', $legacyUrl)] = json_encode(['response' => [
            'rows' => [['id' => 7, 'email' => 'owner@example.invalid', 'sources' => ['restricted.mp4']]],
            'totalRows' => 1
        ]]);
        $section = new SectionFirstPage('Suggested', 'Suggested', $endpoint, 12);
        $this->assertStringNotContainsString('owner@example.invalid', json_encode($section));
        $this->assertSame([], $section->endpointResponse->rows[0]->sources);
        $this->assertSame(1, ObjectYPT::$httpReads);
        $again = new SectionFirstPage('Suggested', 'Suggested', $endpoint, 12);
        $this->assertSame([], $again->endpointResponse->rows[0]->sources);
        $this->assertSame(1, ObjectYPT::$httpReads, 'Repeated sections should reuse the new HTTP snapshot');
    }
}
