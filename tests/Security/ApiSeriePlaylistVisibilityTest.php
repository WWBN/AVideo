<?php

namespace Tests\Security\ApiSeriePlaylistVisibilityFixtures;

class SeriePlaylistState
{
    public static $playlistStatus = 'private';
    public static $playlistOwner = 2;
    public static $userId = 0;
    public static $isAdmin = false;
    public static $apiSecret = false;
    public static $canWatchSerie = true;
    public static $serieOfVideo = [7 => 3];
    public static $members = [3 => [['id' => 12, 'title' => 'member', 'videos' => ['mp4' => ['720' => 'media/12.mp4']]]]];
    public static $firstPageSnapshot;
    public static $deniedVideos = [];
    public static $watchChecks = [];
}

class ForbiddenPageException extends \RuntimeException
{
}

class VideoDependencies
{
    private $id;
    public function __construct($title = '', $filename = '', $id = 0) { $this->id = $id; }
    public function getSerie_playlists_id() { return SeriePlaylistState::$serieOfVideo[$this->id] ?? 0; }
    public static function getVideoLight($id) { return ['serie_playlists_id' => SeriePlaylistState::$serieOfVideo[$id] ?? 0]; }
    public static function getAllVideos() { return SeriePlaylistState::$members[3]; }
    public static function canViewStatus($id) { return true; }
}

class PlayListDependencies
{
    public function __construct($id) {}
    public function getUsers_id() { return SeriePlaylistState::$playlistOwner; }
    public function getStatus() { return SeriePlaylistState::$playlistStatus; }
    public static function getAllFromPlaylistsID($playlists_id) { return SeriePlaylistState::$members[$playlists_id] ?? []; }
    public static function getVideosFromPlaylist($playlists_id) { return SeriePlaylistState::$members[$playlists_id] ?? []; }
    public static function getVideosIdFromPlaylist($playlists_id) { return array_column(SeriePlaylistState::$members[$playlists_id] ?? [], 'id'); }
    public static function sortVideos($rows, $ids) { return $rows; }
}

class CacheHandler
{
    public static $snapshots = [];
    public static $decodeSnapshots = true;
    protected $suffix;
    public function getCache($suffix, $lifetime = 60, $logInfo = false)
    {
        $this->suffix = $suffix;
        // Like ObjectYPT::getCache() and CacheDB: stored as JSON and read back with _json_decode(), so rows are stdClass.
        if (!isset(self::$snapshots[$suffix])) {
            return null;
        }
        return self::$decodeSnapshots ? json_decode(json_encode(self::$snapshots[$suffix])) : unserialize(serialize(self::$snapshots[$suffix]));
    }
    public function setCache($value) { self::$snapshots[$this->suffix] = $value; }
}

class ObjectYPT
{
    public static function getCacheGlobal($name, $lifetime = 60)
    {
        return json_decode(json_encode(SeriePlaylistState::$firstPageSnapshot));
    }
    public static function getCache($name, $lifetime = 60) { return self::getCacheGlobal($name, $lifetime); }
}

function getRequestUniqueString() { return 'fixture-request'; }
function getVideoListVisibilityCacheKey() { return 'fixture-visibility'; }
function isToHidePrivateVideos() { return false; }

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
    public static function getId() { return SeriePlaylistState::$userId; }
    public static function isAdmin() { return SeriePlaylistState::$isAdmin; }
    public static function canWatchVideo($id)
    {
        SeriePlaylistState::$watchChecks[] = $id;
        return self::isAdmin() || !in_array($id, SeriePlaylistState::$deniedVideos, true);
    }
    public static function canWatchVideoWithAds($videos_id) { return SeriePlaylistState::$canWatchSerie; }
}

class ApiObject
{
    public $message;
    public $error;
    public $response;
    public function __construct($message = '', $error = true, $response = []) { $this->message = $message; $this->error = $error; $this->response = $response; }
}

function __($text) { return $text; }
function forbiddenPage($message = '') { throw new ForbiddenPageException($message); }
function forbidIfItIsNotMyUsersId($users_id)
{
    if ((int) $users_id !== (int) SeriePlaylistState::$userId) {
        forbiddenPage('not owner');
    }
}

// Runs the production API::get_api_program() body and its playlist visibility helper without the database.
$seriePlaylistExtract = function ($file, $signature) {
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
    // The fixtures above stand in for the classes these files define.
    return preg_replace('/^\s*require_once[^;]*;/m', '', substr($source, $start, $index - $start + 1));
};
eval('namespace ' . __NAMESPACE__ . '; class PlayList extends PlayListDependencies { '
    . $seriePlaylistExtract('objects/playlist.php', 'public static function canSee($playlist_id, $users_id)') . ' }');
eval('namespace ' . __NAMESPACE__ . '; class Video extends VideoDependencies {
    public static $videoTypeSerie = "serie"; '
    . $seriePlaylistExtract('objects/video.php', 'public static function getRelatedMovies($videos_id, $limit = 10, $ignoreGroup = null)') . ' }');
eval('namespace ' . __NAMESPACE__ . '; '
    . $seriePlaylistExtract('objects/Object.php', 'class VideosListCacheHandler extends CacheHandler'));
eval('namespace ' . __NAMESPACE__ . '; use stdClass; class PlaybackAccess {
    public static function isAllowed($id) { return !in_array($id, SeriePlaylistState::$deniedVideos, true); } '
    . $seriePlaylistExtract('objects/PlaybackAccess.php', 'public static function filterVideoRows($rows, $checkStatus = false)') . ' }');
foreach (['Gallery', 'YouPHPFlix2'] as $seriePagePlugin) {
    eval('namespace ' . __NAMESPACE__ . '; use stdClass; class ' . $seriePagePlugin . ' { '
        . $seriePlaylistExtract('plugin/' . $seriePagePlugin . '/' . $seriePagePlugin . '.php', 'static function API_get_firstPage($parameters)') . ' }');
}
$seriePlaylistSource = file_get_contents(dirname(__DIR__, 2) . '/plugin/API/API.php');
if (!preg_match('/\$rows\[\$key\]\[\'playlist\'\] = ([^;]+);/', $seriePlaylistSource, $seriePlaylistAssignment)) {
    throw new \RuntimeException('Production serie playlist assignment not found');
}
if (!preg_match('/\$rows\[\$key\]\[\'relatedVideos\'\] = ([^;]+);/', $seriePlaylistSource, $serieRelatedAssignment)) {
    throw new \RuntimeException('Production related videos assignment not found');
}
if (!preg_match('/\$obj->category = ([^;]+);/', $seriePlaylistSource, $categoryAssignment)) {
    throw new \RuntimeException('Production category assignment not found');
}
eval('namespace ' . __NAMESPACE__ . '; ' . $seriePlaylistExtract('objects/functionsSecurity.php', 'function getSensitiveUserFields()'));
eval('namespace ' . __NAMESPACE__ . '; ' . $seriePlaylistExtract('objects/functionsSecurity.php', 'function removeSensitiveUserFields(&$data)'));
eval('namespace ' . __NAMESPACE__ . '; ' . $seriePlaylistExtract('objects/functionsSecurity.php', 'function removeRestrictedVideoMenuURLs($externalOptions, $videos_id)'));
eval('namespace ' . __NAMESPACE__ . '; ' . $seriePlaylistExtract('objects/functionsSecurity.php', 'function filterCachedVideoListResponse('));
eval('namespace ' . __NAMESPACE__ . '; ' . $seriePlaylistExtract('objects/functionsPHP.php', 'function _json_decode('));
eval('namespace ' . __NAMESPACE__ . '; use stdClass; class API {
    public static function isAPISecretValid() { return SeriePlaylistState::$apiSecret; } '
    . $seriePlaylistExtract('plugin/API/API.php', 'private static function removeSensitiveUserFieldsFromVideoRows($videos)')
    . $seriePlaylistExtract('plugin/API/API.php', 'public function get($parameters)')
    . $seriePlaylistExtract('plugin/API/API.php', 'private static function canSeeSeriePlaylist($playlists_id)')
    . $seriePlaylistExtract('plugin/API/API.php', 'private static function filterSeriePlaylistVisibility(&$obj)')
    . $seriePlaylistExtract('plugin/API/API.php', 'private static function filterLiveLinkSources(&$obj)')
    . $seriePlaylistExtract('plugin/API/API.php', 'private static function filterMandatoryPlaybackSources(&$obj)')
    . $seriePlaylistExtract('plugin/API/API.php', 'public function get_api_program($parameters)')
    . $seriePlaylistExtract('plugin/API/API.php', 'public function get_api_video($parameters)') . '
    public static function attachSeriePlaylist($value) { return ' . $seriePlaylistAssignment[1] . '; }
    public static function attachCategory($currentCat) { return ' . $categoryAssignment[1] . '; }
    public static function attachRelatedVideos($value) {
        $isAPISecretValid = self::isAPISecretValid();
        $key = 0;
        $rows = [$value];
        return ' . $serieRelatedAssignment[1] . ';
    }
    // Stand in for plugin dispatch; each plugin still executes its production firstPage cache-hit path.
    public function get_api_firstPage($parameters) {
        $plugin = __NAMESPACE__ . "\\\\" . $parameters["APIPlugin"];
        return $plugin::API_get_firstPage($parameters);
    }
}');
unset($seriePlaylistExtract, $seriePlaylistSource, $seriePlaylistAssignment, $serieRelatedAssignment, $categoryAssignment, $seriePagePlugin);

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\ApiSeriePlaylistVisibilityFixtures\API;
use Tests\Security\ApiSeriePlaylistVisibilityFixtures\ForbiddenPageException;
use Tests\Security\ApiSeriePlaylistVisibilityFixtures\SeriePlaylistState;
use Tests\Security\ApiSeriePlaylistVisibilityFixtures\CacheHandler;
use Tests\Security\ApiSeriePlaylistVisibilityFixtures\VideosListCacheHandler;

/**
 * GHSA-fv8g-qf36-h66w: APIName=program&videos_id=<serie video> returned the videos of the serie's playlist without
 * checking that the playlist itself is visible to the caller (the serie player, plugin/PlayLists/embed.php, does).
 */
class ApiSeriePlaylistVisibilityTest extends TestCase
{
    private $previousGlobal;
    private $previousRequest;
    private $previousCanSee;

    protected function setUp(): void
    {
        SeriePlaylistState::$playlistStatus = 'private';
        SeriePlaylistState::$playlistOwner = 2;
        SeriePlaylistState::$userId = 0;
        SeriePlaylistState::$isAdmin = false;
        SeriePlaylistState::$apiSecret = false;
        SeriePlaylistState::$canWatchSerie = true;
        $this->previousGlobal = $GLOBALS['global'] ?? null;
        $this->previousRequest = $_REQUEST;
        $this->previousCanSee = $GLOBALS['playListCanSee'] ?? null;
        $GLOBALS['playListCanSee'] = [];
        CacheHandler::$snapshots = [];
        CacheHandler::$decodeSnapshots = true;
        SeriePlaylistState::$firstPageSnapshot = null;
        SeriePlaylistState::$watchChecks = [];
        SeriePlaylistState::$deniedVideos = [];
        $_REQUEST = ['APIName' => 'video'];
        $GLOBALS['global']['systemRootPath'] = '/fixture-not-used/';
    }

    protected function tearDown(): void
    {
        $GLOBALS['global'] = $this->previousGlobal;
        $_REQUEST = $this->previousRequest;
        $GLOBALS['playListCanSee'] = $this->previousCanSee;
        CacheHandler::$snapshots = [];
    }

    private function program($parameters)
    {
        return (new API())->get_api_program($parameters);
    }

    private function assertForbidden($parameters)
    {
        try {
            $this->program($parameters);
            $this->fail('forbiddenPage() was not called');
        } catch (ForbiddenPageException $e) {
            $this->assertSame('You cannot access this playlist', $e->getMessage());
        }
    }

    public function testGuestCannotListAPrivatePlaylistThroughItsSerieVideo()
    {
        $this->assertForbidden(['videos_id' => 7]);
    }

    public function testAnotherLoggedUserCannotListAPrivatePlaylistThroughItsSerieVideo()
    {
        SeriePlaylistState::$userId = 9;
        $this->assertForbidden(['videos_id' => 7]);
    }

    public function testPublicAndUnlistedPlaylistsStillListTheirVideosForGuests()
    {
        foreach (['public', 'unlisted'] as $status) {
            SeriePlaylistState::$playlistStatus = $status;
            $GLOBALS['playListCanSee'] = [];
            $result = $this->program(['videos_id' => 7]);
            $this->assertFalse($result->error, $status);
            $this->assertSame([12], array_column($result->response->videos, 'id'), $status);
            $this->assertSame('media/12.mp4', $result->response->videos[0]['videos']['mp4']['720'], $status);
        }
    }

    public function testOwnerAdminAndAPISecretStillListAPrivatePlaylist()
    {
        SeriePlaylistState::$userId = 2;
        $this->assertSame([12], array_column($this->program(['videos_id' => 7])->response->videos, 'id'));

        SeriePlaylistState::$userId = 1;
        SeriePlaylistState::$isAdmin = true;
        $this->assertSame([12], array_column($this->program(['videos_id' => 7])->response->videos, 'id'));

        SeriePlaylistState::$userId = 0;
        SeriePlaylistState::$isAdmin = false;
        SeriePlaylistState::$apiSecret = true;
        $this->assertSame([12], array_column($this->program(['videos_id' => 7])->response->videos, 'id'));
    }

    public function testSerieVideoTheCallerCannotWatchIsStillRefusedFirst()
    {
        SeriePlaylistState::$playlistStatus = 'public';
        SeriePlaylistState::$canWatchSerie = false;
        $result = $this->program(['videos_id' => 7]);
        $this->assertTrue($result->error);
        $this->assertSame('You cannot watch this video', $result->message);
    }

    public function testPlaylistsIdBranchIsUnchanged()
    {
        SeriePlaylistState::$userId = 2;
        $this->assertSame([12], array_column($this->program(['playlists_id' => 3])->response->videos, 'id'));
        SeriePlaylistState::$userId = 9;
        try {
            $this->program(['playlists_id' => 3]);
            $this->fail('forbiddenPage() was not called');
        } catch (ForbiddenPageException $e) {
            $this->assertSame('not owner', $e->getMessage());
        }
    }

    public function testVideoApiListsASeriePlaylistOnlyWhenItIsVisible()
    {
        $this->assertSame([], API::attachSeriePlaylist(['serie_playlists_id' => 3]));
        SeriePlaylistState::$userId = 2;
        $this->assertSame(SeriePlaylistState::$members[3], API::attachSeriePlaylist(['serie_playlists_id' => 3]));
    }

    public function testOwnerIdsRetainTheirDatabaseTypes()
    {
        foreach ([2, '2'] as $id) {
            $GLOBALS['playListCanSee'] = [];
            SeriePlaylistState::$userId = SeriePlaylistState::$playlistOwner = $id;
            $this->assertSame([12], array_column($this->program(['videos_id' => 7])->response->videos, 'id'));
        }
    }

    private function cachedCatalog($field = 'rows')
    {
        $snapshot = (object) [$field => [
            ['id' => 7, 'type' => 'serie', 'serie_playlists_id' => 3, 'playlist' => SeriePlaylistState::$members[3],
                'relatedVideos' => SeriePlaylistState::$members[3]],
            ['id' => 8, 'type' => 'video', 'title' => 'Ordinary video']
        ], 'totalRows' => 2];
        $cache = new VideosListCacheHandler();
        $cache->getCacheWithAutoSuffix(3600);
        $cache->setCache($snapshot);
        return $snapshot;
    }

    // What the client receives: ApiObject is sent as JSON.
    private function cachedResponse()
    {
        return json_decode(json_encode((new API())->get_api_video([])->response), true);
    }

    public function testCachedCatalogDoesNotReturnPrivateSerieMembers()
    {
        foreach (['rows', 'videos'] as $field) {
            $_REQUEST['playlist'] = $field === 'videos' ? 1 : 0;
            $snapshot = $this->cachedCatalog($field);
            $response = $this->cachedResponse();
            $this->assertSame([], $response[$field][0]['playlist'], $field);
            $this->assertSame([], $response[$field][0]['relatedVideos'], $field);
            $this->assertSame($snapshot->{$field}[1], $response[$field][1]);
            $this->assertSame(2, $response['totalRows']);
        }
    }

    public function testCachedCatalogWithNonSequentialRowKeysKeepsItsShape()
    {
        $snapshot = $this->cachedCatalog();
        $snapshot->rows = [3 => $snapshot->rows[0], 5 => $snapshot->rows[1]];
        $cache = new VideosListCacheHandler();
        $cache->getCacheWithAutoSuffix(3600);
        $cache->setCache($snapshot);
        $response = $this->cachedResponse();
        $this->assertSame(['3', '5'], array_map('strval', array_keys($response['rows'])));
        $this->assertSame([], $response['rows'][3]['playlist']);
        $this->assertSame($snapshot->rows[5], $response['rows'][5]);
    }

    public function testCachedCatalogRechecksAPlaylistMadePrivate()
    {
        SeriePlaylistState::$playlistStatus = 'public';
        $snapshot = $this->cachedCatalog();
        $this->assertSame($snapshot->rows, $this->cachedResponse()['rows']);
        SeriePlaylistState::$playlistStatus = 'private';
        $GLOBALS['playListCanSee'] = []; // A new request after the owner's change.
        $this->assertSame([], $this->cachedResponse()['rows'][0]['playlist']);
    }

    public function testCachedCatalogPreservesAllowedSerieMembers()
    {
        foreach (['public', 'unlisted', 'owner', 'admin', 'secret'] as $access) {
            SeriePlaylistState::$playlistStatus = in_array($access, ['public', 'unlisted']) ? $access : 'private';
            SeriePlaylistState::$userId = $access === 'owner' ? 2 : 0;
            SeriePlaylistState::$isAdmin = $access === 'admin';
            SeriePlaylistState::$apiSecret = $access === 'secret';
            $GLOBALS['playListCanSee'] = [];
            $snapshot = $this->cachedCatalog();
            $this->assertSame($snapshot->rows, $this->cachedResponse()['rows'], $access);
        }
    }

    public function testCatalogCacheSeparatesUsersAndApiSecrets()
    {
        $this->cachedCatalog();
        SeriePlaylistState::$userId = 2;
        $this->assertNull((new VideosListCacheHandler())->getCacheWithAutoSuffix(3600));
        SeriePlaylistState::$userId = 0;
        $_REQUEST['APISecret'] = 'fixture-secret';
        $this->assertNull((new VideosListCacheHandler())->getCacheWithAutoSuffix(3600));
    }

    public function testRelatedVideosDoNotListPrivateSerieMembers()
    {
        foreach ([0, 9] as $id) {
            SeriePlaylistState::$userId = $id;
            $this->assertSame([], API::attachRelatedVideos(['id' => 7, 'type' => 'serie', 'serie_playlists_id' => 3]));
        }
    }

    public function testRelatedVideosPreserveAllowedSerieMembers()
    {
        foreach (['public', 'unlisted', 'owner', 'admin', 'secret'] as $access) {
            SeriePlaylistState::$playlistStatus = in_array($access, ['public', 'unlisted']) ? $access : 'private';
            SeriePlaylistState::$userId = $access === 'owner' ? 2 : 0;
            SeriePlaylistState::$isAdmin = $access === 'admin';
            SeriePlaylistState::$apiSecret = $access === 'secret';
            $GLOBALS['playListCanSee'] = [];
            $this->assertSame(SeriePlaylistState::$members[3], API::attachRelatedVideos(['id' => 7, 'type' => 'serie', 'serie_playlists_id' => 3]), $access);
        }
    }

    public function testRelatedVideosChecksPlaylistIdIndependentlyOfVideoType()
    {
        foreach (['video', 'article', '', null] as $type) {
            $row = ['id' => 7, 'type' => $type, 'serie_playlists_id' => 3];
            SeriePlaylistState::$userId = 0;
            $GLOBALS['playListCanSee'] = [];
            $this->assertSame([], API::attachRelatedVideos($row));
            SeriePlaylistState::$userId = 2;
            $GLOBALS['playListCanSee'] = [];
            $this->assertSame(SeriePlaylistState::$members[3], API::attachRelatedVideos($row));
        }
    }

    public function testCachedCatalogChecksPlaylistIdIndependentlyOfVideoType()
    {
        foreach (['video', 'article', '', null] as $type) {
            $snapshot = $this->cachedCatalog();
            $snapshot->rows[0]['type'] = $type;
            unset($snapshot->rows[0]['playlist']);
            $cache = new VideosListCacheHandler();
            $cache->getCacheWithAutoSuffix(3600);
            $cache->setCache($snapshot);
            $row = $this->cachedResponse()['rows'][0];
            $this->assertSame([], $row['relatedVideos']);
            $this->assertArrayNotHasKey('playlist', $row);
        }
    }

    public function testCachedCatalogPreservesAllowedMembersAfterVideoTypeChanges()
    {
        foreach (['public', 'unlisted', 'owner', 'admin', 'secret'] as $access) {
            SeriePlaylistState::$playlistStatus = in_array($access, ['public', 'unlisted']) ? $access : 'private';
            SeriePlaylistState::$userId = $access === 'owner' ? 2 : 0;
            SeriePlaylistState::$isAdmin = $access === 'admin';
            SeriePlaylistState::$apiSecret = $access === 'secret';
            $GLOBALS['playListCanSee'] = [];
            $snapshot = $this->cachedCatalog();
            $snapshot->rows[0]['type'] = 'video';
            unset($snapshot->rows[0]['playlist']);
            $cache = new VideosListCacheHandler();
            $cache->getCacheWithAutoSuffix(3600);
            $cache->setCache($snapshot);
            $this->assertSame($snapshot->rows, $this->cachedResponse()['rows'], $access);
        }
    }

    private function cachedFirstPage($plugin, $field = 'rows')
    {
        $snapshot = $this->cachedCatalog($field);
        SeriePlaylistState::$firstPageSnapshot = (object) ['error' => false, 'response' => (object) [
            'sections' => [(object) ['type' => 'DateAdded', 'endpointResponse' => $snapshot, 'totalRows' => 2]],
            'countSections' => 1, 'countVideos' => 2
        ]];
        return (new API())->get(['APIName' => 'firstPage', 'APIPlugin' => $plugin]);
    }

    public function testFirstPageCachesDoNotReturnPrivateSerieMembers()
    {
        foreach (['Gallery', 'YouPHPFlix2'] as $plugin) {
            foreach (['rows', 'videos'] as $field) {
                $result = $this->cachedFirstPage($plugin, $field);
                $row = $result->response->sections[0]->endpointResponse->{$field}[0];
                $this->assertSame([], $row->playlist, $plugin . ' ' . $field);
                $this->assertSame([], $row->relatedVideos, $plugin . ' ' . $field);
                $this->assertSame(2, $result->response->countVideos);
            }
        }
    }

    public function testFirstPageCachesPreserveAllowedSerieMembers()
    {
        foreach (['public', 'unlisted', 'owner', 'admin', 'secret'] as $access) {
            SeriePlaylistState::$playlistStatus = in_array($access, ['public', 'unlisted']) ? $access : 'private';
            SeriePlaylistState::$userId = $access === 'owner' ? 2 : 0;
            SeriePlaylistState::$isAdmin = $access === 'admin';
            SeriePlaylistState::$apiSecret = $access === 'secret';
            $GLOBALS['playListCanSee'] = [];
            foreach (['Gallery', 'YouPHPFlix2'] as $plugin) {
                $result = $this->cachedFirstPage($plugin);
                $this->assertSame(json_encode(SeriePlaylistState::$members[3]), json_encode($result->response->sections[0]->endpointResponse->rows[0]->playlist), $plugin . ' ' . $access);
            }
        }
    }

    public function testCachedCatalogPreservesJsonObjectsListsAndMissingRelatedVideos()
    {
        foreach ([true, false] as $decode) {
            CacheHandler::$decodeSnapshots = $decode;
            foreach (['rows', 'videos'] as $field) {
                foreach (['list', 'sparse', 'object'] as $shape) {
                    $snapshot = $this->cachedCatalog($field);
                    unset($snapshot->{$field}[0]['relatedVideos']);
                    $snapshot->{$field}[0]['emptyMap'] = new \stdClass();
                    $snapshot->{$field}[0]['emptyList'] = [];
                    if ($shape === 'sparse') {
                        $snapshot->$field = [3 => $snapshot->{$field}[0], 5 => $snapshot->{$field}[1]];
                    } elseif ($shape === 'object') {
                        $snapshot->$field = (object) $snapshot->$field;
                    }
                    $cache = new VideosListCacheHandler();
                    $cache->getCacheWithAutoSuffix(3600);
                    $cache->setCache($snapshot);
                    $expected = json_decode(json_encode($snapshot));
                    foreach ($expected->$field as $row) {
                        if ($row->type === 'serie') {
                            $row->playlist = [];
                        }
                    }
                    $actual = (new API())->get_api_video([])->response;
                    $this->assertSame(json_encode($expected), json_encode($actual), $field . ' ' . $shape . ' decode=' . intval($decode));
                }
            }
        }
    }

    public function testFirstPageCachePreservesSparseSectionAndRowObjects()
    {
        $this->cachedFirstPage('Gallery');
        $snapshot = SeriePlaylistState::$firstPageSnapshot;
        $section = $snapshot->response->sections[0];
        $section->endpointResponse->rows = (object) [3 => $section->endpointResponse->rows[0], 5 => $section->endpointResponse->rows[1]];
        $snapshot->response->sections = (object) ['catalog' => $section];
        $result = (new API())->get(['APIName' => 'firstPage', 'APIPlugin' => 'Gallery']);
        $rows = $result->response->sections->catalog->endpointResponse->rows;
        $this->assertInstanceOf(\stdClass::class, $rows);
        $this->assertSame(['3', '5'], array_map('strval', array_keys((array) $rows)));
        $this->assertSame([], $rows->{'3'}->playlist);
        $this->assertSame('Ordinary video', $rows->{'5'}->title);
    }

    public function testCachedCatalogStillAppliesMandatoryPlaybackRules()
    {
        SeriePlaylistState::$playlistStatus = 'public';
        SeriePlaylistState::$deniedVideos = [12];
        $this->cachedCatalog();
        $response = (new API())->get_api_video([])->response;
        foreach (['playlist', 'relatedVideos'] as $field) {
            $member = $response->rows[0]->{$field}[0];
            $this->assertSame(12, $member->id);
            $this->assertSame('{}', json_encode($member->videos));
        }
    }

    public function testCachedVideoCommentsFollowCurrentAccessWithoutChangingTheSnapshot()
    {
        SeriePlaylistState::$userId = 3;
        foreach (['rows', 'videos'] as $field) {
            foreach ([true, false] as $decode) {
                CacheHandler::$decodeSnapshots = $decode;
                $row = ['id' => 7, 'filename' => 'movie', 'comments' => [['comment' => 'member']], 'commentsTotal' => 3];
                $public = ['id' => 8, 'video_password' => '1'] + $row;
                $snapshot = (object) [$field => [$row, $public], 'totalRows' => 2];
                $cache = new VideosListCacheHandler();
                $cache->getCacheWithAutoSuffix(3600);
                $cache->setCache($snapshot);
                SeriePlaylistState::$deniedVideos = [7];
                $result = $this->cachedResponse();
                $this->assertSame(array_replace($row, ['comments' => []]), $result[$field][0]);
                $this->assertSame($public, $result[$field][1]);
                $this->assertSame(2, $result['totalRows']);
                // A valid APISecret keeps the comments of the same cached list.
                SeriePlaylistState::$apiSecret = true;
                $this->assertSame([$row, $public], $this->cachedResponse()[$field]);
                SeriePlaylistState::$apiSecret = false;
                SeriePlaylistState::$deniedVideos = [];
                $this->assertSame($row, $this->cachedResponse()[$field][0]);
                SeriePlaylistState::$userId = 4;
                $this->assertNull((new VideosListCacheHandler())->getCacheWithAutoSuffix(3600));
                SeriePlaylistState::$userId = 3;
            }
        }
    }

    public function testFirstPageRechecksCommentsInCachedSectionsAndSubcategories()
    {
        $row = (object) ['id' => 7, 'filename' => 'movie', 'comments' => ['member'], 'commentsTotal' => 3];
        $child = (object) ['section' => (object) ['endpointResponse' => (object) ['videos' => [$row]]]];
        $catalog = (object) ['rows' => [$row], 'category' => (object) ['childs' => [$child]]];
        SeriePlaylistState::$firstPageSnapshot = (object) ['response' => (object) [
            'sections' => [(object) ['endpointResponse' => $catalog]]
        ]];
        SeriePlaylistState::$deniedVideos = [7];
        foreach (['Gallery', 'YouPHPFlix2'] as $plugin) {
            foreach ([false, true] as $secret) {
                SeriePlaylistState::$apiSecret = $secret;
                $result = (new API())->get(['APIName' => 'firstPage', 'APIPlugin' => $plugin]);
                $section = $result->response->sections[0]->endpointResponse;
                foreach ([$section->rows[0], $section->category->childs[0]->section->endpointResponse->videos[0]] as $video) {
                    $this->assertSame($secret ? ['member'] : [], $video->comments, $plugin);
                    $this->assertSame(3, $video->commentsTotal);
                }
            }
        }
    }

    public function testRepeatedVideosAreCheckedOncePerResponseAndRecheckedOnTheNextCall()
    {
        $rows = [];
        foreach (range(1, 50) as $id) {
            $rows[$id] = ['id' => $id, 'videos_id' => 100 + $id, 'filename' => 'movie', 'comments' => ['member']];
        }
        unset($rows[1]['id']);
        $rows[51] = ['id' => 51, 'filename' => 'empty', 'comments' => []];
        $section = (object) ['endpointResponse' => (object) ['rows' => $rows]];
        $category = ['childs' => array_fill(0, 20, ['section' => $section])];
        $expectedIds = array_merge([101], range(2, 50));
        foreach ([[101], [2]] as $denied) {
            SeriePlaylistState::$deniedVideos = $denied;
            SeriePlaylistState::$watchChecks = [];
            $filtered = API::attachCategory($category);
            $this->assertCount(50, SeriePlaylistState::$watchChecks);
            $this->assertSame($expectedIds, SeriePlaylistState::$watchChecks);
            foreach ($filtered['childs'] as $child) {
                $result = $child['section']->endpointResponse->rows;
                $this->assertSame($denied === [101] ? [] : ['member'], $result[1]['comments']);
                $this->assertSame($denied === [2] ? [] : ['member'], $result[2]['comments']);
            }
        }
        SeriePlaylistState::$watchChecks = [];
        SeriePlaylistState::$apiSecret = true;
        $this->assertSame($category, API::attachCategory($category));
        $this->assertSame([], SeriePlaylistState::$watchChecks);
    }

    public function testFreshCategoryFiltersCachedChildCommentsWithoutMutatingTheSection()
    {
        $row = (object) ['id' => 7, 'filename' => 'movie', 'comments' => ['member'], 'commentsTotal' => 3];
        $section = (object) ['endpointResponse' => (object) ['rows' => [$row]]];
        $category = ['childs' => [['section' => $section]]];
        SeriePlaylistState::$deniedVideos = [7];
        $result = API::attachCategory($category)['childs'][0]['section']->endpointResponse->rows[0];
        $this->assertSame([], $result->comments);
        $this->assertSame(3, $result->commentsTotal);
        $this->assertSame(['member'], $section->endpointResponse->rows[0]->comments);
        SeriePlaylistState::$apiSecret = true;
        $this->assertSame($category, API::attachCategory($category));
        SeriePlaylistState::$apiSecret = false;
        SeriePlaylistState::$isAdmin = true;
        $this->assertSame($category, API::attachCategory($category));
    }

    public function testMobileConfigurationRechecksCommentsInCachedFirstPage()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/MobileYPT/getConfiguration.json.php');
        $start = strpos($source, '$objMM->firstPage = ');
        $end = strpos($source, '$objMM->disableNativeSignUp', $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $objMM = new \stdClass();
        $content = json_encode(['response' => ['sections' => [['endpointResponse' => ['rows' => [
            ['id' => 7, 'filename' => 'movie', 'comments' => ['member'], 'commentsTotal' => 3]
        ]]]]]]);
        foreach ([true, false] as $denied) {
            SeriePlaylistState::$deniedVideos = $denied ? [7] : [];
            eval('namespace Tests\Security\ApiSeriePlaylistVisibilityFixtures; ' . substr($source, $start, $end - $start));
            $row = $objMM->firstPage->response->sections[0]->endpointResponse->rows[0];
            $this->assertSame($denied ? [] : ['member'], $row->comments);
            $this->assertSame(3, $row->commentsTotal);
        }
    }
}
