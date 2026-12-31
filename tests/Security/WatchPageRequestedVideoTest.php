<?php

namespace Tests\Security\WatchPageRequestedVideoFixtures;

// GHSA-j947-j327-vp6m (functional bug) and issue #10776. The video lookup and the final "could not load" check of
// view/modeYoutube.php, getVideos_id()/getVideoIDFromURL() and the Video status/edit rules are extracted from the
// source and run against an in-memory catalog; the requests go through the real .htaccess rewrites.
// videos/configuration.php and the database are never loaded.
class WatchState
{
    public static $rows = [];
    public static $userId = 0;
    public static $admin = false;
    public static $moderator = false;
    public static $groups = [];
    public static $playbackRefused = [];
    public static $restrictedTitle = null;
    public static $purchasedTitle = null;
    /** Stand-in for PayPerView::getVideo(): ignores the groups and includes unlisted videos. */
    public static $pluginResolvesVideo = false;
    public static $pluginVideoId = null;
    public static $pluginStatus = null;
    public static $pluginThrows = false;
    public static $forceCategory = false;
    public static $playlistVideo = 2;
    public static $hookVideosIds = [];
    public static $filesMissing = false;
    public static $checkedFiles = [];
    public static $statusDuringPlayback = null;
    public static $stopAt = '';
    /** Free-with-ads mode: the catalog SQL checks only_for_paid = 0 instead of the groups. */
    public static $freeWithAds = false;
}

class PageStopped extends \RuntimeException
{
}

class PlayListPlayer
{
    public function canSee() { return true; }
    public function getPlayListData() { return $this->getVideos(); }
    public function getCurrentVideo() { return WatchState::$rows[WatchState::$playlistVideo]; }
    public function getIndex() { return intval($_GET['playlist_index'] ?? 0); }
    public function getVideos() { return [$this->getIndex() => $this->getCurrentVideo()]; }
    public function getNextVideo() { return false; }
    public function getPlaylists_id() { return $_GET['playlist_id']; }
}

class User
{
    private $id;
    public function __construct($id) { $this->id = $id; }
    public function getIsAdmin() { return WatchState::$admin; }
    public static function getId() { return WatchState::$userId; }
    public static function isLogged() { return !empty(WatchState::$userId); }
    public static function isAdmin() { return WatchState::$admin; }
    public static function canWatchVideoWithAds($id) { return WatchState::$stopAt !== 'private'; }
}

class Permissions
{
    public static function canAdminVideos() { return false; }
    public static function canModerateVideos() { return WatchState::$admin || WatchState::$moderator; }
}

class PlaybackAccess
{
    public static function isAllowed($id) { return !in_array($id, WatchState::$playbackRefused, true); }
    public static function isRestricted($id) { return $id === WatchState::$restrictedTitle; }
    public static function isAllowedByTitlePurchase($id) { return self::isRestricted($id) && $id === WatchState::$purchasedTitle; }
    public static function showUnlockPage($id) { throw new PageStopped('unlock page ' . $id); }
}

class AgeVerification
{
    public static function requireForVideo($id)
    {
        if (WatchState::$stopAt === 'age') {
            throw new PageStopped('age check ' . $id);
        }
    }
}

class AVideoPlugin
{
    public static function isEnabledByName($name) { return false; }
    public static function loadPlugin($name) { return false; }
    public static function loadPluginIfEnabled($name) { return $name === 'CustomizeUser' ? new self() : false; }
    public static function getModeYouTube($id)
    {
        WatchState::$hookVideosIds[] = $id;
        if (WatchState::$stopAt === 'password') {
            throw new PageStopped('password prompt ' . $id);
        }
        if (WatchState::$statusDuringPlayback !== null) {
            WatchState::$rows[$id]['status'] = WatchState::$statusDuringPlayback;
        }
    }
    public static function getVideo()
    {
        if (WatchState::$pluginThrows) {
            throw new PageStopped('plugin threw for ' . ($_GET['v'] ?? 'no id'));
        }
        if (WatchState::$pluginVideoId !== null) {
            $row = WatchState::$rows[WatchState::$pluginVideoId];
            if (WatchState::$pluginStatus !== null) {
                $row['status'] = WatchState::$pluginStatus;
            }
            return $row;
        }
        return WatchState::$pluginResolvesVideo ? Video::getVideo('', Video::SORT_TYPE_VIEWABLE, true, false, false, true) : null;
    }
}

// The two clean-title helpers query by the same value. mysqlnd returns null for a missing row.
class sqlDAL
{
    public static function readSql($sql, $types, $values) { return $values[0]; }
    public static function fetchAssoc($title)
    {
        foreach (WatchState::$rows as $row) {
            if ($row['clean_title'] === $title) {
                return $row;
            }
        }
        return null;
    }
    public static function close($result) {}
}

class VideoDependencies
{
    private $id;
    public function __construct($title, $filename, $id) { $this->id = $id; }
    public function getStatus() { return WatchState::$rows[intval($this->id)]['status'] ?? null; }
    public function getFilename() { return WatchState::$rows[intval($this->id)]['filename']; }
    public function getId() { return $this->id; }
    public static function unsetAddView($id) {}
    public function setStatus($status) { WatchState::$rows[intval($this->id)]['status'] = $status; }
    public function save() { return $this->id; }
    public static function isMediaFileMissing($filename)
    {
        WatchState::$checkedFiles[] = $filename;
        return WatchState::$filesMissing;
    }
    public static function getVideoLight($id, $refreshCache = false) { return WatchState::$rows[intval($id)] ?? false; }
    public static function allowFreePlayWithAdsIsEnabled() { return WatchState::$freeWithAds; }
    public static function whyUserCannotWatchVideo($users_id, $videos_id) { return (object) ['why' => []]; }

    /** The filters of the production query that decide which row the watch page gets, newest video first. */
    public static function getVideo($id = '', $status = 'viewable', $ignoreGroup = false, $random = false, $suggestedOnly = false, $showUnlisted = false)
    {
        $id = intval($id);
        $rows = WatchState::$rows;
        krsort($rows);
        foreach ($rows as $row) {
            if ($id && $row['id'] !== $id) {
                continue;
            }
            if (!empty($_REQUEST['catName']) && $_REQUEST['catName'] !== 'some') {
                continue;
            }
            if (($_SESSION['type'] ?? '') === 'audio' && ($row['type'] ?? 'video') !== 'audio') {
                continue;
            }
            if (strlen($status) === 1 && $row['status'] !== $status) {
                continue;
            }
            if ($status === Video::SORT_TYPE_VIEWABLE && !in_array($row['status'], Video::getViewableStatus($showUnlisted), true)) {
                continue;
            }
            $hiddenByCatalog = self::allowFreePlayWithAdsIsEnabled() ? !empty($row['only_for_paid'])
                : $row['group'] && !in_array($row['group'], WatchState::$groups, true);
            if (!$ignoreGroup && !Permissions::canModerateVideos() && $hiddenByCatalog) {
                continue;
            }
            if (!$id) {
                if ($suggestedOnly && (!$row['isSuggested'] || $row['status'] !== 'a')) {
                    continue;
                }
                if (!empty($_GET['videoName'])) {
                    if ($row['clean_title'] !== $_GET['videoName']) {
                        continue;
                    }
                } elseif (!$suggestedOnly && !empty($_GET['v']) && is_numeric($_GET['v']) && $row['id'] !== intval($_GET['v'])) {
                    continue;
                }
            }
            return $row;
        }
        return false;
    }
}

function _error_log($message, $level = 0) {}
function TimeLogEnd($name, $line, $limit = 0) {}
function filter_input($type, $name)
{
    parse_str($_SERVER['QUERY_STRING'], $raw);
    return $type === INPUT_GET ? ($raw[$name] ?? null) : null;
}
function __($text) { return $text; }
function isVideo() { return true; }
function fixTestURL($url) { return $url; }
function getPlayListCurrentVideosId() { return WatchState::$playlistVideo; }
function _session_write_close() {}
function forbiddenPage($message = '') { throw new PageStopped('forbidden ' . $message); }
function videoNotFound($message) { throw new PageStopped('not found ' . $message); }
/** ".h<id>" stands for a valid video hash; any other hash does not decode. */
function hashToID($hash) { return preg_match('/^\.?h([0-9]+)$/', $hash, $matches) ? intval($matches[1]) : 0; }

function source($file)
{
    return str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/' . $file));
}

function between($source, $startMarker, $endMarker)
{
    $start = strpos($source, $startMarker);
    $end = $start === false ? false : strpos($source, $endMarker, $start);
    if ($end === false) {
        throw new \LogicException('Production code not found: ' . $startMarker);
    }
    return substr($source, $start, $end - $start);
}

function extractBlock($source, $signature)
{
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \LogicException('Production code not found: ' . $signature);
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
}

$watchPageVideo = source('objects/video.php');
$watchPageMethods = '';
foreach (['getViewableStatus(', 'canViewStatus(', 'canEdit(', 'isOwner(', 'getIdFromVideoVar(', 'getVideoFromCleanTitle(', 'get_id_from_clean_title('] as $watchPageMethod) {
    $watchPageMethods .= extractBlock($watchPageVideo, 'public static function ' . $watchPageMethod) . "\n";
}
preg_match_all('/^\s*const (?:STATUS_\w+|SORT_TYPE_VIEWABLE) = [^;]+;/m', $watchPageVideo, $watchPageConstants);
eval('namespace ' . __NAMESPACE__ . '; class Video extends VideoDependencies { ' . implode("\n", $watchPageConstants[0]) . $watchPageMethods . '}');
$watchPageFunctions = source('objects/functions.php');
foreach (['getSelfURI(', 'getVideos_id(', 'setVideos_id(', 'getVideoIDFromURL(', 'videosHashToID(', 'getSearchVar('] as $watchPageMethod) {
    eval('namespace ' . __NAMESPACE__ . '; ' . extractBlock($watchPageFunctions, 'function ' . $watchPageMethod));
}
unset($watchPageVideo, $watchPageMethods, $watchPageMethod, $watchPageConstants, $watchPageFunctions);

/** Query parameters that the first matching .htaccess rule of the watch page adds for a site path. */
function rewrite($path)
{
    foreach (explode("\n", source('.htaccess')) as $line) {
        if (!preg_match('/^\s*RewriteRule\s+(\S+)\s+view\/modeYoutube\.php\?(\S+)/', $line, $rule)
            || !preg_match('~' . $rule[1] . '~', $path, $matches)) {
            continue;
        }
        return preg_replace_callback('/\$([0-9])/', function ($group) use ($matches) {
            return $matches[$group[1]] ?? '';
        }, $rule[2]);
    }
    throw new \LogicException("No rewrite rule for {$path}");
}

/** Id of the video that the watch page shows; throws PageStopped when the page ends before showing one. */
function openWatchPage($queryString, $throughPlayback = false)
{
    global $_getVideos_id;
    $_getVideos_id = null;
    $_SERVER['PHP_SELF'] = '/view/modeYoutube.php';
    $_SERVER['HTTP_HOST'] = 'site.test';
    $_SERVER['QUERY_STRING'] = $queryString;
    parse_str($queryString, $_GET);
    foreach (['v', 'videos_id'] as $name) { // objects/security.php
        if (!empty($_GET[$name])) {
            $_GET[$name] = videosHashToID($_GET[$name]);
        }
    }
    // The subsequent _id pass also normalizes empty strings and the string "0".
    if (isset($_GET['videos_id'])) {
        $_GET['videos_id'] = intval($_GET['videos_id']);
    }
    $_REQUEST = $_GET;
    $page = source('view/modeYoutube.php');
    $code = between($page, "if (in_array(\$_GET['type']", 'TimeLogEnd(')
        . between($page, '    _session_write_close();', "        \$get = ['channelName' =>")
        . "    }\n"
        . between($page, "    if (empty(\$_GET['videoName']) && !empty(\$video)", '    TimeLogEnd(');
    if ($throughPlayback) {
        $code .= between($page, 'AgeVerification::requireForVideo($videos_id);', '// load the funcitons for chapters');
    }
    $run = eval('namespace ' . __NAMESPACE__ . '; return function () {
        $advancedCustom = (object) ["forceCategory" => WatchState::$forceCategory];
        $lastGetVideoSQL = $timeLogNameMY = ""; $TimeLogLimitMY = 60; $playlist_index = 0;
        ' . $code . ' return empty($video) ? 0 : $video["id"]; };');
    return $run();
}

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\WatchPageRequestedVideoFixtures as F;

class WatchPageRequestedVideoTest extends TestCase
{
    const OWNER = 12;
    const OTHER_USER = 13;
    const SUGGESTED = 1;
    const PUBLIC_VIDEO = 2;
    const UNPUBLISHED = 3;
    const INACTIVE = 4;
    const GROUP_VIDEO = 5;
    const SCHEDULED = 6;
    const UNPUBLISHED_GROUP_VIDEO = 7;
    const UNLISTED = 8;
    const MISSING = 99;

    private $superglobals;
    private $savedGlobals;

    protected function setUp(): void
    {
        $this->superglobals = [$_GET, $_REQUEST, $_SERVER];
        $this->savedGlobals = array_intersect_key($GLOBALS, array_flip(['global', '_SESSION', '_getVideos_id']));
        $GLOBALS['global'] = ['webSiteRootURL' => 'https://site.test/'];
        $_SESSION = [];
        F\WatchState::$rows = [];
        foreach ([self::SUGGESTED => 'a', self::PUBLIC_VIDEO => 'a', self::UNPUBLISHED => 'p', self::INACTIVE => 'i', self::GROUP_VIDEO => 'a',
            self::SCHEDULED => 'h', self::UNPUBLISHED_GROUP_VIDEO => 'p', self::UNLISTED => 'u'] as $id => $status) {
            F\WatchState::$rows[$id] = ['id' => $id, 'status' => $status, 'clean_title' => "title-{$id}", 'filename' => "file-{$id}", 'users_id' => self::OWNER, 'users_id_company' => 0,
                'isSuggested' => $id === self::SUGGESTED, 'group' => in_array($id, [self::GROUP_VIDEO, self::UNPUBLISHED_GROUP_VIDEO], true) ? 9 : 0];
        }
        $this->login(0);
        F\WatchState::$playbackRefused = [];
        F\WatchState::$restrictedTitle = null;
        F\WatchState::$purchasedTitle = null;
        F\WatchState::$pluginResolvesVideo = false;
        F\WatchState::$pluginVideoId = null;
        F\WatchState::$pluginStatus = null;
        F\WatchState::$pluginThrows = false;
        F\WatchState::$forceCategory = false;
        F\WatchState::$playlistVideo = self::PUBLIC_VIDEO;
        F\WatchState::$hookVideosIds = [];
        F\WatchState::$filesMissing = false;
        F\WatchState::$checkedFiles = [];
        F\WatchState::$statusDuringPlayback = null;
        F\WatchState::$stopAt = '';
        F\WatchState::$freeWithAds = false;
    }

    protected function tearDown(): void
    {
        [$_GET, $_REQUEST, $_SERVER] = $this->superglobals;
        foreach (['global', '_SESSION', '_getVideos_id'] as $key) {
            if (array_key_exists($key, $this->savedGlobals)) {
                $GLOBALS[$key] = $this->savedGlobals[$key];
            } else {
                unset($GLOBALS[$key]);
            }
        }
    }

    private function login($users_id, $admin = false, $groups = [], $moderator = false)
    {
        F\WatchState::$userId = $users_id;
        F\WatchState::$admin = $admin;
        F\WatchState::$groups = $groups;
        F\WatchState::$moderator = $moderator;
    }

    private function assertNotShown($queryString, $message = 'forbidden We could not load the video', $throughPlayback = false)
    {
        try {
            $shown = F\openWatchPage($queryString, $throughPlayback);
        } catch (F\PageStopped $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            return;
        }
        $this->fail("?{$queryString} must not show a video, it shows {$shown}");
    }

    /** Every address form of one video in .htaccess, with {id} and {title}. */
    public static function addressProvider()
    {
        return [
            '/video/{id}' => ['video/{id}', 'videos_id'], '/video/{id}/' => ['video/{id}/', 'videos_id'],
            '/video/{id}/{title}' => ['video/{id}/{title}', 'v'], '/video/{id}/{title}/page' => ['video/{id}/{title}/page/2', 'v'],
            '/v/{hash}' => ['v/.h{id}', 'v'], '/video/{hash}/{title}' => ['video/.h{id}/{title}/', 'v'], '/v/{id}/page' => ['v/{id}/page/2', 'v'],
            '/channel/video' => ['channel/someone/video/{id}/{title}', 'videos_id'], '/channel/audio' => ['channel/someone/audio/{id}/{title}', 'videos_id'],
            '/channel/article' => ['channel/someone/article/{id}/{title}', 'videos_id'],
            '/channel/video/hash' => ['channel/someone/video/.h{id}', 'videos_id'],
            '/channel/audio/hash' => ['channel/someone/audio/.h{id}', 'videos_id'],
            '/channel/article/hash' => ['channel/someone/article/.h{id}', 'videos_id'],
            '/article/{id}' => ['article/{id}', 'v'], '/article/{id}/{title}' => ['article/{id}/{title}', 'v'],
            '/article/{hash}' => ['article/.h{id}', 'v'], '/article/{id}/{title}/page' => ['article/{id}/{title}/page/2', 'v'],
            '/audio/{id}' => ['audio/{id}', 'v'], '/audio/{id}/{title}' => ['audio/{id}/{title}', 'v'],
            '/audio/{hash}' => ['audio/.h{id}', 'v'], '/audio/{id}/{title}/page' => ['audio/{id}/{title}/page/2', 'v'],
        ];
    }

    /** @dataProvider addressProvider */
    public function testARequestedVideoIsShownOrRefusedButNeverReplaced($address, $parameter)
    {
        $query = function ($id) use ($address) {
            return F\rewrite(str_replace(['{id}', '{title}'], [$id, "title-{$id}"], $address));
        };
        $this->assertStringContainsString("{$parameter}=", $query(self::PUBLIC_VIDEO));
        $this->assertSame(self::PUBLIC_VIDEO, F\openWatchPage($query(self::PUBLIC_VIDEO)));
        $this->assertSame(self::UNLISTED, F\openWatchPage($query(self::UNLISTED)), 'An unlisted video opens by its own link');
        foreach ([self::UNPUBLISHED, self::INACTIVE, self::SCHEDULED, self::GROUP_VIDEO, self::MISSING] as $hidden) {
            F\WatchState::$hookVideosIds = [];
            $this->assertNotShown($query($hidden));
            $this->assertSame([$hidden], F\WatchState::$hookVideosIds, 'The plugins still decide about the requested video (buy page, private page)');
        }
        $this->login(self::OTHER_USER, false, [9]);
        $this->assertSame(self::GROUP_VIDEO, F\openWatchPage($query(self::GROUP_VIDEO)));
    }

    public function testQueryStringAddressesAreStrictToo()
    {
        foreach (['v', 'videos_id'] as $parameter) {
            $this->assertSame(self::PUBLIC_VIDEO, F\openWatchPage("{$parameter}=" . self::PUBLIC_VIDEO));
            // Not a video: id 0, a hash that does not decode, text.
            foreach ([self::MISSING, '0', '.broken', 'text'] as $value) {
                $this->assertNotShown("{$parameter}={$value}");
            }
        }
    }

    public function testCleanTitleAddresses()
    {
        $this->assertSame(self::PUBLIC_VIDEO, F\openWatchPage(F\rewrite('video/title-2')));
        $this->assertSame(self::PUBLIC_VIDEO, F\openWatchPage(F\rewrite('video/title-2/page/2')));
        $this->assertSame(self::PUBLIC_VIDEO, F\openWatchPage(F\rewrite('video/title-2/another-slug')));
        $this->assertSame(self::UNLISTED, F\openWatchPage(F\rewrite('cat/some/video/title-8')));
        $this->assertNotShown(F\rewrite('video/no-such-title'));
        // The title lookup finds the row, so the page goes on to its own "video not found" with nothing to play.
        $this->assertSame(0, F\openWatchPage(F\rewrite('video/title-3')));
        $this->login(self::OWNER);
        $this->assertSame(self::UNPUBLISHED, F\openWatchPage(F\rewrite('video/title-3'), true));
    }

    public function testMovedVideoStillOpensByItsOldCategoryLinkUnlessCategoryIsEnforced()
    {
        $query = F\rewrite('cat/previous/video/title-2/page/2');
        $this->assertSame(self::PUBLIC_VIDEO, F\openWatchPage($query));
        $this->assertSame('previous', $_REQUEST['catName']);
        F\WatchState::$playbackRefused = [self::PUBLIC_VIDEO];
        $this->assertNotShown($query, 'unlock page 2');
        F\WatchState::$playbackRefused = [];
        F\WatchState::$forceCategory = true;
        $this->assertNotShown($query);
    }

    public function testTitleLookupDoesNotKeepThePreviousPagesMediaType()
    {
        $_SESSION['type'] = 'audio';
        $this->assertSame(self::PUBLIC_VIDEO, F\openWatchPage(F\rewrite('video/title-2')));
    }

    public function testPlaylistRewritesKeepTheSelectedItemAndItsStatusCheck()
    {
        foreach (['playlist/1', 'playlist/1/2', 'program/1', 'program/1/2/name', 'favorite', 'watch-later'] as $path) {
            $query = F\rewrite($path);
            F\WatchState::$playlistVideo = self::UNLISTED;
            $this->assertSame(self::UNLISTED, F\openWatchPage($query));
            F\WatchState::$playlistVideo = self::UNPUBLISHED;
            $this->assertNotShown($query, 'not found');
        }
    }

    public function testEmptyVideoParametersAreNotRequestsForVideoZero()
    {
        foreach (['videos_id=', 'videoName=', 'v=&videos_id=&videoName=&catName=some'] as $query) {
            $this->assertSame(self::SUGGESTED, F\openWatchPage($query));
        }
    }

    public function testSearchDoesNotAutoplayASearchableUnlistedVideo()
    {
        F\WatchState::$rows[self::SUGGESTED]['isSuggested'] = false;
        F\WatchState::$rows[self::UNLISTED]['status'] = F\Video::STATUS_UNLISTED_BUT_SEARCHABLE;
        foreach (['search=title', 'q=title', 'searchPhrase=title'] as $query) {
            $this->assertSame(self::PUBLIC_VIDEO, F\openWatchPage($query));
            $this->assertSame(self::UNLISTED, F\openWatchPage('videos_id=8&' . $query));
        }
        foreach ([F\Video::STATUS_ACTIVE, F\Video::STATUS_ACTIVE_AND_ENCODING, F\Video::STATUS_FANS_ONLY] as $listed) {
            F\WatchState::$rows = array_intersect_key(F\WatchState::$rows, [self::UNLISTED => 1, self::PUBLIC_VIDEO => 1]);
            F\WatchState::$rows[self::PUBLIC_VIDEO]['status'] = $listed;
            $this->assertSame(self::PUBLIC_VIDEO, F\openWatchPage('search=title'), "Listed status {$listed}");
        }
        F\WatchState::$rows = [self::UNLISTED => F\WatchState::$rows[self::UNLISTED]];
        $this->assertNotShown('search=title');
        F\WatchState::$pluginResolvesVideo = true;
        $this->assertNotShown('search=title');
    }

    public function testHomeWithoutARequestedVideoNeverPicksAnUnlistedOne()
    {
        foreach (['', 'v=', 'catName=some'] as $home) {
            $this->assertSame(self::SUGGESTED, F\openWatchPage($home));
        }
        F\WatchState::$rows[self::SUGGESTED]['isSuggested'] = false;
        $this->assertSame(self::PUBLIC_VIDEO, F\openWatchPage(''));

        F\WatchState::$rows = array_intersect_key(F\WatchState::$rows, [self::UNLISTED => 1, self::GROUP_VIDEO => 1]);
        $this->assertNotShown('');
        F\WatchState::$pluginResolvesVideo = true;
        $this->assertNotShown('');
        F\WatchState::$rows[self::UNLISTED]['status'] = 's';
        $this->assertNotShown('');
        unset(F\WatchState::$rows[self::UNLISTED]);
        $this->assertSame(self::GROUP_VIDEO, F\openWatchPage(''), 'The plugin pick is kept when it is not unlisted');
    }

    public function testHomeWithAnUnrelatedParameterIsNotARequestForAVideo()
    {
        // getVideoIDFromURL() also reads an id from any parameter whose name ends in "v".
        $this->login(self::OWNER);
        foreach ([self::MISSING, self::GROUP_VIDEO, self::UNPUBLISHED, self::UNLISTED, self::PUBLIC_VIDEO] as $id) {
            foreach (["tv={$id}", "catName=some&srv={$id}"] as $home) {
                $this->assertSame(self::SUGGESTED, F\openWatchPage($home), $home);
            }
        }
        F\WatchState::$rows = array_intersect_key(F\WatchState::$rows, [self::GROUP_VIDEO => 1]);
        $this->assertNotShown('tv=' . self::MISSING);
        F\WatchState::$pluginResolvesVideo = true;
        $this->assertSame(self::GROUP_VIDEO, F\openWatchPage('tv=' . self::MISSING), 'The plugin picks for the home, not for the unrelated number');
    }

    public function testAnUnrelatedHomeParameterDoesNotTriggerAnotherVideosPlaybackChecks()
    {
        F\WatchState::$playbackRefused = [self::GROUP_VIDEO];
        $this->assertSame(self::SUGGESTED, F\openWatchPage('tv=' . self::GROUP_VIDEO, true));
        $this->assertNotSame(self::GROUP_VIDEO, F\getVideos_id());
        $this->assertContains(self::SUGGESTED, F\WatchState::$hookVideosIds);
        $this->assertNotContains(self::GROUP_VIDEO, F\WatchState::$hookVideosIds);
        $this->assertNotShown(F\rewrite('video/5'), 'unlock page 5');
    }

    public function testAPluginCanResolveOnlyTheRequestedVideo()
    {
        F\WatchState::$pluginResolvesVideo = true;
        foreach (['v', 'videos_id'] as $parameter) {
            $this->assertSame(self::GROUP_VIDEO, F\openWatchPage("{$parameter}=" . self::GROUP_VIDEO));
            $this->assertNotShown("{$parameter}=" . self::UNPUBLISHED);
            $this->assertNotShown("{$parameter}=0");
        }
        F\WatchState::$hookVideosIds = [];
        $this->assertSame(self::GROUP_VIDEO, F\openWatchPage(F\rewrite('video/5'), true));
        $this->assertSame([self::GROUP_VIDEO], F\WatchState::$hookVideosIds);
        $this->assertArrayNotHasKey('v', $_GET, 'The helper parameter does not leak into the page');
        F\WatchState::$pluginVideoId = self::PUBLIC_VIDEO;
        $this->assertNotShown(F\rewrite('video/5'));
        $this->assertNotShown(F\rewrite('video/no-such-title'));
        $this->assertNotShown('v=' . self::GROUP_VIDEO);
    }

    public function testHomeRejectsAStalePluginPickWhenTheVideoIsNowUnlisted()
    {
        F\WatchState::$rows = [self::UNLISTED => F\WatchState::$rows[self::UNLISTED]];
        F\WatchState::$pluginVideoId = self::UNLISTED;
        F\WatchState::$pluginStatus = F\Video::STATUS_ACTIVE;
        foreach ([F\Video::STATUS_UNLISTED, F\Video::STATUS_UNLISTED_BUT_SEARCHABLE] as $status) {
            F\WatchState::$rows[self::UNLISTED]['status'] = $status;
            $this->assertNotShown('');
            $this->assertSame(self::UNLISTED, F\openWatchPage('videos_id=' . self::UNLISTED));
        }
    }

    public function testTemporaryPluginParameterIsRestoredEvenWhenTheHookThrows()
    {
        F\WatchState::$pluginThrows = true;
        $this->assertNotShown(F\rewrite('video/5'), 'plugin threw for 5');
        $this->assertArrayNotHasKey('v', $_GET);
        $this->assertNotShown('videos_id=5&v=', 'plugin threw for 5');
        $this->assertSame('', $_GET['v']);
        F\WatchState::$pluginThrows = false;
        F\WatchState::$pluginResolvesVideo = true;
        $this->assertSame(self::GROUP_VIDEO, F\openWatchPage('videos_id=5&v='));
        $this->assertSame('', $_GET['v']);
    }

    /**
     * The lookup only. User::canWatchVideoWithAds() still refuses an inactive video to its owner afterwards (administrators only).
     *
     * @dataProvider addressProvider
     */
    public function testOwnerAndAdminGetTheirVideoFromTheLookupWhateverItsStatus($address)
    {
        foreach ([[self::OWNER, false], [1, true]] as [$users_id, $admin]) {
            $this->login($users_id, $admin);
            foreach ([self::UNPUBLISHED, self::INACTIVE, self::SCHEDULED] as $id) {
                $this->assertSame($id, F\openWatchPage(F\rewrite(str_replace(['{id}', '{title}'], [$id, "title-{$id}"], $address))));
            }
        }
    }

    public function testCheckingForRecoveredFilesNeverPublishesTheEditorsVideo()
    {
        $id = self::PUBLIC_VIDEO;
        foreach ([[self::OWNER, false], [1, true]] as [$user, $admin]) {
            $this->login($user, $admin);
            foreach ([true, false] as $missing) {
                F\WatchState::$rows[$id]['status'] = F\Video::STATUS_BROKEN_MISSING_FILES;
                F\WatchState::$filesMissing = $missing;
                $this->assertSame($id, F\openWatchPage('v=' . $id, true));
                $this->assertSame(F\Video::STATUS_BROKEN_MISSING_FILES, F\WatchState::$rows[$id]['status']);
            }
            foreach ([F\Video::STATUS_UNLISTED, F\Video::STATUS_UNLISTED_BUT_SEARCHABLE, F\Video::STATUS_UNPUBLISHED] as $status) {
                F\WatchState::$rows[$id]['status'] = $status;
                $this->assertSame($id, F\openWatchPage(F\rewrite("video/{$id}"), true));
                $this->assertSame($status, F\WatchState::$rows[$id]['status']);
            }
        }
    }

    public function testFileRecoveryDoesNotOverwriteAStatusChangedAfterLookup()
    {
        $this->login(self::OWNER);
        $id = self::UNLISTED;
        F\WatchState::$rows[$id]['status'] = F\Video::STATUS_BROKEN_MISSING_FILES;
        F\WatchState::$statusDuringPlayback = F\Video::STATUS_UNLISTED;
        $this->assertSame($id, F\openWatchPage(F\rewrite("video/{$id}"), true));
        $this->assertSame(F\Video::STATUS_UNLISTED, F\WatchState::$rows[$id]['status']);
    }

    public function testFileRecoveryCannotPublishFromTheNotFoundPath()
    {
        $this->login(self::OWNER);
        $id = self::GROUP_VIDEO;
        F\WatchState::$rows[$id]['status'] = F\Video::STATUS_BROKEN_MISSING_FILES;
        // The title exists, but the group filter prevents loading the row for playback.
        $this->assertNotShown("v={$id}&videoName=title-{$id}", 'not found Please try again', true);
        $this->assertSame(F\Video::STATUS_BROKEN_MISSING_FILES, F\WatchState::$rows[$id]['status']);
    }

    public function testBrokenVideoRecoveryWaitsForPlaybackChecks()
    {
        $this->login(self::OWNER);
        $id = self::PUBLIC_VIDEO;
        F\WatchState::$rows[$id]['status'] = F\Video::STATUS_BROKEN_MISSING_FILES;
        foreach (['age' => 'age check 2', 'password' => 'password prompt 2', 'private' => 'forbidden This video is private'] as $gate => $message) {
            F\WatchState::$stopAt = $gate;
            $this->assertNotShown(F\rewrite("video/{$id}"), $message, true);
            $this->assertSame([], F\WatchState::$checkedFiles, $gate);
            $this->assertSame(F\Video::STATUS_BROKEN_MISSING_FILES, F\WatchState::$rows[$id]['status'], $gate);
        }
        F\WatchState::$stopAt = '';
        $this->assertSame($id, F\openWatchPage(F\rewrite("video/{$id}"), true));
        $this->assertSame(["file-{$id}"], F\WatchState::$checkedFiles);
        $this->assertSame(F\Video::STATUS_BROKEN_MISSING_FILES, F\WatchState::$rows[$id]['status']);
    }

    public function testOnlyEditorsOpenAVideoHiddenByItsStatus()
    {
        foreach ([[0, false], [self::OTHER_USER, false], [self::OTHER_USER, true]] as [$users_id, $moderator]) {
            $this->login($users_id, false, [], $moderator);
            foreach (['v', 'videos_id'] as $parameter) {
                $this->assertNotShown("{$parameter}=" . self::UNPUBLISHED);
                $this->assertNotShown("{$parameter}=" . self::INACTIVE);
            }
        }
        // The home never offers the owner's hidden videos, and an owner's wrong id is still an error.
        $this->login(self::OWNER);
        F\WatchState::$rows = [self::UNPUBLISHED => F\WatchState::$rows[self::UNPUBLISHED]];
        $this->assertNotShown('');
        $this->assertNotShown('videos_id=' . self::MISSING);
    }

    public function testOwnerOpensAHiddenPaidOnlyVideoInFreeWithAdsMode()
    {
        F\WatchState::$freeWithAds = true;
        F\WatchState::$rows[self::UNPUBLISHED]['only_for_paid'] = 1;
        foreach (['v', 'videos_id'] as $parameter) {
            $query = "{$parameter}=" . self::UNPUBLISHED;
            foreach ([0, self::OTHER_USER] as $users_id) {
                $this->login($users_id);
                $this->assertNotShown($query);
            }
            $this->login(self::OWNER);
            $this->assertSame(self::UNPUBLISHED, F\openWatchPage($query, true));
            F\WatchState::$stopAt = 'private';
            $this->assertNotShown($query, 'forbidden This video is private', true);
            F\WatchState::$stopAt = '';
        }
    }

    public function testEditorKeepsTheTitlePurchaseWhenTheVideoIsUnpublished()
    {
        $id = self::GROUP_VIDEO;
        $query = F\rewrite("video/{$id}");
        F\WatchState::$restrictedTitle = $id;
        F\WatchState::$purchasedTitle = $id;
        F\WatchState::$pluginResolvesVideo = true;
        $this->login(self::OWNER);
        $this->assertSame($id, F\openWatchPage($query, true));

        F\WatchState::$rows[$id]['status'] = F\Video::STATUS_UNPUBLISHED;
        $this->login(self::OTHER_USER);
        $this->assertNotShown($query); // A purchase alone does not make the buyer an editor.
        $this->login(self::OWNER);
        F\WatchState::$purchasedTitle = self::PUBLIC_VIDEO;
        $this->assertNotShown($query); // A purchase of another title does not lift the catalog group filter.
        F\WatchState::$purchasedTitle = $id;
        $this->assertSame($id, F\openWatchPage($query, true));
        F\WatchState::$stopAt = 'private';
        $this->assertNotShown($query, 'forbidden This video is private', true);
    }

    public function testTheOtherPlaybackChecksStillApplyToTheOwner()
    {
        $this->login(self::OWNER);
        $this->assertNotShown('v=' . self::UNPUBLISHED_GROUP_VIDEO);
        $this->login(self::OWNER, false, [9]);
        $this->assertSame(self::UNPUBLISHED_GROUP_VIDEO, F\openWatchPage('v=' . self::UNPUBLISHED_GROUP_VIDEO));
        F\WatchState::$playbackRefused = [self::UNPUBLISHED];
        $this->assertNotShown('v=' . self::UNPUBLISHED, 'unlock page 3');

        // Age, plugin (password, purchase) and private-video checks come after the lookup, for whichever video it found.
        $page = F\source('view/modeYoutube.php');
        $position = strpos($page, "Video::getVideo(\$videos_id, '', \$ignoreGroupForRestrictedTitle || Video::allowFreePlayWithAdsIsEnabled(), false, false, true)");
        $this->assertNotFalse($position);
        foreach (['AgeVerification::requireForVideo($videos_id);', "\nAVideoPlugin::getModeYouTube(\$videos_id);", "if (!User::canWatchVideoWithAds(\$video['id'])) {", 'modeYoutubeBundle.php'] as $check) {
            $next = strpos($page, $check, $position);
            $this->assertNotFalse($next, $check);
            $position = $next;
        }
    }
}
