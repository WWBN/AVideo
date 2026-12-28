<?php

namespace Tests\Security\VideoLinkChangeModerationFixtures;

class State
{
    public static $isAdmin = false;
    public static $isModerator = false;
    public static $canBulkEmbed = true;
    public static $moderation = true;
    public static $saveResult = true;
    public static $writeResult = true;
    public static $savingVideo;
    public static $throwInHook;
    public static $newVideos = [];
    public static $updatedVideos = [];
    public static $updateSnapshot;
    public static $postedLink;
    public static $statusEvents = [];
    public static $cacheClears = [];
    public static $videoCacheClears = [];
    // id => [title, type, status, videoLink], the "database"
    public static $rows = [];
    // [status, videoLink] of the row after each write, in order.
    public static $writes = [];

    public static function write($id, array $values)
    {
        self::$rows[$id] = array_merge(self::$rows[$id] ?? [], $values);
        self::$writes[] = [self::$rows[$id]['status'], self::$rows[$id]['videoLink']];
    }
}

class EndpointExit extends \RuntimeException
{
}

class User
{
    public static function canUpload() { return true; }
    public static function isLogged() { return true; }
    public static function isAdmin() { return State::$isAdmin; }
    public static function getId() { return 2; }
}

class Permissions
{
    public static function canModerateVideos() {
        if (State::$throwInHook === __FUNCTION__) {
            throw new \RuntimeException(__FUNCTION__);
        }
        return State::$isModerator || self::canAdminVideos();
    }
    public static function canAdminVideos() { return State::$isAdmin; }
    public static function hasPermission($type, $pluginName) { return State::$canBulkEmbed; }
}

class Users_affiliations
{
    public static function isUserAffiliateOrCompanyToEachOther($users_id1, $users_id2) { return false; }
}

class AVideoPlugin
{
    public static function getDataObject($name)
    {
        if (State::$throwInHook === __FUNCTION__) {
            throw new \RuntimeException(__FUNCTION__);
        }
        return (object) ['enableVideoModeration' => State::$moderation, 'defaultVideoStatus' => (object) ['value' => 'a']];
    }

    public static function getObjectData($name) { return (object) ['onlyAdminCanBulkEmbed' => false]; }
    public static function getObjectDataIfEnabled($name) { return (object) ['useOriginalYoutubeDate' => false]; }
    public static function loadPlugin($name) {}
    public static function loadPluginIfEnabled($name) { return false; }
    public static function beforeSaveVideo($video) {
        State::$savingVideo = $video;
        if (State::$throwInHook === __FUNCTION__) {
            throw new \RuntimeException(__FUNCTION__);
        }
        return ['canProceed' => State::$saveResult, 'msg' => 'Refused by plugin'];
    }
    public static function onNewVideo($videos_id) { State::$newVideos[] = $videos_id; }
    public static function onUpdateVideo($videos_id) {
        State::$updatedVideos[] = $videos_id;
        if (State::$throwInHook === __FUNCTION__) {
            throw new \RuntimeException(__FUNCTION__);
        }
        $video = new Video('', '', $videos_id);
        State::$updateSnapshot = [$video->getStatus(), $video->getVideoLink()];
    }
    public static function afterNewVideo($videos_id) {}
    public static function saveVideosAddNew($post, $videos_id) {
        Scheduler::saveVideosAddNew($post, $videos_id);
    }
    public static function onVideoSetStatus($videos_id, $oldStatus, $newStatus) {
        State::$statusEvents[] = [$videos_id, $oldStatus, $newStatus];
    }
    public static function onVideoSetVideoLink($videos_id, $oldValue, $newValue) {}
}

class Category
{
    public function getName() { return 'News'; }
}

class UserGroups
{
    public static function updateVideoGroups($id, $groups) {}
}

class ObjectYPT
{
    public function save()
    {
        if (!State::$writeResult) {
            return false;
        }
        $id = $this->id ?: count(State::$rows) + 100;
        State::write($id, ['title' => $this->title, 'type' => $this->type, 'status' => $this->status,
            'videoLink' => $this->videoLink, 'epg_link' => $this->epg_link]);
        return $id;
    }
}

class Scheduler_commands
{
    public static function getFromVideosId($videos_id) { return false; }
}

class AVideoLog
{
    public static $WARNING = 1;
    public static $SECURITY = 2;
}

class sqlDAL
{
    public static function writeSql($sql, $formats = '', $values = [])
    {
        State::write($values[1], ['status' => $values[0]]);
        return true;
    }
}

function __($text) { return $text; }
function _error_log($message, $type = 0) {}
function header($value) {}
function allowOrigin($allowAll = false) {}
function forbidIfIsUntrustedRequest($logMsg = '') {}
function getRealIpAddr() { return '127.0.0.1'; }
function TimeLogStart($name) {}
function TimeLogEnd($name, $line) {}
function getElapsedTime() { return 0; }
function safeString($value) { return (string) $value; }
function _substr($value, $start, $length) { return substr($value, $start, $length); }
function durationToSeconds($duration) { return 60; }
function _empty($value) { return empty($value) || $value === 'null' || $value === 'false'; }
function filter_input($type, $name, $filter = FILTER_DEFAULT) {
    if ($type !== INPUT_POST || $name !== 'videoLink') {
        throw new \LogicException('Unexpected input field');
    }
    return State::$postedLink;
}
function isSafari() { return false; }
function url_get_contents($url, ...$options) {
    return json_encode(['title' => 'New embed', 'duration' => '00:01:00', 'description' => '', 'thumbs64' => '']);
}
function _json_decode($value) { return json_decode($value); }
function _file_put_contents($path, $contents) { return strlen($contents); }
class EncoderConfig
{
    public function getEncoderURL() { return 'https://encoder.example.com/'; }
}
function clearCache($firstPageOnly = false) { State::$cacheClears[] = $firstPageOnly; }
function clearFirstPageCache() { return true; }
function ISO8601ToDuration($duration) { return '00:00:10'; }
function endpointExit($output = '') { throw new EndpointExit($output); }

function readSource($file)
{
    return str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/' . $file));
}

function extractBlock($source, $signature, $open = '{', $close = '}')
{
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException($signature . ' not found');
    }
    $depth = 0;
    for ($index = strpos($source, $open, $start); $index < strlen($source); $index++) {
        if ($source[$index] === $open) {
            $depth++;
        } elseif ($source[$index] === $close && --$depth === 0) {
            return substr($source, $start, $index - $start + 1);
        }
    }
    throw new \RuntimeException($signature . ' has no closing ' . $close);
}

// Run Video::save() including validation and hook dispatch. Only the parent write uses in-memory rows.
(static function () {
    $video = readSource('objects/video.php');
    $functions = readSource('objects/functions.php');
    $scheduler = readSource('plugin/Scheduler/Scheduler.php');
    $save = extractBlock($video, 'public function save(');
    $save = preg_replace('/^\s*require_once[^\n]*\n/m', '', $save);
    preg_match_all('/^\s*protected \$\w+;/m', $video, $properties);
    preg_match_all('/^\s*const STATUS_\w+ = \'\w\';/m', $video, $constants);
    preg_match_all('/^\s*public static \$videoType\w+ = [^;]+;/m', $video, $types);
    eval('namespace ' . __NAMESPACE__ . ';
' . extractBlock($functions, 'function getExtension(') . '
' . extractBlock(readSource('objects/functionsSecurity.php'), 'function xss_esc(') . '
' . extractBlock(readSource('objects/functionsBrowser.php'), 'function fixQuotesIfSafari(') . '
' . extractBlock($functions, 'function fixURL(') . '
' . extractBlock($functions, 'function isValidURL(') . '
class Scheduler {
    public static function isActiveFromVideosId($videos_id) { return false; }
    public static function setReleaseDateTime($videos_id, $date, $time) {}
    public static function addVideoToRelease($date, $time, $videos_id) {}
    ' . extractBlock($scheduler, 'public static function saveVideosAddNew(') . '
    ' . extractBlock($scheduler, 'public static function addNewVideoToRelease(') . '
    ' . extractBlock($scheduler, 'public static function releaseVideosNow(') . '
}
class BulkEmbed {
    const PERMISSION_BULK_EMBED = 0;
    ' . str_replace('isCommandLineInterface()', 'false', extractBlock(readSource('plugin/BulkEmbed/BulkEmbed.php'), 'static function canBulkEmbed(')) . '
}
class Video extends ObjectYPT {
    ' . implode("\n", $constants[0]) . '
    ' . implode("\n", $types[0]) . '
    ' . implode("\n", $properties[0]) . '
    private $categoryWasChanged = false;
    private $linkChangeNeedsReview = null;
    public function __construct($title = "", $filename = "", $id = 0, $refreshCache = false) {
        $this->categories_id = 1;
        if (isset(State::$rows[$id])) {
            $this->id = $id;
            $row = $refreshCache ? State::$rows[$id] : ($GLOBALS["readSqlCached"][$id] ?? State::$rows[$id]);
            foreach ($row as $key => $value) {
                $this->$key = $value;
            }
        }
        if (!empty($title)) {
            $this->title = $title;
        }
    }
    // Setters of the other fields.
    public function __call($name, $arguments) {
        if (strpos($name, "set") !== 0 && $name !== "updateViewsCount") {
            throw new \LogicException("Unexpected call: " . $name);
        }
    }
    ' . extractBlock($video, 'public static $typeOptions = [', '[', ']') . ';
    public static function canEdit($videos_id) { return true; }
    public static function getNewVideoFilename() { return ["filename" => "v_test"]; }
    public static function getPathToFile($file) { return $file; }
    public static function getVideoLight($videos_id, $refreshCache = false) { return ["id" => $videos_id] + (State::$rows[$videos_id] ?? ["status" => null]); }
    public static function clearCache($videos_id, $a = false, $b = false, $c = false) {
        State::$videoCacheClears[] = $videos_id;
        return true;
    }
    public function isScheduledForRelease() { return false; }
    public function getId() { return $this->id; }
    public function getTitle() { return $this->title; }
    public function setTitle($title) { $this->title = $title; }
    public function getType() { return $this->type; }
    public function setType($type) { $this->type = $type; }
    public function getStatus() { return $this->status; }
    public function getUsers_id() { return 2; }
    public function getExternalOptions() { return ""; }
    public function userCanManageVideo() { return true; }
    public static function fixCleanTitle($title, $count, $id) { return $title; }
    public static function getCleanDuration($duration) { return "00:01:00"; }
    public static function getVideoTypeFromId($id) {
        $GLOBALS["readSqlCached"][$id] = State::$rows[$id];
        return false;
    }
    ' . $save . '
    ' . extractBlock($video, 'const NOT_REVIEWED_STATUSES = [', '[', ']') . ';
    ' . extractBlock($video, 'public static $statusDesc = [', '[', ']') . ';
    ' . extractBlock($video, 'public function setStatus(') . '
    ' . extractBlock($video, 'public function setAutoStatus(') . '
    ' . extractBlock($video, 'public function saveAfterLinkChange(') . '
    ' . extractBlock($video, 'public function getVideoLink(') . '
    ' . extractBlock($video, 'public function setVideoLink(') . '
    ' . extractBlock($video, 'public function setEpg_link(') . '
}');
})();

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\VideoLinkChangeModerationFixtures\EncoderConfig;
use Tests\Security\VideoLinkChangeModerationFixtures\EndpointExit;
use Tests\Security\VideoLinkChangeModerationFixtures\State;
use Tests\Security\VideoLinkChangeModerationFixtures\Video;
use function Tests\Security\VideoLinkChangeModerationFixtures\extractBlock;
use function Tests\Security\VideoLinkChangeModerationFixtures\readSource;

/**
 * With CustomizeAdvanced enableVideoModeration on, objects/videoAddNew.json.php kept the public status of an approved
 * video when its owner replaced the link, and plugin/BulkEmbed/save.json.php published new videos without review.
 */
class VideoLinkChangeModerationTest extends TestCase
{
    const ID = 10;
    const APPROVED = 'https://videos.example.com/watch?v=1&list=2';
    const OTHER = 'https://videos.example.com/watch?v=9';

    private $originalGlobal;
    private $hadAdvancedCustom;
    private $originalAdvancedCustom;
    private $hadReadSqlCached;
    private $originalReadSqlCached;
    private $originalPost;
    private $originalRequest;
    private $originalServer;

    protected function setUp(): void
    {
        global $global;
        $this->originalGlobal = $global;
        $this->hadAdvancedCustom = array_key_exists('advancedCustom', $GLOBALS);
        $this->originalAdvancedCustom = $GLOBALS['advancedCustom'] ?? null;
        $this->hadReadSqlCached = array_key_exists('readSqlCached', $GLOBALS);
        $this->originalReadSqlCached = $GLOBALS['readSqlCached'] ?? null;
        $this->originalPost = $_POST;
        $this->originalRequest = $_REQUEST;
        $this->originalServer = $_SERVER;
        // Keeps the endpoints from loading videos/configuration.php.
        $global['systemRootPath'] = '/srv/avideo/';
        $global['mysqli'] = (object) ['errno' => 0, 'error' => ''];
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit';
        State::$isAdmin = false;
        State::$isModerator = false;
        State::$canBulkEmbed = true;
        State::$throwInHook = null;
        State::$saveResult = true;
        State::$writeResult = true;
        State::$savingVideo = null;
        State::$newVideos = State::$updatedVideos = [];
        State::$updateSnapshot = null;
        State::$statusEvents = [];
        State::$cacheClears = [];
        State::$videoCacheClears = [];
        $GLOBALS['readSqlCached'] = [];
        $this->setModeration(true);
        $this->storeVideo(Video::STATUS_ACTIVE);
    }

    protected function tearDown(): void
    {
        global $global;
        $global = $this->originalGlobal;
        if ($this->hadAdvancedCustom) {
            $GLOBALS['advancedCustom'] = $this->originalAdvancedCustom;
        } else {
            unset($GLOBALS['advancedCustom']);
        }
        $_POST = $this->originalPost;
        $_REQUEST = $this->originalRequest;
        $_SERVER = $this->originalServer;
        if ($this->hadReadSqlCached) {
            $GLOBALS['readSqlCached'] = $this->originalReadSqlCached;
        } else {
            unset($GLOBALS['readSqlCached']);
        }
        State::$rows = [];
        State::$writes = [];
        State::$savingVideo = null;
    }

    private function setModeration($enabled)
    {
        // Empty, so the code must load the plugin settings by itself.
        $GLOBALS['advancedCustom'] = null;
        State::$moderation = $enabled;
    }

    private function storeVideo($status, $link = self::APPROVED)
    {
        State::$rows = [self::ID => ['title' => 'Approved', 'type' => 'embed', 'status' => $status, 'videoLink' => $link]];
        State::$writes = [];
    }

    private function runEndpoint($code)
    {
        ob_start();
        try {
            (static function ($endpointCode) {
                global $global, $advancedCustom;
                $config = new EncoderConfig();
                $advancedCustomUser = (object) ['userCanNotChangeCategory' => true, 'userCanNotChangeUserGroup' => true, 'userCanChangeVideoOwner' => false];
                $statusThatTheUserCanUpdate = [[Video::STATUS_DRAFT, ''], [Video::STATUS_ACTIVE, ''], [Video::STATUS_INACTIVE, ''], [Video::STATUS_UNLISTED, ''], [Video::STATUS_UNLISTED_BUT_SEARCHABLE, '']];
                eval('namespace Tests\Security\VideoLinkChangeModerationFixtures; use stdClass; use Exception; ' . $endpointCode);
            })(str_replace('die(', 'endpointExit(', $code));
            return json_decode(ob_get_contents(), true, 512, JSON_THROW_ON_ERROR);
        } catch (EndpointExit $exit) {
            $this->fail('The endpoint refused the request: ' . $exit->getMessage());
        } finally {
            ob_end_clean();
        }
    }

    private function videoAddNew(array $post)
    {
        $_POST = $post + ['title' => 'New title', 'next_videos_id' => 0, 'epg_link' => '', 'description' => 'New description', 'categories_id' => 1, 'externalOptions' => '{}'];
        $GLOBALS['readSqlCached'] = [];
        State::$postedLink = $post['videoLink'] ?? null;
        // Run the bootstrap filters on the actual form fields, without loading the site.
        (static function () {
            $security = readSource('objects/security.php');
            $security = substr($security, strpos($security, '$securityFilter ='));
            // Use a local form because variable variables cannot resolve superglobals in function scope.
            $form = $_POST;
            $security = str_replace("['_GET', '_POST', '_REQUEST']", "['form']", $security);
            eval('namespace Tests\Security\VideoLinkChangeModerationFixtures; ' . $security);
            $_POST = $form;
        })();
        $_REQUEST = $_POST + ['views_count' => 0, 'public' => 'false'];
        $code = preg_replace('/^\s*require_once[^\n]*\n/m', '', readSource('objects/videoAddNew.json.php'));
        $code = str_replace(extractBlock($code, 'function getElapsedTime('), '', substr($code, 5));
        return $this->runEndpoint($code);
    }

    private function bulkEmbed()
    {
        State::$rows = [];
        State::$writes = [];
        $_POST = ['itemsToSave' => [
            ['title' => 'First', 'description' => '', 'duration' => 'PT10S', 'thumbs' => '', 'link' => self::APPROVED],
            ['title' => 'Second', 'description' => '', 'duration' => 'PT10S', 'thumbs' => '', 'link' => self::OTHER],
        ]];
        $_REQUEST = $_POST;
        $source = readSource('plugin/BulkEmbed/save.json.php');
        $start = strpos($source, '$obj = new stdClass();');
        $this->assertNotFalse($start);
        $response = $this->runEndpoint(substr($source, $start));
        return [$response, array_column(State::$rows, 'status')];
    }

    public function publicStatuses()
    {
        return [['a'], ['k'], ['f'], ['u'], ['s']];
    }

    /**
     * @dataProvider publicStatuses
     */
    public function testOwnerLinkChangeSendsPublicVideoBackToReview($status)
    {
        $this->storeVideo($status);
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER]);

        $this->assertTrue($response['status']);
        $this->assertSame(Video::STATUS_UNPUBLISHED, $response['video']['status']);
        $this->assertArrayNotHasKey('statusChanged', $response);
        $this->assertSame(self::OTHER, State::$rows[self::ID]['videoLink']);
        $this->assertSame([[self::ID, $status, Video::STATUS_UNPUBLISHED]], State::$statusEvents);
        $this->assertSame([self::ID], State::$updatedVideos);
        $this->assertSame([], State::$newVideos);
        $this->assertSame($status === Video::STATUS_ACTIVE ? [true] : [], State::$cacheClears);
        $this->assertSame(Video::STATUS_UNPUBLISHED, State::$rows[self::ID]['status']);
        $this->assertNotContains([$status, self::OTHER], State::$writes, 'the new link must never be stored with a public status');
    }

    public function testOwnerCannotPublishAnEditedNonPublicVideoLater()
    {
        foreach ([Video::STATUS_INACTIVE, Video::STATUS_DRAFT, Video::STATUS_SCHEDULED_RELEASE_DATE] as $status) {
            $this->storeVideo($status);
            $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER]);
            $this->assertSame(Video::STATUS_UNPUBLISHED, $response['video']['status'], $status);
            $this->assertSame([[Video::STATUS_UNPUBLISHED, self::OTHER]], State::$writes);
            $this->assertSame([self::ID, $status, Video::STATUS_UNPUBLISHED], end(State::$statusEvents));

            $later = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER, 'videoStatus' => Video::STATUS_ACTIVE]);
            $this->assertFalse($later['statusChanged']);
            $this->assertSame(Video::STATUS_UNPUBLISHED, State::$rows[self::ID]['status']);
        }
    }

    public function testPendingAndEncodingStatesArePreserved()
    {
        foreach ([Video::STATUS_UNPUBLISHED, Video::STATUS_ENCODING, Video::STATUS_ENCODING_ERROR] as $status) {
            $this->storeVideo($status);
            $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER, 'videoStatus' => Video::STATUS_ACTIVE]);
            $this->assertFalse($response['statusChanged']);
            $this->assertSame([[$status, self::OTHER]], State::$writes);
            $this->assertSame([], State::$statusEvents);
        }
    }

    public function testRefusedSaveLeavesTheOriginalApprovalIntact()
    {
        State::$saveResult = false;
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER, 'videoStatus' => Video::STATUS_ACTIVE]);
        $this->assertFalse($response['status']);
        $this->assertFalse($response['statusChanged']);
        $this->assertSame([], State::$writes);
        $this->assertSame([], State::$statusEvents);
        $this->assertSame([], State::$cacheClears);
        $this->assertSame(Video::STATUS_ACTIVE, State::$rows[self::ID]['status']);
        $this->assertSame(self::APPROVED, State::$rows[self::ID]['videoLink']);
        $this->assertSame(Video::STATUS_ACTIVE, State::$savingVideo->getStatus());
        $this->assertSame(self::APPROVED, State::$savingVideo->getVideoLink());
    }

    public function testFailedUpdateRestoresTheExactLinkAndStatus()
    {
        State::$writeResult = false;
        foreach ([null, '  ' . self::APPROVED . '  '] as $stored) {
            $this->storeVideo(Video::STATUS_ACTIVE, $stored);
            $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER]);
            $this->assertFalse($response['status']);
            $this->assertSame(Video::STATUS_ACTIVE, State::$savingVideo->getStatus());
            $this->assertSame($stored, State::$savingVideo->getVideoLink());
            $this->assertSame([], State::$writes);
            $this->assertSame([], State::$updatedVideos);
            $this->assertSame([], State::$statusEvents);
            $this->assertSame([], State::$cacheClears);
        }
    }

    public function testLookupExceptionRestoresTheOriginalLinkBeforeSave()
    {
        foreach (['getDataObject', 'canModerateVideos'] as $lookup) {
            $video = new Video('', '', self::ID, true);
            $video->setVideoLink(self::OTHER);
            State::$throwInHook = $lookup;
            try {
                $video->saveAfterLinkChange(self::APPROVED);
                $this->fail('The lookup exception must propagate');
            } catch (\RuntimeException $exception) {
                $this->assertSame($lookup, $exception->getMessage());
            }
            $this->assertSame([], State::$writes);
            $this->assertSame(Video::STATUS_ACTIVE, $video->getStatus());
            $this->assertSame(self::APPROVED, $video->getVideoLink(), $lookup);
        }
    }

    public function testHookExceptionLeavesLinkAndStatusConsistentWithTheWrite()
    {
        foreach (['beforeSaveVideo', 'onUpdateVideo'] as $hook) {
            $this->storeVideo(Video::STATUS_ACTIVE);
            State::$throwInHook = $hook;
            try {
                $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER]);
                $this->fail('The hook exception must propagate');
            } catch (\RuntimeException $exception) {
                $this->assertSame($hook, $exception->getMessage());
            }

            $expected = $hook === 'beforeSaveVideo'
                ? [Video::STATUS_ACTIVE, self::APPROVED]
                : [Video::STATUS_UNPUBLISHED, self::OTHER];
            $this->assertSame($hook === 'beforeSaveVideo' ? [] : [$expected], State::$writes);
            $this->assertSame($expected, [State::$savingVideo->getStatus(), State::$savingVideo->getVideoLink()], $hook);
            $written = $hook === 'onUpdateVideo';
            $this->assertSame($written ? [self::ID] : [], State::$videoCacheClears);
            $this->assertSame($written ? [true] : [], State::$cacheClears);
            $this->assertSame($written ? [[self::ID, Video::STATUS_ACTIVE, Video::STATUS_UNPUBLISHED]] : [], State::$statusEvents);
            $this->assertSame([], State::$newVideos);
        }
    }

    public function testObjectMatchesTheRowWhenTheVideoNoLongerExists()
    {
        // An administrator can post the id of a deleted video, then save() inserts a new row.
        State::$isAdmin = true;
        State::$rows = [];
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER]);
        $this->assertTrue($response['status']);
        $this->assertCount(1, State::$writes);
        $this->assertSame(self::OTHER, State::$writes[0][1]);
        $this->assertSame(State::$writes[0], [State::$savingVideo->getStatus(), State::$savingVideo->getVideoLink()]);
    }

    public function testDiscardedInvalidLinkOnlyRequiresReviewWhenItClearsAStoredLink()
    {
        foreach (['' => Video::STATUS_ACTIVE, self::APPROVED => Video::STATUS_UNPUBLISHED] as $stored => $expected) {
            $this->storeVideo(Video::STATUS_ACTIVE, $stored);
            $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => 'invalid link']);
            $this->assertSame('', $response['video']['videoLink']);
            $this->assertSame($expected, $response['video']['status']);
        }
    }

    public function testFixUrlEquivalentLinksSurviveBootstrapFiltering()
    {
        foreach (['&amp%3B', '&amp;'] as $separator) {
            $stored = self::APPROVED . '#t=30';
            $this->storeVideo(Video::STATUS_ACTIVE, $stored);
            $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => str_replace('&', $separator, $stored)]);
            $this->assertSame($stored, $response['video']['videoLink']);
            $this->assertSame(Video::STATUS_ACTIVE, $response['video']['status']);
        }
    }

    public function testFilteredEditorRoundTripKeepsTheStoredLink()
    {
        foreach (['#t=30', '%23part', '%5Cpath', '/'] as $suffix) {
            $stored = self::APPROVED . $suffix;
            $this->storeVideo(Video::STATUS_ACTIVE, $stored);
            $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => ' ' . $stored . ' ']);
            $this->assertSame(Video::STATUS_ACTIVE, $response['video']['status'], $suffix);
            $this->assertSame($stored, State::$rows[self::ID]['videoLink']);
        }
    }

    public function testCaseIsPreservedAndPathCaseChangesRequireReview()
    {
        $stored = 'https://Media.example.com/Film';
        $this->storeVideo(Video::STATUS_ACTIVE, $stored);
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => $stored]);
        $this->assertSame(Video::STATUS_ACTIVE, $response['video']['status']);
        $this->assertSame($stored, $response['video']['videoLink']);
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => 'https://Media.example.com/film']);
        $this->assertSame(Video::STATUS_UNPUBLISHED, $response['video']['status']);
    }

    public function testResubmittingALegacyLinkDoesNotCountAsAnOwnerEdit()
    {
        // isValidURL() requires a lowercase http prefix. Keep the existing save-time cleanup.
        $stored = 'HTTPS://media.example.com/Film';
        $this->storeVideo(Video::STATUS_ACTIVE, $stored);
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => $stored]);
        $this->assertSame('', $response['video']['videoLink']);
        $this->assertSame(Video::STATUS_ACTIVE, $response['video']['status']);
    }

    public function testUnchangedLinkOnAReservedRowRetriesMetadataWithoutReview()
    {
        // A temporary title retries the Encoder metadata lookup. The link is the same, so nothing needs review.
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::APPROVED, 'title' => 'abc1234567890']);
        $this->assertSame('New embed', $response['video']['title']);
        $this->assertTrue($response['isNewVideo']);
        $this->assertSame(Video::STATUS_ACTIVE, $response['video']['status']);
    }

    public function testFirstLinkForAReservedRowStillLoadsMetadataAndRequiresReview()
    {
        $this->storeVideo(Video::STATUS_DRAFT, '');
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER, 'title' => 'abc1234567890']);
        $this->assertSame('New embed', $response['video']['title']);
        $this->assertSame(Video::STATUS_UNPUBLISHED, $response['video']['status']);
    }

    public function testMetadataEditOfAHostedVideoWithALeftoverLinkKeepsTheStatus()
    {
        // The editor fills the link field only for embed and link types, so it always sends an empty link for these.
        $editor = readSource('view/managerVideos_body.php');
        $this->assertStringContainsString("if ((row.type === 'embed') || (row.type === 'linkVideo') || (row.type === 'linkAudio')) {\n                \$('#videoLink').val(row.videoLink);", $editor);
        $this->assertStringContainsString("\"videoLink\": \$('#videoLink').val(),", $editor);

        foreach ([Video::$videoTypeVideo, Video::$videoTypeAudio, Video::$videoTypeSerie] as $type) {
            foreach ([Video::STATUS_ACTIVE, Video::STATUS_UNLISTED, Video::STATUS_DRAFT, Video::STATUS_SCHEDULED_RELEASE_DATE] as $status) {
                $this->storeVideo($status);
                State::$rows[self::ID]['type'] = $type;
                $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => '']);
                $this->assertSame('', $response['video']['videoLink'], $type);
                $this->assertSame($status, $response['video']['status'], $type);
            }
        }
    }

    public function testClearingTheLeftoverLinkDoesNotAllowANewLinkWithoutReview()
    {
        State::$rows[self::ID]['type'] = Video::$videoTypeVideo;
        $this->videoAddNew(['id' => self::ID, 'videoLink' => '']);
        foreach ([self::OTHER, self::APPROVED] as $link) {
            State::$rows[self::ID] = ['title' => 'Approved', 'type' => 'video', 'status' => Video::STATUS_ACTIVE, 'videoLink' => ''];
            $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => $link, 'videoStatus' => Video::STATUS_ACTIVE]);
            $this->assertFalse($response['statusChanged']);
            $this->assertSame(Video::STATUS_UNPUBLISHED, $response['video']['status']);
        }
    }

    public function testSchemePathAndFragmentEditsRequireReview()
    {
        foreach (['http://videos.example.com/play', 'https://videos.example.com/play/', 'https://videos.example.com/play#t=30'] as $stored) {
            $this->storeVideo(Video::STATUS_ACTIVE, $stored);
            $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => 'https://videos.example.com/play']);
            $this->assertSame(Video::STATUS_UNPUBLISHED, $response['video']['status']);
        }
    }

    public function testVideoStatusInTheSameRequestCannotKeepItPublic()
    {
        foreach (['a', 'u', 's', 'i', 'c'] as $requested) {
            $this->storeVideo(Video::STATUS_ACTIVE);
            $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER, 'videoStatus' => $requested]);
            $this->assertFalse($response['statusChanged'], $requested);
            $this->assertSame(Video::STATUS_UNPUBLISHED, $response['video']['status'], $requested);
            $this->assertSame(Video::STATUS_UNPUBLISHED, State::$rows[self::ID]['status'], $requested);
        }
    }

    public function testUpdateHookReadsTheNewLinkAndReviewStatusTogether()
    {
        // Type detection for a direct media URL reads the old row before the update.
        $link = 'https://videos.example.com/movie.mp4';
        $this->videoAddNew(['id' => self::ID, 'videoLink' => $link]);

        $this->assertSame([[Video::STATUS_UNPUBLISHED, $link]], State::$writes);
        $this->assertSame([Video::STATUS_UNPUBLISHED, $link], State::$updateSnapshot);
        $this->assertSame([], State::$newVideos);
    }

    public function testUnrelatedSavesKeepTheRequestSqlCache()
    {
        $GLOBALS['readSqlCached']['otherQuery'] = 'cached';
        $video = new Video('', '', self::ID, true);
        $video->setTitle('Updated title');
        $this->assertSame(self::ID, $video->save());
        $this->assertSame('cached', $GLOBALS['readSqlCached']['otherQuery']);

        State::$isModerator = true;
        $video->setVideoLink(self::OTHER);
        $this->assertSame(self::ID, $video->saveAfterLinkChange(self::APPROVED));
        $this->assertSame('cached', $GLOBALS['readSqlCached']['otherQuery']);
        $this->assertSame(self::OTHER, $video->getVideoLink());
        $this->assertSame(Video::STATUS_ACTIVE, $video->getStatus());
    }

    public function testSchedulerSeesTheSavedStatusWhenSettingAReleaseDate()
    {
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => 'https://videos.example.com/movie.mp4',
            'releaseDate' => 'scheduled', 'releaseTime' => time() + 3600]);
        $this->assertSame(Video::STATUS_UNPUBLISHED, $response['video']['status']);
        $this->assertSame(Video::STATUS_UNPUBLISHED, State::$rows[self::ID]['status']);
    }

    public function testSchedulerSeesTheSavedStatusWhenAReleaseDateHasPassed()
    {
        $this->storeVideo(Video::STATUS_SCHEDULED_RELEASE_DATE);
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => 'https://videos.example.com/movie.mp4',
            'releaseDate' => 'scheduled', 'releaseTime' => time() - 3600]);
        $this->assertSame(Video::STATUS_UNPUBLISHED, $response['video']['status']);
        $this->assertSame(Video::STATUS_UNPUBLISHED, State::$rows[self::ID]['status']);
    }

    public function testSchedulingStillWorksForAnApprovedLink()
    {
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::APPROVED,
            'releaseDate' => 'scheduled', 'releaseTime' => time() + 3600]);
        $this->assertSame(Video::STATUS_SCHEDULED_RELEASE_DATE, $response['video']['status']);
    }

    public function testMetadataEditKeepsTheStatus()
    {
        // The bootstrap filter encodes the "&" of the link that the editor sends back.
        $links = [['videoLink' => self::APPROVED], ['videoLink' => ' ' . str_replace('&', '&amp;', self::APPROVED) . ' ']];
        foreach ($links as $link) {
            $this->storeVideo(Video::STATUS_ACTIVE);
            $response = $this->videoAddNew(['id' => self::ID, 'videoStatus' => Video::STATUS_ACTIVE] + $link);
            $this->assertTrue($response['statusChanged']);
            $this->assertSame(Video::STATUS_ACTIVE, $response['video']['status']);
            $this->assertSame('New title', State::$rows[self::ID]['title']);
            $this->assertNotContains(Video::STATUS_UNPUBLISHED, array_column(State::$writes, 0));
        }

        // A row stored with the encoded "&" is the same link too.
        $this->storeVideo(Video::STATUS_ACTIVE, str_replace('&', '&amp;', self::APPROVED));
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::APPROVED]);
        $this->assertSame(Video::STATUS_ACTIVE, $response['video']['status']);
    }

    public function testAdminAndModeratorLinkChangeKeepsTheStatus()
    {
        foreach (['isAdmin', 'isModerator'] as $role) {
            State::$isAdmin = $role === 'isAdmin';
            State::$isModerator = $role === 'isModerator';
            $this->storeVideo(Video::STATUS_UNLISTED);
            $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER]);
            $this->assertSame(Video::STATUS_UNLISTED, $response['video']['status'], $role);
            $this->assertSame(self::OTHER, State::$rows[self::ID]['videoLink'], $role);
            $this->assertNotContains(Video::STATUS_UNPUBLISHED, array_column(State::$writes, 0), $role);
        }
    }

    public function testNothingChangesWithoutModeration()
    {
        $this->setModeration(false);
        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::OTHER]);
        $this->assertSame(Video::STATUS_ACTIVE, $response['video']['status']);

        $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::APPROVED, 'videoStatus' => Video::STATUS_UNLISTED]);
        $this->assertTrue($response['statusChanged']);
        $this->assertSame(Video::STATUS_UNLISTED, $response['video']['status']);
        $this->assertNotContains(Video::STATUS_UNPUBLISHED, array_column(State::$writes, 0));
    }

    public function testResubmittedLinkPreservesEveryStatus()
    {
        foreach (array_keys(Video::$statusDesc) as $status) {
            $this->storeVideo($status);
            $response = $this->videoAddNew(['id' => self::ID, 'videoLink' => self::APPROVED]);
            $this->assertSame($status, $response['video']['status']);
            $this->assertSame(self::APPROVED, $response['video']['videoLink']);
        }
    }

    public function testNewEmbedUsesTheNormalAutoStatus()
    {
        foreach ([true, false] as $moderation) {
            $this->setModeration($moderation);
            State::$rows = [];
            $response = $this->videoAddNew(['id' => 0, 'videoLink' => self::APPROVED]);
            $this->assertTrue($response['isNewVideo']);
            $this->assertSame(Video::$videoTypeEmbed, $response['video']['type']);
            $this->assertSame($moderation ? Video::STATUS_UNPUBLISHED : Video::STATUS_DRAFT, $response['video']['status']);
        }
    }

    public function testNewLinkVideoIsUnchanged()
    {
        State::$rows = [];
        $response = $this->videoAddNew(['id' => 0, 'videoLink' => 'https://videos.example.com/movie.mp4']);
        $this->assertSame(Video::STATUS_UNPUBLISHED, $response['video']['status']);

        $this->setModeration(false);
        State::$rows = [];
        $response = $this->videoAddNew(['id' => 0, 'videoLink' => 'https://videos.example.com/movie.mp4']);
        $this->assertSame(Video::STATUS_DRAFT, $response['video']['status']);
    }

    public function testBulkEmbedWaitsForReviewOnlyForNonModerators()
    {
        [$response, $statuses] = $this->bulkEmbed();
        $this->assertFalse($response['error']);
        $this->assertSame([Video::STATUS_UNPUBLISHED, Video::STATUS_UNPUBLISHED], $statuses);
        $this->assertSame(Video::STATUS_UNPUBLISHED, $response['msg'][0]['video']['status']);

        State::$isModerator = true;
        $this->assertSame([Video::STATUS_ACTIVE, Video::STATUS_ACTIVE], $this->bulkEmbed()[1]);
        State::$isModerator = false;
        State::$isAdmin = true;
        $this->assertSame([Video::STATUS_ACTIVE, Video::STATUS_ACTIVE], $this->bulkEmbed()[1]);
        State::$isAdmin = false;
        $this->setModeration(false);
        $this->assertSame([Video::STATUS_ACTIVE, Video::STATUS_ACTIVE], $this->bulkEmbed()[1]);
    }

    public function testBulkEmbedPermissionIsUnchanged()
    {
        State::$canBulkEmbed = false;
        [$response, $statuses] = $this->bulkEmbed();
        $this->assertTrue($response['error']);
        $this->assertSame([], $statuses);
    }
}
