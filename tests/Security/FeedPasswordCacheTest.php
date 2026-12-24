<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

class FeedPasswordCacheTest extends TestCase
{
    private $site;

    protected function setUp(): void
    {
        $this->site = sys_get_temp_dir() . '/avideo-feed-cache-' . bin2hex(random_bytes(8));
        foreach (['feed', 'videos', 'objects', 'cache', 'plugin/PlayLists'] as $directory) {
            mkdir($this->site . '/' . $directory, 0700, true);
        }
        foreach (glob(APP_ROOT . '/feed/*.php') as $file) {
            copy($file, $this->site . '/feed/' . basename($file));
        }
        copy(APP_ROOT . '/objects/feedDescriptionHTML.php', $this->site . '/objects/feedDescriptionHTML.php');
        // Exercise the production recursive conversion and password-presence normalization.
        $functions = file_get_contents(APP_ROOT . '/objects/functions.php');
        $helpers = '';
        foreach (['object_to_array', 'cleanUpRowFromDatabase', 'getVideoListVisibilityCacheKey', 'getRequestUniqueString',
            'getValueOrBlank', 'isForKidsSet'] as $name) {
            preg_match('/^function ' . $name . '\([^\n]+\n\{.*?^\}/ms', $functions, $match);
            $this->assertNotEmpty($match, $name);
            $helpers .= $match[0] . "\n";
        }
        file_put_contents($this->site . '/objects/helpers.php', "<?php\n" . $helpers);
        // Use the production group and feed filters, including the playlist bootstrap.
        $video = str_replace("\r\n", "\n", file_get_contents(APP_ROOT . '/objects/video.php'));
        $methods = '';
        foreach (['getUserGroupsCanSeeSQL', 'getFeedFilterCacheKey', 'getBlockedUsersIdsArray', 'getVideoQueryFilter'] as $name) {
            preg_match('/^( *)(?:public|private) static function ' . $name . '\([^\n]+\n\1\{.*?^\1\}/ms', $video, $match);
            $this->assertNotEmpty($match, $name);
            $methods .= $match[0] . "\n";
        }
        file_put_contents($this->site . '/objects/videoGroups.php', "<?php\nclass VideoGroups {\n"
            . "static function allowFreePlayWithAdsIsEnabled() { return false; }\n" . $methods . "}\n");
        file_put_contents($this->site . '/objects/userGroups.php', <<<'PHP'
<?php
class UserGroups {
    static function getUserGroups($users_id) {
        return array_map(function ($id) { return ['id' => $id]; }, $GLOBALS['feedViewerGroups']);
    }
}
PHP
        );
        file_put_contents($this->site . '/videos/configuration.php', <<<'PHP'
<?php
require_once dirname(__DIR__) . '/objects/helpers.php';
require_once $GLOBALS['feedAutoload'];
$global['systemRootPath'] = dirname(__DIR__) . '/';
$global['webSiteRootURL'] = 'https://example.invalid/';
$global['VizioSourceID'] = 'test';
$global['VizioAppID'] = 'test';
function getRowCount() { return 10; }
function isHTMLEmpty($value) { return empty($value); }
function getURL($value) { return 'https://example.invalid/' . $value; }
function getCacheDir() { return $GLOBALS['global']['systemRootPath'] . 'cache/'; }
function forbiddenPage($message) { echo $message; exit; }
function _error_log($message) {}
function _ob_start() { ob_start(); }
function _ob_end_clean() { ob_end_clean(); }
function _json_encode($value) { return json_encode($value); }
function br2nl($value) { return $value; }
function UTF8encode($value) { return $value; }
function _substr($value, $start, $length) { return substr($value, $start, $length); }
function durationToSeconds($value) { return 60; }
function getResolutionTextRoku($value) { return 'HD'; }
function recreateCache() { return false; }
function mime_content_type_per_filename($value) { return 'video/mp4'; }
function addQueryStringParameter($url, $key, $value) { return $url . '?' . $key . '=' . $value; }
function getVideosURL($filename, $recreate = false) {
    if ($GLOBALS['feedScenario'] === 'cached') { throw new Exception('Expected cached output'); }
    return [['type' => 'video', 'url' => 'https://example.invalid/' . $filename . '.mp4',
        'path' => $GLOBALS['global']['systemRootPath'] . 'videos/media.mp4']];
}
class AVideoConf {
    function getWebSiteTitle() { return 'Site'; }
    function getContactEmail() { return 'contact@example.invalid'; }
}
$config = new AVideoConf();
class AVideoPlugin {
    static function getDataObject($name) { return (object) ['disableFeeds' => false]; }
    static function getDataObjectIfEnabled($name) { return $name === 'ReportVideo' ? new stdClass() : false; }
    static function isEnabledByName($name) { return false; }
}
class ReportVideo {
    static function getAllReportedUsersIdFromUser($id) { return $GLOBALS['feedScenario'] === 'blocked' ? [42] : []; }
}
function isToHidePrivateVideos() { return false; }
class User {
    static function isAdmin() { return false; }
    static function getChannelOwner($name) { return ['id' => 41]; }
    static function getNameIdentificationById($id) { return 'Example Channel'; }
    static function getDescriptionById($id, $html) { return ''; }
    static function getChannelLink($id) { return 'https://example.invalid/channel/example'; }
    static function getPhoto($id) { return 'https://example.invalid/logo.png'; }
    static function getId() { return $GLOBALS['feedViewer']; }
    static function isLogged() { return self::getId() > 0; }
}
class Permissions {
    static function canAdminVideos() { return $GLOBALS['feedScenario'] === 'videosAdmin'; }
    static function canModerateVideos() { return self::canAdminVideos() || $GLOBALS['feedScenario'] === 'moderator'; }
}
class AgeVerification {
    static function isEnabled() { return $GLOBALS['feedAgeVerification']; }
    static function getCacheKeySuffix() {
        return self::isEnabled() ? ($GLOBALS['feedScenario'] === 'unverified' ? '_avrequired' : '_avverified') : '';
    }
}
class PlaybackAccess {
    static function isRestricted($id) { return $id === 99 || ($id === 23 && $GLOBALS['feedScenario'] === 'restricted'); }
}
class ImagesPlaceHolders {
    static function isDefaultImage($path) { return true; }
}
class ObjectYPT {
    // Like the production cache path: one directory for every logged-in user and one for anonymous callers.
    static function file($key) { return getCacheDir() . (User::isLogged() ? 'user_' : 'notlogged_') . md5($key); }
    static function getCache($key, $ttl) {
        $file = self::file($key);
        return file_exists($file) ? json_decode(file_get_contents($file)) : null;
    }
    static function setCache($key, $value) {
        file_put_contents(self::file($key), json_encode($value));
    }
}
PHP
        );
        file_put_contents($this->site . '/objects/video.php', <<<'PHP'
<?php
require_once __DIR__ . '/videoGroups.php';
class Video extends VideoGroups {
    static $videoTypeVideo = 'video';
    static $videoTypeAudio = 'audio';
    function __construct(...$args) {}
    function getFilename() { return 'image'; }
    static function getAllVideos(...$args) {
        if (in_array($GLOBALS['feedScenario'], ['rows', 'missingFlag'], true)) { throw new Exception('Expected cached rows'); }
        file_put_contents(getCacheDir() . 'queries', User::getId() . "\n", FILE_APPEND);
        // Video 31 is restricted to user group 7 and video 32 is an unlisted video of user 5.
        $members = $args[3] ?? [];
        $blocked = User::isLogged() ? ReportVideo::getAllReportedUsersIdFromUser(User::getId()) : [];
        if (!empty($_GET['playlist_id'])) {
            $members = PlayList::getVideosIdFromPlaylist($_GET['playlist_id']);
        }
        return array_values(array_filter(self::rows(), function ($row) use ($args, $members, $blocked) {
            return (empty($args[1]) || $args[1] === $row['users_id'])
                && (empty($_REQUEST['catName']) || $_REQUEST['catName'] === $row['category'])
                && (!$members || in_array($row['id'], $members, true))
                && ($row['id'] !== 31 || Permissions::canModerateVideos() || in_array(7, $GLOBALS['feedViewerGroups'], true))
                && ($row['id'] !== 32 || Permissions::canAdminVideos() || User::getId() === 5)
                && (empty($_SESSION['type']) || $_SESSION['type'] === $row['type'])
                && !in_array($row['users_id'], $blocked, true);
        }));
    }
    static function rows() {
        $rows = [];
        $names = [22 => 'protected', 21 => 'public', 99 => 'group', 23 => 'second'];
        if (in_array($GLOBALS['feedScenario'], ['viewer', 'videosAdmin', 'moderator', 'audio', 'blocked', 'unverified'], true)) {
            $names += [31 => 'membersonly', 32 => 'ownunlisted', 33 => 'outsideprogram'];
        }
        foreach ($names as $id => $name) {
            $row = ['id' => $id, 'title' => $name, 'filename' => $name, 'description' => $name,
                'users_id' => $id === 23 ? 42 : ($id === 32 ? 5 : 41), 'type' => $id === 23 ? 'video' : 'audio',
                'video_password' => ($id === 22 || ($id === 23 && $GLOBALS['feedScenario'] === 'passwordAdded')) ? 'test-password' : '', 'duration' => '00:01:00',
                'created' => '2026-01-01 00:00:00', 'category' => $id === 23 ? 'news' : 'documentary', 'categories_id' => $id === 23 ? 2 : 1,
                'rrating' => '', 'clean_title' => $name, 'filesize' => 2000];
            $rows[] = cleanUpRowFromDatabase($row);
        }
        return $rows;
    }
    static function getVideoLight($id, $refreshCache = false) {
        if (!$refreshCache) { throw new Exception('Password lookup must bypass cache'); }
        foreach (self::rows() as $row) {
            if ($row['id'] === $id) { return $row; }
        }
        return false;
    }
    static function getSourceFileURL($filename, ...$args) {
        if ($GLOBALS['feedScenario'] === 'cached') { throw new Exception('Expected cached output'); }
        if ($filename === 'protected' || $filename === 'group') { throw new Exception('Restricted source reached'); }
        return 'https://example.invalid/' . $filename . '.mp4';
    }
    static function getResolutionFromFilename($filename) { return 720; }
    static function getVideoTypeText($filename) { return 'MP4'; }
    static function getRokuImage($id) { return 'https://example.invalid/poster.jpg'; }
    static function getPoster($id) {
        return self::getRokuImage($id) . ($id === 21 && AgeVerification::getCacheKeySuffix() === '_avrequired' ? '?ageGate=1' : '');
    }
    static function getImageFromID($id) { return (object) ['posterPortraitPath' => '/poster.jpg']; }
    static function getSourceFile(...$args) { return ['path' => '/poster.jpg']; }
    static function getVideoFromFileName($filename) { return ['filesize' => 2000]; }
    static function getLink($id, ...$args) { return 'https://example.invalid/video/' . $id; }
    static function getLinkToVideo($id, ...$args) { return self::getLink($id); }
    static function htmlDescription($value) { return $value; }
}
PHP
        );
        file_put_contents($this->site . '/objects/playlist.php', <<<'PHP'
<?php
class PlayList {
    function __construct($id) {}
    function getName() { return 'Program'; }
    static function getVideosIdFromPlaylist($id) { return $id === 123 ? [22, 21, 99, 23, 31, 32] : [21]; }
    static function sortVideos($rows, $ids) { return $rows; }
    static function canSee($id, $user) { return true; }
}
PHP
        );
        file_put_contents($this->site . '/plugin/PlayLists/PlayLists.php', <<<'PHP'
<?php
require_once $global['systemRootPath'] . 'objects/playlist.php';
class PlayLists {
    static function getNameOrSerieTitle($id) { return 'Program'; }
    static function getLink($id) { return 'https://example.invalid/program/' . $id; }
    static function getDescriptionIfIsSerie($id) { return 'Program description'; }
}
PHP
        );
        file_put_contents($this->site . '/videos/media.mp4', str_repeat('x', 2000));
        file_put_contents($this->site . '/run.php', <<<'PHP'
<?php
$GLOBALS['feedAutoload'] = $argv[1];
$GLOBALS['feedScenario'] = $argv[2];
$GLOBALS['feedViewer'] = (int) $argv[5];
$GLOBALS['feedViewerGroups'] = json_decode($argv[6]);
$GLOBALS['feedAgeVerification'] = (bool) $argv[7];
$_SESSION = $argv[2] === 'audio' ? ['type' => 'audio'] : [];
$_GET = $_POST = $_REQUEST = [];
if ($argv[3]) { $_REQUEST[$argv[3]] = 1; }
if ($argv[4]) { $_REQUEST['program_id'] = 123; }
if ($argv[2] === 'channel') { $_REQUEST['channelName'] = 'example'; }
if ($argv[2] === 'category') { $_REQUEST['catName'] = 'documentary'; }
if ($argv[2] === 'playlist') { $_REQUEST['playlist_id'] = 456; }
$_GET = $_REQUEST;
$_REQUEST['rowCount'] = 10;
$_SERVER['REQUEST_URI'] = '/feed/index.php';
require 'videos/configuration.php';
require 'objects/video.php';
$suffix = json_encode($_REQUEST);
if ($argv[2] === 'legacy') {
    foreach (['feedCacheRSSv2', 'feedCacheMRSS', 'feedCache_ROKU', 'feedCache_ROKU_SearchFeed', 'feedCache_VIZIO_ConfigurationFeed'] as $prefix) {
        ObjectYPT::setCache($prefix . $suffix, 'protected-old-output.mp4');
    }
} elseif ($argv[2] === 'movies') {
    ObjectYPT::setCache('feedCache_ROKU_movies' . $suffix, [(object) ['id' => 'video_22', 'url' => 'protected-old-movie.mp4']]);
} elseif (in_array($argv[2], ['rows', 'missingFlag'], true)) {
    $cachedRows = Video::rows();
    if ($argv[2] === 'missingFlag') {
        foreach ($cachedRows as &$cachedRow) { unset($cachedRow['video_password']); }
        unset($cachedRow);
    }
    ObjectYPT::setCache('feedCache' . md5($suffix) . '_' . getVideoListVisibilityCacheKey() . '_' . Video::getFeedFilterCacheKey(), $cachedRows);
}
chdir('feed');
require 'index.php';
PHP
        );
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->site, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->site);
    }

    private function render($scenario, $format, $program, $viewer = 0, $groups = [], $ageVerification = false)
    {
        $process = proc_open([PHP_BINARY, 'run.php', APP_ROOT . '/vendor/autoload.php', $scenario, $format, $program ? '1' : '',
            (string) $viewer, json_encode($groups), $ageVerification ? '1' : ''],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->site);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process), $errors . $output);
        $this->assertSame('', $errors);
        return $output;
    }

    public static function formats()
    {
        foreach (['', 'mrss', 'roku', 'rokuSearch', 'vizio'] as $format) {
            foreach ([false, true] as $program) {
                yield ($format ?: 'rss') . ($program ? '/program' : '/catalog') => [$format, $program];
            }
        }
    }

    private function assertPublicOutput($output)
    {
        $this->assertStringNotContainsString('protected', $output);
        $this->assertStringNotContainsString('video_22', $output);
        $this->assertStringNotContainsString('video_99', $output);
        $this->assertStringContainsString('public', $output);
        $this->assertStringContainsString('second', $output);
    }

    /** @dataProvider formats */
    public function testRealRenderersDiscardLegacyOutputCaches($format, $program)
    {
        $this->assertPublicOutput($this->render('legacy', $format, $program));
    }

    /** @dataProvider formats */
    public function testRealRenderersFilterObjectRowsAndReuseSafeOutput($format, $program)
    {
        $first = $this->render('rows', $format, $program);
        $this->assertPublicOutput($first);
        $second = $this->render('cached', $format, $program);
        $this->assertSame(preg_replace('/<!-- (?:NO )?cache -->/', '', $first), preg_replace('/<!-- (?:NO )?cache -->/', '', $second));
    }

    /** @dataProvider formats */
    public function testOutputCacheTracksFilteredVideoIds($format, $program)
    {
        $this->assertPublicOutput($this->render('rows', $format, $program));
        $output = $this->render('restricted', $format, $program);
        $this->assertStringNotContainsString('second', $output);
        $this->assertStringContainsString('public', $output);
    }

    /** @dataProvider formats */
    public function testCachedRowsUseCurrentPasswordState($format, $program)
    {
        $this->assertPublicOutput($this->render('rows', $format, $program));
        $output = $this->render('passwordAdded', $format, $program);
        $this->assertStringNotContainsString('second', $output);
        $this->assertStringContainsString('public', $output);
        $this->assertPublicOutput($this->render('cached', $format, $program));
    }

    /** @dataProvider formats */
    public function testCachedRowsWithoutPasswordFlagRemainProtected($format, $program)
    {
        $this->assertPublicOutput($this->render('missingFlag', $format, $program));
    }

    private function assertViewerOutput($output, $members, $own, $message)
    {
        $this->assertPublicOutput($output);
        $this->assertSame($members, strpos($output, 'membersonly') !== false, $message . ': group video');
        $this->assertSame($own, strpos($output, 'ownunlisted') !== false, $message . ': own unlisted video');
    }

    /**
     * GHSA-g85h-vrv4-5vfg: the rows depend on the viewer, but all logged-in users share one cache directory.
     * @dataProvider formats
     */
    public function testLoggedInViewersNeverShareRowsOrOutput($format, $program)
    {
        foreach ([false, true] as $ageVerification) {
            // The second round reads the entries cached by the first one.
            foreach (['cold', 'warm'] as $round) {
                $message = $round . ($ageVerification ? '/age' : '');
                $owner = $this->render('viewer', $format, $program, 5, [7], $ageVerification);
                $this->assertSame(!$program, str_contains($owner, 'outsideprogram'), "$message program membership");
                $this->assertViewerOutput($owner, true, true, "$message owner and member");
                $this->assertViewerOutput($this->render('viewer', $format, $program, 6, [], $ageVerification), false, false, "$message other user");
                $this->assertViewerOutput($this->render('viewer', $format, $program, 8, [7], $ageVerification), true, false, "$message member");
                $this->assertViewerOutput($this->render('viewer', $format, $program, 0, [], $ageVerification), false, false, "$message anonymous");
            }
            // The same user after leaving the group.
            $this->assertViewerOutput($this->render('viewer', $format, $program, 5, [], $ageVerification), false, true, 'former member');
        }
        $this->assertSame(str_repeat("5\n6\n8\n0\n5\n", 2), file_get_contents($this->site . '/cache/queries'));
    }

    public function testVideosAdminBecomingModeratorLosesOtherOwnersUnlistedRows()
    {
        $this->assertViewerOutput($this->render('videosAdmin', '', false, 6), true, true, 'videos admin');
        $this->assertViewerOutput($this->render('moderator', '', false, 6), true, false, 'moderator');
    }

    public function testSessionMediaTypeChangesTheAnonymousListing()
    {
        $this->assertPublicOutput($this->render('viewer', '', false));
        $audio = $this->render('audio', '', false);
        $this->assertStringContainsString('public', $audio);
        $this->assertStringNotContainsString('second', $audio);
    }

    public function testBlockedChannelLeavesTheSameViewersListing()
    {
        $this->assertPublicOutput($this->render('viewer', '', false, 6));
        $blocked = $this->render('blocked', '', false, 6);
        $this->assertStringContainsString('public', $blocked);
        $this->assertStringNotContainsString('second', $blocked);
    }

    public function testMrssPosterFollowsAgeStateEvenWithIdenticalVideoIds()
    {
        $verified = $this->render('viewer', 'mrss', false, 6, [], true);
        $unverified = $this->render('unverified', 'mrss', false, 6, [], true);
        $this->assertStringNotContainsString('ageGate=1', $verified);
        $this->assertStringContainsString('ageGate=1', $unverified);
        $this->assertSame($verified, str_replace('?ageGate=1', '', $unverified));
    }

    public function testChannelCategoryAndPlaylistKeepTheirOwnCatalogs()
    {
        foreach (['', 'mrss', 'roku'] as $format) {
            $this->assertPublicOutput($this->render('viewer', $format, false));
            foreach (['channel', 'category', 'playlist'] as $scenario) {
                $output = $this->render($scenario, $format, false);
                $this->assertStringContainsString('public', $output);
                $this->assertStringNotContainsString('second', $output);
                if ($scenario === 'channel') {
                    $this->assertStringContainsString('Example Channel', $output);
                }
            }
        }
    }

    public function testAnonymousReadersShareOneRowsEntry()
    {
        $first = $this->render('viewer', '', false);
        $this->assertSame($first, $this->render('viewer', '', false));
        $this->assertSame("0\n", file_get_contents($this->site . '/cache/queries'), 'The second anonymous request must reuse the cached rows.');
    }

    public function testRokuDiscardsLegacyMovieCache()
    {
        $this->assertPublicOutput($this->render('movies', 'roku', false));
    }
}
